# Informe Detallado de Cambios — Portal CVG Alcasa v2 (Rama `copia`)

## 1. Resumen Ejecutivo
Se consolidó el **Portal Institucional v2 de CVG Aluminio del Caroní, S.A. (CVG Alcasa)** en la rama `copia`, integrando una experiencia interactiva moderna (ventanas emergentes flotantes para fichas técnicas, noticias, videos y fotografías; barra de navegación inteligente que se oculta al deslizar; galería multimedia con paneles dashboard blancos y serie fotográfica dedicada de **Colada Continua**; y consulta paginada de noticias conectada al servidor `:5001` en `prensa.html` y `minimal.html`), el módulo **«Nuestros Cumpleañeros»** con las fotos reales del personal (silueta por género cuando no hay retrato y tarjeta de felicitación ampliada), y el **Panel Unificado de Contactos Comerciales y Postulaciones (CV)** (`/contactos.html`) para el Administrador General (`admin`).

---

## 2. Estructura Actual del Proyecto
```text
/
├── index.html                    # Portal principal institucional (mascota fija en Empresa, carrusel Coverflow de 24 fotos y bandas OAC/Contacto)
├── productos.html                # Catálogo Oficial 2025 completo (33 productos con Ficha Técnica flotante)
├── galeria.html                  # Galería Multimedia dedicada (Videos + Serie Colada Continua + Fotografías clasificadas)
├── prensa.html                   # Sala de Prensa "Pulso Industrial CVG Alcasa" (Paginación :5001 + Modal de vista previa)
├── minimal.html                  # Periódico Digital CVG Alcasa (visualización pública de noticias con el diseño de la intranet)
├── contactos.html                # Panel unificado de Contactos Comerciales y Postulaciones (CV) para el Administrador General
├── sitio/Empresa/CA/index.html   # Página «Nuestros Cumpleañeros» (filtro día/mes, tarjetas con silueta y plantilla)
├── tools/generar_cumpleaneros.py # Genera data/cumpleaneros.json y las fotos desde DATA.csv + BMP
├── favicon.ico                   # Favicon multirresolución con el logo metálico de CVG Alcasa
├── INFORME_DE_CAMBIOS.md         # Documentación técnica detallada de cambios
├── MANUAL_DE_ADMINISTRADOR.md    # Manual técnico y operativo para Sistemas / TI (PHP, WordPress, Ubuntu :8080 y Azure)
├── MANUAL_DE_USUARIO.md          # Manual funcional completo para visitantes, clientes, postulantes y trabajadores
├── README.md                     # Guía de inicio rápido (HTML/PHP, Ubuntu :8080 y Microsoft Azure)
├── wordpress/                    # Paquete completo de migración a WordPress + Ubuntu :8080 + Microsoft Azure
│   ├── docker-compose.yml        # Entorno reproducible WordPress PHP 8.2 + MySQL 8 en puerto 8080
│   ├── scripts/                  # Scripts de 1 comando (install-ubuntu-8080, update-ubuntu-8080, deploy-azure, package-release, check-network)
│   ├── deploy/                   # Provisión Azure CLI (azure-provision.sh), azure.env.example y runbooks operativos
│   └── wp-content/
│       ├── themes/cvg-alcasa/    # Tema WordPress a medida (presentación, 6 plantillas y encolado wp_enqueue_*)
│       └── plugins/cvg-alcasa-core/ # Plugin funcional (MySQL $wpdb, REST /wp-json/alcasa/v1/*, CVs privados, proxy :5001, wp-admin)
├── web.config                    # Reglas de seguridad para IIS
├── .gitignore                    # Exclusión de datos personales generados (storage/*.csv, storage/cv/)
├── api/                          # Backend modular en PHP
│   ├── _lib.php                  # Utilidades compartidas (sanitización CSV, JSON/FormData, semillas, correo)
│   ├── admin_datos.php           # API para el Administrador General: contactos, postulaciones y descarga de CV
│   ├── contacto.php              # Recepción de formulario de contacto comercial (storage/contactos.csv)
│   ├── cv.php                    # Recepción de Síntesis Curricular (PDF/DOC/DOCX) y registro en storage/postulaciones.csv
│   ├── noticias.php              # Feed paginado (?page=N) y detalle individual (?id=N) desde http://alcasa.com.ve:5001
│   └── prensa_admin.php          # Servicio backend de sesión y cuentas autorizadas del panel administrativo
├── assets/
│   ├── css/
│   │   ├── cumpleanos.css        # Estilos de las fichas de cumpleañeros (reutiliza variables de main.css)
│   │   └── main.css              # Sistema de diseño corporativo, paneles dashboard de galería y modales de alto contraste
│   ├── js/
│   │   ├── cumpleanos.js         # Renderiza las fichas desde data/cumpleaneros.json
│   │   └── app.js                # Motor interactivo del portal (catálogo, galería, lightbox, noticias, formularios, header)
│   ├── img/
│   │   ├── galeria/
│   │   │   ├── colada-continua/  # 9 fotografías originales (1080×1350) + thumbs/ (miniaturas 600×750)
│   │   │   └── ...               # Fotografías de plantas y previsualizaciones animadas de videos
│   │   ├── cumpleaneros/         # Retratos reales del personal y siluetas por género
│   │   ├── productos/            # 9 fotografías recortadas de producto terminado (*-ficha.jpg)
│   │   └── ...                   # Logos institucionales, mascota institucional, favicon.png, noticias y 33 productos
│   └── media/
│       ├── videos/               # Videos institucionales completos en MP4 (Laminación, Fundición, Extrusión, Ayudas Técnicas)
│       └── ...                   # Catálogos PDF oficiales (2023 y 2025)
├── data/
│   ├── contactos-semilla.csv     # Semilla versionada de la bandeja de contactos (8 registros del servidor vivo alcasa.com.ve)
│   ├── postulaciones-semilla.csv # Semilla versionada de la bandeja de postulaciones de CV (encabezados)
│   ├── cumpleaneros.json         # Cumpleañeros (3.543 trabajadores, generado desde DATA.csv)
│   ├── contenido.json            # Datos institucionales, 33 productos, galería de videos, Colada Continua, fotos y FAQ
│   └── noticias.json             # Respaldo local con las noticias más recientes del servidor :5001
└── storage/
    ├── .htaccess                 # Bloqueo de acceso web directo a archivos privados
    └── usuarios_config.json      # Configuración de la cuenta del Administrador General (admin)
```

