#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
SOURCE="$ROOT/herramientas/impresion"
OUTPUT="$ROOT/sistema/public/descargas"
IMAGE="golang:1.27.3"
mkdir -p "$OUTPUT"
command -v docker >/dev/null || { echo 'Se necesita Docker para compilar el agente de impresión.' >&2; exit 1; }
echo "Compilando agente de impresión con $IMAGE…"
docker run --rm -u "$(id -u):$(id -g)" \
    -e GOCACHE=/tmp/go-build -e GOPATH=/tmp/go \
    -v "$SOURCE":/src -v "$OUTPUT":/output -w /src "$IMAGE" sh -ec '
    go run ./cmd/icon
    go run github.com/akavel/rsrc@v0.10.2 -arch amd64 -ico icon.ico -o icon_windows_amd64.syso
    CGO_ENABLED=0 GOOS=windows GOARCH=amd64 go build -mod=readonly -trimpath -ldflags "-H=windowsgui -s -w" -o /output/TechComputerImpresion.exe .
    ' || { echo 'No se pudo compilar TechComputerImpresion.exe. Revisa Docker y el acceso a los módulos de Go.' >&2; exit 1; }
{
    printf 'Tech Computer · Impresión 1.0.1\nDependencias y licencias\n\n'
    for license in "$SOURCE"/licenses/*.txt; do
        printf '\n===== %s =====\n' "$(basename "$license")"
        cat "$license"
    done
} > "$OUTPUT/LICENCIAS-impresion.txt"
echo "Agente listo: $OUTPUT/TechComputerImpresion.exe"
