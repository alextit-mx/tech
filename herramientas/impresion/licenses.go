package main

import (
	"embed"
	"strings"
)

//go:embed licenses/*.txt
var licenseFiles embed.FS

func licenseText() string {
	files, _ := licenseFiles.ReadDir("licenses")
	var text strings.Builder
	for _, file := range files {
		data, _ := licenseFiles.ReadFile("licenses/" + file.Name())
		text.WriteString("\n===== " + file.Name() + " =====\n")
		text.Write(data)
	}
	return text.String()
}
