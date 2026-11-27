# Graph Report - NuevaIntranet  (2026-11-21)

## Corpus Check
- cluster-only mode — file stats not available

## Summary
- 130 nodes · 231 edges · 13 communities (8 shown, 5 thin omitted)
- Extraction: 93% EXTRACTED · 7% INFERRED · 0% AMBIGUOUS · INFERRED: 17 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `914a6477`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- Community 0
- Community 1
- Community 2
- Community 3
- Community 4
- Community 5
- Community 6
- Community 8
- Community 9
- Community 10

## God Nodes (most connected - your core abstractions)
1. `boot()` - 14 edges
2. `initNoticias()` - 13 edges
3. `esc()` - 12 edges
4. `initPaginaGaleria()` - 9 edges
5. `init()` - 8 edges
6. `cargarListaNoticias()` - 8 edges
7. `main()` - 7 edges
8. `initHeroSlider()` - 7 edges
9. `initProductosCatalogo()` - 7 edges
10. `buscar()` - 6 edges

## Surprising Connections (you probably didn't know these)
- `cargarListaNoticias()` --indirect_call--> `normNoticia()`  [INFERRED]
  assets/js/app.js → assets/js/app.js  _Bridges community 0 → community 3_
- `updateHeroContent()` --calls--> `bindSmoothScrollLinks()`  [EXTRACTED]
  assets/js/app.js → assets/js/app.js  _Bridges community 0 → community 8_
- `boot()` --calls--> `initPaginaGaleria()`  [EXTRACTED]
  assets/js/app.js → assets/js/app.js  _Bridges community 0 → community 6_
- `boot()` --calls--> `initProductosCatalogo()`  [EXTRACTED]
  assets/js/app.js → assets/js/app.js  _Bridges community 0 → community 9_
- `abrirDetalleNoticia()` --calls--> `esc()`  [EXTRACTED]
  assets/js/app.js → assets/js/app.js  _Bridges community 3 → community 6_

## Import Cycles
- None detected.

## Communities (13 total, 5 thin omitted)

### Community 0 - "Community 0"
Cohesion: 0.12
Nodes (23): animateElement(), aplicarIdiomaEnVivo(), bindSmoothScrollLinks(), boot(), cancelSmoothScroll(), clearLangCookie(), decodificarUnicode(), initAll() (+15 more)

### Community 1 - "Community 1"
Cohesion: 0.23
Nodes (20): abrir(), ajustarTarjeta(), buscar(), cap(), capturar(), cargarScript(), celebrar(), cerrar() (+12 more)

### Community 2 - "Community 2"
Cohesion: 0.24
Nodes (5): cuadrada(), leer_csv(), limpiar(), main(), parece_placeholder()

### Community 3 - "Community 3"
Cohesion: 0.31
Nodes (12): getJSON(), initNoticias(), abrirDetalleNoticia(), actualizarBannerFiltros(), bindNoticiaEvents(), cambiarSlideCard(), cargarListaNoticias(), dibujar() (+4 more)

### Community 5 - "Community 5"
Cohesion: 0.28
Nodes (3): fail(), must_post(), out()

### Community 6 - "Community 6"
Cohesion: 0.47
Nodes (8): esc(), initPaginaGaleria(), getFotoFull(), getFotoThumb(), mostrarFotoLightbox(), renderColadaGrid(), renderGaleriaCompleta(), renderLightboxThumbs()

### Community 8 - "Community 8"
Cohesion: 0.73
Nodes (6): initHeroSlider(), nextSlide(), prevSlide(), resetInterval(), showSlide(), updateHeroContent()

### Community 9 - "Community 9"
Cohesion: 0.60
Nodes (6): initProductosCatalogo(), abrirFichaPorIndice(), bindProductActionButtons(), cerrarFichaModal(), cotizarProducto(), renderOrderedCatalog()

## Knowledge Gaps
- **5 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `initNoticias()` connect `Community 3` to `Community 0`?**
  _High betweenness centrality (0.052) - this node is a cross-community bridge._
- **Are the 4 inferred relationships involving `init()` (e.g. with `cumpleanos.js` and `cerrar()`) actually correct?**
  _`init()` has 4 INFERRED edges - model-reasoned connections that need verification._
- **Should `Community 0` be split into smaller, more focused modules?**
  _Cohesion score 0.11576354679802955 - nodes in this community are weakly interconnected._
- **Why does `boot()` connect `Community 0` to `Community 8`, `Community 9`, `Community 3`, `Community 6`?**
  _High betweenness centrality (0.035) - this node is a cross-community bridge._
- **Why does `esc()` connect `Community 6` to `Community 0`, `Community 8`, `Community 3`, `Community 9`?**
  _High betweenness centrality (0.035) - this node is a cross-community bridge._