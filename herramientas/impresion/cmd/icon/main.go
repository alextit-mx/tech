package main

import (
	"bytes"
	"encoding/binary"
	"image"
	"image/color"
	"image/draw"
	"image/png"
	"os"
)

func main() {
	img := image.NewRGBA(image.Rect(0, 0, 64, 64))
	draw.Draw(img, img.Bounds(), &image.Uniform{color.RGBA{215, 25, 32, 255}}, image.Point{}, draw.Src)
	white := &image.Uniform{color.White}
	for _, r := range []image.Rectangle{image.Rect(17, 9, 47, 25), image.Rect(9, 23, 55, 48), image.Rect(17, 42, 47, 57)} {
		draw.Draw(img, r, white, image.Point{}, draw.Src)
	}
	dark := &image.Uniform{color.RGBA{55, 55, 55, 255}}
	for _, r := range []image.Rectangle{image.Rect(21, 45, 43, 48), image.Rect(21, 51, 43, 53), image.Rect(44, 28, 49, 33)} {
		draw.Draw(img, r, dark, image.Point{}, draw.Src)
	}
	var pngData bytes.Buffer
	if err := png.Encode(&pngData, img); err != nil {
		panic(err)
	}
	var ico bytes.Buffer
	for _, n := range []uint16{0, 1, 1} {
		_ = binary.Write(&ico, binary.LittleEndian, n)
	}
	ico.Write([]byte{64, 64, 0, 0})
	for _, n := range []uint16{1, 32} {
		_ = binary.Write(&ico, binary.LittleEndian, n)
	}
	for _, n := range []uint32{uint32(pngData.Len()), 22} {
		_ = binary.Write(&ico, binary.LittleEndian, n)
	}
	ico.Write(pngData.Bytes())
	if err := os.WriteFile("icon.ico", ico.Bytes(), 0644); err != nil {
		panic(err)
	}
}
