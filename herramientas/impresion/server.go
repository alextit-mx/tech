package main

import (
	"crypto/rand"
	"crypto/subtle"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"errors"
	"html/template"
	"io"
	"net/http"
	"strings"
	"sync"
)

type Backend interface {
	Printers() ([]string, error)
	Ready(Config) (bool, string)
	Print(Config, []byte) error
	AutoStart(bool) error
}
type Agent struct {
	mu      sync.Mutex
	printMu sync.Mutex
	config  Config
	path    string
	token   string
	backend Backend
}

func newAgent(c Config, path string, backend Backend) *Agent {
	secret := make([]byte, 32)
	if _, err := rand.Read(secret); err != nil {
		panic(err)
	}
	return &Agent{config: c, path: path, token: hex.EncodeToString(secret), backend: backend}
}
func (a *Agent) snapshot() Config {
	a.mu.Lock()
	defer a.mu.Unlock()
	return a.config
}
func (a *Agent) allowed(origin string) bool {
	for _, item := range a.snapshot().Origins {
		if origin == item {
			return true
		}
	}
	return false
}
func (a *Agent) localToken(r *http.Request) bool {
	origin := r.Header.Get("Origin")
	return (origin == "" || origin == localOrigin) && subtle.ConstantTimeCompare([]byte(r.Header.Get("X-CSRF-Token")), []byte(a.token)) == 1
}
func reply(w http.ResponseWriter, code int, value any) {
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.WriteHeader(code)
	_ = json.NewEncoder(w).Encode(value)
}
func failure(w http.ResponseWriter, code int, message string) {
	reply(w, code, map[string]string{"error": message})
}
func (a *Agent) ServeHTTP(w http.ResponseWriter, r *http.Request) {
	w.Header().Set("Cache-Control", "no-store")
	w.Header().Set("X-Content-Type-Options", "nosniff")
	w.Header().Set("X-Frame-Options", "DENY")
	w.Header().Set("Vary", "Origin, Access-Control-Request-Private-Network")
	if r.Host != address {
		failure(w, 403, "Dirección local no permitida.")
		return
	}
	origin := r.Header.Get("Origin")
	if origin != "" && origin != localOrigin && !a.allowed(origin) {
		failure(w, 403, "Origen no permitido.")
		return
	}
	if origin != "" {
		w.Header().Set("Access-Control-Allow-Origin", origin)
		w.Header().Set("Access-Control-Allow-Private-Network", "true")
	}
	if r.Method == http.MethodOptions {
		if origin == "" {
			failure(w, 403, "Falta el origen.")
			return
		}
		method := r.Header.Get("Access-Control-Request-Method")
		if method != "GET" && method != "POST" {
			failure(w, 405, "Método no permitido.")
			return
		}
		w.Header().Set("Access-Control-Allow-Methods", "GET, POST, OPTIONS")
		w.Header().Set("Access-Control-Allow-Headers", "Content-Type, X-CSRF-Token")
		w.WriteHeader(http.StatusNoContent)
		return
	}
	public := r.Method == "GET" && (r.URL.Path == "/" || r.URL.Path == "/status")
	local := a.localToken(r)
	if !public && !local && (origin == "" || origin == localOrigin || !a.allowed(origin)) {
		failure(w, 403, "Falta un origen permitido o el token de configuración.")
		return
	}
	switch r.Method + " " + r.URL.Path {
	case "GET /":
		// El token nunca se comparte por CORS con el portal.
		if origin != "" && origin != localOrigin {
			failure(w, 403, "Abre la configuración en esta computadora.")
			return
		}
		w.Header().Set("Content-Type", "text/html; charset=utf-8")
		w.Header().Set("Content-Security-Policy", "default-src 'none'; script-src 'nonce-"+a.token+"'; style-src 'nonce-"+a.token+"'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'")
		names, err := a.backend.Printers()
		if err != nil {
			names = []string{}
		}
		c := a.snapshot()
		_, detail := a.backend.Ready(c)
		_ = configTemplate.Execute(w, struct {
			Config       Config
			Printers     []string
			Token        string
			Licenses     string
			Detail       string
			WidthWarning bool
		}{c, names, a.token, licenseText(), detail, strings.Contains(c.Printer, "58") && c.Width == 80})
	case "GET /status":
		c := a.snapshot()
		name := c.Printer
		if name == "network" {
			name = "Red: " + c.NetworkIP
		}
		ready, detail := a.backend.Ready(c)
		reply(w, 200, map[string]any{"agent": "TechComputerImpresion", "version": version, "printer": name, "width": c.Width, "ready": ready, "detail": detail})
	case "GET /printers":
		names, err := a.backend.Printers()
		if err != nil {
			failure(w, 503, "No se pudieron consultar las impresoras.")
			return
		}
		reply(w, 200, names)
	case "POST /config":
		if !local {
			failure(w, 403, "La configuración requiere su token local.")
			return
		}
		var c Config
		if err := decode(w, r, &c); err != nil {
			failure(w, 400, "Configuración no válida.")
			return
		}
		if err := c.validate(); err != nil {
			failure(w, 422, err.Error())
			return
		}
		a.mu.Lock()
		old := a.config
		err := a.backend.AutoStart(c.AutoStart)
		if err == nil {
			err = saveConfig(a.path, c)
			if err != nil {
				_ = a.backend.AutoStart(old.AutoStart)
			}
		}
		if err == nil {
			a.config = c
		}
		a.mu.Unlock()
		if err != nil {
			failure(w, 500, "No se pudo guardar la configuración o el inicio con Windows.")
			return
		}
		reply(w, 200, map[string]bool{"ok": true})
	case "POST /print":
		var input struct {
			Data string `json:"data"`
		}
		if err := decode(w, r, &input); err != nil {
			failure(w, 400, "Envía un ticket JSON válido.")
			return
		}
		data, err := base64.StdEncoding.Strict().DecodeString(input.Data)
		if err != nil || len(data) == 0 {
			failure(w, 400, "El ticket no contiene base64 válido.")
			return
		}
		a.print(w, data)
	case "POST /drawer":
		a.print(w, drawerPulse(2))
	case "POST /test":
		a.print(w, testTicket())
	default:
		failure(w, 404, "Ruta o método no disponible.")
	}
}
func decode(w http.ResponseWriter, r *http.Request, value any) error {
	if !strings.HasPrefix(r.Header.Get("Content-Type"), "application/json") {
		return errors.New("JSON requerido")
	}
	decoder := json.NewDecoder(http.MaxBytesReader(w, r.Body, 2*1024*1024))
	decoder.DisallowUnknownFields()
	if err := decoder.Decode(value); err != nil {
		return err
	}
	if err := decoder.Decode(new(any)); err != io.EOF {
		return errors.New("JSON adicional")
	}
	return nil
}
func drawerPulse(pin int) []byte {
	output := byte(0)
	if pin == 5 {
		output = 1
	}
	return []byte{0x1b, 'p', output, 25, 250}
}
func (a *Agent) print(w http.ResponseWriter, data []byte) {
	a.printMu.Lock()
	defer a.printMu.Unlock()
	c := a.snapshot()
	// El servidor deja el pulso al final; no se buscan comandos dentro de los rásteres.
	if len(data) >= 5 && string(data[len(data)-5:len(data)-3]) == "\x1bp" {
		data[len(data)-3] = drawerPulse(c.DrawerPin)[2]
	}
	if err := a.backend.Print(c, data); err != nil {
		failure(w, 503, "No se pudo enviar a la impresora. Revisa la conexión y la configuración.")
		return
	}
	reply(w, 200, map[string]bool{"ok": true})
}
func testTicket() []byte {
	out := []byte("\x1b@\x1ba\x01Tech Computer\nPrueba de impresion\n\x1ba\x00")
	samples := []struct {
		label string
		page  byte
		text  []byte
	}{
		{"1252 (ESC t 16)", 16, []byte{0xf1, 32, 0xe1, 32, 0xe9, 32, 0xed, 32, 0xf3, 32, 0xfa, 32, 0xfc, 32, 0xbf, 32, 0xa1, 32, 36}},
		{"850 (ESC t 2)", 2, []byte{0xa4, 32, 0xa0, 32, 0x82, 32, 0xa1, 32, 0xa2, 32, 0xa3, 32, 0x81, 32, 0xa8, 32, 0xad, 32, 36}},
		{"858 (ESC t 19)", 19, []byte{0xa4, 32, 0xa0, 32, 0x82, 32, 0xa1, 32, 0xa2, 32, 0xa3, 32, 0x81, 32, 0xa8, 32, 0xad, 32, 36}},
	}
	for _, sample := range samples {
		out = append(out, []byte(sample.label+"\n")...)
		out = append(out, 0x1b, 't', sample.page)
		out = append(out, sample.text...)
		out = append(out, '\n', '\n')
	}
	return append(out, []byte("\n\n\x1dVB\x00")...)
}

var configTemplate = template.Must(template.New("config").Parse(configHTML))
