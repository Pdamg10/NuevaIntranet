#!/usr/bin/env bash
# ==============================================================================
# Empaquetador de artefactos de release — CVG Alcasa WordPress / Azure
# ==============================================================================
# Propósito:
#   Genera en `wordpress/dist/` tres paquetes ZIP reproducibles y limpios para
#   instalación manual vía wp-admin o despliegue automatizado en Azure App Service:
#     1. `cvg-alcasa-theme.zip`        : Tema `cvg-alcasa` listo para subir en Apariencia > Temas.
#     2. `cvg-alcasa-core-plugin.zip`  : Plugin `cvg-alcasa-core` listo para subir en Plugins.
#     3. `cvg-alcasa-azure-bundle.zip` : Árbol `wp-content/` + `alcasa-data/` para `az webapp deploy`.
#
# Prerrequisitos:
#   - Comando `zip` o, en su defecto, `python3` (respaldo integrado vía módulo `zipfile`).
#
# Seguridad y privacidad:
#   El bundle para Azure aplica una lista blanca estricta sobre `data/` para incluir
#   únicamente archivos públicos/semilla y evitar filtrar datos personales (como
#   `cumpleaneros.json`, `DATA.csv` o archivos de `storage/`).
#
# Uso:
#   ./wordpress/scripts/package-release.sh
# ==============================================================================

# Modo estricto: detiene el empaquetado ante cualquier fallo de copia o compresión.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
WP_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
REPO_DIR="$(cd "${WP_DIR}/.." && pwd)"
DIST_DIR="${WP_DIR}/dist"
# Directorio temporal aislado para armar las estructuras de carpetas antes de comprimir.
STAGE_DIR="$(mktemp -d)"

# Garantiza limpieza del directorio temporal al terminar (éxito, error o señal).
cleanup() {
    rm -rf "${STAGE_DIR}"
}
trap cleanup EXIT

mkdir -p "${DIST_DIR}"

if ! command -v zip >/dev/null 2>&1 && ! command -v python3 >/dev/null 2>&1; then
    echo "ERROR: Se requiere 'zip' o 'python3' para empaquetar los artefactos." >&2
    exit 1
fi

# Comprime `src_dir` en `out_zip` usando rutas relativas desde la raíz de `src_dir`.
# Si `zip` no está disponible en el host, utiliza `python3` + `zipfile` como respaldo portátil.
make_zip() {
    local src_dir="$1"
    local out_zip="$2"
    rm -f "${out_zip}"
    if command -v zip >/dev/null 2>&1; then
        (cd "${src_dir}" && zip -qr "${out_zip}" .)
    else
        python3 - "$src_dir" "$out_zip" <<'PY'
import os, sys, zipfile
src, out = sys.argv[1], sys.argv[2]
with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as zf:
    for root, _, files in os.walk(src):
        for fn in sorted(files):
            full = os.path.join(root, fn)
            zf.write(full, os.path.relpath(full, src))
PY
    fi
}

# --- Etapa 1/3: ZIP independiente del tema (conserva la carpeta raíz `cvg-alcasa/`) ---
echo "1/3 Empaquetando tema cvg-alcasa..."
mkdir -p "${STAGE_DIR}/theme"
cp -R "${WP_DIR}/wp-content/themes/cvg-alcasa" "${STAGE_DIR}/theme/cvg-alcasa"
make_zip "${STAGE_DIR}/theme" "${DIST_DIR}/cvg-alcasa-theme.zip"

# --- Etapa 2/3: ZIP independiente del plugin (conserva la carpeta raíz `cvg-alcasa-core/`) ---
echo "2/3 Empaquetando plugin cvg-alcasa-core..."
mkdir -p "${STAGE_DIR}/plugin"
cp -R "${WP_DIR}/wp-content/plugins/cvg-alcasa-core" "${STAGE_DIR}/plugin/cvg-alcasa-core"
make_zip "${STAGE_DIR}/plugin" "${DIST_DIR}/cvg-alcasa-core-plugin.zip"

# --- Etapa 3/3: Bundle unificado para Azure App Service (`/home/site/wwwroot`) ---
echo "3/3 Empaquetando bundle completo para Azure App Service..."
BUNDLE="${STAGE_DIR}/bundle"
mkdir -p "${BUNDLE}/wp-content/themes" "${BUNDLE}/wp-content/plugins" "${BUNDLE}/alcasa-data" "${BUNDLE}/alcasa-config"
cp -R "${WP_DIR}/wp-content/themes/cvg-alcasa" "${BUNDLE}/wp-content/themes/cvg-alcasa"
cp -R "${WP_DIR}/wp-content/plugins/cvg-alcasa-core" "${BUNDLE}/wp-content/plugins/cvg-alcasa-core"

# Incluye límites PHP (`uploads.ini`) y startup script de Nginx para Azure App Service Linux.
cp "${WP_DIR}/config/uploads.ini" "${BUNDLE}/alcasa-config/uploads.ini"
cp "${WP_DIR}/deploy/azure-startup.sh" "${BUNDLE}/azure-startup.sh"
chmod +x "${BUNDLE}/azure-startup.sh"

# Copiar solo archivos de datos públicos/semillas sintéticas (NUNCA PII como cumpleaneros.json ni storage/).
# Al iniciar App Service, `azure-startup.sh` traslada `alcasa-data/` a `/home/site/alcasa-data/` (fuera de wwwroot).
for f in contenido.json noticias.json contactos-semilla.csv postulaciones-semilla.csv; do
    if [ -f "${REPO_DIR}/data/${f}" ]; then
        cp "${REPO_DIR}/data/${f}" "${BUNDLE}/alcasa-data/${f}"
    fi
done

make_zip "${BUNDLE}" "${DIST_DIR}/cvg-alcasa-azure-bundle.zip"

echo ""
echo "Paquetes generados en ${DIST_DIR}:"
ls -lh "${DIST_DIR}"/*.zip
