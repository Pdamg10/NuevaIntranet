#!/usr/bin/env bash
# ==============================================================================
# Inicialización idempotente de WordPress en Docker (:8080) — CVG Alcasa
# ==============================================================================
# Propósito:
#   Levanta y configura completamente la instancia local/Ubuntu de WordPress:
#     1. Genera `wordpress/.env` desde `.env.example` si aún no existe.
#     2. Inicia los contenedores `db` (MySQL 8.0) y `wordpress` (PHP 8.2 + Apache).
#     3. Instala WordPress en español (`es_ES`) y zona horaria `America/Caracas`.
#     4. Activa el tema `cvg-alcasa`, crea/verifica las 6 páginas institucionales
#        con sus plantillas y fija `/inicio/` como página frontal estática.
#     5. Activa el plugin `cvg-alcasa-core` (si está presente) y configura permalinks.
#
# Prerrequisitos:
#   - Docker en ejecución y Docker Compose v2 (`docker compose`) o v1 (`docker-compose`).
#   - Archivo `wordpress/.env` (o se creará automáticamente con valores de `.env.example`).
#
# Variables clave (desde `wordpress/.env`):
#   WP_HOME, WP_ADMIN_USER, WP_ADMIN_PASSWORD, WP_ADMIN_EMAIL, WP_PORT, MYSQL_*.
#
# Idempotencia:
#   Seguro de reejecutar: omite `core install` si ya hay BD inicializada y reutiliza
#   las páginas existentes buscándolas por slug antes de crearlas.
# ==============================================================================

# Modo estricto: detiene el script ante errores, variables indefinidas o fallos en pipes.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
WP_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
cd "${WP_DIR}"

# --- Detección compatible de Docker Compose (prefiere plugin v2 sobre binario legacy v1) ---
if command -v docker >/dev/null 2>&1 && docker compose version >/dev/null 2>&1; then
    COMPOSE_CMD=(docker compose)
elif command -v docker-compose >/dev/null 2>&1; then
    COMPOSE_CMD=(docker-compose)
else
    echo "ERROR: No se encontró 'docker compose' ni 'docker-compose' instalado." >&2
    exit 1
fi

# Genera secretos aleatorios seguros para .env si el archivo aún no existe (permisos 600).
gen_secret() {
    if command -v openssl >/dev/null 2>&1; then
        openssl rand -base64 24 | tr -dc 'A-Za-z0-9@#%_' | head -c 22
    else
        tr -dc 'A-Za-z0-9@#%_' </dev/urandom | head -c 22
    fi
}

if [ ! -f ".env" ]; then
    DB_PASS="$(gen_secret)"
    ROOT_PASS="$(gen_secret)"
    ADMIN_PASS="$(gen_secret)"
    cat > .env <<EOF
# Generado automáticamente por setup-local.sh (ignorado por git)
WP_PORT=8080
WP_HOME=http://localhost:8080
WP_SITEURL=http://localhost:8080

MYSQL_DATABASE=alcasa_wp
MYSQL_USER=alcasa_user
MYSQL_PASSWORD=${DB_PASS}
MYSQL_ROOT_PASSWORD=${ROOT_PASS}

WP_ADMIN_USER=alcasa_admin
WP_ADMIN_PASSWORD=${ADMIN_PASS}
WP_ADMIN_EMAIL=sistemas@alcasa.com.ve

ALCASA_MEDIA_BASE_URL=/alcasa-media
ALCASA_DATA_BASE_URL=/alcasa-data
ALCASA_DATA_DIR=/var/www/alcasa-data
ALCASA_PRIVATE_STORAGE=/var/www/alcasa-private
ALCASA_NEWS_URL=http://alcasa.com.ve:5001
ALCASA_MAIL_CONTACTO=
ALCASA_MAIL_RRHH=
ALCASA_TRUST_PROXY=0
ALCASA_CUMPLEANEROS_REQUIRE_AUTH=0
EOF
    chmod 600 .env
    echo "Creado wordpress/.env con credenciales seguras aleatorias (permisos 600)."
fi

# Cargar variables de entorno de .env
set -a
# shellcheck disable=SC1091
source .env
set +a

WP_URL="${WP_HOME:-http://localhost:8080}"
WP_USER="${WP_ADMIN_USER:-alcasa_admin}"
WP_PASS="${WP_ADMIN_PASSWORD:-}"
WP_EMAIL="${WP_ADMIN_EMAIL:-sistemas@alcasa.com.ve}"

if [ -z "${WP_PASS}" ] || [ "${WP_PASS}" = "REEMPLAZA_CON_CLAVE_SEGURA_ADMIN" ]; then
    echo "ERROR: Define una contraseña real en WP_ADMIN_PASSWORD dentro de wordpress/.env." >&2
    exit 1
fi

# Asegura que el directorio del bind mount exista con el usuario actual antes de levantar Docker
# (evita que el daemon Docker lo cree automáticamente propiedad de root).
mkdir -p wp-content/plugins/cvg-alcasa-core

# --- Etapa 1/5: Arranque de base de datos y servidor web ---
echo "1/5 Levantando contenedores WordPress + MySQL en ${WP_URL}..."
"${COMPOSE_CMD[@]}" up -d db wordpress

