# Roadmap — NuevaIntranet (CVG Alcasa v2)

## Current phase

Remediación integral de auditoría (`2026-12-09`, P0–P3) **completada y verificada**. Lista para commit/push en `copia` y despliegue real en Ubuntu `:8080` y Microsoft Azure.

## Completed (Auditoría `2026-12-09`)

### P0 — Seguridad crítica y protección de PII
- [x] Eliminar exposición pública de credenciales `admin` (`api/prensa_admin.php?action=accounts` y autocompletado en `contactos.html`), hashear contraseñas (`password_hash`/`password_verify`) y retirar `storage/usuarios_config.json` de Git.
- [x] Resolver higiene PII en Git y HTTP: `data/cumpleaneros.json`, `assets/img/cumpleaneros/*.jpg`, semillas sintéticas en `data/contactos-semilla.csv` y protección `data/.htaccess` en Apache.
- [x] Corregir XSS en atributos (`esc()` + `safeUrl()` en `assets/js/app.js` y copia WP) e inyección HTML cruda de `cuerpo` (`minimal.html`, `api/noticias.php`, `periodico.js`).
- [x] Endurecer sesiones/CSRF/uploads/caché y bug `include noticias.php` en `api/prensa_admin.php`, `api/admin_datos.php`, `api/cv.php` y `api/noticias.php`.

### P1 — Blockers WordPress Ubuntu `:8080`
- [x] Corregir permisos/montaje de `wp_private_storage` (`docker-compose.yml` + `setup-local.sh` + `update-ubuntu-8080.sh`) para que subidas de CV funcionen.
- [x] Mover `../data` fuera del webroot (`/var/www/alcasa-data`) y ajustar `ALCASA_DATA_DIR` sin exponer `cumpleaneros.json`/CSVs por HTTP.
- [x] Corregir sobrescritura de `#periodico` → `/minimal.html` (`wordpress/.../app.js`), omitir `X-WP-Nonce` en formularios anónimos, restringir `?nocache=1` a `manage_options` y cerrar validación MIME fail-open + `octet-stream` en `class-cv-storage.php`.

### P2 — Blockers WordPress Microsoft Azure
- [x] Incorporar las 4 piezas faltantes de App Service Linux PHP 8.2 (`azure-startup.sh` con Nginx `try_files` + `uploads.ini` + traslado de `alcasa-data`, y `wp-config-azure-snippet.php` con `MYSQLI_CLIENT_SSL` + `HTTP_X_FORWARDED_PROTO`).
- [x] Corregir rate-limit en `class-rest-api.php` / `cvg-alcasa-core.php` con proxy confiable (`ALCASA_TRUST_PROXY`) y ventana fija.
- [x] Excluir `assets/img/cumpleaneros/` de `deploy-azure.sh --sync-media` por defecto, mover datos fuera de `wwwroot` y activar `ALCASA_CUMPLEANEROS_REQUIRE_AUTH=1` en Azure (público en intranet local `:8080`).

### P3 — Suggestions y Nits (calidad, paridad y mantenimiento)
- [x] WordPress: `POST` para borrado en `wp-admin`, `ob_end_clean()` en descargas de CV, paginación en export CSV, `wp_safe_remote_get()` sin redirects en `class-news-proxy.php`, env vars obligatorias + `WP_HOME`/`WP_SITEURL`/`ALCASA_MAIL_*` en `docker-compose.yml`, fix fallback `cumpleanos.js`, honeypot anti-spam y guardas `$# -ge 2` en scripts `.sh`.
- [x] Raíz y paridad: sincronizar `33 productos` + `#33 Rollo Cinta`, alinear header/footer y `?v=2026z7`, reparar filtros URL en `galeria.html`, locking en `csv_append()`/JSON, fix invalidación caché `v5` en `prensa_admin.php`, fix `parseDetalleLive` en `minimal.html`, HTTPS en Google Translate, limpieza de código muerto `redaccion.html` y `generar_cumpleaneros.py`.
- [x] Verificar todo con comandos ejecutados y registrar cambios en `INFORME_DE_CAMBIOS.md` + `informe_de_cambios.odt`.

## Next steps (operativos / despliegue vivo)

- [ ] Probar en vivo en servidor Ubuntu `:8080` con `./wordpress/scripts/install-ubuntu-8080.sh` (validar subida/descarga de CV, formularios, `/periodico/` y cumpleañeros).
- [ ] Aprovisionar y desplegar en Microsoft Azure (`./wordpress/deploy/azure-provision.sh` + `wp-config-azure-snippet.php` + `./wordpress/scripts/deploy-azure.sh --sync-media`).
- [ ] Rotar la contraseña administrativa local y evaluar `git filter-repo` si el repositorio remoto fue público anteriormente.
- [ ] Añadir hashes SHA-384 (`integrity`) a recursos CDN (con acceso a red) o auto-hospedarlos en intranet.
- [ ] Refrescar `graphify-out/GRAPH_REPORT.md` (`graphify update .`) cuando la CLI esté disponible.

## Backlog

- Modularización profunda de `assets/js/app.js` (2.982 LOC) y creación de suite automatizada de pruebas smoke/integración post-cutover a WordPress.
- Migrar firewall de Azure MySQL Flexible Server de `--public-access 0.0.0.0` a Private Endpoint / VNet Integration en endurecimiento de producción.
