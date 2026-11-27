# 02/03/04 — Proposal, Specification & Design: Mejoras en Página Principal

> Fases colapsadas (`propose + specify + design`) según `.aief/harness/phases.md` (el usuario aprobó las definiciones de `understand` y autorizó avanzar de corrido hasta implementar y verificar).

- **Fecha:** 2026-11-21
- **Entradas:** `01_problem.md`, respuestas del usuario + imagen de referencia (carrusel Coverflow 3D), `memory/*`, `graphify-out/GRAPH_REPORT.md`, inspección dirigida de `index.html`, `assets/js/app.js`, `assets/css/main.css` y `data/contenido.json`.

---

## 1. Propuesta y decisiones de diseño (`propose`)

### Enfoque elegido (intervención mínima, cero dependencias nuevas)
Implementar las 5 mejoras exclusivamente en `index.html`, `assets/js/app.js` y `assets/css/main.css`, preservando las firmas puente detectadas en `GRAPH_REPORT.md` (`boot()`, `esc()`, `initPaginaGaleria()`) y sin tocar los HTML de módulos congelados ni `data/contenido.json`.

- **Alternativa descartada (librería externa tipo Swiper/Glide para el carrusel):** violaría la convención vanilla sin bundler/dependencias externas y añadiría peso innecesario cuando un carrusel Coverflow 3D circular en CSS3 + JS vanilla (~90 líneas) es más liviano, determinístico y 100% portable a WordPress.
- **Alternativa descartada (duplicar OAC y Contacto dentro del mismo `<footer>`):** aunque más corto de editar, mantendría la confusión visual de "mismo dashboard". Separarlos en dos `<section>` con contraste de fondo (banda azul institucional OAC vs. banda clara con tarjeta blanca de Contacto Directo vs. `<footer>` azul oscuro) resuelve el problema de raíz.

---

## 2. Especificación y criterios de aceptación (`specify`)

### Alcance IN
1. **Menú → Productos:** Quitar la opción *"Descargar Catálogo CVG Alcasa 2025 (PDF)"* (y su divisor previo) únicamente del submenú de Productos en la barra de navegación (`index.html` y `renderHeader()` en `assets/js/app.js`). El botón de descarga del catálogo en el cuerpo de la página (`index.html` línea 785) y otros módulos se mantienen intactos.
2. **Botón Contacto global:** En `index.html` y en el header inyectado por `app.js` (usado por `productos.html`, `galeria.html`, `prensa.html`, `sitio/Empresa/CA/index.html`), el botón **Contacto** apunta a `/index.html#contacto-directo`.
   - Desde `index.html`: scroll suave y exacto hasta `#contacto-directo`.
   - Desde cualquier otro módulo: navega a `/index.html#contacto-directo` y al cargar posiciona la vista directamente en **"Contáctanos Directamente"** (revelando `.fold-reveal` y compensando el header).
   - Ruta relativa a raíz (`/index.html#contacto-directo`), sin puerto `8070` ni dominio fijo (compatible con transición `8070 → 8080` y WordPress).
3. **Header inteligente al scroll:**
   - Al bajar (`scrollY > 130` y desplazamiento hacia abajo > umbral): el header se oculta suavemente hacia arriba (`header-hidden-scroll`).
   - Al subir (desplazamiento hacia arriba > umbral): el header reaparece suavemente (`opacity: 1`, `translateY(0)`, `pointer-events: auto`) con fondo corporativo sólido (`.header-scrolled`), sin la franja difuminada de 110px tapando el contenido.
   - En el tope (`scrollY <= 40`) o con menú móvil abierto (`#mainNav.active`): siempre visible.
4. **Carrusel Coverflow 3D de Galería en `index.html`:**
   - Muestra **todas las fotografías** de la galería (`galeria_fotos` [15] + `galeria_colada_continua` [9] = **24 fotos**, excluyendo los 4 videos).
   - Diseño tipo abanico/Coverflow 3D con carta central destacada y cartas laterales escalonadas simétricamente en bucle circular, dimensiones corporativas equilibradas (`4:3`) y estética limpia acorde a CVG Alcasa.
   - Pequeña descripción no invasiva en un pie limpio debajo de la carta activa (categoría, título, descripción breve de máx. 2 líneas, contador y acción discreta para ampliar en `#galeriaLightboxModal`).
   - Auto-avance cada **7 segundos (`7000ms`)**, pausa al pasar el cursor / enfocar / abrir lightbox, flechas discretas izquierda/derecha, clic en carta lateral para centrarla, clic en carta central para ampliar en lightbox y swipe táctil en móvil.
5. **Diferenciación visual OAC vs. Contáctanos Directamente:**
   - **OAC (`#oac-ciudadano`):** Banda institucional propia de fondo azul profundo, encabezado/badge claro de plataforma externa de atención ciudadana, sin emoji crudo `🆕`, chips de servicio y CTA de alto contraste.
   - **Contáctanos Directamente (`#contacto-directo`):** Banda clara separada con tarjeta blanca elevada de acento superior corporativo, panel lateral de canales oficiales y formulario `#formContacto` en tema claro de alto contraste, preservando todos los `id`/`name` y el envío a `/api/contacto.php`.
   - **Footer (`<footer id="contacto">`):** Limpio con columnas institucionales y copyright.

### Alcance OUT (intocable)
- No modificar `productos.html`, `galeria.html`, `prensa.html`, `minimal.html`, `contactos.html`, `sitio/Empresa/CA/index.html`, `api/*`, `data/*`, `storage/*`, `web.config`, `.gitignore`.
- No modificar `INFORME_DE_CAMBIOS.md` hasta recibir confirmación y aprobación explícita del usuario.

