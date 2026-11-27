# 03–04 — Especificación y Diseño: Fase A (Base WordPress `:8080` + Tema `cvg-alcasa`)

- **Fecha:** 2026-11-27
- **Fases colapsadas:** `specify` + `design` para Fase A (per `.aief/harness/phases.md`).
- **Base de entrada:** `01_problem.md` y `02_proposal.md` (aprobados por la usuaria).

---

## 1. Alcance de Fase A

### IN (incluido)
1. **Entorno local WordPress `:8080`:**
   - `wordpress/.env.example`
   - `wordpress/docker-compose.yml` (WordPress PHP 8.2 Apache en `:8080` + MySQL 8.0 + perfil `wpcli`)
   - `wordpress/config/uploads.ini` (`upload_max_filesize=12M`, `post_max_size=25M`)
   - `wordpress/scripts/setup-local.sh` (instalación idempotente en `es_ES`, activación del tema `cvg-alcasa`, creación de las 6 páginas con sus plantillas y permalinks `/%postname%/`)
2. **Tema WordPress a medida `wordpress/wp-content/themes/cvg-alcasa/`:**
   - `style.css` (cabecera oficial WP)
   - `functions.php` (solo capa de presentación: soporte tema, helpers `cvg_alcasa_media_url()` / `cvg_alcasa_page_url()`, encolado `wp_enqueue_style` / `wp_enqueue_script` y `wp_localize_script('cvg-alcasa-app', 'ALCASA_WP', ...)`)
   - `header.php` y `footer.php` únicos (eliminan la duplicación histórica entre `index.html` y `app.js`)
   - `index.php` (fallback WP)
   - 6 plantillas de página fieles al diseño actual verificado:
     - `front-page.php` (Inicio + Empresa con mascota fija + Productos destacados + Carrusel Coverflow sin botón «Ampliar fotografía» + Noticias + Oportunidades/CV + Clientes + FAQ + OAC + Contáctanos Directamente + modales)
     - `page-productos.php` (Catálogo Oficial 33 productos + filtros + modal Ficha Técnica)
     - `page-galeria.php` (Videos + Colada Continua + Fotos compactas + Lightbox 1:1)
     - `page-prensa.php` (Sala de Prensa Pulso Industrial + modal vista previa)
     - `page-periodico.php` (Periódico Digital con CSS/JS extraídos a archivos propios encolados)
     - `page-cumpleaneros.php` (Nuestros Cumpleañeros con plantilla descargable PNG/PDF)
   - `assets/css/` (`main.css`, `cumpleanos.css`, `periodico.css`) y `assets/js/` (`app.js`, `cumpleanos.js`, `periodico.js`) adaptados a `window.ALCASA_WP` (cero rutas fijas a `/assets/`, `/data/`, `:8070` o `*.html`).

### OUT (diferido a Fase B y Fase C)
- Plugin `cvg-alcasa-core` (tablas MySQL `$wpdb`, REST `/wp-json/alcasa/v1/*`, proxy noticias `:5001`, CVs privados y panel `wp-admin`) → **Fase B**.
- Scripts de aprovisionamiento Azure CLI (`deploy/azure-provision.sh`), `deploy/AZURE_MIGRATION_RUNBOOK.md`, `deploy/ubuntu-8080.md` → **Fase C**.
- Cero modificaciones a los archivos actuales de la raíz (`index.html`, `productos.html`, `galeria.html`, `prensa.html`, `minimal.html`, `api/`, `assets/`).

---

## 2. Contratos técnicos del tema (`ALCASA_WP`)

`functions.php` inyecta `window.ALCASA_WP` mediante `wp_localize_script()` con esta estructura estable (que también consumirá el plugin de Fase B):

```js
window.ALCASA_WP = {
  isWordPress: true,
  homeUrl: "http://localhost:8080",
  themeUrl: "http://localhost:8080/wp-content/themes/cvg-alcasa",
  mediaBaseUrl: "/alcasa-media",     // Configurable por ALCASA_MEDIA_BASE_URL (ej. Azure Blob Storage)
  dataBaseUrl: "/alcasa-data",       // Fallback estático de contenido.json / noticias.json / cumpleaneros.json
  restUrl: "http://localhost:8080/wp-json/alcasa/v1",
  pluginActive: false,               // True cuando cvg-alcasa-core (Fase B) esté activo
  nonce: "<wp_rest_nonce>",
  newsPortalUrl: "http://alcasa.com.ve:5001",
  pages: {
    inicio: "http://localhost:8080/",
    productos: "http://localhost:8080/productos/",
    galeria: "http://localhost:8080/galeria/",
    prensa: "http://localhost:8080/prensa/",
    periodico: "http://localhost:8080/periodico/",
    cumpleaneros: "http://localhost:8080/cumpleaneros/"
  }
};
```

### Reglas de portabilidad de rutas
1. **Plantillas PHP:** nunca escriben `/assets/img/...` ni `/productos.html` en duro; siempre usan `esc_url( cvg_alcasa_media_url( 'img/...' ) )` y `esc_url( cvg_alcasa_page_url( 'productos' ) )`.
2. **JavaScript (`app.js`, `cumpleanos.js`, `periodico.js`):**
   - Helper `resolveMediaUrl(url)` convierte rutas `/assets/img/...` → `${mediaBaseUrl}/img/...` y `/assets/media/...` → `${mediaBaseUrl}/media/...` (dejando intactas URLs `http(s)://` o `data:`).
   - Helper `resolvePageUrl(href)` traduce `/productos.html`, `/galeria.html`, `/prensa.html`, `/minimal.html`, `/sitio/Empresa/CA/index.html` e `/index.html#...` hacia `ALCASA_WP.pages.*`.
   - Si `#site-header` ya contiene `<header>` (renderizado por `header.php`), `app.js` conserva el DOM de WordPress y solo inicializa el comportamiento interactivo (`initHeaderBehavior()`).
   - Formularios (`#formContacto`, `#formCV`) envían cabecera `X-WP-Nonce` cuando apuntan a WP REST API; si `pluginActive === false`, muestran un aviso claro en lugar de fallar silenciosamente.

---

## 3. Plan de verificación (Fase A)

1. `php -l` sobre **todos** los archivos `.php` del tema `wordpress/wp-content/themes/cvg-alcasa/`.
2. `node --check` sobre **todos** los `.js` del tema (`app.js`, `cumpleanos.js`, `periodico.js`).
3. `bash -n` sobre `wordpress/scripts/setup-local.sh`.
4. Validación estructural automatizada: verificar que no haya rutas hardcodeadas `*.html` ni `/assets/` sin resolver en las plantillas PHP, verificar llaves CSS balanceadas, y verificar `docker-compose.yml` válido.
5. Verificar que `git diff` no muestre cambios en los archivos HTML/CSS/JS originales de la raíz.

---

## Handoff: specify + design (Fase A)

- **Status:** complete
- **Produced:** `artifacts/migracion-wordpress-azure/03_04_spec_design_fase_a.md`
- **Decisions made:** Inyectar `ALCASA_WP` vía `wp_localize_script` y usar `ALCASA_MEDIA_BASE_URL` / `ALCASA_DATA_BASE_URL` para desacoplar media local y Azure Blob Storage sin modificar `contenido.json`.
- **Risks identified:** `page-periodico.php` usa un layout editorial propio (sin header/footer corporativo de `index.html`) — se renderiza como plantilla autónoma limpia llamando igualmente a `wp_head()` y `wp_footer()`.
- **Open questions:** Ninguna.
- **Next phase needs:** Implementar entorno Docker `:8080`, tema `cvg-alcasa` completo y ejecutar el plan de verificación.
