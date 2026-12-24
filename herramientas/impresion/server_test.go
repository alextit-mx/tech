package main

import (
	"bytes"
	"encoding/base64"
	"encoding/json"
	"errors"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

type fakeBackend struct {
	jobs    [][]byte
	fail    bool
	startup bool
	detail  string
}

func (*fakeBackend) Printers() ([]string, error)     { return []string{"XP-80C"}, nil }
func (f *fakeBackend) Ready(c Config) (bool, string) { return c.Printer != "", f.detail }
func (f *fakeBackend) Print(_ Config, data []byte) error {
	if f.fail {
		return errors.New("sin impresora")
	}
	f.jobs = append(f.jobs, append([]byte(nil), data...))
	return nil
}
func (f *fakeBackend) AutoStart(enabled bool) error { f.startup = enabled; return nil }
func setup(t *testing.T) (*Agent, *fakeBackend) {
	t.Helper()
	f := &fakeBackend{}
	c := defaultConfig()
	c.Printer = "XP-80C"
	return newAgent(c, filepath.Join(t.TempDir(), "config.json"), f), f
}
func call(a *Agent, method, path, origin, token, body string) *httptest.ResponseRecorder {
	r := httptest.NewRequest(method, localOrigin+path, strings.NewReader(body))
	if origin != "" {
		r.Header.Set("Origin", origin)
	}
	if token != "" {
		r.Header.Set("X-CSRF-Token", token)
	}
	r.Header.Set("Content-Type", "application/json")
	r.Header.Set("Access-Control-Request-Method", "POST")
	r.Header.Set("Access-Control-Request-Private-Network", "true")
	w := httptest.NewRecorder()
	a.ServeHTTP(w, r)
	return w
}
func TestStatusAndConfiguration(t *testing.T) {
	a, f := setup(t)
	for _, path := range []string{"/", "/status"} {
		if w := call(a, "GET", path, "", "", ""); w.Code != 200 {
			t.Fatal(w.Code, w.Body.String())
		}
	}
	w := call(a, "GET", "/status", defaultConfig().Origins[0], "", "")
	var status struct {
		Printer string
		Width   int
		Ready   bool
		Detail  *string
		Version string
	}
	_ = json.Unmarshal(w.Body.Bytes(), &status)
	if status.Printer != "XP-80C" || status.Width != 80 || !status.Ready || status.Detail == nil || *status.Detail != "" || status.Version != "1.0.1" {
		t.Fatal(status)
	}
	f.detail = "Windows la reporta sin conexión"
	w = call(a, "GET", "/status", defaultConfig().Origins[0], "", "")
	if err := json.Unmarshal(w.Body.Bytes(), &status); err != nil || !status.Ready || status.Detail == nil || *status.Detail != f.detail {
		t.Fatal(status, err)
	}
	if !strings.Contains(call(a, "GET", "/", "", "", "").Body.String(), a.token) {
		t.Fatal("Falta token local")
	}
	if call(a, "GET", "/", defaultConfig().Origins[0], "", "").Code != 403 {
		t.Fatal("Se expuso el token por CORS")
	}
}
func TestCORSAndOrigins(t *testing.T) {
	a, _ := setup(t)
	for _, origin := range defaultConfig().Origins {
		w := call(a, "OPTIONS", "/print", origin, "", "")
		if w.Code != 204 || w.Header().Get("Access-Control-Allow-Origin") != origin || w.Header().Get("Access-Control-Allow-Private-Network") != "true" {
			t.Fatal(w.Code, w.Header())
		}
		if call(a, "GET", "/printers", origin, "", "").Code != 200 {
			t.Fatal("No lista impresoras")
		}
	}
	for _, origin := range []string{"", "null", "https://evil.test", "https://techcomputer.com.mx.evil.test", localOrigin} {
		if w := call(a, "POST", "/drawer", origin, "", "{}"); w.Code != 403 {
			t.Fatal(origin, w.Code)
		}
	}
	w := call(a, "OPTIONS", "/print", "https://evil.test", "", "")
	if w.Code != 403 || w.Header().Get("Access-Control-Allow-Origin") != "" {
		t.Fatal(w.Code, w.Header())
	}
	if call(a, "GET", "/printers", "", "", "").Code != 403 {
		t.Fatal("Listado sin autorización")
	}
	r := httptest.NewRequest("GET", "http://evil.test:17891/status", nil)
	w = httptest.NewRecorder()
	a.ServeHTTP(w, r)
	if w.Code != 403 {
		t.Fatal("DNS rebinding")
	}
}
func TestPrintAndDrawer(t *testing.T) {
	a, f := setup(t)
	origin := defaultConfig().Origins[0]
	body := `{"data":"` + base64.StdEncoding.EncodeToString([]byte("\x1b@Ticket\n")) + `"}`
	if w := call(a, "POST", "/print", origin, "", body); w.Code != 200 || !bytes.Equal(f.jobs[0], []byte("\x1b@Ticket\n")) {
		t.Fatal(w.Code)
	}
	a.config.DrawerPin = 5
	if w := call(a, "POST", "/drawer", localOrigin, a.token, "{}"); w.Code != 200 || !bytes.Equal(f.jobs[1], drawerPulse(5)) {
		t.Fatal(w.Code, f.jobs)
	}
	pulse := append([]byte("\x1b@"), drawerPulse(2)...)
	call(a, "POST", "/print", origin, "", `{"data":"`+base64.StdEncoding.EncodeToString(pulse)+`"}`)
	if !bytes.Equal(f.jobs[2][2:], drawerPulse(5)) {
		t.Fatal("No adapta el pin")
	}
	if call(a, "POST", "/test", "", a.token, "{}").Code != 200 {
		t.Fatal("Prueba local")
	}
	for _, page := range []byte{16, 2, 19} {
		if !bytes.Contains(f.jobs[3], []byte{27, 't', page}) {
			t.Fatal(page)
		}
	}
	f.fail = true
	if call(a, "POST", "/print", origin, "", body).Code != 503 {
		t.Fatal("Error de impresora")
	}
}
func TestInvalidPrintPayload(t *testing.T) {
	a, f := setup(t)
	for _, body := range []string{`{"data":"%%%"}`, `{"data":""}`, `{}`, `not-json`, `{"data":"YQ==","extra":true}`, `{"data":"YQ=="}{}`} {
		if w := call(a, "POST", "/print", defaultConfig().Origins[0], "", body); w.Code != 400 {
			t.Fatal(body, w.Code)
		}
	}
	body := `{"data":"` + strings.Repeat("a", 2*1024*1024) + `"}`
	if call(a, "POST", "/print", defaultConfig().Origins[0], "", body).Code != 400 || len(f.jobs) != 0 {
		t.Fatal("Se aceptó carga inválida")
	}
}
func TestConfigLoadSaveAndAuthorization(t *testing.T) {
	a, f := setup(t)
	c, first, err := loadConfig(a.path)
	if err != nil || !first || c.Width != 80 || c.DrawerPin != 2 {
		t.Fatal(c, first, err)
	}
	c.Printer = "XP-80C"
	c.Width = 58
	c.DrawerPin = 5
	c.AutoStart = true
	data, _ := json.Marshal(c)
	if call(a, "POST", "/config", c.Origins[0], "", string(data)).Code != 403 {
		t.Fatal("Configuración desde portal")
	}
	if call(a, "POST", "/config", localOrigin, "wrong", string(data)).Code != 403 {
		t.Fatal("Token incorrecto")
	}
	if w := call(a, "POST", "/config", localOrigin, a.token, string(data)); w.Code != 200 || !f.startup {
		t.Fatal(w.Code, w.Body.String())
	}
	loaded, first, err := loadConfig(a.path)
	if err != nil || first || loaded.Width != 58 || loaded.DrawerPin != 5 || !loaded.AutoStart {
		t.Fatal(loaded, first, err)
	}
	before, _ := os.ReadFile(a.path)
	c.Width = 90
	if saveConfig(a.path, c) == nil {
		t.Fatal("Papel inválido")
	}
	after, _ := os.ReadFile(a.path)
	if !bytes.Equal(before, after) {
		t.Fatal("Se dañó configuración")
	}
	_ = os.WriteFile(a.path, []byte("{corrupt"), 0600)
	if _, _, err := loadConfig(a.path); err == nil {
		t.Fatal("Aceptó archivo corrupto")
	}
}
func TestConfigValidation(t *testing.T) {
	for _, mutate := range []func(*Config){func(c *Config) { c.DrawerPin = 3 }, func(c *Config) { c.NetworkPort = 0 }, func(c *Config) { c.Printer = "network"; c.NetworkIP = "evil.test" }, func(c *Config) { c.Origins = []string{"https://store.test/path"} }, func(c *Config) { c.Origins = []string{"*"} }, func(c *Config) { c.Origins = []string{"https://user:pass@store.test"} }} {
		c := defaultConfig()
		mutate(&c)
		if c.validate() == nil {
			t.Fatal(c)
		}
	}
}

func TestWindowsStatusDetail(t *testing.T) {
	for _, test := range []struct {
		status uint32
		detail string
	}{
		{0, ""},
		{0x400, ""}, // Imprimiendo no requiere aviso.
		{0x80, "Windows la reporta sin conexión"},
		{0x1, "Windows la reporta pausada"},
		{0x10, "Windows la reporta sin papel"},
		{0x2, "Windows la reporta con error"},
		{0x40000, ""},
		{0x100000, "Windows la reporta requiere intervención"},
		{0x200000, "Windows la reporta sin memoria"},
		{0x80 | 0x100000, "Windows la reporta sin conexión, requiere intervención"},
		{0x80 | 0x1 | 0x10 | 0x2, "Windows la reporta sin conexión, pausada, sin papel, con error"},
	} {
		if got := windowsStatusDetail(test.status); got != test.detail {
			t.Fatalf("%x: %q", test.status, got)
		}
	}
}

func TestConfigurationPrinterWarnings(t *testing.T) {
	a, f := setup(t)
	f.detail = "Windows la reporta sin conexión"
	warning := "Esta impresora parece de 58 mm: elige 58 mm o el ticket saldrá cortado."
	for _, test := range []struct {
		printer string
		width   int
		warn    bool
	}{
		{"POS58 Printer", 80, true},
		{"POS58 Printer", 58, false},
		{"XP-80C", 80, false},
	} {
		a.config.Printer = test.printer
		a.config.Width = test.width
		w := call(a, "GET", "/", "", "", "")
		if w.Code != 200 || !strings.Contains(w.Body.String(), f.detail) || strings.Contains(w.Body.String(), warning) != test.warn {
			t.Fatal(test, w.Code, w.Body.String())
		}
	}
}
