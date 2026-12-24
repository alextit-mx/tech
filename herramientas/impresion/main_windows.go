//go:build windows

package main

import (
	"context"
	_ "embed"
	"encoding/json"
	"errors"
	"io"
	"net"
	"net/http"
	"os"
	"os/exec"
	"path/filepath"
	"time"
	"unsafe"

	"fyne.io/systray"
	"golang.org/x/sys/windows"
)

//go:embed icon.ico
var icon []byte

func openConfiguration() {
	_ = exec.Command("rundll32.exe", "url.dll,FileProtocolHandler", localOrigin+"/").Start()
}
func showError(message string) {
	text, _ := windows.UTF16PtrFromString(message)
	title, _ := windows.UTF16PtrFromString("Tech Computer · Impresión")
	_, _, _ = windows.NewLazySystemDLL("user32.dll").NewProc("MessageBoxW").Call(0, uintptr(unsafe.Pointer(text)), uintptr(unsafe.Pointer(title)), 0x10)
}
func existingAgent() bool {
	client := &http.Client{Timeout: 2 * time.Second}
	res, err := client.Get(localOrigin + "/status")
	if err != nil {
		return false
	}
	defer res.Body.Close()
	var status struct {
		Agent string `json:"agent"`
	}
	return json.NewDecoder(io.LimitReader(res.Body, 4096)).Decode(&status) == nil && status.Agent == "TechComputerImpresion"
}
func main() {
	listener, err := net.Listen("tcp4", address)
	if err != nil {
		if existingAgent() {
			openConfiguration()
		} else {
			showError("El puerto 17891 está ocupado por otro programa. Ciérralo e intenta de nuevo.")
		}
		return
	}
	directory, err := os.UserConfigDir()
	if err != nil {
		_ = listener.Close()
		showError("No se pudo abrir la carpeta de configuración.")
		return
	}
	path := filepath.Join(directory, "TechComputerImpresion", "config.json")
	c, first, err := loadConfig(path)
	if err != nil {
		_ = listener.Close()
		showError("No se pudo leer config.json. Revisa el archivo en %APPDATA%\\TechComputerImpresion.")
		return
	}
	backend := windowsBackend{}
	agent := newAgent(c, path, backend)
	server := &http.Server{Handler: agent, ReadHeaderTimeout: 3 * time.Second, ReadTimeout: 10 * time.Second, WriteTimeout: 15 * time.Second, IdleTimeout: 15 * time.Second, MaxHeaderBytes: 8192}
	go func() {
		if err := server.Serve(listener); err != nil && !errors.Is(err, http.ErrServerClosed) {
			showError("El servidor local de impresión se detuvo.")
			systray.Quit()
		}
	}()
	systray.Run(func() {
		systray.SetIcon(icon)
		systray.SetTitle("Tech Computer · Impresión")
		systray.SetTooltip("Tech Computer · Agente de impresión " + version)
		configure := systray.AddMenuItem("Configurar", "Elegir impresora y papel")
		test := systray.AddMenuItem("Imprimir prueba", "Probar acentos")
		drawer := systray.AddMenuItem("Abrir cajón", "Enviar pulso")
		systray.AddSeparator()
		quit := systray.AddMenuItem("Salir", "Cerrar el agente")
		if first {
			openConfiguration()
		}
		go func() {
			for {
				select {
				case <-configure.ClickedCh:
					openConfiguration()
				case <-test.ClickedCh:
					agent.menuPrint(testTicket())
				case <-drawer.ClickedCh:
					agent.menuPrint(drawerPulse(agent.snapshot().DrawerPin))
				case <-quit.ClickedCh:
					systray.Quit()
					return
				}
			}
		}()
	}, func() {
		ctx, cancel := context.WithTimeout(context.Background(), 2*time.Second)
		defer cancel()
		_ = server.Shutdown(ctx)
	})
}
func (a *Agent) menuPrint(data []byte) {
	a.printMu.Lock()
	defer a.printMu.Unlock()
	if err := a.backend.Print(a.snapshot(), data); err != nil {
		showError("No se pudo imprimir. Abre Configurar y revisa la impresora.")
	}
}
