#!/usr/bin/env bash
# ==============================================================================
# Startup Script para Azure App Service Linux (PHP 8.2 + Nginx) — CVG Alcasa
# ==============================================================================
# Propósito:
#   Se ejecuta en cada arranque del contenedor App Service Linux para asegurar:
#     1. Instalación de límites PHP (`uploads.ini` -> `/home/site/ini/uploads.ini`).
#     2. Traslado de datos empaquetados (`alcasa-data/`) FUERA de `/home/site/wwwroot`
#        hacia `/home/site/alcasa-data/` para impedir su descarga directa por Nginx.
#     3. Inicialización del almacenamiento privado de CVs (`/home/site/alcasa-private/cv`).
#     4. Configuración de reglas Nginx de WordPress (`try_files $uri $uri/ /index.php?$args;`),
#        límite de subida (`client_max_body_size 25M`) y bloqueo de archivos sensibles.
# ==============================================================================

set -euo pipefail

# 1. Instalar uploads.ini en PHP_INI_SCAN_DIR (/home/site/ini)
mkdir -p /home/site/ini
if [ -f /home/site/wwwroot/alcasa-config/uploads.ini ]; then
    cp /home/site/wwwroot/alcasa-config/uploads.ini /home/site/ini/uploads.ini
fi

# 2. Mover alcasa-data fuera de wwwroot (sin sobrescribir cumpleaneros.json cargado manualmente)
mkdir -p /home/site/alcasa-data
if [ -d /home/site/wwwroot/alcasa-data ]; then
    for f in contenido.json noticias.json contactos-semilla.csv postulaciones-semilla.csv; do
        if [ -f "/home/site/wwwroot/alcasa-data/${f}" ]; then
            cp "/home/site/wwwroot/alcasa-data/${f}" "/home/site/alcasa-data/${f}"
        fi
    done
    rm -rf /home/site/wwwroot/alcasa-data
fi

# 3. Asegurar directorio privado de CVs fuera de wwwroot
mkdir -p /home/site/alcasa-private/cv
chmod 750 /home/site/alcasa-private /home/site/alcasa-private/cv || true

# 4. Configurar Nginx con rewrites de WordPress y bloqueo de extensiones sensibles
cat > /etc/nginx/sites-available/default <<'NGINX'
server {
    listen 8080;
    listen [::]:8080;
    root /home/site/wwwroot;
    index index.php index.html index.htm;
    server_name _;
    port_in_redirect off;

    client_max_body_size 25M;

    # Bloqueo estricto de archivos sensibles y rutas internas dentro de wwwroot
    location ~* \.(csv|env|ini|sql|log|bak)$ {
        deny all;
        return 403;
    }
    location ^~ /alcasa-config/ {
        deny all;
        return 403;
    }
    location ^~ /alcasa-data/ {
        deny all;
        return 403;
    }
    location = /xmlrpc.php {
        deny all;
        return 403;
    }

    # Permalinks y REST API (/wp-json/alcasa/v1/*) de WordPress
    location / {
        try_files $uri $uri/ /index.php?$args;
    }

    location ~ [^/]\.php(/|$) {
        fastcgi_split_path_info ^(.+?\.php)(|/.*)$;
        fastcgi_pass 127.0.0.1:9000;
        include fastcgi_params;
        fastcgi_param HTTP_PROXY "";
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param PATH_INFO $fastcgi_path_info;
        fastcgi_param QUERY_STRING $query_string;
        fastcgi_intercept_errors on;
        fastcgi_connect_timeout 300;
        fastcgi_send_timeout 3600;
        fastcgi_read_timeout 3600;
        fastcgi_buffer_size 128k;
        fastcgi_buffers 4 256k;
        fastcgi_busy_buffers_size 256k;
        fastcgi_temp_file_write_size 256k;
    }
}
NGINX

nginx -t && service nginx reload
