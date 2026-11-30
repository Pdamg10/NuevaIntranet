#!/usr/bin/env bash
# ==============================================================================
# Diagnóstico previo de red y dependencias — CVG Alcasa (Ubuntu :8080 / Azure)
# ==============================================================================
# Propósito:
#   Script de solo lectura (no realiza cambios en el sistema) para validar antes
#   de instalar o desplegar:
#     1. Distribución y versión del sistema operativo.
#     2. Disponibilidad de binarios requeridos (Docker, Azure CLI, curl, zip, etc.).
#     3. Si el puerto objetivo (por defecto :8080) está libre o en conflicto.
#     4. Estado del firewall UFW (requiere sudo para ver reglas activas).
#     5. Alcance HTTP hacia el servidor de noticias institucional (`:5001`).
#
# Variables de entorno opcionales:
#   - WP_PORT         : Puerto TCP a inspeccionar (por defecto: 8080).
#   - ALCASA_NEWS_URL : Endpoint de noticias a probar (por defecto: http://alcasa.com.ve:5001/?page=1).
#
# Uso:
#   ./wordpress/scripts/check-network.sh
#   WP_PORT=8080 ALCASA_NEWS_URL="http://alcasa.com.ve:5001/?page=1" ./wordpress/scripts/check-network.sh
# ==============================================================================

# Modo estricto; los comandos informativos que pueden devolver código != 0 usan `|| true`.
set -euo pipefail

NEWS_URL="${ALCASA_NEWS_URL:-http://alcasa.com.ve:5001/?page=1}"
TARGET_PORT="${WP_PORT:-8080}"

echo "============================================================"
echo " Diagnóstico CVG Alcasa — Entorno Ubuntu / WordPress / Azure"
echo "============================================================"

# --- 1/5: Identificación del host Linux ---
echo ""
echo "[1/5] Sistema operativo:"
if [ -f /etc/os-release ]; then
    grep -E "^(PRETTY_NAME|VERSION_ID)=" /etc/os-release || true
else
    uname -a
fi

# --- 2/5: Inventario de herramientas necesarias para Docker, empaquetado y Azure ---
echo ""
echo "[2/5] Herramientas instaladas:"
for bin in git docker docker-compose az php curl zip unzip openssl; do
    if command -v "${bin}" >/dev/null 2>&1; then
        printf "  OK   %-15s -> %s\n" "${bin}" "$(command -v "${bin}")"
    else
        printf "  WARN %-15s -> no instalado\n" "${bin}"
    fi
done

# --- 3/5: Verificación de colisión en el puerto objetivo (:8080) ---
# `|| true` evita que `set -e` aborte cuando grep no halla coincidencias (puerto libre).
echo ""
echo "[3/5] Estado del puerto ${TARGET_PORT}:"
if command -v ss >/dev/null 2>&1; then
    OCCUPIED="$(ss -tulpn 2>/dev/null | grep -E ":${TARGET_PORT}\b" || true)"
    if [ -n "${OCCUPIED}" ]; then
        echo "  AVISO: El puerto ${TARGET_PORT} está en uso:"
        echo "${OCCUPIED}"
    else
        echo "  OK: El puerto ${TARGET_PORT} está libre."
    fi
else
    echo "  INFO: 'ss' no disponible para inspeccionar puertos."
fi

# --- 4/5: Estado de firewall UFW (informativo; sin permisos root muestra aviso) ---
echo ""
echo "[4/5] Firewall UFW (si está instalado):"
if command -v ufw >/dev/null 2>&1; then
    ufw status 2>/dev/null || echo "  INFO: Ejecuta con sudo para consultar 'sudo ufw status'."
else
    echo "  INFO: ufw no instalado."
fi

# --- 5/5: Sonda HTTP hacia el servicio externo de noticias (:5001) ---
# Timeout corto (6 s) para detectar bloqueos de red/firewall hacia la intranet.
# Un fallo aquí no bloquea el portal: cvg-alcasa-core degrada a `data/noticias.json`.
echo ""
echo "[5/5] Conectividad hacia servidor de noticias (${NEWS_URL}):"
if command -v curl >/dev/null 2>&1; then
    HTTP_CODE="$(curl -sS -o /dev/null -w "%{http_code}" --max-time 6 "${NEWS_URL}" || echo "000")"
    if [ "${HTTP_CODE}" = "200" ] || [ "${HTTP_CODE}" = "301" ] || [ "${HTTP_CODE}" = "302" ]; then
        echo "  OK: Servidor de noticias accesible (HTTP ${HTTP_CODE})."
    else
        echo "  AVISO: No se obtuvo respuesta válida desde ${NEWS_URL} (HTTP ${HTTP_CODE})."
        echo "         El plugin cvg-alcasa-core usará automáticamente el respaldo local data/noticias.json."
    fi
else
    echo "  WARN: curl no instalado."
fi

echo ""
echo "Diagnóstico finalizado."
