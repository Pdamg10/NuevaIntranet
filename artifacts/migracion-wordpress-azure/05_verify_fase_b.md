# 05 — Verification Evidence: Fase B (`Plugin funcional cvg-alcasa-core`)

- **Fecha:** 2026-11-27
- **Directorio creado:** `wordpress/wp-content/plugins/cvg-alcasa-core/` (versión HTML/PHP de la raíz intacta — `git diff --stat` vacío).

---

## 1. Archivos implementados

- `cvg-alcasa-core.php` — Bootstrap, hook de activación (`dbDelta` + protección directorio privado + semilla única) y utilidades de sanitización/normalización.
- `includes/class-db.php` — Tablas MySQL `wp_alcasa_contactos` y `wp_alcasa_postulaciones` vía `$wpdb` + `dbDelta()`, importador idempotente de `contactos-semilla.csv` y consultas 100 % parametrizadas.
- `includes/class-cv-storage.php` — Validación estricta de tamaño (`≤ 10 MB`), extensión (`pdf`, `doc`, `docx`) y MIME (`finfo`), almacenamiento privado fuera de `wwwroot` (`/var/www/alcasa-private/cv` en Docker, `/home/site/alcasa-private/cv` en Azure, o fallback endurecido con `.htaccess`) y defensa anti path-traversal (`basename` + regex + `realpath`).
- `includes/class-news-proxy.php` — Proxy a `:5001` con `wp_remote_get()`, caché en **WordPress Transients** (`120 s`), sanitización `wp_kses_post()`, fallback automático a `noticias.json` y diagnóstico `check_connectivity()`.
- `includes/class-rest-api.php` — Endpoints `/wp-json/alcasa/v1/{contacto,cv,noticias,contenido,cumpleaneros,health}`, rate-limit por IP hash vía Transients y notificaciones opcionales con `wp_mail()` vía constantes/env vars.
- `includes/class-admin-page.php` — Menú **«CVG Alcasa»** en `wp-admin` exclusivo para `manage_options` (Contactos Comerciales, Postulaciones CV con descarga autenticada por `admin-post.php`, exportación CSV segura y pestaña de diagnóstico de sistema/red `:5001`).

---

## 2. Evidencia ejecutada

1. **Lint PHP (`php -l`) en los 6 archivos del plugin:** `0` errores de sintaxis.
2. **Pruebas unitarias y de seguridad en PHP CLI:**
   - Defensa contra CSV formula injection (`=`, `+`, `@` prefijados con `'` y saltos de línea limpiados) → **PASS**.
   - Normalización institucional `CVG Alcasa` sin duplicar prefijo → **PASS**.
   - Defensa anti path-traversal en `CVG_Alcasa_CV_Storage::resolve_safe_path()` frente a `../../wp-config.php`, `../.env`, `.php`, nombres arbitrarios y vacío → **PASS**.
3. **Auditoría estática de seguridad (`08_security.md`):**
   - `ABSPATH` presente en los 6 archivos.
   - `0` credenciales embebidas, `0` referencias a `usuarios_config.json`, `0` `curl_init`, `0` `mysqli_`/`PDO` fuera de `$wpdb`, `0` concatenaciones SQL con superglobales.
4. **Integridad del portal actual:** `git diff --stat` vacío en archivos de raíz.

---

## 3. Qué NO se verificó (brechas explícitas)
- Ejecución de `dbDelta()` y `POST /wp-json/alcasa/v1/*` contra MySQL real en vivo (requiere levantar `docker compose up` en máquina con Docker o servidor Ubuntu/Azure).

---

## Handoff: verify (Fase B)

- **Status:** complete
- **Produced:** `wordpress/wp-content/plugins/cvg-alcasa-core/` y `artifacts/migracion-wordpress-azure/05_verify_fase_b.md`
- **Decisions made:** Eliminar por completo sesiones PHP manuales y `usuarios_config.json`; todo el panel administrativo opera dentro de `wp-admin` bajo `manage_options` + nonces nativos de WordPress.
- **Risks identified:** Para escalado multi-instancia en Azure App Service, los CVs deben residir en almacenamiento compartido persistente (`/home/site` respaldado o Azure Blob Storage).
- **Open questions:** Ninguna.
- **Next phase needs:** Confirmación de Pham para arrancar **Fase C (Scripts Azure CLI, runbook de migración a Azure App Service + MySQL Flexible Server, guía Linux Ubuntu `:8080`, `check-network.sh` y `package-release.sh`)**.
