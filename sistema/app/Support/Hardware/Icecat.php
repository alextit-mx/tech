<?php

namespace App\Support\Hardware;

use App\Models\Product;
use App\Support\WebpImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;

class Icecat
{
    private Filesystem $cache;

    private bool $queried = false;

    private ?float $deadline = null;

    private ?array $modelIndex = null;

    private array $requested = [];

    public function __construct(?string $cacheDirectory = null)
    {
        $this->cache = Storage::build(['driver' => 'local', 'root' => $cacheDirectory ?? storage_path('app/icecat'), 'throw' => true]);
    }

    public static function gtin(string $sku): ?string
    {
        return IcecatIdentifiers::gtin($sku);
    }

    /** @return array{data: ?array, method: ?string, code: int, attempts: array} */
    public function find(Product $product, bool $refresh = false, bool $retryErrors = false): array
    {
        $lookups = $this->lookups($product);
        if ($retryErrors) {
            foreach ($lookups as $method => [$query, $cached]) {
                if ($this->canForceRetry($query, $cached)) {
                    $lookups[$method][1] = $this->query($query, $cached, force: true);
                }
            }
        }

        if (! $refresh) {
            $attempts = [];
            foreach ($lookups as $method => [, $cached]) {
                if (isset($cached['code'])) {
                    $attempts[] = ['method' => $method, 'code' => $cached['code']];
                }
                if (is_array($cached['data'] ?? null)) {
                    return ['data' => $cached['data'], 'code' => $cached['code'], 'method' => $method, 'attempts' => $attempts];
                }
            }
        }

        $attempts = [];
        foreach ($lookups as $method => [$query, $cached]) {
            $result = $this->query($query, $cached, force: $refresh && ! ($retryErrors && isset($this->requested[$this->cacheKey($query)])));
            $attempts[] = ['method' => $method, 'code' => $result['code']];
            if ($result['data'] !== null) {
                return ['data' => $result['data'], 'code' => $result['code'], 'method' => $method, 'attempts' => $attempts];
            }
        }

        return ['data' => null, 'method' => null, 'code' => $result['code'] ?? 404, 'attempts' => $attempts];
    }

    public function startRun(float $deadline): void
    {
        $this->requested = [];
        $this->queried = false;
        $this->stopAt($deadline);
    }

    public function stopAt(?float $deadline): void
    {
        $this->deadline = $deadline;
    }

    public function hasTime(): bool
    {
        return $this->deadline === null || $this->deadline - microtime(true) > ($this->queried ? 1 : 0);
    }

    public function isPending(Product $product, bool $images = false, bool $retryErrors = false): bool
    {
        return $this->pending($product, $this->lookups($product), $images, $retryErrors);
    }

    public function oldestRetryableError(Product $product): int
    {
        $oldest = PHP_INT_MAX;
        foreach ($this->lookups($product) as [, $cached]) {
            if (isset($cached['code']) && self::retryable($cached['code'])) {
                $oldest = min($oldest, $cached['queried_at'] ?? 0);
            }
        }

        return $oldest;
    }

    /** @return array{status: string, pending: bool} */
    public function inspect(Product $product): array
    {
        $lookups = $this->lookups($product);
        $codes = array_map(fn ($lookup) => $lookup[1]['code'] ?? null, $lookups);
        $status = match (true) {
            in_array(200, $codes, true) => 'found',
            in_array(403, $codes, true) => 'full',
            $codes === [] => 'no_code',
            array_diff($codes, [404]) === [] => 'missing',
            array_filter($codes, fn ($code) => $code !== null && $code !== 404) !== [] => 'error',
            default => 'unqueried',
        };

        return ['status' => $status, 'pending' => $this->pending($product, $lookups, true, false)];
    }

    private function pending(Product $product, array $lookups, bool $images, bool $retryErrors): bool
    {
        if ($retryErrors) {
            foreach ($lookups as [$query, $cached]) {
                if ($this->canForceRetry($query, $cached)) {
                    return true;
                }
            }
        }
        $pending = false;
        foreach ($lookups as [, $cached]) {
            if (is_array($cached['data'] ?? null)) {
                if (! $images || self::gallery($cached['data']) === [] || $product->images->isNotEmpty()) {
                    return false;
                }
                $key = $this->imageAttemptKey($product);
                $attempt = $this->cache->exists($key) ? json_decode($this->cache->get($key), true) : null;

                return ! isset($attempt['attempted_at']) || ($attempt['interrupted'] ?? false)
                    || $attempt['attempted_at'] <= now()->subDays(30)->timestamp;
            }
            $pending = $pending || $this->shouldQuery($cached);
        }

        return $pending;
    }

