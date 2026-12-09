# CONTEXT — NuevaIntranet (CVG Alcasa v2)

> Living summary. Agents read this file FIRST, before graph or code.
> Updated by the agent whenever something important changes.

## Objective

Portal web de **CVG Alcasa** en proceso de actualización visual y funcional, con miras a dejarlo listo para su migración a **WordPress** y posterior publicación en el puerto `8080`.

## Architecture snapshot

Portal web multipágina en HTML5, CSS3 y JavaScript vanilla (`assets/css/main.css`, `assets/js/app.js`) con backend PHP modular (`api/`) y almacenamiento plano en JSON (`data/`) y CSV/archivos privados (`storage/`). Las noticias se consultan en tiempo real desde `http://alcasa.com.ve:5001` vía `api/noticias.php` con respaldo en `data/noticias.json`. Preparado para despliegue en IIS (`web.config`) o Apache (`storage/.htaccess`) y orientado a integración futura con WordPress en el puerto `8080` (actualmente operado en `8070`).

## Modules

- `Portal Público` (`index.html`, `productos.html`, `galeria.html`, `assets/js/app.js`, `data/contenido.json`) — Inicio institucional, catálogo de 33 productos con ficha técnica, galería multimedia y formularios.
- `Prensa y Periódico Digital` (`prensa.html`, `minimal.html`, `api/noticias.php`, `data/noticias.json`) — Consulta pública paginada de noticias (1–72) y vista individual conectada a `:5001`.
- `Panel Administrativo y Formularios` (`contactos.html`, `api/contacto.php`, `api/cv.php`, `api/admin_datos.php`, `api/prensa_admin.php`, `api/_lib.php`) — Recepción y gestión exclusiva (`admin`) de contactos comerciales y postulaciones de CV.
- `Nuestros Cumpleañeros` (`sitio/Empresa/CA/index.html`, `assets/js/cumpleanos.js`, `tools/generar_cumpleaneros.py`) — Cumpleaños del personal (3.543 registros en `data/cumpleaneros.json`, no versionado).
- `Infraestructura y Seguridad` (`web.config`, `storage/.htaccess`, `.gitignore`) — Bloqueo de acceso web directo a `storage/` y `.csv` y exclusión de datos personales en git.

## Key dependencies

- PHP (servidor embebido local con `upload_max_filesize=12M`, `post_max_size=25M`, o IIS/Apache en producción)
- HTML5 / CSS3 / JavaScript vanilla (sin `package.json`, `composer.json` ni bundler)
- Python 3 (`tools/generar_cumpleaneros.py` y servidor estático opcional)
- Servicio externo de noticias: `http://alcasa.com.ve:5001/`

## Conventions in force

- Todo en **español** (archivos, UI, documentación, comentarios y commits); prevalece sobre el inglés por defecto de `02_programming.md`.
- Stack vanilla sin bundler; cache-busting manual (`?v=...`) en `main.css` y `app.js`; rama activa `copia`.
- **Registro obligatorio de cambios:** después de cada modificación **confirmada y aprobada** por el usuario, documentarla en `INFORME_DE_CAMBIOS.md`.
- Mantener sincronizado el menú/header entre `index.html` (estático) y `assets/js/app.js` (inyectado).
- Nunca versionar `storage/*.csv`, `storage/cv/` ni `data/cumpleaneros.json` (contienen datos personales).
- Lista completa en `memory/conventions.md`.

## Known issues / gotchas

- **Transición de puerto (`8070` → `8080`):** 0 referencias hardcodeadas a `8070` en código fuente; listo para despliegue WordPress en Ubuntu `:8080` y Microsoft Azure.
- **Historial Git previo de PII/secretos (`2026-12-09`):** `data/cumpleaneros.json`, `storage/usuarios_config.json` y los 3.355 retratos de `assets/img/cumpleaneros/*.jpg` ya fueron retirados del índice actual (`git rm --cached`) y excluidos en `.gitignore`, pero si el repositorio fue público anteriormente se recomienda rotar la contraseña administrativa local y evaluar purga de historial (`git filter-repo`).
- **Pendientes operativos menores (requieren entorno vivo/red):**
  - Generar hashes SHA-384 reales (`integrity="..."`) para los CDN externos (Font Awesome, `canvas-confetti`, `html2canvas`, `jspdf`) cuando haya conectividad, o auto-hospedarlos en intranet.
  - En producción Azure, migrar el firewall de Azure MySQL Flexible Server (`--public-access 0.0.0.0`) a Private Endpoint / VNet Integration o lista de IPs salientes del App Service.
  - Refrescar `graphify-out/GRAPH_REPORT.md` cuando la CLI `graphify` esté instalada en el equipo (actualmente refleja commit `914a6477`).

## Recent decisions

- `2026-11-21` — Confirmado uso exclusivo de español, registro obligatorio en `INFORME_DE_CAMBIOS.md` tras cada cambio aprobado y alcance restringido a Página Principal y Galería (ver `memory/decisions.md`).

## Current focus

- **Alcance activo:** Página principal (`index.html`) y Galería (`galeria.html`).
- **Estado reciente (`2026-12-09`):**
  - Completada y verificada la **remediación integral de auditoría (`P0 → P3`)** tanto en el portal raíz HTML/PHP como en el paquete `wordpress/` (Ubuntu `:8080` y Microsoft Azure): higiene PII en Git, eliminación de credenciales expuestas, CSRF/sesiones/MIME fail-closed/anti-XSS/anti-SSRF, permisos Docker `wp_private_storage`, datos fuera de webroot, startup script Nginx + `wp-config-azure-snippet.php`, `33 productos` sincronizados y `?v=2026z7` unificado. Verificada (`php -l` 23/23, `node --check` + inline HTML, `bash -n` 8/8, `py_compile`, smoke tests PHP y rebuild de `wordpress/dist/*.zip`). Registrada en `INFORME_DE_CAMBIOS.md` (sección `3.18`) y `informe_de_cambios.odt`.
  - Estado previo (`2026-11-30`): documentación técnica interna en español en los 54 archivos fuente (`INFORME_DE_CAMBIOS.md` sección `3.17`).
- **Zonas intocables:** Evitar cambios no aprobados tras el cutover; cualquier modificación futura debe quedar registrada en `INFORME_DE_CAMBIOS.md`.
- **Próximo hito:** Revisar `git diff` / commitear y subir a `copia`, luego ejecutar `./wordpress/scripts/install-ubuntu-8080.sh` en Ubuntu y `./wordpress/deploy/azure-provision.sh` + `./wordpress/scripts/deploy-azure.sh --sync-media` en Microsoft Azure.
