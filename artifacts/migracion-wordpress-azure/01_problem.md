# 01 — Problem Statement: Migración a WordPress + Microsoft Azure (`migracion-wordpress-azure`)

- **Fecha:** 2026-11-27
- **Ruta AIEF:** `full-flow` (impacto arquitectónico transversal, nuevo runtime CMS, migración de persistencia CSV/JSON a MySQL e infraestructura cloud).
- **Estado de código actual:** Portal funcional en HTML5/CSS3/JS vanilla + backend PHP plano (`api/`, `data/`, `storage/`) en la rama `copia`, sin tocar.

---

## 1. Objetivo

Migrar el portal institucional **CVG Alcasa v2 (`NuevaIntranet`)** desde su implementación estática/PHP plana hacia **WordPress** con una arquitectura limpia y mantenible, listo para:
1. Ejecutarse y probarse localmente en **Linux Ubuntu / Docker en el puerto `8080`**.
2. Desplegarse en producción sobre **Microsoft Azure**: **Azure App Service (Linux)** + **Azure Database for MySQL (Flexible Server)** (con soporte opcional para **Azure Blob Storage** para multimedia pesada y adjuntos privados).

---

## 2. Restricciones confirmadas por la usuaria

1. **No romper la versión actual:** Todo el código WordPress se construirá dentro de una carpeta dedicada **`wordpress/`** en el mismo repositorio (manteniendo intacta la versión HTML/PHP actual en raíz/`copia`).
2. **Separación estricta Tema vs. Plugin:**
   - **Tema a medida (`cvg-alcasa`)**: capa visual, plantillas de página, `header.php`, `footer.php` y encolado correcto de CSS/JS (`wp_enqueue_style`, `wp_enqueue_script`, `wp_localize_script`).
   - **Plugin funcional (`cvg-alcasa-core`)**: lógica de negocio, endpoints REST (`/wp-json/alcasa/v1/...`), tablas MySQL (`$wpdb`), gestión segura de CVs, proxy de noticias `:5001` con caché/fallback, panel administrativo nativo en `wp-admin` y módulo «Nuestros Cumpleañeros».
3. **Ejecución por fases:**
   - **Fase A:** Entorno local WordPress (`:8080` en Docker/Ubuntu) + **Tema visual completo** (`cvg-alcasa`).
   - **Fase B:** **Plugin funcional** (`cvg-alcasa-core`) con persistencia MySQL, formularios, noticias, panel admin y cumpleañeros.
   - **Fase C:** **Scripts y guía operativa para Microsoft Azure** (Azure CLI / App Service Linux / MySQL Flexible Server / Blob Storage / staging y cutover).
4. **Idioma y trazabilidad:** Todo en **español**; documentar cambios aprobados en `INFORME_DE_CAMBIOS.md`.

---

## 3. Inventario real del sistema actual (evidencia del repositorio)

