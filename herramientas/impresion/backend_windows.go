//go:build windows

package main

import (
	"errors"
	"io"
	"net"
	"os"
	"strconv"
	"time"
	"unsafe"

	"github.com/alexbrainman/printer"
	"golang.org/x/sys/windows"
	"golang.org/x/sys/windows/registry"
)

type windowsBackend struct{}

func (windowsBackend) Printers() ([]string, error) { return printer.ReadNames() }
func networkAddress(c Config) string {
	return net.JoinHostPort(c.NetworkIP, strconv.Itoa(c.NetworkPort))
}
func (windowsBackend) Ready(c Config) (bool, string) {
	if c.Printer == "" {
		return false, ""
	}
	if c.Printer == "network" {
		conn, err := net.DialTimeout("tcp", networkAddress(c), 600*time.Millisecond)
		if err != nil {
			return false, ""
		}
		_ = conn.Close()
		return true, ""
	}
	// Abrir la impresora confirma que existe; el estado del controlador solo es informativo.
	var handle windows.Handle
	name, err := windows.UTF16PtrFromString(c.Printer)
	if err != nil {
		return false, ""
	}
	spool := windows.NewLazySystemDLL("winspool.drv")
	ok, _, _ := spool.NewProc("OpenPrinterW").Call(uintptr(unsafe.Pointer(name)), uintptr(unsafe.Pointer(&handle)), 0)
	if ok == 0 {
		return false, ""
	}
	defer spool.NewProc("ClosePrinter").Call(uintptr(handle))
	var status, needed uint32
	ok, _, _ = spool.NewProc("GetPrinterW").Call(uintptr(handle), 6, uintptr(unsafe.Pointer(&status)), 4, uintptr(unsafe.Pointer(&needed)))
	if ok == 0 {
		return true, ""
	}
	return true, windowsStatusDetail(status)
}
func (windowsBackend) Print(c Config, data []byte) error {
	if c.Printer == "" {
		return errors.New("Selecciona una impresora.")
	}
	if c.Printer == "network" {
		conn, err := net.DialTimeout("tcp", networkAddress(c), 2*time.Second)
		if err != nil {
			return err
		}
		defer conn.Close()
		_ = conn.SetWriteDeadline(time.Now().Add(5 * time.Second))
		return writeAll(conn, data)
	}
	p, err := printer.Open(c.Printer)
	if err != nil {
		return err
	}
	defer p.Close()
	if err = p.StartDocument("Tech Computer · Ticket", "RAW"); err != nil {
		return err
	}
	if err = p.StartPage(); err != nil {
		_ = p.EndDocument()
		return err
	}
	writeErr := writeAll(p, data)
	pageErr := p.EndPage()
	endErr := p.EndDocument()
	return errors.Join(writeErr, pageErr, endErr)
}
func writeAll(w io.Writer, data []byte) error {
	for len(data) > 0 {
		n, err := w.Write(data)
		if err != nil {
			return err
		}
		if n == 0 {
			return io.ErrShortWrite
		}
		data = data[n:]
	}
	return nil
}
func (windowsBackend) AutoStart(enabled bool) error {
	key, _, err := registry.CreateKey(registry.CURRENT_USER, `Software\Microsoft\Windows\CurrentVersion\Run`, registry.SET_VALUE)
	if err != nil {
		return err
	}
	defer key.Close()
	const name = "TechComputerImpresion"
	if !enabled {
		err := key.DeleteValue(name)
		if errors.Is(err, registry.ErrNotExist) {
			return nil
		}
		return err
	}
	executable, err := os.Executable()
	if err != nil {
		return err
	}
	return key.SetStringValue(name, `"`+executable+`"`)
}
