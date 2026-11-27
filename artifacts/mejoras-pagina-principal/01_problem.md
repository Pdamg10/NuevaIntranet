# 01 — Problem Statement: Mejoras en Página Principal (`mejoras-pagina-principal`)

- **Fecha:** 2026-11-21
- **Ruta declarada:** `full-flow` (múltiples requerimientos coordinados, impacto en módulo compartido `assets/js/app.js` / `assets/css/main.css` y definiciones de diseño por confirmar)
- **Workflow:** `.aief/workflows/new-feature.md` + `.aief/harness/phases.md`

## 1. Objetivo

Aplicar 5 mejoras visuales y funcionales en la página principal (`index.html`) y en la navegación global del encabezado del portal de **CVG Alcasa**:

1. **Menú → Productos:** Eliminar la opción de *"Descargar Catálogo"* del submenú/menú de Productos.
2. **Botón Contacto (navegación global directa):** Al pulsar **Contacto** desde `index.html` o desde **cualquier otro módulo** del portal, navegar y posicionar la vista directamente en la sección **"Contáctanos Directamente"**.
3. **Barra del menú inteligente al hacer scroll:** Actualmente la barra del menú desaparece al desplazarse hacia abajo; debe **reaparecer automáticamente al desplazarse hacia arriba**.
4. **Carrusel de galería en página principal:** Reemplazar/adaptar la zona de fotos de `index.html` por un **carrusel de cartas limpias** acorde a la estética corporativa que muestre **todas las imágenes de la galería** con una **pequeña descripción no invasiva** y avance automático de **5 a 10 segundos** por imagen.
5. **Diferenciación visual OAC vs. Contáctanos Directamente:** Separar y definir visualmente las secciones **"Sistema de Atención al Ciudadano (OAC)"** y **"Contáctanos Directamente"** para que se distingan a primera vista y no parezcan parte del mismo dashboard.

## 2. Restricciones del proyecto

- **Alcance y zonas intocables:** El foco es la página principal (`index.html`), sus estilos (`assets/css/main.css`) y la lógica correspondiente en `assets/js/app.js`. No modificar el código interno de los módulos congelados (Productos, Prensa, Panel Administrativo, Cumpleañeros, Infraestructura).
  - *Excepción funcional solicitada:* El botón **Contacto** debe funcionar desde cualquier módulo; dado que `assets/js/app.js` inyecta `#site-header` en el resto de páginas, el ajuste en `app.js` cubre todos los módulos manteniendo sincronizado el header con `index.html` (convención vigente).
- **Acoplamiento según `GRAPH_REPORT.md`:** `assets/js/app.js` concentra `boot()` (14 aristas) y `esc()` (12 aristas), puentes entre Inicio/Hero, Galería, Productos y Noticias. No romper firmas ni comportamiento de utilidades compartidas.
- **Portabilidad (`8070 → 8080` y WordPress):** Usar rutas relativas/portables sin acoplar enlaces a `localhost:8070` ni puertos fijos.
- **Convenciones:** Todo en español, stack vanilla sin bundler (HTML5/CSS3/JS), reutilizar variables corporativas de `assets/css/main.css` y actualizar cache-busting (`?v=...`) cuando corresponda.
- **Trazabilidad:** Actualizar `INFORME_DE_CAMBIOS.md` **únicamente después** de que el usuario confirme y apruebe las modificaciones.

## 3. Archivos candidatos (identificados vía `memory/` y `GRAPH_REPORT.md`)

- `index.html` — Header estático, zona de galería/fotos, secciones OAC y Contáctanos Directamente.
- `assets/js/app.js` — Header inyectado para el resto de módulos, manejo de scroll del header, smooth scroll / navegación por hash y lógica del carrusel de fotos.
- `assets/css/main.css` — Estilos de header sticky/oculto, carrusel de cartas limpias, `scroll-margin-top` y diferenciación visual de OAC vs. Contáctanos Directamente.
- `data/contenido.json` — Fuente de datos (solo lectura esperada) para obtener el listado completo de fotografías de la galería y sus descripciones.

## 4. Incógnitas técnicas (a verificar al leer el código en la fase `propose`)

1. ¿Qué ID/ancla tiene actualmente la sección *"Contáctanos Directamente"* y a dónde apunta hoy el botón **Contacto**?
2. ¿Todos los demás módulos usan `#site-header` inyectado por `app.js`, o alguno tiene header estático propio?
3. ¿Cómo está implementado hoy el ocultamiento del header al hacer scroll (clases CSS, listener de scroll, altura de barra de idiomas + header)?
4. ¿Cómo están estructuradas las fotografías (y descripciones) en `data/contenido.json` y cómo se renderiza hoy la sección de fotos en `index.html`?
5. ¿Cuál es el marcado y estilo actual que hace que *"Sistema de Atención al Ciudadano (OAC)"* y *"Contáctanos Directamente"* parezcan del mismo dashboard?

## 5. Preguntas abiertas para el usuario

1. **Menú Productos sincronizado:** Al quitar *"Descargar Catálogo"* del menú de Productos en `index.html` y en el header inyectado por `app.js`, desaparecerá de la barra superior en todo el portal (manteniendo la convención de header sincronizado). ¿Confirmas que sea así en toda la barra del menú?
2. **Carrusel de fotos en `index.html`:**
   - ¿Debe incluir **todas las fotografías** de la galería (incluyendo *Colada Continua*, excluyendo videos)?
   - En escritorio, ¿prefieres ver **3 cartas a la vez** avanzando de a una o **1 carta grande centrada**?
   - ¿Te parece bien un intervalo automático de **7 segundos** (dentro de 5–10s), con pausa al pasar el cursor y controles discretos (anterior/siguiente)?
3. **Diferenciación OAC vs. Contáctanos Directamente:** ¿Te parece bien separarlos en **dos bloques/bandas claramente distintos** (ej. OAC como sección institucional con fondo tintado/acero suave y encabezado propio, y Contáctanos Directamente como bloque blanco/limpio con tarjeta destacada del formulario y canales), o tienes alguna referencia/preferencia visual específica?

---

## Handoff: understand

- **Status:** partial (esperando validación del usuario en el STOP gate de `understand`)
- **Produced:** `artifacts/mejoras-pagina-principal/01_problem.md`
- **Decisions made:**
  - Enrutado como `full-flow` por tocar `assets/js/app.js` / `assets/css/main.css` (módulos compartidos), agrupar 5 cambios y tener decisiones visuales/de alcance por confirmar.
  - No se leyó código aún para respetar el paso cero y el STOP gate de `understand`.
- **Risks identified:**
  - Modificar `assets/js/app.js` puede afectar módulos congelados si se alteran funciones puente (`boot()`, `esc()`).
  - Enlaces con rutas absolutas mal resueltas podrían fallar al pasar a WordPress o al cambiar de puerto (`8070 → 8080`).
- **Open questions:**
  - Confirmación de quitar *"Descargar Catálogo"* en todo el header sincronizado.
  - Preferencia de contenido (incluye Colada Continua), formato (3 cartas vs. 1 carta) e intervalo (7s) del carrusel.
  - Preferencia visual para diferenciar OAC y Contáctanos Directamente.
  - Si desea pausar nuevamente en `propose` o avanzar corrido tras confirmar estas respuestas.
- **Next phase needs:** Respuestas del usuario a las 3 preguntas abiertas + lectura dirigida de `index.html`, `assets/js/app.js`, `assets/css/main.css` y `data/contenido.json` para elaborar `02_proposal.md`.