# Corrige propietario del volumen privado para que Apache/WP-CLI (`www-data`, UID 33) pueda guardar CVs.
"${COMPOSE_CMD[@]}" exec -T -u root wordpress sh -c 'mkdir -p /var/www/alcasa-private/cv && chown -R www-data:www-data /var/www/alcasa-private && chmod 750 /var/www/alcasa-private /var/www/alcasa-private/cv'

# Wrapper de WP-CLI: usa el perfil `tools` y `--rm` para no acumular contenedores detenidos.
wp_cli() {
    "${COMPOSE_CMD[@]}" --profile tools run --rm wpcli "$@"
}

# --- Etapa 2/5: Espera activa hasta que MySQL acepte consultas desde WordPress (máx. 60 s) ---
echo "2/5 Esperando a que WordPress y MySQL estén disponibles..."
for i in $(seq 1 30); do
    if wp_cli db check >/dev/null 2>&1; then
        break
    fi
    sleep 2
    if [ "$i" -eq 30 ]; then
        echo "ERROR: Tiempo de espera agotado esperando la base de datos MySQL." >&2
        exit 1
    fi
done

# --- Etapa 3/5: Instalación base e internacionalización (idempotente) ---
echo "3/5 Instalando o verificando instalación base de WordPress..."
if ! wp_cli core is-installed >/dev/null 2>&1; then
    wp_cli core install \
        --url="${WP_URL}" \
        --title="CVG Aluminio del Caroní, S.A. (CVG Alcasa)" \
        --admin_user="${WP_USER}" \
        --admin_password="${WP_PASS}" \
        --admin_email="${WP_EMAIL}" \
        --skip-email
fi

# Sincroniza las URLs configuradas en `.env` (necesario al reejecutar `install-ubuntu-8080.sh --url ...`).
wp_cli option update home "${WP_URL}" >/dev/null 2>&1 || true
wp_cli option update siteurl "${WP_URL}" >/dev/null 2>&1 || true

# La descarga del paquete de idioma requiere salida a internet; `|| true` evita fallar en LAN aislada.
wp_cli language core install es_ES >/dev/null 2>&1 || true
wp_cli site switch-language es_ES >/dev/null 2>&1 || true
wp_cli option update timezone_string "America/Caracas"
wp_cli option update blogdescription "Portal Oficial Institucional — Industria Básica del Aluminio en Venezuela"

# --- Etapa 4/5: Activación de tema, páginas institucionales y plugin ---
echo "4/5 Activando tema cvg-alcasa y creando páginas institucionales..."
wp_cli theme activate cvg-alcasa

# Crea una página por slug solo si no existe, asigna su plantilla PHP del tema
# y devuelve el ID en la última línea de stdout para su captura por el llamador.
ensure_page() {
    local slug="$1"
    local title="$2"
    local template="$3"
    local page_id

    page_id="$(wp_cli post list --post_type=page --name="${slug}" --field=ID --format=ids | awk '{print $1}')"
    if [ -z "${page_id}" ]; then
        page_id="$(wp_cli post create --post_type=page --post_status=publish --post_name="${slug}" --post_title="${title}" --porcelain)"
        echo "  + Página creada: /${slug}/ (ID ${page_id})"
    else
        echo "  = Página existente: /${slug}/ (ID ${page_id})"
    fi

    if [ -n "${template}" ]; then
        wp_cli post meta update "${page_id}" _wp_page_template "${template}" >/dev/null
    fi

    echo "${page_id}"
}

# Las 6 páginas públicas que replican la arquitectura de navegación del portal v2.
# `tail -n 1` extrae únicamente el ID impreso al final de ensure_page().
INICIO_ID="$(ensure_page "inicio" "Inicio" "" | tail -n 1)"
ensure_page "productos" "Catálogo de Productos 2025" "page-productos.php" >/dev/null
ensure_page "galeria" "Galería Multimedia e Industrial" "page-galeria.php" >/dev/null
ensure_page "prensa" "Pulso Industrial CVG Alcasa" "page-prensa.php" >/dev/null
ensure_page "periodico" "Periódico Digital CVG Alcasa" "page-periodico.php" >/dev/null
ensure_page "cumpleaneros" "Nuestros Cumpleañeros" "page-cumpleaneros.php" >/dev/null

# Fija "Inicio" como portada estática para activar `front-page.php` del tema cvg-alcasa.
wp_cli option update show_on_front page
wp_cli option update page_on_front "${INICIO_ID}"

# Activar plugin funcional automáticamente si ya está presente (Fase B)
if [ -f "wp-content/plugins/cvg-alcasa-core/cvg-alcasa-core.php" ]; then
    wp_cli plugin activate cvg-alcasa-core
fi

# --- Etapa 5/5: Enlaces permanentes amigables ---
# `--hard` fuerza la escritura de reglas mod_rewrite en `.htaccess` dentro de wp_core_data.
echo "5/5 Configurando enlaces permanentes (/%postname%/)..."
wp_cli rewrite structure "/%postname%/" --hard
wp_cli rewrite flush --hard

echo ""
echo "Listo: Portal WordPress CVG Alcasa disponible en ${WP_URL}"
echo "Panel wp-admin: ${WP_URL}/wp-admin/ (usuario: ${WP_USER})"
