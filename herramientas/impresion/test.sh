#!/usr/bin/env bash
set -Eeuo pipefail
SOURCE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
docker run --rm -u "$(id -u):$(id -g)" \
    -e GOCACHE=/tmp/go-build -e GOPATH=/tmp/go \
    -v "$SOURCE":/src -w /src golang:1.27.3 sh -ec '
    go test -mod=readonly -race ./...
    go vet ./...
    go run ./cmd/icon
    CGO_ENABLED=0 GOOS=windows GOARCH=amd64 go vet .
    '
