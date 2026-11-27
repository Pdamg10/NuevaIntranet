# 05 — Verification Evidence: Nuevas Imágenes de Productos (`imagenes-productos`)

- **Fecha:** 2026-11-21
- **Archivos modificados:** `data/contenido.json`, `assets/js/app.js`, `assets/css/main.css`, `productos.html`, `index.html` + 9 imágenes optimizadas `assets/img/productos/*-ficha.jpg`

## 1. Evidencia ejecutada

### 1.1 Validación de JSON, existencia de imágenes y sintaxis JS
```bash
node -e '...contenido.json check...' && node --check assets/js/app.js
```
**Salida:**
```text
JSON_OK | total: 33 | por_linea: {"Fundición":2,"Extrusión":24,"Laminación":7} | missing_imgs: 0
```

### 1.2 Verificación en PHP local + Chromium headless (`verify_productos.mjs`)
- **Refinamiento aplicado (solo producto terminado + fichas compactas):**
  - Las 9 imágenes `*-ficha.jpg` fueron recortadas directamente desde los PNG originales para mostrar **exclusivamente el producto terminado** (sin logos, títulos, recuadros inferiores ni pie de redes), conservando alta nitidez (`405×341` a `1200×1013`, 50–274 KB c/u, caché invalidado con `?v=2`).
  - Tarjetas del catálogo compactadas: altura uniforme de imagen (`158px`), descripción y resumen técnico en 2 líneas, chips compactos de códigos en lugar de la tabla redundante con scroll horizontal (la tabla completa se conserva íntegra dentro del modal de Ficha Técnica) y grilla adaptable `minmax(280px, 1fr)`.
- **Filtro Laminación (`/productos.html?linea=Laminación`):** `7` productos mostrados de `33`, todas las imágenes cargadas con `objectFit: "contain"`.
- **Catálogo completo (`/productos.html`):** `totalCards: 33`, modal Ficha Técnica (`#prod-tubos-rectangulares`) verificado con `perfil-alc-103-ficha.jpg?v=2`, `objectFit: "contain"`, `cursor: "zoom-in"`.
- **Inspección visual directa (`verify_productos_grid.png` y `verify_productos_ficha_modal.png`):** dos filas completas visibles por pantalla, cero texto residual en las 9 fotos recortadas y ficha modal limpia y proporcionada.

## 2. Qué NO se verificó
- No se actualizaron los `?v=` en los otros módulos congelados (`galeria.html`, `prensa.html`, `sitio/Empresa/CA/index.html`).
- `INFORME_DE_CAMBIOS.md` permanece sin modificar hasta la aprobación explícita del usuario.

---

## Handoff: verify
- **Status:** complete (pendiente aprobación del usuario para registrar en `INFORME_DE_CAMBIOS.md`)
- **Produced:** `artifacts/imagenes-productos/05_verify.md`
- **Decisions made:** Mantener las 9 imágenes originales `.png` intactas junto a las 9 copias optimizadas `*-ficha.jpg`.
- **Risks identified:** Evitar commitear los 9 PNG de 26 MB si no son necesarios en producción/WordPress.
- **Open questions:** Confirmación del usuario para cerrar y registrar todo en `INFORME_DE_CAMBIOS.md`.
- **Next phase needs:** Revisión visual en `http://localhost:8070/productos.html` y `index.html`.
