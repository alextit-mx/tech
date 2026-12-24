package main

import "strings"

func windowsStatusDetail(status uint32) string {
	var details []string
	for _, flag := range []struct {
		mask uint32
		text string
	}{
		{0x80, "sin conexión"},
		{0x1, "pausada"},
		{0x10, "sin papel"},
		{0x2, "con error"},
		{0x8, "con papel atascado"},
		{0x40, "con problema de papel"},
		{0x1000, "no disponible"},
		{0x100000, "requiere intervención"},
		{0x200000, "sin memoria"},
		{0x400000, "con la cubierta abierta"},
	} {
		if status&flag.mask != 0 {
			details = append(details, flag.text)
		}
	}
	if len(details) == 0 {
		return ""
	}
	return "Windows la reporta " + strings.Join(details, ", ")
}
