"""Parte app-FECHA.zip en laravel-FECHA.zip (→ ~/techcomputer) y public_html-FECHA.zip (→ ~/public_html).
Conserva los permisos de cada archivo (644/755); los propios del hosting se toman del paquete anterior."""
import sys, zipfile

base, app, prev, tag = sys.argv[1:5]
src = zipfile.ZipFile(f"{base}/{app}")
old = zipfile.ZipFile(f"{base}/{prev}")
keep = {n: old.getinfo(n) for n in ("index.php", ".techcomputer-public", ".user.ini")}


def renamed(info, name):
    """Misma fecha y permisos que el original, con otro nombre."""
    z = zipfile.ZipInfo(name, date_time=info.date_time)
    z.external_attr = info.external_attr or (0o644 << 16)
    z.compress_type = zipfile.ZIP_DEFLATED
    return z


lar = zipfile.ZipFile(f"{base}/laravel-{tag}.zip", "w", zipfile.ZIP_DEFLATED)
pub = zipfile.ZipFile(f"{base}/public_html-{tag}.zip", "w", zipfile.ZIP_DEFLATED)
n_l = n_p = 0
for info in src.infolist():
    if info.filename.startswith("public/"):
        rel = info.filename[len("public/"):]
        if not rel or rel in keep or rel.startswith("uploads/"):
            continue
        pub.writestr(renamed(info, rel), b"" if info.is_dir() else src.read(info))
        n_p += 0 if info.is_dir() else 1
    else:
        lar.writestr(info, b"" if info.is_dir() else src.read(info))
        n_l += 0 if info.is_dir() else 1
for name, info in keep.items():
    pub.writestr(renamed(info, name), old.read(name))
    n_p += 1
lar.close()
pub.close()
print(f"laravel-{tag}.zip: {n_l} archivos · public_html-{tag}.zip: {n_p} archivos")