    public function queries(Product $product): array
    {
        $queries = [];
        if ($gtin = self::gtin($product->sku)) {
            $queries['gtin'] = ['GTIN' => $gtin];
        }
        if ($part = IcecatIdentifiers::part($product)) {
            $queries['part'] = $part;
        }

        return $queries;
    }

    private function lookups(Product $product): array
    {
        return array_map(fn ($query) => [$query, $this->cached($query)], $this->queries($product));
    }

    private static function retryable(int $code): bool
    {
        return $code === 0 || $code === 400 || ($code >= 500 && $code <= 599);
    }

    private function canForceRetry(array $query, ?array $cached): bool
    {
        return isset($cached['code']) && self::retryable($cached['code']) && ! isset($this->requested[$this->cacheKey($query)]);
    }

    private function shouldQuery(?array $cached): bool
    {
        if (! isset($cached['code'], $cached['queried_at']) || ! array_key_exists('data', $cached)) {
            return true;
        }
        if ($cached['data'] !== null) {
            return false;
        }
        if (self::retryable($cached['code'])) {
            return ($cached['attempts'] ?? 1) < 3 && $cached['queried_at'] <= now()->subDay()->timestamp;
        }

        return $cached['queried_at'] <= now()->subDays(30)->timestamp;
    }

    private function cacheKey(array $query): string
    {
        return hash('sha256', json_encode(['UserName' => config('services.icecat.username'), 'Language' => 'es', ...$query])).'.json';
    }

    private function cached(array $query): ?array
    {
        $key = $this->cacheKey($query);
        $cached = $this->cache->exists($key) ? json_decode($this->cache->get($key), true) : null;

        return is_array($cached) ? $cached : null;
    }

    private function requestTimeout(): ?float
    {
        $remaining = $this->deadline === null ? INF : $this->deadline - microtime(true);
        if ($remaining <= ($this->queried ? 1 : 0)) {
            return null;
        }
        if ($this->queried) {
            Sleep::for(1)->seconds();
        }
        $this->queried = true;

        return max(0.001, min(30, $this->deadline === null ? 30 : $this->deadline - microtime(true)));
    }