### Casos borde considerados
- `data/contenido.json` inaccesible o vacío → el carrusel usa los arrays de respaldo `defaultFotos` + `defaultColadaFotos` existentes en `app.js`.
- Usuario abre el menú móvil o un dropdown en hover mientras hace scroll → el header no se oculta ni bloquea interacción.
- Llegada a `/index.html#contacto-directo` desde otra página mientras el DOM hidrata noticias/imágenes → `scroll-margin-top` + reposicionamiento controlado al terminar `boot()` asegura que el usuario vea el título y formulario de *"Contáctanos Directamente"*.
- `cotizarProducto()` en `app.js` sigue funcionando llevando al formulario `#contacto-directo`.

---

## 3. Diseño de componentes y plan de verificación (`design`)

### Archivos a modificar
1. `index.html`:
   - Quitar opción *"Descargar Catálogo"* del dropdown de Productos en el header estático.
   - Cambiar botón Contacto a `href="/index.html#contacto-directo"`.
   - Reemplazar `#homeColadaGrid` dentro de `#homeColadaSection` por la estructura del carrusel `#homeGaleriaCoverflow` (manteniendo `#galeriaLightboxModal` y los botones hacia `/galeria.html`).
   - Extraer OAC (`<section id="oac-ciudadano">`) y Contáctanos Directamente (`<section id="contacto-directo">`) fuera de `<footer>` como dos bandas diferenciadas, manteniendo intacto `#formContacto` y `<footer id="contacto">`.
   - Actualizar cache-busting en `index.html` (`main.css?v=2026x`, `app.js?v=2026z`).
2. `assets/js/app.js`:
   - `renderHeader()`: quitar *"Descargar Catálogo"* del dropdown de Productos; cambiar Contacto a `href="/index.html#contacto-directo"`.
   - `initHeaderBehavior()`: implementar lógica de scroll direccional (ocultar al bajar > 130px, reaparecer al subir, ocultar `.header-scroll-fade` fuera del tope).
   - `bindSmoothScrollLinks()` + `handleInitialHash()` en `boot()` + `cotizarProducto()`: scroll preciso a `#contacto-directo` tanto intra-página como al llegar con `#hash` desde otros módulos.
   - `initPaginaGaleria()`: detectar `#homeGaleriaCoverflow`, combinar `fotosList` + `coladaList` (24 fotos), renderizar abanico Coverflow circular, gestionar autoplay 7s, pausa en hover/focus/lightbox, flechas, clic en cartas laterales/central, swipe táctil y teclado.
3. `assets/css/main.css`:
   - Ajustar transición de `#site-header` / `#header-container` y `scroll-margin-top` en `#contacto-directo` y `#oac-ciudadano`.
   - Añadir estilos completos y responsivos del carrusel Coverflow 3D (`.galeria-coverflow-*`).
   - Añadir estilos de las bandas diferenciadas `.oac-band-section` y `.contacto-band-section` + tarjeta clara `.contacto-directo-card` (incluyendo estados `.contacto-mensaje` legibles sobre fondo blanco).

### Plan de verificación (`verify`)
1. Validación sintáctica de JS: `node --check assets/js/app.js`.
2. Revisión automatizada con servidor local PHP (`php -S 127.0.0.1:8085`) + Chromium headless / Node script sobre `index.html` y `productos.html` / `galeria.html`:
   - Verificar ausencia de "Descargar Catálogo" en el menú Productos (y presencia en la sección de productos de `index.html`).
   - Verificar `href="/index.html#contacto-directo"` en `index.html` y en el header inyectado en otro módulo (`galeria.html` / `productos.html`).
   - Verificar llegada con `/index.html#contacto-directo` posicionando `#contacto-directo` en viewport.
   - Verificar comportamiento del header: visible en `y=0`, oculto al bajar (`y=600`), visible nuevamente al subir (`y=420`).
   - Verificar carrusel Coverflow: 24 cartas renderizadas (0 videos), carta central activa + laterales escalonadas, avance manual con flechas y clic en carta lateral, descripción no invasiva actualizada, y temporizador configurado en `7000ms`.
   - Capturar capturas reales con Chromium headless de la galería Coverflow y de las secciones OAC + Contáctanos Directamente para inspección visual directa.

---

## Handoff: propose + specify + design

- **Status:** complete
- **Produced:** `artifacts/mejoras-pagina-principal/02_proposal_spec_design.md`
- **Decisions made:**
  - Carrusel Coverflow 3D implementado en CSS3 + JS vanilla (0 dependencias) combinando las 24 fotografías de `galeria_fotos` y `galeria_colada_continua`.
  - Navegación global a Contacto resuelta mediante `/index.html#contacto-directo` en `index.html` y `renderHeader()` de `app.js` + `handleInitialHash()` en `boot()`.
  - Separación visual OAC vs. Contáctanos Directamente mediante dos bandas `<section>` dedicadas antes de `<footer>` con contraste azul institucional vs. superficie clara.
- **Risks identified:**
  - `productos.html`, `prensa.html` y `sitio/Empresa/CA/index.html` no se editan (zona intocable), por lo que en navegadores con caché agresiva conservarán su query string `?v=2026v/y` hasta recarga forzada o actualización futura de `?v=`.
  - Mantener intactos `boot()`, `esc()` y el comportamiento de `galeria.html` (`#galeriaColadaGrid`, `#galeriaFotosGrid`).
- **Open questions:** Ninguna.
- **Next phase needs:** Ejecutar implementación en `index.html`, `assets/js/app.js` y `assets/css/main.css` y correr el plan de verificación completo.
