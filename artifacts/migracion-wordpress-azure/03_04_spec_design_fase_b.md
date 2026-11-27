# 03–04 — Especificación y Diseño: Fase B (Plugin funcional `cvg-alcasa-core`)

- **Fecha:** 2026-11-27
- **Fases colapsadas:** `specify` + `design` para Fase B (per `.aief/harness/phases.md`).
- **Base de entrada:** `01_problem.md`, `02_proposal.md`, `05_verify_fase_a.md` y `.aief/rules/08_security.md`.

---

## 1. Alcance de Fase B

Encapsular toda la lógica de negocio, persistencia MySQL, seguridad de archivos privados y administración del portal en `wordpress/wp-content/plugins/cvg-alcasa-core/`:

1. **Esquema MySQL (`includes/class-db.php`):**
   - `{$wpdb->prefix}alcasa_contactos`: `id`, `fecha`, `nombre`, `correo`, `empresa`, `interes`, `comentario`, `ip_hash`, `estado`, `created_at`.
   - `{$wpdb->prefix}alcasa_postulaciones`: `id`, `fecha`, `nombre`, `cedula`, `correo`, `telefono`, `nivel`, `area`, `resumen`, `archivo`, `archivo_original`, `archivo_tamano`, `ip_hash`, `estado`, `created_at`.
   - Creación/actualización idempotente vía `dbDelta()` en el hook de activación del plugin + importación automática única de `contactos-semilla.csv` si la tabla está vacía.
2. **Almacenamiento privado de CVs (`includes/class-cv-storage.php`):**
   - Validación estricta de tamaño (`≤ 10 MB`), extensión (`pdf`, `doc`, `docx`) y tipo MIME real con `finfo`.
   - Directorio privado fuera de la raíz web (`ALCASA_PRIVATE_STORAGE/cv` — ej. `/var/www/alcasa-private/cv` en Docker y `/home/site/alcasa-private/cv` en Azure App Service) con fallback endurecido (`.htaccess` `Require all denied` + `index.php` vacío).
   - Nombres aleatorios (`Ymd-His-<8hex>.<ext>`), validación anti path-traversal (`basename` + regex estricto + `realpath`) y descarga únicamente por administradores autenticados.
3. **Proxy resiliente de noticias (`includes/class-news-proxy.php`):**
   - Consulta a `ALCASA_NEWS_URL` (`http://alcasa.com.ve:5001`) vía `wp_remote_get()` (sin `curl_init` manual) con caché en **WordPress Transients** (`TTL = 120 s`), normalización de nombre institucional `CVG Alcasa`, sanitización `wp_kses_post()` sobre HTML remoto y respaldo automático en `data/noticias.json`.
   - Soporta listado principal, paginación `?page=N` (1–72), filtros `?q=`, `?fecha=`, `?mes=`, `?anio=` y detalle individual `?id=N`.
   - Método `check_connectivity()` para diagnosticar desde Azure si `:5001` responde o si está operando en modo respaldo.
4. **Endpoints REST (`includes/class-rest-api.php`) bajo `/wp-json/alcasa/v1`:**
   - `POST /contacto` — Público, sanitizado, throttling por IP hash (Transients), guarda en MySQL y opcionalmente notifica con `wp_mail()` si se configuran correos por env/constante.
   - `POST /cv` — Público, throttling por IP hash, valida/guarda CV privado, guarda registro en MySQL y notifica opcionalmente.
   - `GET /noticias` — Público, delega a `CVG_Alcasa_News_Proxy`.
   - `GET /contenido` — Público, sirve `contenido.json`.
   - `GET /cumpleaneros` — Público, sirve `cumpleaneros.json` (soporta filtros opcionales `dia` y `mes`).
   - `GET /health` — Privado (`manage_options`), reporta estado de MySQL, almacenamiento privado y conectividad `:5001`.
5. **Panel Administrativo en `wp-admin` (`includes/class-admin-page.php`):**
   - Menú **«CVG Alcasa»** exclusivo para `manage_options` (reemplaza `contactos.html` y elimina por completo `usuarios_config.json` y contraseñas embebidas).
   - Pestañas: **Contactos Comerciales**, **Postulaciones de CV** y **Estado del Sistema (Azure / Red `:5001`)**.
   - Búsqueda, filtro por área/interés, descarga autenticada de CV vía `admin-post.php` + `wp_nonce_url()`, exportación CSV con sanitización anti-fórmulas (`=+-@`) y borrado individual con nonce y confirmación.

---

## 2. Reglas de seguridad aplicadas (`08_security.md`)

- Cero credenciales en código fuente (autenticación 100 % nativa de WordPress + roles/capacidades).
- 100 % consultas parametrizadas (`$wpdb->prepare`, `$wpdb->insert`, `$wpdb->delete`).
- 100 % salidas escapadas (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`).
- Anti path-traversal en descargas de CV (`realpath` + regex de nombre generado).
- Privacidad: las IPs en formularios se almacenan como hash HMAC/SHA-256 recortado (`ip_hash`) en lugar de IP en texto plano cuando solo sirven para auditoría/throttling.

---

## Handoff: specify + design (Fase B)

- **Status:** complete
- **Produced:** `artifacts/migracion-wordpress-azure/03_04_spec_design_fase_b.md`
- **Decisions made:** Usar `wp-admin` nativo + `manage_options`, almacenamiento privado fuera de `wwwroot` con descarga por `admin-post.php`, y `wp_remote_get()` + Transients para `:5001`.
- **Risks identified:** Si Azure App Service usa múltiples instancias en el futuro, las descargas de CV deben apuntar a un Azure File Share montado en `/home` o a Azure Blob Storage (se documentará en Fase C).
- **Open questions:** Ninguna.
- **Next phase needs:** Implementar el plugin completo bajo `wordpress/wp-content/plugins/cvg-alcasa-core/` y ejecutar el plan de verificación.