---

## 3. Detalle de Cambios Implementados

### 3.1. Ventanas Emergentes Flotantes Centradas y Botones de Alto Contraste (`assets/js/app.js`, `assets/css/main.css`, `index.html`, `productos.html`, `prensa.html`, `galeria.html`)
- **Posicionamiento fijo real en pantalla (`document.body`):**
  - Se corrigió el desplazamiento de ventanas emergentes dentro de secciones con `transform: translateY(0)` (`.fold-reveal`), adjuntando `#productFichaPanel`, `#videoPlayerPanel`, `#galeriaLightboxModal` y `#noticiaDetailPanel` directamente a `document.body` con `.ficha-modal-backdrop` (`position: fixed !important; inset: 0; width: 100vw; height: 100vh; z-index: 99999`).
- **Ficha Técnica de Productos en Ventana Flotante (`#productFichaPanel`):**
  - Muestra imagen del producto, código de catálogo, categoría, aleaciones y temples disponibles, dimensiones/especificaciones, aplicaciones industriales, barra de composición química y acciones directas.
- **Vista Previa de Noticias en Ventana Flotante (`#noticiaDetailPanel`):**
  - Tanto en `index.html` como en `prensa.html`, al hacer clic en cualquier tarjeta de noticia o en **Vista rápida**, se abre una ventana emergente centrada (`.noticia-modal-dialog`) con fotografía o galería interactiva, categoría, fecha, resumen, cuerpo completo y enlace a la publicación oficial.
- **Contraste de Botones Mejorado:**
  - Se definieron clases de alto contraste cromático para botones primarios, secundarios, de cierre y acciones sobre fondos claros y oscuros.

### 3.2. Barra de Navegación Inteligente y Visibilidad Permanente de Logos (`assets/js/app.js`, `assets/css/main.css`)
- **Ocultamiento suave al deslizar:** En `initStickyHeader()`, la barra superior (`#site-header`) se oculta suavemente al desplazarse hacia abajo y reaparece de inmediato al subir o volver al inicio.
- **3 Logos Institucionales Siempre Visibles:** Los emblemas oficiales (`logo-institucional.png`, `logo-cvg.png` y `logo-alcasa.png`) se mantienen siempre visibles y nítidos en la cabecera.
- **Navegación Directa a Galería:** El enlace **Galería** del menú principal dirige a `/galeria.html`.

### 3.3. Sala de Prensa Pública Conectada a `http://alcasa.com.ve:5001/?page=1` (`prensa.html`, `api/noticias.php`, `data/noticias.json`)
- **Vista Pública de Noticias:** `prensa.html` presenta únicamente la consulta pública de noticias oficiales sin elementos administrativos.
- **Conexión y Paginación con el Servidor `:5001`:**
  - `api/noticias.php` acepta `?page=N` (páginas 1 a 72), consulta en tiempo real `http://alcasa.com.ve:5001/?page=N`, extrae titulares, fechas, enlaces, resúmenes e imágenes y cuenta con respaldo automático en `data/noticias.json`.
  - `prensa.html` incorpora controles de paginación (`#prensaPaginationBar`) para recorrer el archivo histórico.

