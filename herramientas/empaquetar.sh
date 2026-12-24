#!/usr/bin/env bash
# Compila y prepara aplicación y datos sin cambiar vendor/ ni la base original.
set -Eeuo pipefail
umask 022

ONLY_APP=0
if [[ $# -eq 1 && $1 == --solo-app ]]; then
    ONLY_APP=1
elif [[ $# -ne 0 ]]; then
    echo 'Uso: bash herramientas/empaquetar.sh [--solo-app]' >&2
    exit 1
fi

PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
APP_ROOT="$PROJECT_ROOT/sistema"
cd "$APP_ROOT"
export PATH="$PWD/bin:$PATH" npm_config_cache=/tmp/npm-cache

for tool in docker python3 rsync npm; do
    command -v "$tool" >/dev/null || { echo "Falta instalar $tool." >&2; exit 1; }
done
if [[ $ONLY_APP == 0 ]]; then
    [[ -f database/database.sqlite ]] || { echo 'No existe database/database.sqlite.' >&2; exit 1; }
fi
docker image inspect techcomputer-php:8.3 >/dev/null

PACKAGE_DATE="$(date +%Y%m%d)"
PACKAGE_ROOT="${PACKAGE_OUTPUT_DIR:-$PROJECT_ROOT/herramientas/paquetes}"
PACKAGE_TEMP="$(mktemp -d /tmp/techcomputer-empaque.XXXXXX)"
trap 'rm -rf "$PACKAGE_TEMP"' EXIT
mkdir -p "$PACKAGE_ROOT" "$PACKAGE_TEMP/app" "$PACKAGE_TEMP/data"

echo 'Preparando el agente de impresión para Windows…'
if ! bash "$PROJECT_ROOT/herramientas/impresion/build.sh"; then
    if [[ ! -s public/descargas/TechComputerImpresion.exe ]]; then
        echo 'Falta public/descargas/TechComputerImpresion.exe. Compila el agente con bash herramientas/impresion/build.sh y vuelve a empaquetar.' >&2
        exit 1
    fi
    echo 'No se pudo recompilar; se incluirá el agente existente.' >&2
fi
[[ -s public/descargas/TechComputerImpresion.exe ]] || { echo 'El ejecutable del agente de impresión no existe o está vacío.' >&2; exit 1; }

echo 'Compilando la aplicación…'
npm run build

rsync -a --include='.env.example' \
    --exclude='.env*' --exclude='auth.json' --exclude='.git' \
    --exclude='.techcomputer-public-path' \
    --exclude='.agents' --exclude='.aws' --exclude='.codex' \
    --exclude='.taste-skill' --exclude='.playwright-cli' --exclude='.design' \
    --exclude='.phpunit.cache' --exclude='.phpunit.result.cache' --exclude='*.sqlite*' \
    --exclude='/node_modules/' --exclude='/vendor/' --exclude='/tests/' \
    --exclude='/database/*.sqlite*' --exclude='/public/uploads/' \
    --exclude='/public/robots.txt' --exclude='/public/storage' --exclude='/public/hot' --exclude='/storage/' \
    --exclude='/bootstrap/cache/*.php' "$APP_ROOT/" "$PACKAGE_TEMP/app/"
mkdir -p "$PACKAGE_TEMP/app/storage/"{logs,app/private,app/public,app/migracion,framework/cache/data,framework/cache/locks,framework/sessions,framework/views,framework/testing}

echo 'Instalando dependencias de producción en la copia temporal…'
(cd "$PACKAGE_TEMP/app" && bin/composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist)

if [[ $ONLY_APP == 0 ]]; then
echo 'Respaldando SQLite mediante su API de respaldo…'
python3 - "$APP_ROOT/database/database.sqlite" "$PACKAGE_TEMP/app/storage/app/migracion/database.sqlite" <<'PY'
import pathlib
import sqlite3
import sys

source = sqlite3.connect(pathlib.Path(sys.argv[1]).as_uri() + '?mode=ro', uri=True)
target = sqlite3.connect(sys.argv[2])
try:
    source.backup(target)
    assert target.execute('PRAGMA integrity_check').fetchone()[0] == 'ok'
finally:
    target.close()
    source.close()
PY

echo 'Actualizando únicamente el esquema del respaldo para que coincida con el servidor…'
(cd "$PACKAGE_TEMP/app" && bin/php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config([
    "database.connections.package_snapshot" => [
        "driver" => "sqlite", "prefix" => "", "foreign_key_constraints" => true,
        "database" => storage_path("app/migracion/database.sqlite"),
    ],
    "cache.default" => "array",
]);
exit(Illuminate\Support\Facades\Artisan::call("migrate", ["--database" => "package_snapshot", "--force" => true], new Symfony\Component\Console\Output\ConsoleOutput));
')
mkdir -p "$PACKAGE_TEMP/data/storage/app/migracion"
mv "$PACKAGE_TEMP/app/storage/app/migracion/database.sqlite" "$PACKAGE_TEMP/data/storage/app/migracion/database.sqlite"

# Todos los adjuntos actuales usan uploads; se respaldan también los otros discos locales configurados.
for relative in public/uploads storage/app/icecat storage/app/private storage/app/public; do
    if [[ -d "$APP_ROOT/$relative" ]]; then
        mkdir -p "$PACKAGE_TEMP/data/$relative"
        rsync -a --exclude='icecat-muestras' "$APP_ROOT/$relative/" "$PACKAGE_TEMP/data/$relative/"
    fi
done

fi

# Composer y Artisan pueden generar registros al preparar la copia.
find "$PACKAGE_TEMP/app/storage/logs" "$PACKAGE_TEMP/app/storage/framework" -type f -delete

echo 'Creando y comprobando los ZIP…'
python3 - "$PACKAGE_TEMP" "$PACKAGE_ROOT" "$PACKAGE_DATE" "$APP_ROOT" "$ONLY_APP" <<'PY'
import hashlib
import os
import pathlib
import shutil
import sqlite3
import stat
import sys
import tempfile
import zipfile

temporary, output = map(pathlib.Path, sys.argv[1:3])
date = sys.argv[3]
source = pathlib.Path(sys.argv[4])
only_app = sys.argv[5] == '1'
packages = [('app', 'app')] if only_app else [('app', 'app'), ('datos', 'data')]
for kind, folder in packages:
    root = temporary / folder
    archive = temporary / f'{kind}-{date}.zip'
    with zipfile.ZipFile(archive, 'w', zipfile.ZIP_DEFLATED, compresslevel=6) as zipped:
        for path in sorted(root.rglob('*')):
            if path.is_symlink():
                raise RuntimeError(f'No se empaquetan enlaces simbólicos: {path.relative_to(root)}')
            name = path.relative_to(root).as_posix()
            if path.name.startswith('.env') and path.name != '.env.example':
                raise RuntimeError(f'No se empaquetan secretos: {name}')
            is_directory = path.is_dir()
            mode = 0o755 if is_directory else 0o644
            if kind == 'datos' and name == 'storage/app/migracion/database.sqlite':
                mode = 0o600
            entry = zipfile.ZipInfo.from_file(path, name + '/' if is_directory else name)
            entry.create_system = 3
            entry.external_attr = ((stat.S_IFDIR if is_directory else stat.S_IFREG) | mode) << 16
            if is_directory:
                entry.external_attr |= 0x10
            entry.compress_type = zipfile.ZIP_DEFLATED
            if is_directory:
                zipped.writestr(entry, b'')
            else:
                with path.open('rb') as original, zipped.open(entry, 'w') as packed:
                    shutil.copyfileobj(original, packed)
    with zipfile.ZipFile(archive) as zipped:
        assert zipped.testzip() is None, 'ZIP dañado'
        names = zipped.namelist()
        for entry in zipped.infolist():
            mode = stat.S_IMODE(entry.external_attr >> 16)
            is_snapshot = kind == 'datos' and entry.filename == 'storage/app/migracion/database.sqlite'
            expected_mode = 0o600 if is_snapshot else (0o755 if entry.is_dir() else 0o644)
            if mode != expected_mode or (not is_snapshot and not mode & stat.S_IROTH):
                raise RuntimeError(f'Permisos incorrectos en {archive.name}: {entry.filename}: {mode:o}')
        print(f'Permisos comprobados: {archive.name}: {len(names):,} entradas (755/644; base de traslado 600).')
        if kind == 'app':
            assert 'public/robots.txt' not in names, 'robots debe servirse desde Laravel'
            assert 'vendor/autoload.php' in names and 'public/build/manifest.json' in names
            agent = 'public/descargas/TechComputerImpresion.exe'
            assert agent in names and zipped.read(agent)[:2] == b'MZ', 'Falta el agente de Windows'
            assert zipped.read(agent) == (source / agent).read_bytes(), 'El agente empaquetado difiere del compilado'
            for relative in ['deploy/public_html/index.php', 'deploy/public_html/.techcomputer-public']:
                assert relative in names, f'Falta el archivo de despliegue: {relative}'
                assert zipped.read(relative) == (source / relative).read_bytes(), f'Archivo de despliegue distinto: {relative}'
            forbidden = [n for n in names if n.startswith(('public/uploads/', 'node_modules/', 'tests/', 'storage/app/icecat'))
                         or (n.startswith('.env') and n != '.env.example')
                         or pathlib.PurePosixPath(n).name == '.techcomputer-public-path'
                         or '.sqlite' in pathlib.PurePosixPath(n).name
                         or n.startswith(('.design/', '.taste-skill/', '.playwright-cli/'))]
            assert not forbidden, f'Archivos excluidos encontrados: {forbidden[:10]}'
            assert not any(n.startswith(('storage/logs/', 'storage/framework/')) and not n.endswith('/') for n in names)
        else:
            assert 'storage/app/migracion/database.sqlite' in names
            for relative in ['public/uploads', 'storage/app/icecat', 'storage/app/private', 'storage/app/public']:
                files = [p for p in (source / relative).rglob('*')
                         if p.is_file() and 'icecat-muestras' not in p.relative_to(source).parts]
                expected = {p.relative_to(source).as_posix() for p in files}
                actual = {n for n in names if n.startswith(relative + '/') and not n.endswith('/')}
                assert actual == expected, f'Archivos faltantes o adicionales en {relative}'
                for path in files:
                    name = path.relative_to(source).as_posix()
                    assert hashlib.sha256(zipped.read(name)).digest() == hashlib.sha256(path.read_bytes()).digest(), f'Contenido distinto: {name}'
                print(f'Datos comprobados: {relative}: {len(files):,} archivos, contenido idéntico.')
    destination = output / archive.name
    # /tmp y la carpeta de paquetes pueden estar en sistemas de archivos distintos.
    with tempfile.NamedTemporaryFile(dir=output, prefix='.' + archive.name + '.', suffix='.partial', delete=False) as staged:
        staged_path = pathlib.Path(staged.name)
        try:
            with archive.open('rb') as packed:
                shutil.copyfileobj(packed, staged)
            staged.flush()
            os.fchmod(staged.fileno(), 0o644)
            os.fsync(staged.fileno())
            staged_path.replace(destination)
        finally:
            staged_path.unlink(missing_ok=True)
    print(f'{destination}: {destination.stat().st_size:,} bytes ({destination.stat().st_size / 1024**2:.2f} MiB)')

if not only_app:
    snapshot = sqlite3.connect(temporary / 'data/storage/app/migracion/database.sqlite')
    assert snapshot.execute('PRAGMA integrity_check').fetchone()[0] == 'ok'
    print('Comprobaciones: build y Composer de producción completos; ZIP íntegros; SQLite íntegro y actualizado;')
    print('IDs y datos conservados en el respaldo; fotos, logotipos y caché incluidos; aplicación sin .env ni datos;')
    print('vendor/ y SQLite locales intactos. Guarda APP_KEY por un canal privado; ningún ZIP lo incluye.')
    snapshot.close()
else:
    print('Comprobaciones: build y Composer de producción completos; ZIP íntegro y permisos 755/644; aplicación sin .env ni datos.')
PY
