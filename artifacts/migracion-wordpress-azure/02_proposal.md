# 02 — Propuesta Arquitectónica: Migración WordPress + Azure (`migracion-wordpress-azure`)

- **Fecha:** 2026-11-27
- **Arquitectura elegida (confirmada por la usuaria):** **WordPress Layered (Tema a medida + Plugin funcional)** sobre **Azure App Service (Linux) + Azure Database for MySQL (Flexible Server)**, con entorno local reproducible en **Docker / Linux Ubuntu en puerto `8080`**.
- **Evaluación (`03_architecture.md`):** De acuerdo al 100 % — la separación Tema (presentación) vs. Plugin (lógica/API/persistencia) evita acoplar formularios, datos y seguridad a la capa visual y elimina la deuda de duplicación de header/auth manual.

---

## 1. Estructura propuesta bajo `wordpress/` (sin tocar la versión actual)

```text
wordpress/
├── docker-compose.yml                  # Entorno local reproducible en http://localhost:8080 (WordPress + MySQL 8 + WP-CLI)
├── .env.example                        # Variables de entorno (DB, WP_HOME=http://localhost:8080, ALCASA_NEWS_URL, SMTP)
├── scripts/
│   ├── setup-local.sh                  # Inicializa WP local (:8080), activa tema/plugin, crea las 6 páginas y permalinks
│   ├── check-network.sh                # Verifica conectividad real hacia http://alcasa.com.ve:5001 y :8080
│   └── package-release.sh              # Empaqueta ZIPs limpios del tema y plugin listos para deploy en Azure
├── deploy/
│   ├── azure-provision.sh              # Comandos Azure CLI (Resource Group, MySQL Flexible Server, App Service Linux, App Settings)
│   ├── ubuntu-8080.md                  # Guía de comandos para correr en Linux Ubuntu en el puerto 8080 (Docker o Apache2)
│   └── AZURE_MIGRATION_RUNBOOK.md      # Runbook paso a paso: provisión, staging slot, migración de datos, Blob Storage y cutover
└── wp-content/
    ├── themes/
    │   └── cvg-alcasa/                 # FASE A — Tema visual a medida
    │       ├── style.css               # Cabecera oficial del tema WordPress
    │       ├── functions.php           # Soporte tema + wp_enqueue_style/script + wp_localize_script (cero lógica de negocio)
    │       ├── header.php              # Cabecera única institucional (reemplaza duplicación index.html / app.js)
    │       ├── footer.php              # Footer único + botón WhatsApp flotante
    │       ├── front-page.php          # Página Principal (Inicio, Empresa con mascota fija, Productos, Galería Coverflow, OAC, Contacto)
    │       ├── page-productos.php      # Catálogo Oficial (33 productos + modal Ficha Técnica)
    │       ├── page-galeria.php        # Galería Multimedia (Videos + Colada Continua + Fotos + Lightbox 1:1)
    │       ├── page-prensa.php         # Sala de Prensa "Pulso Industrial CVG Alcasa"
    │       ├── page-periodico.php      # Periódico Digital CVG Alcasa (consulta pública)
    │       ├── page-cumpleaneros.php   # Módulo "Nuestros Cumpleañeros"
    │       ├── index.php               # Fallback obligatorio de WordPress
    │       └── assets/                 # CSS/JS adaptados al encolado de WordPress (resuelve rutas vía ALCASA_WP)
    └── plugins/
        └── cvg-alcasa-core/            # FASE B — Plugin funcional (lógica, datos y seguridad)
            ├── cvg-alcasa-core.php     # Bootstrap, hooks de activación (dbDelta) y registro de módulos
            └── includes/
                ├── class-db.php        # Tablas MySQL: wp_alcasa_contactos, wp_alcasa_postulaciones (+ importador semilla)
                ├── class-rest-api.php  # Endpoints /wp-json/alcasa/v1/{contacto,cv,noticias,contenido,cumpleaneros,health}
                ├── class-news-proxy.php# Consulta alcasa.com.ve:5001 vía wp_remote_get() + Transients + fallback noticias.json
                ├── class-cv-storage.php# Almacenamiento privado de CVs (directorio no público / adaptador Azure Blob) + validación MIME
                └── class-admin-page.php# Panel unificado en wp-admin (Contactos + Postulaciones + descarga segura de CV)
```

---

## 2. Alternativas evaluadas y trade-offs

### Gestión de los 174 MB de media (`assets/img` + `assets/media`)
- **Opción 1 (Recomendada): Referencia montada en local + desacople en Azure.**
  - En `docker-compose.yml` local, montamos `../assets/img`, `../assets/media` y `../data` como volúmenes de solo lectura dentro del contenedor (`wp-content/themes/cvg-alcasa/media-shared/` o `/assets/`), evitando duplicar 174 MB en Git.
  - En producción Azure, el tema resuelve la URL base de media mediante una constante/variable de entorno `ALCASA_MEDIA_BASE_URL` (puede apuntar a la carpeta del App Service o directo a un contenedor de **Azure Blob Storage / Front Door** sin tocar una sola plantilla).
  - *Pros:* Repo ligero, cero duplicación, transición instantánea a Blob Storage en Azure.
  - *Contras:* Requiere subir los archivos de `assets/img` y `assets/media` (excluyendo los 9 PNG de 26 MB sin optimizar) como paso explícito del deploy.