### 3.4. Galería Multimedia Institucional y Página Dedicada (`index.html`, `galeria.html`, `data/contenido.json`)
- **Depuración de Tarjetas:** Se eliminaron los ítems `"CVG Alcasa Hoy — Hitos y Logros Productivos"` e `"Integración de Empresas Tuteladas de la CVG"`.
- **Videos Institucionales de Procesos:** Se integraron 4 videos completos en `assets/media/videos/` (*Planta de Laminación en Frío y Caliente*, *Planta de Fundición y Hornos de Fusión*, *Planta de Extrusión y Prensas de Perfilería* y *Taller Soberano de Ayudas Técnicas*) con previsualización animada y reproductor emergente.
- **Página `/galeria.html`:** Centraliza los videos institucionales, la serie fotográfica de Colada Continua y el registro fotográfico clasificado de las plantas y compromiso social con visor Lightbox.

### 3.5. Limpieza de Imágenes y Panel Independiente (`contactos.html`, `assets/css/main.css`)
- **Cabecera Independiente en `contactos.html`:** El panel administrativo cuenta con barra superior azul propia (`.adm-topbar`), separada del menú público del portal.
- **Eliminación de Líneas Cuadriculadas sobre Imágenes:** Se eliminaron los fondos CSS `repeating-linear-gradient` en contenedores de imágenes y tarjetas para evitar tramas durante la carga o visualización.

### 3.6. Paleta Azul Institucional y Acento Acero (`assets/css/main.css`, todas las páginas HTML y `assets/js/app.js`)
- **Paleta Azul Institucional:** Basada en el portal corporativo:
  - Azul principal: `#367EC6` (`--alcasa-blue` / `--alcoa-blue`).
  - Azul oscuro: `#236EB8` (`--alcasa-blue-dark`).
  - Azul claro de apoyo: `#5B9BD5` (`--alcasa-light-blue`).
  - Azul profundo complementario: `#054A91` y `#002285`.
- **Variable de Acento Acero (inspirada en el logo metálico de CVG Alcasa):** `--alcasa-accent: #4F6B80`, `--alcasa-accent-hover: #3F5668` y `--alcasa-accent-light: #C7D1DA` (reemplazando el naranja anterior en variables, gradientes y estilos).
- **Ventanas Flotantes en Tema Claro:** Fondo blanco del diálogo, cabecera con degradado azul (`#054A91 → #236EB8 → #367EC6`), acentos en acero claro y botones con alto contraste.

### 3.7. Página «Nuestros Cumpleañeros» (`sitio/Empresa/CA/index.html`, `data/cumpleaneros.json`, `assets/js/cumpleanos.js`, `assets/css/cumpleanos.css`, `tools/generar_cumpleaneros.py`)
- **Integración con la estructura actual:** Reescrita con `#site-header`, `#site-footer`, `main.css` compartido y `content-wrapper`, conservando el cuadro de felicitación, confeti (`canvas-confetti`), filtro día/mes y descarga de la tarjeta en PNG (810×1440) o PDF.
- **Base de datos y fotografías:** 3.543 trabajadores en `data/cumpleaneros.json`, con 3.355 retratos reales en `assets/img/cumpleaneros/` y siluetas por género (`silueta_masculina.png` / `silueta_femenina.png`) para los 188 trabajadores sin foto.
- **Depuración de imágenes vacías y ampliación de plantilla:** Se eliminaron 67 imágenes con «X» provenientes del respaldo antiguo, se ajustó `tools/generar_cumpleaneros.py` para filtrarlas automáticamente y se amplió la vista emergente de la plantilla a 480 px manteniendo la proporción 9:16.

### 3.8. Menú «Extranet» (`assets/js/app.js`, `index.html`)
- Alineado con la estructura corporativa en ambos puntos de renderizado (header estático de `index.html` y header inyectado por `assets/js/app.js`): 1) Consulta clave ARI · 2) Nuestros Cumpleañeros (`/sitio/Empresa/CA/index.html`) · 3) Acceso a la mensajería institucional (`alcasa.com.ve:5002`) · 4) Panel de Contactos (`/contactos.html`).

### 3.9. Panel Unificado de Contactos Comerciales y Postulaciones de CV (`contactos.html`, `api/contacto.php`, `api/cv.php`, `api/admin_datos.php`, `api/_lib.php`, `data/*-semilla.csv`)
- **Módulo unificado para el Administrador General (`admin`):** `contactos.html` concentra en una sola vista con pestañas conmutables tanto **Contactos Comerciales** (`storage/contactos.csv`) como **Postulaciones de CV / Empleo** (`storage/postulaciones.csv` + adjuntos en `storage/cv/`).
- **Gestión exclusiva de `admin`:** Se retiraron las cuentas adicionales (`comercializacion`, `talento` y `comunicacion`) de `storage/usuarios_config.json`, `api/prensa_admin.php` y `api/admin_datos.php`, así como todo enlace o referencia a Redacción dentro del panel.
- **Bandeja de Contactos Comerciales:** Filtros por búsqueda e intereses fijos (*Cotización, Fundición, Laminación, Extrusión, Comercialización, Catálogo de productos, Otro*), tarjetas con acciones **Ver · WA · Copiar · Eliminar** (marca local persistida en `localStorage`) y modal de detalle.
- **Bandeja de Postulaciones de CV / Empleo:** Conectada de extremo a extremo con el formulario *Envía tu Síntesis Curricular (CV)* de `index.html` vía `api/cv.php` (admite PDF, DOC y DOCX hasta 10 MB con validación de tamaño, extensión y tipo MIME). Filtros por búsqueda y las 7 áreas de postulación, tarjetas con acciones **Ver · WA · Copiar · CV** (descarga directa del archivo adjunto vía `api/admin_datos.php?tipo=descargar_cv`) y modal de detalle.
- **Semillas versionadas (`data/contactos-semilla.csv` y `data/postulaciones-semilla.csv`):** `leerCsvDeFuente()` sirve las semillas en instalaciones limpias y `csv_append()` en `api/_lib.php` las pre-copia al crearse `storage/*.csv` por primera vez, conservando los 8 registros históricos iniciales de contactos.

