<?php

namespace App\Support\Escpos;

use GdImage;
use InvalidArgumentException;

class Printer
{
    private string $buffer;

    public readonly int $columns;

    public function __construct(public readonly int $width = 80, public readonly string $codepage = '1252')
    {
        if (! in_array($width, [58, 80], true) || ! in_array($codepage, ['1252', '850', '858'], true)) {
            throw new InvalidArgumentException('Ancho o página de códigos no válido.');
        }
        $this->columns = $width === 58 ? 32 : 48;
        $page = ['1252' => 16, '850' => 2, '858' => 19][$codepage];
        $this->buffer = "\x1b@\x1bt".chr($page)."\x1bM\x00\x1ba\x00";
    }

    public function align(int $alignment): self
    {
        $this->buffer .= "\x1ba".chr($alignment);

        return $this;
    }

    public function bold(bool $enabled): self
    {
        $this->buffer .= "\x1bE".chr((int) $enabled);

        return $this;
    }

    public function large(bool $enabled): self
    {
        $this->buffer .= "\x1d!".chr($enabled ? 0x11 : 0);

        return $this;
    }

    private function encode(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        $text = str_replace(["\r\n", "\r", "\t", '×', '·', '—', '–'], ["\n", "\n", ' ', 'x', '-', '-', '-'], $text);
        // Los datos del negocio y de la venta nunca pueden inyectar comandos ESC/POS.
        $text = preg_replace('/[\x00-\x09\x0b-\x1f\x7f]|[\x{0080}-\x{009f}]/u', '', $text);

        $encoded = iconv('UTF-8', 'CP'.$this->codepage.'//TRANSLIT', $text);

        return $encoded === false ? '' : $encoded;
    }

    public function line(string $text = '', bool $large = false): self
    {
        $this->buffer .= wordwrap($this->encode($text), $large ? intdiv($this->columns, 2) : $this->columns, "\n", true)."\n";

        return $this;
    }

    public function pair(string $label, string $value): self
    {
        $right = str_replace("\n", ' ', $this->encode($value));
        $left = str_replace("\n", ' ', $this->encode($label));
        $available = max(1, $this->columns - strlen($right) - 1);
        $lines = explode("\n", wordwrap($left, $available, "\n", true));
        $last = array_pop($lines);
        foreach ($lines as $line) {
            $this->buffer .= $line."\n";
        }
        $this->buffer .= $last.str_repeat(' ', max(1, $this->columns - strlen($last) - strlen($right))).$right."\n";

        return $this;
    }

    public function separator(): self
    {
        $this->buffer .= str_repeat('-', $this->columns)."\n";

        return $this;
    }

    public function raster(GdImage $image): self
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $bytes = intdiv($width + 7, 8);
        $this->buffer .= "\x1dv0\x00".pack('vv', $bytes, $height);
        for ($y = 0; $y < $height; $y++) {
            for ($block = 0; $block < $bytes; $block++) {
                $byte = 0;
                for ($bit = 0; $bit < 8; $bit++) {
                    $x = $block * 8 + $bit;
                    if ($x >= $width) {
                        continue;
                    }
                    $color = imagecolorsforindex($image, imagecolorat($image, $x, $y));
                    $luminance = ($color['red'] * 299 + $color['green'] * 587 + $color['blue'] * 114) / 1000;
                    $opacity = 1 - $color['alpha'] / 127;
                    if ($luminance * $opacity + 255 * (1 - $opacity) < 160) {
                        $byte |= 1 << (7 - $bit);
                    }
                }
                $this->buffer .= chr($byte);
            }
        }
        $this->buffer .= "\n";

        return $this;
    }

    public function raw(string $bytes): self
    {
        $this->buffer .= $bytes;

        return $this;
    }

    public function rasterBytes(): string
    {
        return substr($this->buffer, 11);
    }

    public function finish(bool $drawer = false): string
    {
        return $this->buffer."\n\n\n\x1dVB\x00".($drawer ? "\x1bp\x00\x19\xfa" : '');
    }
}