- **Opción 2: Copiar todos los 174 MB dentro de `wordpress/wp-content/themes/cvg-alcasa/assets/`.**
  - *Descartada:* Duplica el peso del repositorio (~350 MB), ralentiza Git y dificulta el despliegue en Azure App Service.

### Persistencia de Contactos y Postulaciones (CV)
- **Opción 1 (Recomendada): Tablas MySQL dedicadas (`wp_alcasa_contactos`, `wp_alcasa_postulaciones`) vía `$wpdb` + `dbDelta()` + archivos CV en carpeta privada fuera de `wwwroot` (o Blob Storage).**
  - *Pros:* Consultas rápidas, sanitización nativa (`$wpdb->prepare()`), compatible con Azure MySQL Flexible Server, cero exposición de `.csv`, respaldos automáticos gestionados por Azure.
  - *Contras:* Requiere un pequeño script de activación de esquema (`class-db.php`), totalmente estándar en WordPress.
- **Opción 2: Conservar archivos CSV en `storage/`.**
  - *Descartada:* Frágil ante concurrencia, arriesgado en el filesystem de App Service y desaprovecha MySQL Flexible Server.

---

## 3. Plan de ejecución por fases (con entregables verificables)

| Fase | Alcance exacto | Criterio de salida (verificación) |
| --- | --- | --- |
| **Fase A — Base WP + Tema visual (`cvg-alcasa`)** | `docker-compose.yml` (`:8080`), `.env.example`, `scripts/setup-local.sh` y tema completo `cvg-alcasa` (`header.php`, `footer.php`, `functions.php`, `front-page.php`, `page-productos.php`, `page-galeria.php`, `page-prensa.php`, `page-periodico.php`, `page-cumpleaneros.php`) con `wp_enqueue_*` y `ALCASA_WP` (sin rutas hardcodeadas). | Lint PHP (`php -l`) en todas las plantillas, `node --check` en JS adaptado, estructura WP válida y comprobación de carga en `:8080` (si Docker está disponible) o verificación estática/PHP CLI completa. |
| **Fase B — Plugin funcional (`cvg-alcasa-core`)** | Esquema MySQL (`$wpdb`), endpoints REST `/wp-json/alcasa/v1/*` (contacto, CV con validación MIME/10 MB y descarga protegida, noticias `:5001` con Transients + fallback, cumpleañeros, health check) y panel unificado en `wp-admin` (reemplazando `contactos.html` y `usuarios_config.json`). | `php -l` en todas las clases del plugin, pruebas de validación/sanitización, verificación de nonces/permisos (`manage_options`) y cero credenciales embebidas. |
| **Fase C — Despliegue Azure + Ubuntu `:8080`** | `deploy/azure-provision.sh` (Azure CLI parametrizado), `deploy/ubuntu-8080.md`, `deploy/AZURE_MIGRATION_RUNBOOK.md`, `scripts/check-network.sh` y `scripts/package-release.sh`. | Validación sintáctica `bash -n` de todos los scripts, revisión de seguridad (cero secretos en repo) y checklist de staging/cutover listo para ejecutar. |

---

## Handoff: propose

- **Status:** complete (en espera de validación de la usuaria — STOP gate de `propose`)
- **Produced:** `artifacts/migracion-wordpress-azure/02_proposal.md` y `artifacts/migracion-wordpress-azure/progress.md`
- **Decisions made:**
  - Usar volúmenes compartidos en local + `ALCASA_MEDIA_BASE_URL` para no duplicar 174 MB de media en Git y habilitar Azure Blob Storage sin cambios de código.
  - Migrar Contactos y Postulaciones a tablas MySQL dedicadas (`$wpdb` + `dbDelta()`) y panel nativo en `wp-admin` con roles/nonces de WordPress.
  - Exponer endpoints en `/wp-json/alcasa/v1/*` manteniendo compatibilidad limpia con el frontend vanilla actual (`app.js` / `cumpleanos.js`).
- **Risks identified:** Si el entorno local de Pham no tiene Docker instalado, `ubuntu-8080.md` cubrirá también el modo Apache2/PHP nativo en `:8080`.
- **Open questions:** Confirmación de la usuaria para aprobar esta propuesta y arrancar **Fase A (Base WordPress `:8080` + Tema `cvg-alcasa`)**.
- **Next phase needs:** Aprobación de `02_proposal.md` → generar `03_04_spec_design.md` para Fase A e implementar el tema + entorno local `:8080`.