### 3.10. Periódico Digital de Consulta Pública y Retiro de Redacción (`minimal.html`, `api/noticias.php`)
- **Retiro del módulo de edición:** Se eliminó `redaccion.html` del proyecto junto con todas las referencias, botones y redirecciones asociadas en `minimal.html` y `contactos.html`.
- **Periódico Digital (`minimal.html`) solo para visualización de noticias con el nuevo diseño corporativo:**
  - Mantiene íntegramente el estilo configurado con `main.css`, *Inter* y Font Awesome: franja superior degradada (`.pd-top`), cabecera editorial blanca con logo y «Edición N° 001» (`.pd-cabecera`), barra de navegación simplificada (**Inicio · Portal**), tarjeta de filtros (búsqueda por texto, fecha, mes y año), paginación en píldoras (`1` a `72`), cuadrícula de tarjetas con borde azul e insignia acero, y modales legales (*Aviso Legal*, *Política de Privacidad*, *Contacto*).
  - **Vista individual de noticia (`?noticia=ID` + `api/noticias.php?id=N`):** Muestra titular, metadatos, botones para compartir, imagen principal con opciones **Ver** / **Descargar**, cuerpo completo del comunicado y navegación de retorno con soporte `pushState`/`popstate`.

### 3.11. Serie Fotográfica «Línea de Colada Continua», Doble Resolución y Paneles Dashboard en Galería (`assets/img/galeria/colada-continua/`, `galeria.html`, `index.html`, `data/contenido.json`, `assets/js/app.js`, `assets/css/main.css`)
- **Integración de 9 fotografías de Colada Continua en doble resolución:**
  - **Originales intactos (`1080 × 1350 px`, proporción 4:5)** almacenados en `assets/img/galeria/colada-continua/colada-continua-01.jpg` a `09.jpg` para el visor Lightbox y la vista en imagen completa.
  - **Miniaturas optimizadas (`600 × 750 px`, proporción 4:5)** generadas en `assets/img/galeria/colada-continua/thumbs/` para carga rápida y nitidez en tarjetas sin recorte (`aspect-ratio: 4 / 5`, `width="600" height="750"`).
- **Ubicación en el portal:**
  - En **`galeria.html`**: nueva sección **«Línea de Colada Continua en Operación»** (`#galeriaColadaSection`) en grilla simétrica **3×3** ordenada según la secuencia del proceso productivo (alimentación de aluminio líquido, solidificación en rodillos, inspección superficial, avance de banda, estación de cizalla, consola de mando, vista panorámica, bobinado industrial y clase trabajadora) y acceso rápido desde el encabezado.
  - En **`index.html#galeria`**: vitrina destacada **«Línea de Colada Continua en Acción»** (4 fotografías en 4 columnas en escritorio / 2×2 en móvil) conectada al visor Lightbox para recorrer las 9 fotografías completas y saltar a `/galeria.html#galeriaColadaSection`.
- **Visor Lightbox mejorado y corrección de fotografías clasificadas:**
  - Escenario ampliado (`max-height: 74vh`) sobre fondo oscuro de alto contraste (`#0b1628`), tira de miniaturas navegable (`#lightboxThumbs`), navegación con teclado (`←`, `→`, `Esc`) y botón **Ver Imagen Completa**.
  - Se corrigió la lectura de imágenes en `initPaginaGaleria()` (`f.imagen || f.img` y `f.thumb`), restaurando la visualización de las 15 fotografías clasificadas definidas en `data/contenido.json`.
- **Paneles Dashboard Blancos y Redacción Institucional:**
  - Los encabezados y descripciones de las secciones de galería tanto en `galeria.html` (Videos, Colada Continua y Fotografías Clasificadas) como en `index.html#galeria` (Galería de Procesos y Colada Continua) fueron unificados en tarjetas dashboard blancas (`.galeria-dashboard-header`) con franja superior azul corporativo, tipografía de alto contraste (`#334155` / `#0f2942`) y proporciones equilibradas.
  - Se estilizó `.industrial-stats-grid` en una fila de 4 columnas en el panel superior de `galeria.html` y se limpió todo el texto de galería para mantener un lenguaje 100 % institucional de CVG Alcasa.
  - Versiones de caché actualizadas a `main.css?v=2026w` y `app.js?v=2026y`.