| Área | Origen actual | Peso / volumen | Destino en WordPress |
| --- | --- | --- | --- |
| Páginas públicas | `index.html`, `productos.html`, `galeria.html`, `prensa.html`, `minimal.html`, `sitio/Empresa/CA/index.html` | 6 vistas + header/footer duplicados | Plantillas de tema (`front-page.php`, `page-*.php`) + `header.php` / `footer.php` únicos |
| Estilos y JS | `assets/css/main.css`, `assets/css/cumpleanos.css`, `assets/js/app.js`, `assets/js/cumpleanos.js` | Vanilla sin bundler | Encolado WP (`wp_enqueue_*`) + config dinámica inyectada (`window.ALCASA_WP`) sin rutas absolutas ni `:8070` |
| Backend formularios | `api/contacto.php`, `api/cv.php`, `api/_lib.php` | CSV en `storage/` + PDF/DOC/DOCX ≤ 10 MB en `storage/cv/` | REST `/wp-json/alcasa/v1/contacto` y `/cv` + tablas MySQL `$wpdb` + almacenamiento privado persistente (fuera de raíz web o Blob Storage) |
| Noticias `:5001` | `api/noticias.php`, `data/noticias.json` | Proxy curl hacia `http://alcasa.com.ve:5001` (páginas 1–72 + detalle) | REST `/wp-json/alcasa/v1/noticias` con `wp_remote_get()`, WordPress Transients (120 s) y respaldo automático `noticias.json` |
| Panel admin y auth | `contactos.html`, `api/admin_datos.php`, `api/prensa_admin.php`, `storage/usuarios_config.json` | Sesión PHP manual + contraseña por defecto en texto plano | Página en `wp-admin` + capacidades nativas (`manage_options`) + nonces WP REST (se elimina auth manual y contraseñas embebidas) |
| Datos catálogo/galería | `data/contenido.json` | 33 productos, 4 videos, 9 fotos Colada Continua, 15 fotos plantas, FAQ | Cargado por el plugin desde `data/contenido.json` (con opción de evolución a CPT/MySQL en fase posterior) |
| Cumpleañeros | `data/cumpleaneros.json` (no versionado) + `assets/img/cumpleaneros/` | 3.543 trabajadores, 3.355 retratos | Tabla MySQL / importador WP-CLI + carpeta de retratos (candidata a Blob Storage / volumen persistente) |
| Media pesada | `assets/img/` (**79 MB**) + `assets/media/` (**95 MB**) | **174 MB totales** (incluye 4 MP4, 2 PDF y 9 PNG originales) | Volumen compartido en local `:8080`; en Azure separar media pesada en almacenamiento persistente / **Azure Blob Storage** |

---

## 4. Incógnitas y riesgos identificados

1. **Conectividad a `alcasa.com.ve:5001` desde Azure (`🔴 HIGH`):** Aún no se ha verificado si `:5001` es alcanzable desde red pública de Azure o solo desde intranet. Mitigación: fallback automático a `noticias.json` + endpoint/script de diagnóstico de red.
2. **Persistencia de archivos en Azure App Service (`🔴 HIGH`):** Los CVs subidos (`storage/cv/`) no pueden guardarse en rutas efímeras ni accesibles públicamente por HTTP. Mitigación: guardar bajo directorio privado no público (`/home/site/alcasa-private/cv/` o Azure Blob Storage privado) y servir descargas solo vía endpoint REST autenticado con `manage_options`.
3. **Peso de 174 MB de media (`🟡 MEDIUM`):** Duplicar `assets/img/` y `assets/media/` dentro de `wordpress/` duplicaría el peso del repositorio. Mitigación: en desarrollo local (`docker-compose.yml`), montar los assets existentes como volumen de solo lectura (o sincronización selectiva sin duplicar los 9 PNG originales de 26 MB) y documentar su publicación a Blob Storage / `wp-content/uploads` en Azure.
4. **Datos personales (`🟡 MEDIUM`):** `data/cumpleaneros.json`, `storage/*.csv` y `storage/cv/` siguen excluidos de Git (`.gitignore`).

---

## Handoff: understand

- **Status:** complete
- **Produced:** `artifacts/migracion-wordpress-azure/01_problem.md`
- **Decisions made:**
  - Construir la migración dentro de `wordpress/` preservando intacta la versión HTML/PHP actual en `copia`.
  - Adoptar arquitectura Layered de WordPress (Tema `cvg-alcasa` + Plugin `cvg-alcasa-core`) sobre Azure App Service (Linux) + MySQL Flexible Server, con pruebas locales en Docker/Ubuntu `:8080`.
  - Ejecutar en 3 fases incrementales (A: Base + Tema, B: Plugin + MySQL, C: Despliegue Azure).
- **Risks identified:** Conectividad `:5001` desde nube pública, persistencia privada de CVs en Azure, tamaño de 174 MB de media en Git/App Service.
- **Open questions:** Ninguna bloqueante para `propose` (la conectividad `:5001` se verifica con herramienta diagnóstica en Fase B/C).
- **Next phase needs:** Leer `01_problem.md` para definir estructura concreta de `wordpress/`, contratos del tema/plugin y estrategia de media en `02_proposal.md`.
