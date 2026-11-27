# 05 — Verification Evidence: Mejoras en Página Principal (`mejoras-pagina-principal`)

- **Fecha:** 2026-11-21
- **Archivos de código modificados:** `index.html`, `assets/js/app.js`, `assets/css/main.css`
- **Módulos congelados modificados:** Ninguno (`0`).

---

## 1. Comandos ejecutados y salidas capturadas

### 1.1 Validación sintáctica JavaScript
```bash
node --check assets/js/app.js
```
**Salida:** Exit code `0` (sin errores de sintaxis).

### 1.2 Suite de verificación automatizada en servidor PHP local + Chromium headless
```bash
node /home/phame/.gemini/antigravity-cli/brain/d28b67fa-abc8-4c4c-bd4f-a06318d9d845/scratch/verify_portal.mjs
```
**Salida capturada (verbatim):**
```json
{
  "home": {
    "headerCatalogLinks": 0,
    "bodyCatalogLinks": 1,
    "contactoHref": "/index.html#contacto-directo",
    "coverflowCardCount": 24,
    "offsets": {
      "0": 1,
      "1": 1,
      "2": 1,
      "3": 1,
      "far-right": 9,
      "far-left": 8,
      "-3": 1,
      "-2": 1,
      "-1": 1
    },
    "cat": "Planta de Laminación",
    "title": "Bobinas de Aluminio Laminado para Despacho Nacional y Exportación",
    "descLength": 119,
    "counter": "01 / 24",
    "oacInFooter": false,
    "contactoInFooter": false,
    "oacBgHasBlue": true,
    "contactoBgLight": true
  },
  "coverflowInteraction": {
    "before": "01 / 24",
    "afterNext": "02 / 24",
    "afterSide": "04 / 24",
    "lbVisible": true,
    "lbCounter": "Fotografía 4 de 24",
    "lbClosed": true
  },
  "headerScroll": {
    "atTop": {
      "scrollY": 0,
      "hidden": false,
      "opacity": "1",
      "fadeOpacity": "1"
    },
    "afterDown": {
      "scrollY": 750,
      "hidden": true,
      "opacity": "0",
      "transform": "translateY(-105%)"
    },
    "afterUp": {
      "scrollY": 520,
      "hidden": false,
      "scrolled": true,
      "opacity": "1",
      "transform": "translateY(0px)",
      "fadeOpacity": "0"
    }
  },
  "contactoSamePage": {
    "hash": "#contacto-directo",
    "secTop": 25,
    "titleTop": 148,
    "titleVisibleInViewport": true
  },
  "productosHeader": {
    "headerCatalogLinks": 0,
    "contactoHref": "/index.html#contacto-directo"
  },
  "crossModuleContacto": {
    "pathname": "/index.html",
    "hash": "#contacto-directo",
    "titleTop": 269,
    "titleVisibleInViewport": true
  }
}
```

### 1.3 Inspección visual directa (capturas Chromium headless 1440×900 / 1440×1180)
- `verify_coverflow.png` — Verificado abanico Coverflow simétrico de 7 cartas visibles (`-3..+3`), carta central sin solapamientos, flechas SVG nítidas y pie descriptivo limpio no invasivo.
- `verify_oac_contacto.png` — Verificada separación visual clara entre la banda azul institucional OAC (`#oac-ciudadano`) y la banda clara elevada de **Contáctanos Directamente** (`#contacto-directo`).

### 1.4 Regresión detectada y corregida durante verificación
1. `transform-style: preserve-3d` hacía que la carta `-1` montara el borde izquierdo de la carta central `0` → corregido aplicando `perspective(1100px)` por carta sin `preserve-3d` para respetar estrictamente `z-index`.
2. `smoothScrollTo()` usaba `window.scrollTo(0, y)` en cada frame `RAF` compitiendo con `html { scroll-behavior: smooth; }` en CSS → corregido con `window.scrollTo({ top: y, left: 0, behavior: 'instant' })` dentro del motor RAF, logrando aterrizaje exacto en `#contacto-directo`.
3. **Ajustes de seguimiento (2026-11-21):**
   - **Línea blanca en el header:** eliminada `border-bottom: 1px solid rgba(255, 255, 255, 0.12)` en `body#inicio #site-header.header-scrolled`, solapado `.header-scroll-fade` en `top: calc(100% - 1px)` y retrasada la clase `.header-scrolled` a `scrollY > 90` (`borderBottomWidth: "0px"` verificado en `y=0` y `y=520`).
   - **Íconos en Contáctanos Directamente:** corregida especificidad CSS (`.contacto-aside-list li > div > span` en lugar de `.contacto-aside-list span`), restaurando `display: flex; align-items: center; justify-content: center; color: rgb(35, 110, 184)` en `.contacto-aside-icon`.
   - **Menú Productos:** renombrado a `Productos de Fundición`, `Productos de Extrusión` y `Productos de Laminación` en `index.html` y `app.js`. Auditoría de las 12 páginas de `assets/media/CATALOGO_CVG_ALCASA_2025.pdf` confirmó 2 fichas de Fundición (*Cilindros Tochos* y *Cilindros*, más mención a *Planchones 18"×51"* en pág. 2), 24 de Extrusión y 6 de Laminación.

---

## 2. Matriz de criterios de aceptación