### 3.12. Mejoras en Página Principal, Mascota Fija en Empresa y Carrusel Coverflow (`index.html`, `assets/js/app.js`, `assets/css/main.css`)
- **Menú superior y navegación directa a Contacto:**
  - Se retiró la opción «Descargar Catálogo» únicamente del menú desplegable de **Productos** (conservando la descarga en el cuerpo de la página) y se renombraron las líneas del menú a **Productos de Fundición**, **Productos de Extrusión** y **Productos de Laminación**.
  - El botón **Contacto** dirige directamente a la sección **Contáctanos Directamente** (`/index.html#contacto-directo`) desde cualquier página del portal, con ajuste de desplazamiento suave (`behavior: 'instant'` por frame RAF) y eliminación de la línea blanca inferior en el header al desplazarse (`scrollY > 90`).
- **Diferenciación visual de OAC y Contáctanos Directamente:**
  - Ambas bandas fueron separadas fuera de `<footer>`: **Sistema de Atención al Ciudadano (OAC)** (`#oac-ciudadano`) con identidad de banda azul institucional y **Contáctanos Directamente** (`#contacto-directo`) sobre fondo claro con tarjeta blanca elevada y panel lateral de canales con íconos corregidos.
- **Mascota institucional siempre visible en «Más que una simple empresa»:**
  - Se reubicó `.welcome-mascot` (`assets/img/mascota-alcasa.png`) fuera de la pestaña 1 (`#tab-quienes-somos`) hacia una columna lateral fija a la derecha (`.empresa-body-layout`, `minmax(0, 1fr) 235px`, centrado vertical), manteniéndola visible al alternar entre las 4 pestañas (*¿Quiénes somos?*, *Misión y Visión*, *Nuestros Valores* y *Pilares de Gestión*) sin comprimir los textos.
  - Se ajustó `.empresa-body-layout .valores-grid` en grilla simétrica **2×2** (evitando filas desbalanceadas de 3 + 1) y apilado responsive limpio en `≤ 992px` y `≤ 600px`.
- **Carrusel Coverflow 3D de 24 fotografías y limpieza de controles:**
  - Se integró el carrusel Coverflow (`#homeGaleriaCoverflow`) con las 24 fotografías institucionales (15 clasificadas + 9 de Colada Continua, excluyendo videos), avance automático cada 7 s, pausa en hover, flechas SVG inline y barra de progreso centrada.
  - Se eliminó la opción/botón **«Ampliar fotografía»** (`#homeGaleriaExpandBtn`) del pie del carrusel junto con su manejador en `assets/js/app.js` y sus estilos `.galeria-coverflow-expand-btn` en `assets/css/main.css` (manteniendo el clic directo sobre la foto central para abrir el visor Lightbox).

### 3.13. Catálogo de 33 Productos, 9 Fotografías Recortadas y Tarjetas Compactas (`data/contenido.json`, `productos.html`, `index.html`, `assets/img/productos/*-ficha.jpg`, `assets/js/app.js`, `assets/css/main.css`)
- **Ampliación del catálogo oficial a 33 productos:** Se incorporó el producto **#33 Rollo Cinta** dentro de **Productos de Laminación** (distribución actualizada: 2 de Fundición, 24 de Extrusión y 7 de Laminación) y se actualizaron los contadores y etiquetas de filtros en `productos.html`.
- **Fotografías recortadas de producto terminado:** Se integraron 9 imágenes optimizadas (`assets/img/productos/*-ficha.jpg`, con `object-fit: contain`) recortadas para mostrar únicamente el producto terminado sin logos ni textos superpuestos.
- **Tarjetas compactas:** Altura uniforme de imagen (`158 px`), resumen en 2 líneas, chips compactos de códigos y grilla `minmax(280px, 1fr)`, conservando la tabla técnica completa dentro del modal de Ficha Técnica.

### 3.14. Galería Compacta y Visor Lightbox en Resolución Original 1:1 (`galeria.html`, `assets/js/app.js`, `assets/css/main.css`)
- **Tarjetas horizontales compactas:** Ajuste de la cuadrícula fotográfica en `galeria.html` a tarjetas horizontales compactas (4 columnas en escritorio) para mejorar densidad visual y legibilidad.
- **Visor Lightbox con zoom nativo 1:1:** Se añadieron flechas SVG inline, insignia de dimensiones (`#lightboxResBadge`), botón **Ver 1:1 (Resolución Original)** (`#lightboxNativeZoomBtn`) y enlace **Abrir Original**.
- **Versiones de caché actuales:** `main.css?v=2026z5` y `app.js?v=2026z6` en `index.html` (`main.css?v=2026z3` y `app.js?v=2026z5` en `galeria.html` y `productos.html`).

