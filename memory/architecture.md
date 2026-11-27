# Architecture — NuevaIntranet (CVG Alcasa v2)

> Validado con evidencia del repositorio y `graphify-out/GRAPH_REPORT.md` (130 nodos, 231 aristas, 13 comunidades, 0 ciclos; commit `914a6477`).

## Components

- **Frontend estático multipágina (raíz + `sitio/Empresa/CA/`)**: HTML5, CSS3 (`assets/css/main.css`, `assets/css/cumpleanos.css`) y JavaScript vanilla modular (`assets/js/app.js`, `assets/js/cumpleanos.js`) sin bundler.
- **Backend PHP (`api/`)**: Endpoints REST ligeros (`contacto.php`, `cv.php`, `noticias.php`, `admin_datos.php`, `prensa_admin.php`) apoyados en utilidades compartidas (`api/_lib.php`).
- **Datos estáticos y semillas (`data/`)**: Catálogo/galería/FAQ (`contenido.json`), respaldo de noticias (`noticias.json`), semillas CSV versionadas (`contactos-semilla.csv`, `postulaciones-semilla.csv`) y base generada localmente (`cumpleaneros.json`, ignorada en git).
- **Almacenamiento runtime privado (`storage/`)**: CSVs generados por formularios (`contactos.csv`, `postulaciones.csv`), adjuntos de CV (`storage/cv/`) y configuración de acceso (`usuarios_config.json`).
- **Herramientas offline (`tools/`)**: `generar_cumpleaneros.py` para construir `data/cumpleaneros.json` y procesar fotos desde `DATA.csv` + archivos BMP.

## Data flow

1. **Contenido público (catálogo, galería, FAQ)**: Navegador carga HTML → `assets/js/app.js` consume `data/contenido.json` y renderiza vistas y modales adjuntos a `document.body`.
2. **Noticias (`prensa.html`, `minimal.html`, `index.html`)**: Navegador solicita `api/noticias.php` (`?page=N` o `?id=N`) → consulta en tiempo real a `http://alcasa.com.ve:5001`; si falla o corre en modo estático sin PHP, usa respaldo local `data/noticias.json`.
3. **Formularios (Contacto y CV)**: `index.html` envía `POST` a `api/contacto.php` o `api/cv.php` → validación y sanitización vía `api/_lib.php` → escritura en `storage/contactos.csv` o `storage/postulaciones.csv` + `storage/cv/` (pre-cargando `data/*-semilla.csv` si es la primera escritura).
4. **Panel administrativo (`contactos.html`)**: Autenticación vía `api/prensa_admin.php` contra `storage/usuarios_config.json` (cuenta exclusiva `admin`) → lectura de bandejas y descarga de adjuntos vía `api/admin_datos.php`.
5. **Cumpleañeros (`sitio/Empresa/CA/index.html`)**: `assets/js/cumpleanos.js` lee `data/cumpleaneros.json` y fotos en `assets/img/cumpleaneros/`.

## Storage

- **Archivos JSON (`data/`)**: `contenido.json`, `noticias.json`, `cumpleaneros.json` (este último excluido de git).
- **Archivos CSV + adjuntos (`storage/`)**: `storage/contactos.csv`, `storage/postulaciones.csv`, `storage/cv/` (excluidos de git vía `.gitignore`).
- **Semillas (`data/`)**: `contactos-semilla.csv` y `postulaciones-semilla.csv` (sí versionadas).
- **Estado local en navegador**: Marcas locales de eliminación en `contactos.html` persistidas en `localStorage`.

## Boundaries

- **Acceso público vs. privado**: `web.config` (IIS) y `storage/.htaccess` (Apache) bloquean el acceso HTTP directo a `storage/` y a archivos `.csv`. Todo acceso a datos de contactos/CV debe pasar por `api/admin_datos.php` con sesión de `admin`.
- **Modo estático vs. PHP**: Sin PHP (`python3 -m http.server`), funcionan vistas públicas con respaldos JSON; formularios y panel administrativo requieren PHP.
- **Sin módulo de edición de prensa**: `redaccion.html` fue retirado; `prensa.html` y `minimal.html` son estrictamente de consulta pública.

## External integrations

- **Servidor de noticias CVG Alcasa**: `http://alcasa.com.ve:5001/` (consumido por `api/noticias.php`, páginas 1–72 y detalle por ID).
- **Mensajería institucional (enlace externo)**: `alcasa.com.ve:5002` (referenciado en menú Extranet).
- **Recursos frontend externos**: Tipografía *Inter* (Google Fonts), Font Awesome 6.4.0 (cdnjs) y `canvas-confetti@1.5.1` (jsDelivr, en tarjeta de cumpleañeros).
- **Compatibilidad futura y despliegue objetivo**: Preparado para migración/integración con WordPress; actualmente operado en el puerto `8070` con despliegue final previsto en el puerto `8080`.
