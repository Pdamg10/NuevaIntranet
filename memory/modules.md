# Modules — NuevaIntranet (CVG Alcasa v2)

> One section per module. Keep each under 10 lines.
> Validado contra `graphify-out/GRAPH_REPORT.md` (commit `914a6477`). Nota de acoplamiento: `assets/js/app.js` centraliza `boot()` y `esc()`, compartidos entre Inicio/Hero, Galería, Productos y Noticias.

## Portal Público (Inicio, Productos y Galería)

- **Purpose:** Presentación institucional de CVG Alcasa, catálogo oficial de 33 productos con ficha técnica modal, galería multimedia (videos, Colada Continua y fotos) y formularios públicos.
- **Entry points:** `index.html`, `productos.html`, `galeria.html`, `assets/js/app.js`, `assets/css/main.css`
- **Depends on:** `data/contenido.json`, `assets/img/`, `assets/media/`, `api/contacto.php`, `api/cv.php`, `api/noticias.php`
- **Depended on by:** Visitantes públicos y personal interno
- **Notes:** Los modales flotantes se adjuntan a `document.body` para evitar conflictos con `transform` en `.fold-reveal`. El header está duplicado entre `index.html` y `app.js`.

## Prensa y Periódico Digital

- **Purpose:** Consulta pública de noticias oficiales paginadas (1–72), filtros por texto/fecha y vista individual de comunicado (`?noticia=ID`).
- **Entry points:** `prensa.html`, `minimal.html`, `api/noticias.php`
- **Depends on:** `http://alcasa.com.ve:5001/`, `data/noticias.json` (respaldo), `assets/css/main.css`, `assets/js/app.js`
- **Depended on by:** `index.html` (resumen de prensa), visitantes públicos
- **Notes:** Solo lectura pública (`redaccion.html` fue retirado).

## Backend de Formularios y Panel Administrativo

- **Purpose:** Recibir contactos comerciales y postulaciones de CV (PDF/DOC/DOCX ≤ 10 MB) y administrarlos en un panel unificado exclusivo para `admin`.
- **Entry points:** `contactos.html`, `api/contacto.php`, `api/cv.php`, `api/admin_datos.php`, `api/prensa_admin.php`, `api/_lib.php`
- **Depends on:** `storage/usuarios_config.json`, `storage/*.csv`, `storage/cv/`, `data/contactos-semilla.csv`, `data/postulaciones-semilla.csv`
- **Depended on by:** Formularios de `index.html` y Administrador General (`admin`)
- **Notes:** `csv_append()` pre-copia las semillas en la primera escritura. La acción «Eliminar» en contactos usa `localStorage`.

## Nuestros Cumpleañeros

- **Purpose:** Directorio interactivo de cumpleaños del personal (3.543 trabajadores) con filtro día/mes, foto o silueta por género y descarga de tarjeta (PNG/PDF).
- **Entry points:** `sitio/Empresa/CA/index.html`, `assets/js/cumpleanos.js`, `assets/css/cumpleanos.css`, `tools/generar_cumpleaneros.py`
- **Depends on:** `data/cumpleaneros.json`, `assets/img/cumpleaneros/`, `assets/css/main.css`
- **Depended on by:** Menú Extranet del portal
- **Notes:** `data/cumpleaneros.json` y los retratos individuales (`assets/img/cumpleaneros/*.jpg`) fueron retirados del índice Git (`2026-12-09`) y permanecen solo en disco local; en Git solo se conservan las siluetas genéricas. En WordPress/Azure su acceso se controla con `ALCASA_CUMPLEANEROS_REQUIRE_AUTH`.

## Infraestructura y Seguridad Estática

- **Purpose:** Proteger datos privados en servidor web (IIS/Apache) y controlar qué archivos se versionan.
- **Entry points:** `web.config`, `storage/.htaccess`, `.gitignore`
- **Depends on:** Configuración del servidor web (IIS o Apache)
- **Depended on by:** Todo el portal en despliegue
- **Notes:** `data/contactos-semilla.csv` y `data/postulaciones-semilla.csv` contienen únicamente datos sintéticos y están protegidos contra descarga HTTP directa por `data/.htaccess` (Apache) y `web.config` (IIS).