### 3.15. Paquete Completo de Migración a WordPress, Linux Ubuntu (`:8080`) y Microsoft Azure (`wordpress/`)
Se implementó la arquitectura completa de migración en una carpeta dedicada `wordpress/` sin alterar la versión HTML/PHP operativa en la raíz:
- **Fase A — Base WordPress (`:8080`) y Tema a Medida (`wordpress/wp-content/themes/cvg-alcasa/`):**
  - Entorno reproducible en `wordpress/docker-compose.yml` (WordPress PHP 8.2 Apache + MySQL 8 + WP-CLI) montando `assets/img`, `assets/media` y `data` como volúmenes de solo lectura para no duplicar los 174 MB de media en Git, más `config/uploads.ini` (`12M`/`25M`) y `scripts/setup-local.sh`.
  - Tema `cvg-alcasa` con `header.php` y `footer.php` únicos, `functions.php` (exclusivamente encolado `wp_enqueue_*` con `filemtime()`, `wp_localize_script` inyectando `window.ALCASA_WP` y helpers portables `cvg_alcasa_media_url()` / `cvg_alcasa_page_url()` compatibles con **Azure Blob Storage**) y las 6 plantillas (`front-page.php`, `page-productos.php`, `page-galeria.php`, `page-prensa.php`, `page-periodico.php`, `page-cumpleaneros.php`).
  - Assets adaptados (`assets/css/{main,cumpleanos,periodico}.css` y `assets/js/{app,cumpleanos,periodico}.js`) sin rutas hardcodeadas a `/assets/`, `:8070` o `*.html`.
- **Fase B — Plugin Funcional (`wordpress/wp-content/plugins/cvg-alcasa-core/`):**
  - Persistencia en MySQL vía `$wpdb` + `dbDelta()` (`wp_alcasa_contactos` y `wp_alcasa_postulaciones`) con importación única automática de `contactos-semilla.csv` (`includes/class-db.php`).
  - Almacenamiento privado de CVs fuera de la raíz web (`ALCASA_PRIVATE_STORAGE` o fallback `.htaccess Deny`), validación estricta de extensión/tamaño/MIME (`finfo`) y defensa anti path-traversal (`includes/class-cv-storage.php`).
  - Proxy resiliente hacia `http://alcasa.com.ve:5001` usando `wp_remote_get()`, caché con **WordPress Transients** (`120 s`), sanitización `wp_kses_post()`, respaldo automático `data/noticias.json` y diagnóstico de conectividad (`includes/class-news-proxy.php`).
  - API REST bajo `/wp-json/alcasa/v1/{contacto,cv,noticias,contenido,cumpleaneros,health}` con rate-limit por hash HMAC de IP (`includes/class-rest-api.php`).
  - Panel unificado **«CVG Alcasa»** en `wp-admin` exclusivo para `manage_options` con descarga autenticada de CVs (`admin-post.php` + nonces), exportación CSV protegida contra inyección de fórmulas (`=+-@`) y pestaña de diagnóstico de red (`includes/class-admin-page.php`), eliminando sesiones manuales y contraseñas embebidas.
- **Fase C — Automatización Ubuntu (`:8080`) y Microsoft Azure (`wordpress/scripts/`, `wordpress/deploy/`):**
  - Instalación y actualización en **1 comando** en Ubuntu: `scripts/install-ubuntu-8080.sh` (genera `.env` con claves aleatorias y abre UFW con `--open-firewall`), `scripts/update-ubuntu-8080.sh` (`git pull --ff-only`, refresco de tema/plugin/caché sin tocar MySQL ni CVs) y `scripts/check-network.sh`.
  - Provisión y despliegue en **Microsoft Azure** (App Service Linux + MySQL Flexible Server + Blob Storage): `deploy/azure.env.example`, `deploy/azure-provision.sh`, `scripts/package-release.sh` (genera ZIPs limpios excluyendo datos personales y secretos) y `scripts/deploy-azure.sh` (`--pull`, `--sync-media` filtrando PNG crudos de 25 MB, `--slot staging`, `--swap`).
  - Guías operativas dedicadas: `wordpress/deploy/UBUNTU_8080_QUICKSTART.md`, `wordpress/deploy/AZURE_MIGRATION_RUNBOOK.md` y protección de secretos locales en `wordpress/.gitignore`.

### 3.16. Documentación Integral del Proyecto (`README.md`, `MANUAL_DE_USUARIO.md`, `MANUAL_DE_ADMINISTRADOR.md`)
- Se actualizó `README.md` reflejando la arquitectura completa (portal base de 33 productos + paquete WordPress para Ubuntu `:8080` y Microsoft Azure).
- Se creó **`MANUAL_DE_USUARIO.md`** con guía detallada de uso de todas las secciones públicas e intranet del portal.
- Se creó **`MANUAL_DE_ADMINISTRADOR.md`** con procedimientos de administración de bandejas, descarga segura de CVs, actualización de catálogo/cumpleañeros, operación en Ubuntu `:8080`, despliegue/rollback en Microsoft Azure, respaldos MySQL y seguridad.