| # | Criterio | Estado | Evidencia |
| --- | --- | --- | --- |
| 1 | Quitar *"Descargar Catálogo"* solo del menú Productos; resto intacto | PASS | `headerCatalogLinks: 0` en `index.html` y `productos.html`; `bodyCatalogLinks: 1` en `index.html`. |
| 2 | Botón **Contacto** lleva directo a *"Contáctanos Directamente"* desde `index.html` y cualquier otro módulo | PASS | `contactoHref: "/index.html#contacto-directo"`, `contactoSamePage.titleVisibleInViewport: true` (`secTop: 25`), `crossModuleContacto` navegó desde `productos.html` a `/index.html#contacto-directo` (`titleVisibleInViewport: true`). |
| 3 | Header desaparece al bajar y reaparece al subir | PASS | `atTop.hidden: false` → `afterDown.hidden: true` (`opacity: 0`, `translateY(-105%)`) → `afterUp.hidden: false` (`opacity: 1`, `translateY(0px)`, `fadeOpacity: 0`). |
| 4 | Carrusel Coverflow limpio con todas las fotos (sin videos), descripción no invasiva, 7s, pausa en hover y flechas discretas | PASS | `coverflowCardCount: 24` (15 `galeria_fotos` + 9 `galeria_colada_continua`, 0 videos), `AUTOPLAY_MS = 7000`, avance con flechas (`01/24 → 02/24`), clic en carta lateral (`04/24`), lightbox 24 fotos operativo y verificado visualmente en `verify_coverflow.png`. |
| 5 | OAC y Contáctanos Directamente claramente diferenciados a primera vista | PASS | Separados fuera de `<footer>` en `#oac-ciudadano` (banda azul profundo) y `#contacto-directo` (banda clara con tarjeta blanca elevada y panel lateral de canales); confirmado en `verify_oac_contacto.png`. |

---

## 3. Qué NO se verificó (brechas explícitas)
- **Envío real POST del formulario `#formContacto` a `/api/contacto.php`:** no se ejecutó para evitar escribir registros de prueba en `storage/contactos.csv`; se preservó intacta la estructura de `id`, `name`, `#formContacto`, `#btnContactoEnviar` y `#contactoMensaje`.
- **Renderizado en móvil físico / gesto táctil real (`touchstart`/`touchend`):** los media queries (`<= 1024px`, `<= 768px`, `<= 640px`) están implementados y revisados, pero solo se capturó viewport de escritorio (`1440px`) en Chromium headless.
- **Carga de íconos CDN Font Awesome 6.4.0:** el entorno sandbox no tiene acceso a internet; en el navegador del usuario se cargan normalmente desde `cdnjs`. Las flechas del carrusel usan SVG inline para no depender de CDN.
- **Actualización de `INFORME_DE_CAMBIOS.md`:** pendiente por regla explícita del usuario hasta que revise y apruebe los cambios.

---

## 4. Checklist de código (`.aief/checklists/code.md`)
- [x] Cambio ejecutado y verificado con evidencia real.
- [x] Casos borde considerados (fallback sin `contenido.json`, menú móvil abierto, hover en dropdowns, navegación por hash desde otros módulos, lightbox pausando autoplay).
- [x] Sin regresiones detectadas en funciones compartidas (`boot()`, `esc()`, `galeria.html`).
- [x] Solo se tocó el alcance acordado (`index.html`, `assets/js/app.js`, `assets/css/main.css`).
- [x] Sin código muerto ni bloques comentados innecesarios.
- [x] Convención idiomática confirmada: español (override documentado en `memory/decisions.md` sobre `02_programming.md`).
- [x] Deuda de refactor señalada: `index.html`, `assets/js/app.js` y `assets/css/main.css` ya superaban las 300 líneas antes de esta tarea (deuda preexistente conocida).
- [x] `memory/CONTEXT.md` actualizado; pendiente actualizar `INFORME_DE_CAMBIOS.md` tras confirmación del usuario.

---

## Handoff: verify

- **Status:** complete (pendiente confirmación y aprobación visual del usuario para registrar en `INFORME_DE_CAMBIOS.md`)
- **Produced:** `artifacts/mejoras-pagina-principal/05_verify.md` + capturas en scratch + cambios en `index.html`, `assets/js/app.js`, `assets/css/main.css`
- **Decisions made:**
  - Se corrigió `smoothScrollTo()` para usar `behavior: 'instant'` por frame RAF y evitar conflicto con `html { scroll-behavior: smooth; }`.
  - Se usaron flechas SVG inline en el Coverflow para que funcionen incluso en intranet sin acceso a CDN externo.
- **Risks identified:**
  - Los módulos congelados (`productos.html`, `prensa.html`, `sitio/Empresa/CA/index.html`) no fueron editados, por lo que mantienen su query string anterior (`app.js?v=2026v/y`); un navegador con caché previa puede requerir recarga (`Ctrl+F5`) hasta actualizar su `?v=` cuando se autorice tocarlos.
  - `graphify-out/GRAPH_REPORT.md` quedará desactualizado respecto a `assets/js/app.js`; conviene correr `graphify update .` tras aprobar los cambios.
- **Open questions:** Confirmación/aprobación del usuario para registrar el cambio en `INFORME_DE_CAMBIOS.md` y actualizar el grafo.
- **Next phase needs:** Revisión del usuario en su puerto local (`8070`).
