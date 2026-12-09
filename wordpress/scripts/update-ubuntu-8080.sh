#!/usr/bin/env bash
# ==============================================================================
# Actualización segura en Ubuntu (:8080) sin pérdida de datos — CVG Alcasa
# ==============================================================================
# Propósito:
#   Sincroniza los cambios del repositorio GitHub y refresca el entorno WordPress
#   en ejecución sin tocar volúmenes persistentes (`wp_db_data`, `wp_core_data`,
#   `wp_private_storage`), preservando intactos MySQL, usuarios, contactos,
#   postulaciones y CVs privados.
#
# Prerrequisitos:
#   - Repositorio Git limpio (sin cambios locales que impidan fast-forward).
#   - Docker + Docker Compose operativo e instancia previamente instalada.
#
# Opciones CLI:
#   --branch <rama>   Rama remota a sincronizar desde `origin` (por defecto: `copia`).
#   -h, --help        Muestra uso y termina.
#
# Uso:
#   ./wordpress/scripts/update-ubuntu-8080.sh
#   ./wordpress/scripts/update-ubuntu-8080.sh --branch copia
#
# Riesgos y comportamiento seguro:
#   - Usa `git pull --ff-only` para abortar limpiamente si el historial local divergió
#     o existen modificaciones locales sin commitear.
#   - Nunca ejecuta `docker compose down -v`; los datos de BD y CVs permanecen intactos.
# ==============================================================================

# Modo estricto: detiene el flujo ante fallos de red, git o Docker.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
WP_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
REPO_DIR="$(cd "${WP_DIR}/.." && pwd)"
BRANCH="copia"

# --- Parseo de argumentos ---
while [ "$#" -gt 0 ]; do
    case "$1" in
        --branch)
            if [ "$#" -lt 2 ] || [ -z "${2:-}" ]; then
                echo "ERROR: --branch requiere un nombre de rama." >&2
                exit 1
            fi
            BRANCH="$2"
            shift 2
            ;;
        -h|--help)
            echo "Uso: $0 [--branch copia]"
            exit 0
            ;;
        *)
            echo "Opción no reconocida: $1" >&2
            exit 1
            ;;
    esac
done

# Detecta Compose v2 (`docker compose`) o fallback legacy v1 (`docker-compose`).
if command -v docker >/dev/null 2>&1 && docker compose version >/dev/null 2>&1; then
    COMPOSE_CMD=(docker compose)
elif command -v docker-compose >/dev/null 2>&1; then
    COMPOSE_CMD=(docker-compose)
else
    echo "ERROR: No se encontró Docker Compose." >&2
    exit 1
fi

# --- Etapa 1/4: Sincronización de código desde GitHub ---
# `--ff-only` evita merges automáticos no supervisados en el servidor de despliegue.
echo "1/4 Descargando últimos cambios de GitHub (rama ${BRANCH})..."
cd "${REPO_DIR}"
git fetch origin "${BRANCH}"
git pull --ff-only origin "${BRANCH}"

# --- Etapa 2/4: Asegurar servicios levantados ---
# El tema y el plugin están montados por bind mount, por lo que los archivos actualizados
# se reflejan al instante; `up -d` solo recrea contenedores si cambió docker-compose.yml.
echo "2/4 Asegurando contenedores activos en puerto 8080..."
cd "${WP_DIR}"
"${COMPOSE_CMD[@]}" up -d db wordpress
"${COMPOSE_CMD[@]}" exec -T -u root wordpress sh -c 'mkdir -p /var/www/alcasa-private/cv && chown -R www-data:www-data /var/www/alcasa-private && chmod 750 /var/www/alcasa-private /var/www/alcasa-private/cv'

wp_cli() {
    "${COMPOSE_CMD[@]}" --profile tools run --rm wpcli "$@"
}

# --- Etapa 3/4: Refresco de estado interno de WordPress ---
# Se limpian transients (incluida caché del feed de noticias :5001), caché de objetos
# y reglas de reescritura; `|| true` evita abortar si algún componente ya estaba activo/limpio.
echo "3/4 Refrescando tema, plugin, cachés y enlaces permanentes..."
wp_cli theme activate cvg-alcasa >/dev/null 2>&1 || true
if [ -f "wp-content/plugins/cvg-alcasa-core/cvg-alcasa-core.php" ]; then
    wp_cli plugin activate cvg-alcasa-core >/dev/null 2>&1 || true
fi
wp_cli transient delete --all >/dev/null 2>&1 || true
wp_cli cache flush >/dev/null 2>&1 || true
wp_cli rewrite flush --hard >/dev/null 2>&1 || true

# --- Etapa 4/4: Sonda HTTP de verificación post-actualización ---
echo "4/4 Verificando respuesta del portal..."
WP_PORT_VAL="8080"
if [ -f ".env" ]; then
    # shellcheck disable=SC1091
    source .env
    WP_PORT_VAL="${WP_PORT:-8080}"
fi
HTTP_STATUS="$(curl -sS -o /dev/null -w "%{http_code}" --max-time 10 "http://127.0.0.1:${WP_PORT_VAL}/" || echo "000")"
echo "Actualización finalizada — HTTP ${HTTP_STATUS} en http://localhost:${WP_PORT_VAL}/"