### 3.17. Documentación Técnica Interna en Todo el Código Fuente (54 archivos, cero cambios funcionales)
- Se incorporaron comentarios técnicos detallados en español (cabeceras de módulo, separación por bloques, docblocks de funciones/clases, flujos de datos, mecanismos de seguridad, fallbacks y decisiones técnicas no obvias) en los **54 archivos fuente** del repositorio sin alterar lógica, selectores, rutas ni comportamiento:
  - **Backend PHP, utilidades Python y seguridad raíz (9):** `api/_lib.php`, `api/contacto.php`, `api/cv.php`, `api/admin_datos.php`, `api/noticias.php`, `api/prensa_admin.php`, `tools/generar_cumpleaneros.py`, `web.config` y `storage/.htaccess`.
  - **JavaScript y HTML del portal raíz (9):** `assets/js/app.js`, `assets/js/cumpleanos.js`, `index.html`, `productos.html`, `galeria.html`, `prensa.html`, `minimal.html`, `contactos.html` y `sitio/Empresa/CA/index.html` (incluyendo los scripts embebidos en `minimal.html` y `contactos.html`).
  - **Hojas de estilo CSS (5):** `assets/css/main.css` y `assets/css/cumpleanos.css` sincronizados byte a byte con el tema WordPress (`wordpress/wp-content/themes/cvg-alcasa/assets/css/`), más `periodico.css`.
  - **Plugin WordPress `cvg-alcasa-core` (6):** `cvg-alcasa-core.php` y las 5 clases de `includes/` (`class-db.php`, `class-cv-storage.php`, `class-news-proxy.php`, `class-rest-api.php`, `class-admin-page.php`), preservando intacta la cabecera `Plugin Name:`.
  - **Tema WordPress `cvg-alcasa` (14):** `style.css` (cabecera `Theme Name:` preservada), `functions.php`, `header.php`, `footer.php`, `index.php`, `front-page.php`, las 5 plantillas `page-*.php` y los scripts `assets/js/{app,cumpleanos,periodico}.js`.
  - **Infraestructura y automatización WordPress (11):** `wordpress/docker-compose.yml`, `wordpress/config/uploads.ini`, `.env.example`, `deploy/azure.env.example`, `deploy/azure-provision.sh` y los 6 scripts en `wordpress/scripts/*.sh`.
- **Verificación integral:** `php -l` aprobado en 22/22 archivos PHP, `node --check` en 5/5 JS y scripts inline de HTML, `bash -n` en 7/7 scripts `.sh`, `py_compile`, `ET.parse` (`web.config`), `yaml.safe_load` (`docker-compose.yml`), `parse_ini_file` (`uploads.ini`) y `diff -q` confirmando paridad 100 % entre CSS raíz y WordPress.
- **Bitácora sincronizada:** Se generó/actualizó `informe_de_cambios.odt` (Arial 14, párrafos justificados y márgenes de 2,5 cm) y `memory/CONTEXT.md`.

### 3.18. Remediación Integral de Auditoría de Seguridad, PII y Despliegue (`2026-12-09`, P0–P3)
Tras la auditoría completa del repositorio (`4bd711b4`), se ejecutó la remediación priorizada tanto en el portal raíz HTML/PHP como en el paquete `wordpress/` (Ubuntu `:8080` y Microsoft Azure):
- **P0 — Seguridad Crítica e Higiene PII (Git y Portal Raíz):**
  - Se retiraron del índice Git (`git rm --cached`, conservando copia intacta en disco local) `data/cumpleaneros.json`, `storage/usuarios_config.json` (actualizado localmente a hash bcrypt con permisos `0600`) y los 3.355 retratos individuales en `assets/img/cumpleaneros/*.jpg`, conservando las siluetas genéricas (`silueta_femenina.png`, `silueta_masculina.png`) y blindando `.gitignore` + `data/.htaccess` (Apache).
  - Se reemplazó `data/contactos-semilla.csv` por registros sintéticos (sin PII real).
  - Se eliminó el endpoint público sin autenticación `api/prensa_admin.php?action=accounts`, el bloque de autocompletado de credenciales en `contactos.html` y toda contraseña en texto plano embebida en código fuente; autenticación migrada a `password_verify()` con `session_regenerate_id(true)`, cookies `HttpOnly`/`SameSite=Lax`/`Secure`, tokens CSRF en todas las mutaciones `POST` y rate-limit de ventana fija.
  - Se endureció `api/_lib.php` (`alcasa_sanitize_html`, `alcasa_safe_url`, `alcasa_validate_cv_upload` fail-closed con firmas mágicas `%PDF-`/OLE2/ZIP+`[Content_Types].xml`, `alcasa_validate_image_upload` con `finfo` + `getimagesize`, `alcasa_atomic_write_json` y `csv_append` con `c+` + `flock` previo + protección `|` anti-DDE), `api/contacto.php`, `api/cv.php` (honeypot + rate-limit + verificación de escritura) y `api/admin_datos.php` (regex estricta de archivo, `attachment`, `nosniff`, `CSP: sandbox`, `ob_end_clean`).
  - Se refactorizó `api/noticias.php` en modo librería reutilizable (`ALCASA_NOTICIAS_LIB`, resolviendo el `exit;` prematuro en `prensa_admin.php?action=list_all`), caché acotada en `storage/cache/`, `?nocache` restringido a `admin`, sin `Access-Control-Allow-Origin: *`, sin redirecciones SSRF abiertas y sanitización HTML de `cuerpo`.
