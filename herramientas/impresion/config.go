package main

import (
	"encoding/json"
	"errors"
	"net"
	"net/url"
	"os"
	"path/filepath"
	"strings"
)

const address = "127.0.0.1:17891"
const localOrigin = "http://" + address
const version = "1.0.1"

type Config struct {
	Printer     string   `json:"printer"`
	NetworkIP   string   `json:"network_ip"`
	NetworkPort int      `json:"network_port"`
	Width       int      `json:"width"`
	DrawerPin   int      `json:"drawer_pin"`
	Origins     []string `json:"origins"`
	AutoStart   bool     `json:"auto_start"`
}

func defaultConfig() Config {
	return Config{Width: 80, DrawerPin: 2, NetworkPort: 9100, Origins: []string{"https://techcomputer.com.mx", "https://www.techcomputer.com.mx", "http://localhost:8000"}}
}
func (c Config) validate() error {
	if c.Width != 58 && c.Width != 80 {
		return errors.New("El papel debe ser de 58 u 80 mm.")
	}
	if c.DrawerPin != 2 && c.DrawerPin != 5 {
		return errors.New("El pin debe ser 2 o 5.")
	}
	if c.NetworkPort < 1 || c.NetworkPort > 65535 {
		return errors.New("El puerto no es válido.")
	}
	if c.Printer == "network" && net.ParseIP(c.NetworkIP) == nil {
		return errors.New("Captura una dirección IP válida.")
	}
	if len(c.Printer) > 256 || strings.ContainsRune(c.Printer, 0) {
		return errors.New("La impresora no es válida.")
	}
	if len(c.Origins) > 30 {
		return errors.New("Se permiten hasta 30 orígenes.")
	}
	for _, origin := range c.Origins {
		u, err := url.Parse(origin)
		if err != nil || (u.Scheme != "https" && u.Scheme != "http") || u.Host == "" || u.User != nil || u.Path != "" || u.RawQuery != "" || u.Fragment != "" || origin == "null" {
			return errors.New("Cada origen debe ser http(s)://dominio[:puerto], sin ruta ni diagonal final.")
		}
	}
	return nil
}
func loadConfig(path string) (Config, bool, error) {
	c := defaultConfig()
	data, err := os.ReadFile(path)
	if os.IsNotExist(err) {
		return c, true, nil
	}
	if err != nil {
		return c, false, err
	}
	if err = json.Unmarshal(data, &c); err != nil {
		return c, false, err
	}
	return c, false, c.validate()
}
func saveConfig(path string, c Config) error {
	if err := c.validate(); err != nil {
		return err
	}
	if err := os.MkdirAll(filepath.Dir(path), 0700); err != nil {
		return err
	}
	data, err := json.MarshalIndent(c, "", "  ")
	if err != nil {
		return err
	}
	file, err := os.CreateTemp(filepath.Dir(path), "config-*.json")
	if err != nil {
		return err
	}
	defer os.Remove(file.Name())
	if err = file.Chmod(0600); err == nil {
		_, err = file.Write(data)
	}
	if err == nil {
		err = file.Sync()
	}
	closeErr := file.Close()
	if err != nil {
		return err
	}
	if closeErr != nil {
		return closeErr
	}
	return os.Rename(file.Name(), path)
}
