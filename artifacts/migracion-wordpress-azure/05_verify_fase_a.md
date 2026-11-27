# 05 — Verification Evidence: Fase A (`Base WordPress :8080 + Tema cvg-alcasa`)

- **Fecha:** 2026-11-27
- **Directorio creado:** `wordpress/` (versión HTML/PHP actual en la raíz intacta — `git diff --stat` vacío).

---

## 1. Artefactos de código producidos

### Entorno local WordPress (`:8080`)
- `wordpress/.env.example`
- `wordpress/docker-compose.yml` (WordPress PHP 8.2 Apache en `:8080` + MySQL 8.0 + `wpcli` + volúmenes compartidos sin duplicar los 174 MB de media)
- `wordpress/config/uploads.ini` (`upload_max_filesize=12M`, `post_max_size=25M`)
- `wordpress/scripts/setup-local.sh` (instalación idempotente en `es_ES`, activación del tema `cvg-alcasa`, creación de las 6 páginas y permalinks `/%postname%/`)

### Tema WordPress a medida (`wordpress/wp-content/themes/cvg-alcasa/`)
- `style.css` — Metadatos oficiales del tema
- `functions.php` — Soporte WP, `cvg_alcasa_media_url()`, `cvg_alcasa_page_url()`, encolado `wp_enqueue_style` / `wp_enqueue_script` con `filemtime()` y `wp_localize_script('cvg-alcasa-app', 'ALCASA_WP', ...)`
- `header.php` y `footer.php` — Cabecera y footer corporativos únicos (elimina duplicación histórica)
- `index.php` — Fallback obligatorio
- `front-page.php` (`105.520 bytes`) — 12 secciones verificadas (Hero, Empresa con mascota fija en columna lateral, Productos destacados, Noticias, Oportunidades/CV, Clientes, Galería Coverflow sin botón «Ampliar fotografía», FAQ, OAC, Contáctanos Directamente + modales)
- `page-productos.php` (`20.230 bytes`) — Catálogo de 33 productos (incluye `#33 Rollo Cinta` en el selector de cotización) + modal Ficha Técnica
- `page-galeria.php` (`28.472 bytes`) — Videos + Serie Colada Continua + Fotos + `#videoPlayerPanel` + `#galeriaLightboxModal` (zoom 1:1)
- `page-prensa.php` — Sala de Prensa Pulso Industrial + modal vista previa
- `page-periodico.php` — Periódico Digital autónomo (sin CSS/JS inline)
- `page-cumpleaneros.php` — Directorio y tarjeta descargable PNG/PDF
- `assets/css/{main.css, cumpleanos.css, periodico.css}`
- `assets/js/{app.js, cumpleanos.js, periodico.js}` adaptados a `window.ALCASA_WP` (resolución de media/páginas, nonces WP REST y fallback seguro antes de Fase B)

---

## 2. Evidencia de verificación ejecutada

1. **Sintaxis PHP (`php -l`) en las 10 plantillas/archivos del tema:**
   - `footer.php`, `front-page.php`, `functions.php`, `header.php`, `index.php`, `page-cumpleaneros.php`, `page-galeria.php`, `page-periodico.php`, `page-prensa.php`, `page-productos.php` → **0 errores de sintaxis**.
2. **Sintaxis JavaScript (`node --check`):**
   - `assets/js/app.js`, `assets/js/cumpleanos.js`, `assets/js/periodico.js` → **JS OK (exit code 0)**.
3. **Sintaxis Bash (`bash -n`):**
   - `wordpress/scripts/setup-local.sh` → **BASH OK (exit code 0)**.
4. **Auditoría estructural y regresiones atrapadas durante la verificación:**
   - Se detectaron y corrigieron dos recortes prematuros de regex en la extracción inicial de `front-page.php` y `page-galeria.php`; tras corregirlos, las 12 secciones de `front-page.php`, los 2 modales de `page-galeria.php` y las 5 secciones de `page-productos.php` pasaron todas las aserciones.
   - Verificado `ABSPATH` guard en los 10 `.php`, cero rutas hardcodeadas `/assets/(img|media)` o `*.html` en plantillas PHP, y llaves CSS balanceadas en los 3 `.css`.
   - `git diff --stat` confirmó **0 modificaciones** en la versión HTML/PHP de la raíz.

---

## 3. Qué NO se verificó (brechas explícitas)
- **Ejecución en vivo de `docker compose up` en `:8080`:** `docker` daemon no está disponible en este entorno (solo `docker-compose` binario sin daemon); la ejecución en vivo se probará en la máquina de Pham o en el servidor Ubuntu destino con `./wordpress/scripts/setup-local.sh`.
- **Envío real de formularios (`/wp-json/alcasa/v1/contacto`, `/cv`) y proxy `:5001`:** corresponden a la **Fase B (`cvg-alcasa-core`)**; mientras tanto `app.js` y `periodico.js` hacen fallback limpio a `noticias.json` y muestran aviso claro en formularios.

---

## Handoff: verify (Fase A)

- **Status:** complete
- **Produced:** `wordpress/` (entorno `:8080` + tema completo `cvg-alcasa`) y `artifacts/migracion-wordpress-azure/05_verify_fase_a.md`
- **Decisions made:** Encolar `periodico.css` y `periodico.js` externamente (sin `<style>`/`<script>` inline) e incluir `#33 Rollo Cinta` en el selector de cotización de `page-productos.php`.
- **Risks identified:** Ningún riesgo de regresión sobre la versión actual en `copia`.
- **Open questions:** Ninguna.
- **Next phase needs:** Confirmación de Pham para arrancar **Fase B (`cvg-alcasa-core`: tablas MySQL `$wpdb`, endpoints REST `/wp-json/alcasa/v1/*`, CVs privados, proxy `:5001` con Transients y panel `wp-admin`)**.