- **P1 — Blockers WordPress Ubuntu (`:8080`):**
  - `wordpress/docker-compose.yml` y `wordpress/scripts/{setup-local,install-ubuntu-8080,update-ubuntu-8080}.sh`: montaje de `wp_private_storage` también en `wpcli` con corrección automática de propietario `www-data:www-data`, traslado de `../data` fuera del webroot (`/var/www/alcasa-data:ro`), contraseñas obligatorias (`:?`) sin valores débiles en Git, `WP_HOME`/`WP_SITEURL`/`ALCASA_MAIL_*` propagados en `environment:` y sincronización con `wp option update`.
  - Tema y plugin WP: corrección de la sobrescritura de `#periodico` → `/minimal.html` (404) en `wordpress/.../app.js`, omisión de `X-WP-Nonce` en formularios públicos anónimos (`functions.php`), restricción de `?nocache=1` a `manage_options`, validación MIME fail-closed + firmas mágicas + fallback hexadecimal válido en `class-cv-storage.php`, y corrección del fallback `"[object Object]"` en `cumpleanos.js` + `class-rest-api.php`.
- **P2 — Blockers WordPress Microsoft Azure:**
  - Creación de `wordpress/deploy/azure-startup.sh` (rewrites Nginx `try_files`, `client_max_body_size 25M`, bloqueo `.csv`/`.env`/`.ini`, copia de `uploads.ini` a `/home/site/ini/` y traslado de `alcasa-data/` a `/home/site/alcasa-data/` fuera de `wwwroot`) y `wordpress/deploy/wp-config-azure-snippet.php` (`MYSQLI_CLIENT_SSL` + detección `HTTP_X_FORWARDED_PROTO`).
  - Actualización de `azure-provision.sh`, `package-release.sh` y `deploy-azure.sh`: rate-limit con ventana fija y soporte `ALCASA_TRUST_PROXY=1`, política `ALCASA_CUMPLEANEROS_REQUIRE_AUTH=1` por defecto en Azure (público en intranet local `:8080`), exclusión de fotos individuales de cumpleañeros del Blob público por defecto y documentación actualizada en `AZURE_MIGRATION_RUNBOOK.md`.
- **P3 — Calidad, Paridad y Limpieza (Raíz y WordPress):**
  - `wp-admin`: borrado vía `POST` con nonce (`class-admin-page.php`), `ob_end_clean()` en descargas de CV, exportación CSV paginada en lotes de 500 respetando filtro de búsqueda, y `wp_safe_remote_get()` sin redirecciones en `class-news-proxy.php`.
  - Frontend raíz y WP: `esc()` con escape de comillas (`[&<>"']`) + `safeUrl()` anti-XSS, sanitizador cliente en `minimal.html` y `periodico.js`, `https://` explícito en Google Translate, reparación de filtros URL (`?tipo=videos`, `?cat=...`) en `galeria.html`, sincronización completa de **33 productos** (`Laminación (7)` y `#33 Rollo Cinta` en selectores de contacto), unificación de cache-busting `?v=2026z7` en las 7 páginas HTML, corrección de `parseDetalleLive` en `minimal.html`, retiro de código muerto de `redaccion.html`, y context managers + validación real de calendario en `tools/generar_cumpleaneros.py`.
- **Verificación ejecutada:** `php -l` (23/23 OK), `node --check` (todos los JS + scripts inline de `minimal.html` y `contactos.html`), `bash -n` (8/8 scripts `.sh`), `py_compile`, smoke tests PHP de seguridad (sanitizador HTML, `safe_url`, CSV `|`, rechazo fail-closed de `.doc` falso, `ALCASA_NOTICIAS_LIB`, hash local), `git ls-files` confirmando `0` archivos PII trackeados y regeneración limpia de `wordpress/dist/*.zip`.
- **Bitácora sincronizada:** Se actualizó `informe_de_cambios.odt` (Arial 14, párrafos justificados y márgenes de 2,5 cm) junto con `memory/{CONTEXT,decisions,modules,roadmap}.md`.