    private function query(array $query, ?array $cached, bool $force = false): array
    {
        if (! $force && ! $this->shouldQuery($cached)) {
            return $cached;
        }
        $timeout = $this->requestTimeout();
        if ($timeout === null) {
            return ['data' => null, 'code' => 0];
        }

        $username = config('services.icecat.username');
        $params = ['UserName' => $username, 'Language' => 'es', ...$query];
        $key = $this->cacheKey($query);
        $this->requested[$key] = true;
        $message = null;
        try {
            $response = Http::acceptJson()->timeout($timeout)->get('https://live.icecat.biz/api/', $params);
            $data = $response->json('data');
            $code = $response->status();
            if (! $response->successful() || ! is_array($data) || empty($data['GeneralInfo'])) {
                $data = null;
                if ($response->successful()) {
                    $code = (int) ($response->json('statusCode') ?: 404);
                    $code = $code >= 400 ? $code : 404;
                }
                $rawMessage = $response->json('message') ?? $response->json('Message') ?? $response->json('msg') ?? $response->json('error');
                if (is_string($rawMessage)) {
                    $message = filled($username) ? str_ireplace([$username, rawurlencode($username)], '[redactado]', $rawMessage) : $rawMessage;
                }
            }
        } catch (ConnectionException) {
            $data = null;
            $code = 0;
            $message = 'No se recibió respuesta de Icecat.';
        }
        $result = [
            'queried_at' => now()->timestamp,
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'attempts' => self::retryable($code) && isset($cached['code']) && self::retryable($cached['code'])
                ? ($cached['attempts'] ?? 1) + 1
                : 1,
        ];
        $this->cache->put($key, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return $result;
    }

    public static function modelName(array $data): ?string
    {
        $info = $data['GeneralInfo'] ?? [];
        foreach ([$info['ProductName'] ?? null, $info['ProductNameInfo']['ProductLocalName']['Value'] ?? null,
            $info['ProductNameInfo']['ProductIntName'] ?? null, $info['BrandPartCode'] ?? null, $info['ProductCode'] ?? null] as $value) {
            if (is_string($value) && trim($value) !== '' && mb_strlen(trim($value)) <= 40 && ! preg_match('/ - |,|tarjeta|gr[aá]fica|memoria|disco|procesador/iu', $value)) {
                return trim($value);
            }
        }

        return null;
    }

    /** Solo lee la caché: completar modelos nunca debe consultar Icecat. */
    public function cachedModel(Product $product, bool $original = false): ?string
    {
        if ($this->modelIndex === null) {
            $this->modelIndex = [];
            foreach ($this->cache->files() as $file) {
                if (! str_ends_with($file, '.json')) {
                    continue;
                }
                $cached = json_decode($this->cache->get($file), true);
                $data = $cached['data'] ?? null;
                if (! is_array($data) || ! ($model = self::modelName($data))) {
                    continue;
                }
                $info = $data['GeneralInfo'];
                foreach ($info['GTIN'] ?? [] as $gtin) {
                    $this->modelIndex['gtin:'.$gtin] = ['model' => $model, 'original' => $info['ProductName'] ?? null];
                }
                $partCode = $info['BrandPartCode'] ?? $info['ProductCode'] ?? null;
                if (! empty($info['Brand']) && filled($partCode)) {
                    $this->modelIndex['part:'.mb_strtoupper($info['Brand'].'|'.$partCode)] = ['model' => $model, 'original' => $info['ProductName'] ?? null];
                }
            }
        }
        $column = $original ? 'original' : 'model';
        $legacyGtin = preg_replace('/^[a-z]+/i', '', trim($product->sku));
        foreach (array_filter([self::gtin($product->sku), $legacyGtin]) as $gtin) {
            if (isset($this->modelIndex['gtin:'.$gtin])) {
                return $this->modelIndex['gtin:'.$gtin][$column];
            }
        }
        $part = IcecatIdentifiers::part($product);
        if ($part !== null) {
            $key = 'part:'.mb_strtoupper($part['Brand'].'|'.$part['ProductCode']);
            if (isset($this->modelIndex[$key])) {
                return $this->modelIndex[$key][$column];
            }
        }
        $tokens = preg_split('/\s+/u', trim($product->name));
        $key = 'part:'.mb_strtoupper(($product->brand?->name ?? '').'|'.end($tokens));

        return $this->modelIndex[$key][$column] ?? null;
    }

    public static function gallery(array $data): array
    {
        $urls = [];
        foreach ($data['Gallery'] ?? [] as $image) {
            // Pic es el original; los otros campos de Gallery son sus reducciones.
            $url = $image['Pic'] ?? $image['HighPic'] ?? $image['Pic500x500'] ?? $image['LowPic'] ?? null;
            if (is_string($url) && filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['https', 'http'], true)) {
                $urls[] = $url;
            }
        }

        return array_values(array_unique($urls));
    }

    public function addImages(Product $product, array $data): int
    {
        if ($product->images()->exists()) {
            return 0;
        }
        $count = 0;
        $interrupted = false;
        foreach (self::gallery($data) as $url) {
            if ($count === 6) {
                break;
            }
            $timeout = $this->requestTimeout();
            if ($timeout === null) {
                $interrupted = true;
                break;
            }
            try {
                $response = Http::timeout($timeout)->get($url);
                if (! $response->successful()) {
                    continue;
                }
                $path = WebpImage::storeContent($response->body(), 'products');
            } catch (ConnectionException) {
                if (! $this->hasTime()) {
                    $interrupted = true;
                    break;
                }

                continue;
            } catch (ValidationException) {
                continue;
            }
            $product->images()->create(['path' => $path, 'sort' => $count + 1]);
            $count++;
        }
        $this->cache->put($this->imageAttemptKey($product), json_encode([
            'attempted_at' => now()->timestamp, 'interrupted' => $interrupted, 'downloaded' => $count,
        ], JSON_THROW_ON_ERROR));

        return $count;
    }

    private function imageAttemptKey(Product $product): string
    {
        return 'image-attempts/'.$product->getKey().'.json';
    }

    public function writePending(array $rows): void
    {
        $file = fopen('php://temp', 'w+b');
        fputcsv($file, ['id', 'sku', 'nombre', 'slot', 'marca', 'campos_pendientes', 'conflictos'], escape: '');
        foreach ($rows as $row) {
            fputcsv($file, $row, escape: '');
        }
        rewind($file);
        $this->cache->put('pendientes.csv', stream_get_contents($file));
        fclose($file);
    }
}
