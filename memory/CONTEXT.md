# CONTEXT — NuevaIntranet (CVG Alcasa v2)

> Living summary. Agents read this file FIRST, before graph or code.
> Updated by the agent whenever something important changes.

## Objective

Portal web de **CVG Alcasa** en proceso de actualización visual y funcional, con miras a dejarlo listo para su migración a **WordPress** y posterior publicación en el puerto `8080`.

## Architecture snapshot

Portal web multipágina en HTML5, CSS3 y JavaScript vanilla (`assets/css/main.css`, `assets/js/app.js`) con backend PHP modular (`api/`) y almacenamiento plano en JSON (`data/`) y CSV/archivos privados (`storage/`). Las noticias se consultan en tiempo real desde `http://alcasa.com.ve:5001` vía `api/noticias.php` con respaldo en `data/noticias.json`. Preparado para despliegue en IIS (`web.config`) o Apache (`storage/.htaccess`) y orientado a integración futura con WordPress en el puerto `8080` (actualmente operado en `8070`).

## Modules

- `Portal Público` (`index.html`, `productos.html`, `galeria.html`, `assets/js/app.js`, `data/contenido.json`) — Inicio institucional, catálogo de 32 productos con ficha técnica, galería multimedia y formularios.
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

- **Transición de puerto (`8070` → `8080`):** actualmente el sitio se maneja desde el puerto `8070`, pero debe quedar listo para pasar a **WordPress** y subirse al puerto `8080` sin incidencias (evitar rutas absolutas acopladas al puerto `8070` o estructuras incompatibles con WordPress).

## Recent decisions

- `2026-11-21` — Confirmado uso exclusivo de español, registro obligatorio en `INFORME_DE_CAMBIOS.md` tras cada cambio aprobado y alcance restringido a Página Principal y Galería (ver `memory/decisions.md`).

## Current focus

- **Alcance activo:** Página principal (`index.html`) y Galería (`galeria.html`).
- **Estado reciente (`2026-11-30`):**
  - Completada y verificada la documentación técnica interna en español en los **54 archivos fuente** del repositorio (portal raíz HTML/CSS/JS/PHP/Python/seguridad + paquete completo `wordpress/`), con cero cambios funcionales (`php -l` 22/22, `node --check` 5/5 + inline HTML, `bash -n` 7/7, `py_compile`, XML/YAML/INI y paridad CSS raíz ↔ WordPress). Registrada en `INFORME_DE_CAMBIOS.md` (sección `3.17`) y reflejada en `informe_de_cambios.odt`.
  - Estado previo (`2026-11-27`, secciones `3.12` a `3.16`): mejoras de página principal, mascota fija en Empresa, retiro del botón «Ampliar fotografía», catálogo de 33 productos con 9 fotos recortadas, galería compacta 1:1, paquete `wordpress/` (Fases A, B y C) y manuales (`README.md`, `MANUAL_DE_USUARIO.md`, `MANUAL_DE_ADMINISTRADOR.md`).
- **Zonas intocables:** Mantener intacta la versión HTML/PHP de la raíz hasta confirmar el cutover en producción.
- **Próximo hito:** Ejecutar `./wordpress/scripts/install-ubuntu-8080.sh` en el servidor Ubuntu y `./wordpress/deploy/azure-provision.sh` + `./wordpress/scripts/deploy-azure.sh` en Microsoft Azure.
