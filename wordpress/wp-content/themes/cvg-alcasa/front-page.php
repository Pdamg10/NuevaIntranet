<?php
/**
 * Plantilla de Página Principal del portal CVG Alcasa v2 (`front-page.php`).
 *
 * Rol en la jerarquía de WordPress y equivalencia:
 * - Tiene prioridad sobre `home.php` e `index.php` para la portada del sitio
 *   (`is_front_page()` devuelve `true` y `cvg_alcasa_body_id()` emite `id="inicio"`).
 * - Replica 1:1 el `index.html` del portal raíz estático, reemplazando rutas
 *   relativas de medios y enlaces internos por `cvg_alcasa_media_url()` y
 *   `cvg_alcasa_page_url()` (todos escapados con `esc_url()`).
 *
 * Arquitectura híbrida (SSR + hidratación por `app.js` usando `window.ALCASA_WP`):
 * 1. Contenido institucional y catálogo (`ALCASA_WP.contenidoUrl` -> REST
 *    `/wp-json/alcasa/v1/contenido` o fallback `/alcasa-data/contenido.json`):
 *    - Hidrata `#empresa-txt`, `#mision`, `#vision` (con textos SSR como respaldo).
 *    - Alimenta el modal `#productFichaPanel` (`#fichaTablaCodigosWrap`) a partir
 *      de `data-product-index` en los botones `.btn-catalog-ficha`.
 *    - Renderiza el carrusel Coverflow `#homeGaleriaCoverflow` (`#homeGaleriaTrack`)
 *      y el lightbox fotográfico `#galeriaLightboxModal`.
 * 2. Pulso Industrial (`ALCASA_WP.noticiasUrl` -> `/wp-json/alcasa/v1/noticias`
 *    con respaldo `noticias.json` e iframe `#prensaIframeFallback` hacia `page-periodico.php`):
 *    - Puebla `#prensaNoticiasGrid` (`data-max="10"`) y el modal `#noticiaDetailPanel`.
 * 3. Formularios transaccionales (interceptados por `app.js` con header `X-WP-Nonce`):
 *    - `#formPostulacionCV` -> POST multipart a `ALCASA_WP.cvUrl` (`/alcasa/v1/cv`).
 *      El atributo `action="/api/cv.php"` se mantiene por compatibilidad heredada.
 *    - `#formContacto` -> POST JSON a `ALCASA_WP.contactoUrl` (`/alcasa/v1/contacto`).
 * 4. Reproductor de videos (`#videoPlayerPanel`): se nutre de los atributos
 *    `data-video-*` declarados en las tarjetas `.btn-ver-video`.
 *
 * @package CVG_Alcasa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<?php // Slider principal: slides con imágenes portables controlados por app.js (#heroSlider, #heroPrevBtn, #heroNextBtn). ?>
<section class="alcoa-hero" aria-label="Banner Principal">
            <div class="hero-slider" id="heroSlider">
                <div
                    class="hero-slide active"
                    style="background-image: url('<?php echo esc_url( cvg_alcasa_media_url( 'img/hero-laminacion.jpg' ) ); ?>')"
                ></div>
                <div class="hero-slide" style="background-image: url('<?php echo esc_url( cvg_alcasa_media_url( 'img/hero-fundicion.jpg' ) ); ?>')"></div>
                <div class="hero-slide" style="background-image: url('<?php echo esc_url( cvg_alcasa_media_url( 'img/hero-extrusion.jpg' ) ); ?>')"></div>
            </div>
            <div class="hero-overlay"></div>

            <div class="hero-content" id="heroContent">
                <h2>Laminación</h2>
                <p>Nuestros productos</p>
                <a href="#productos" data-cat="Laminación" class="hero-btn"
                    >Acceder <i class="fas fa-arrow-right"></i
                ></a>
            </div>

            <div class="slider-controls">
                <button type="button" class="slider-btn" id="heroPrevBtn" aria-label="Anterior">
                    <i class="fas fa-chevron-left"></i>
                </button>
                <button type="button" class="slider-btn" id="heroNextBtn" aria-label="Siguiente">
                    <i class="fas fa-chevron-right"></i>
                </button>
            </div>

            <div class="slider-indicators" id="sliderIndicators">
                <span
                    class="indicator active"
                    data-slide="0"
                    role="button"
                    tabindex="0"
                    aria-label="Diapositiva 1"
                ></span>
                <span class="indicator" data-slide="1" role="button" tabindex="0" aria-label="Diapositiva 2"></span>
                <span class="indicator" data-slide="2" role="button" tabindex="0" aria-label="Diapositiva 3"></span>
            </div>
        </section>

        <!-- =========================================
         CONTENIDO PRINCIPAL INTEGRADO (SIN POPUPS)
         ========================================= -->
        <main class="content-wrapper">
            <!-- 2. SECCIÓN: MÁS QUE UNA SIMPLE EMPRESA (TABS Y MASCOTA INTEGRADA) -->
            <section class="empresa-section fold-reveal" id="empresa">
                <div class="section-header">
                    <h2 class="blur-text" data-delay="150" data-direction="top" data-animate-by="words">
                        Más que una simple empresa
                    </h2>
                    <p
                        class="empresa-header-lead blur-text"
                        data-delay="120"
                        data-direction="top"
                        data-animate-by="words"
                    >
                        Somos un pilar de la industria del aluminio en Venezuela, dedicados a transformar el aluminio en
                        soluciones de vanguardia. Con un equipo comprometido y una visión de futuro, impulsamos el
                        desarrollo y la innovación en cada uno de nuestros procesos.
                    </p>
                </div>

                <!-- Navegación de pestañas -->
                <div class="empresa-tabs-nav">
                    <button type="button" class="empresa-tab-btn active" data-tab="tab-quienes-somos">
                        <i class="fas fa-landmark"></i> ¿Quiénes somos?
                    </button>
                    <button type="button" class="empresa-tab-btn" data-tab="tab-mision-vision">
                        <i class="fas fa-compass"></i> Misión y Visión
                    </button>
                    <button type="button" class="empresa-tab-btn" data-tab="tab-valores">
                        <i class="fas fa-medal"></i> Nuestros Valores
                    </button>
                    <button type="button" class="empresa-tab-btn" data-tab="tab-pilares">
                        <i class="fas fa-shield-alt"></i> Pilares de Gestión
                    </button>
                </div>

                <div class="empresa-body-layout">
                    <div class="empresa-tabs-content">
                        <!-- TAB 1: ¿Quiénes somos? -->
                        <div class="empresa-tab-pane active" id="tab-quienes-somos">
                            <div class="empresa-text-card">
                                <h3>
                                    <i class="fas fa-industry" style="color: var(--alcasa-accent)"></i> Industria Básica
                                    de Vanguardia
                                </h3>
                                <p id="empresa-txt">
                                    <strong>CVG Aluminio del Caroní, S.A. (CVG Alcasa)</strong> es la empresa pionera de
                                    la industria del aluminio en Venezuela, fundada el 14 de octubre de 1967. Como
                                    industria básica del Estado venezolano, tutelada por la
                                    <strong>Corporación Venezolana de Guayana (CVG)</strong> y adscrita al Ministerio
                                    del Poder Popular de Desarrollo Minero Ecológico, somos productora y
                                    comercializadora de cilindros, productos laminados y perfiles de extrusión.
                                </p>
                                <p style="margin-top: 15px">
                                    Contamos con tres áreas operativas estratégicas:
                                    <strong>Planta de Fundición</strong> (capacidad instalada de
                                    <strong>120.000 Tm/año</strong> en cilindros 6063 homogeneizados),
                                    <strong>Planta Extrusora de 7"</strong> (<strong>10.500 Tm/año</strong> en
                                    perfilería arquitectónica y estructural) y
                                    <strong>Planta de Laminación</strong> (Colada Continua de
                                    <strong>12.000 Tm/año</strong>, Laminador en Caliente Clecim-Cosim de
                                    <strong>120.000 Tm/año</strong> y Laminador en Frío "Hugo Chávez" de
                                    <strong>170.000 Tm/año</strong>).
                                </p>
                            </div>
                        </div>

                        <!-- TAB 2: Misión y Visión -->
                        <div class="empresa-tab-pane" id="tab-mision-vision">
                            <div class="empresa-grid-2col" style="grid-template-columns: 1fr 1fr">
                                <div class="empresa-text-card" style="border-left-color: var(--alcasa-blue)">
                                    <h3><i class="fas fa-bullseye" style="color: var(--alcasa-blue)"></i> Misión</h3>
                                    <p id="mision">
                                        Transformar y comercializar en forma eficiente los productos de aluminio
                                        garantizando el suministro de materia prima al sector transformador nacional,
                                        fomentando la diversificación productiva con mayor valor agregado, defendiendo la
                                        soberanía productiva y tecnológica.
                                    </p>
                                </div>
                                <div class="empresa-text-card" style="border-left-color: var(--alcasa-accent)">
                                    <h3><i class="fas fa-eye" style="color: var(--alcasa-accent)"></i> Visión</h3>
                                    <p id="vision">
                                        Posicionar a CVG Alcasa como impulsador de la industria del aluminio, permitiendo
                                        diversificar y transformar la materia prima en productos terminados, que aporten al
                                        sostenimiento socio-económico del país, bajo las premisas del nuevo modelo
                                        productivo que apunta al Socialismo del Siglo XXI.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- TAB 3: Valores Institucionales -->
                        <div class="empresa-tab-pane" id="tab-valores">
                            <div class="valores-grid">
                                <div class="valor-card">
                                    <div class="valor-icon"><i class="fas fa-award"></i></div>
                                    <h4>Excelencia</h4>
                                    <p>
                                        Nos esforzamos por superar las expectativas en cada proyecto, buscando siempre la
                                        máxima calidad y la mejora continua en todo lo que hacemos.
                                    </p>
                                </div>
                                <div class="valor-card">
                                    <div class="valor-icon"><i class="fas fa-handshake"></i></div>
                                    <h4>Compromiso</h4>
                                    <p>
                                        Estamos dedicados al éxito de nuestros clientes y del país. Asumimos sus objetivos
                                        como propios y trabajamos con pasión y responsabilidad.
                                    </p>
                                </div>
                                <div class="valor-card">
                                    <div class="valor-icon"><i class="fas fa-balance-scale"></i></div>
                                    <h4>Transparencia</h4>
                                    <p>
                                        Actuamos con honestidad e integridad. La comunicación clara y abierta es la base
                                        para construir relaciones de confianza duraderas.
                                    </p>
                                </div>
                                <div class="valor-card">
                                    <div class="valor-icon"><i class="fas fa-users"></i></div>
                                    <h4>Cooperación</h4>
                                    <p>
                                        Fomentamos el trabajo en equipo uniendo el talento y la experiencia técnica de
                                        nuestra clase trabajadora.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- TAB 4: Pilares de Gestión -->
                        <div class="empresa-tab-pane" id="tab-pilares">
                            <div class="valores-grid">
                                <div class="valor-card">
                                    <div class="valor-icon"><i class="fas fa-cogs"></i></div>
                                    <h4>Eficiencia Productiva</h4>
                                    <p>
                                        Maximizamos el uso de recursos y optimizamos procesos metalúrgicos para garantizar
                                        aluminio primario y transformado de alta calidad.
                                    </p>
                                </div>
                                <div class="valor-card">
                                    <div class="valor-icon"><i class="fas fa-user-graduate"></i></div>
                                    <h4>Talento Humano</h4>
                                    <p>
                                        Reconocemos a nuestros trabajadores como el motor fundamental de la industria,
                                        impulsando su capacitación y participación activa.
                                    </p>
                                </div>
                                <div class="valor-card">
                                    <div class="valor-icon"><i class="fas fa-hands-helping"></i></div>
                                    <h4>Compromiso Social</h4>
                                    <p>
                                        Generamos un impacto positivo tangible en las familias trabajadoras, en la educación
                                        y en las comunidades de la región Guayana.
                                    </p>
                                </div>
                                <div class="valor-card">
                                    <div class="valor-icon"><i class="fas fa-seedling"></i></div>
                                    <h4>Sostenibilidad Ambiental</h4>
                                    <p>
                                        Operamos con apego ecológico, promoviendo el reciclaje y protegiendo el entorno
                                        natural de la cuenca del Caroní.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Mascota institucional siempre visible a la derecha de las 4 pestañas -->
                    <aside class="welcome-mascot" aria-label="Mascota Institucional CVG Alcasa">
                        <img
                            src="<?php echo esc_url( cvg_alcasa_media_url( 'img/mascota-alcasa.png' ) ); ?>"
                            alt="Mascota Institucional CVG Alcasa"
                            class="mascot-img"
                        />
                    </aside>
                </div>
            </section>

            <!-- =========================================
             3. SECCIÓN: CONOCE NUESTROS PRODUCTOS (2 PRODUCTOS DESTACADOS EN INICIO + ENLACE A SECCIÓN COMPLETA)
             ========================================= -->
            <section id="productos" class="fold-reveal">
                <div class="section-header">
                    <h2 class="blur-text" data-delay="150" data-direction="top" data-animate-by="words">
                        Conoce Nuestros Productos
                    </h2>
                    <p>
                        Productos destacados del Catálogo Oficial CVG Alcasa 2025 — Explora nuestra sección completa con
                        los 33 productos en orden
                    </p>
                </div>

                <!-- VITRINA PRINCIPAL: SOLO 2 PRODUCTOS A LA VISTA (CILINDROS TOCHOS Y ROLLO DE ALUMINIO LISO O STUCCO) -->
                <div class="home-featured-products-grid" id="productosGlowingContainer">
                    <!-- Producto Destacado 1: Cilindros Tochos (#01 del Catálogo) -->
                    <article class="product-showcase-card" data-category="Fundición">
                        <div class="product-showcase-img-wrap">
                            <span class="product-showcase-order">#01 · Planta de Fundición</span>
                            <img
                                src="<?php echo esc_url( cvg_alcasa_media_url( 'img/productos/cilindros-tochos.jpg' ) ); ?>"
                                alt="Cilindros Tochos - Producto Final CVG Alcasa"
                                class="product-showcase-img"
                            />
                        </div>
                        <div class="product-showcase-content">
                            <div class="product-showcase-header">
                                <span class="product-showcase-sub">Cilindros de CVG Alcasa · Billet Cylinders</span>
                                <h3>Cilindros Tochos</h3>
                            </div>
                            <p class="product-showcase-desc">
                                Cilindros de aluminio primario homogeneizados en hornos de tratamiento térmico, fundidos
                                en colada vertical continua y cortados a medida para alimentar prensas de extrusión con
                                máxima pureza y precisión metalúrgica.
                            </p>
                            <ul class="product-showcase-specs">
                                <li>
                                    <strong><i class="fas fa-atom"></i> Aleación:</strong> 6063 / S6063
                                </li>
                                <li>
                                    <strong><i class="fas fa-fire-flame-curved"></i> Temple:</strong> T5 (Homogenizado)
                                </li>
                                <li>
                                    <strong><i class="fas fa-circle-dot"></i> Diámetro:</strong> 7" (177,8 mm)
                                </li>
                                <li>
                                    <strong><i class="fas fa-ruler-horizontal"></i> Longitud:</strong> Cortados a medida
                                </li>
                            </ul>
                            <div class="product-showcase-actions">
                                <button
                                    type="button"
                                    class="btn-catalog-cotizar"
                                    data-producto="Cilindros Tochos (Fundición)"
                                >
                                    <i class="fas fa-file-invoice"></i> Cotizar Producto
                                </button>
                                <button type="button" class="btn-catalog-ficha" data-product-index="0">
                                    <i class="fas fa-file-lines"></i> Ficha Técnica
                                </button>
                            </div>
                        </div>
                    </article>

                    <!-- Producto Destacado 2: Rollo de aluminio liso o stucco (#29 del Catálogo) -->
                    <article class="product-showcase-card" data-category="Laminación">
                        <div class="product-showcase-img-wrap">
                            <span class="product-showcase-order">#29 · Planta de Laminación</span>
                            <img
                                src="<?php echo esc_url( cvg_alcasa_media_url( 'img/productos/rollo-aluminio-liso-stucco.jpg' ) ); ?>"
                                alt="Rollo de aluminio liso o stucco - Producto Final CVG Alcasa"
                                class="product-showcase-img"
                            />
                        </div>
                        <div class="product-showcase-content">
                            <div class="product-showcase-header">
                                <span class="product-showcase-sub"
                                    >Laminados de CVG Alcasa · Smooth or Stucco Roll</span
                                >
                                <h3>Rollo de aluminio liso o stucco</h3>
                            </div>
                            <p class="product-showcase-desc">
                                Bobina de aluminio de bajo espesor laminada en frío con superficie lisa brillante o
                                grabada stucco de calibre uniforme, ideal para líneas de acanalado de techos,
                                aislamiento térmico, refrigeración, ductería y empaques.
                            </p>
                            <ul class="product-showcase-specs">
                                <li>
                                    <strong><i class="fas fa-layer-group"></i> Aleación:</strong> 1050, 1100 y 3003
                                </li>
                                <li>
                                    <strong><i class="fas fa-sliders"></i> Temple:</strong> F/H - O / H-14 / H-16 / H-18
                                </li>
                                <li>
                                    <strong><i class="fas fa-compress"></i> Espesor:</strong> De 0.3 hasta 0.9 mm
                                </li>
                                <li>
                                    <strong><i class="fas fa-arrows-left-right"></i> Ancho / Acabado:</strong> 1220 mm ·
                                    Liso y stucco
                                </li>
                            </ul>
                            <div class="product-showcase-actions">
                                <button
                                    type="button"
                                    class="btn-catalog-cotizar"
                                    data-producto="Rollo de aluminio liso o stucco (Laminación)"
                                >
                                    <i class="fas fa-file-invoice"></i> Cotizar Producto
                                </button>
                                <button type="button" class="btn-catalog-ficha" data-product-index="28">
                                    <i class="fas fa-file-lines"></i> Ficha Técnica
                                </button>
                            </div>
                        </div>
                    </article>
                </div>

                <!-- VENTANA FLOTANTE (MODAL) DE FICHA TÉCNICA DETALLADA -->
                <div
                    class="ficha-modal-backdrop"
                    id="productFichaPanel"
                    style="display: none"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="fichaTituloTexto"
                >
                    <div class="ficha-modal-dialog">
                        <div class="ficha-header">
                            <div>
                                <div class="ficha-kicker-row">
                                    <span class="ficha-kicker-badge" id="fichaBadgeOrden">#01 · Fundición</span>
                                    <span class="ficha-kicker-en" id="fichaNombreIngles">Billet Cylinders</span>
                                </div>
                                <h4>
                                    <i class="fas fa-certificate" style="color: var(--alcasa-accent-light)"></i>
                                    <span id="fichaTituloTexto">Cilindros Tochos</span>
                                </h4>
                                <div class="ficha-sub" id="fichaAleacion">
                                    Serie AA 6063 / S6063 — Temple T5 (Homogenizado)
                                </div>
                            </div>
                            <button
                                type="button"
                                class="ficha-close-btn"
                                id="fichaCloseBtn"
                                aria-label="Cerrar ficha técnica"
                            >
                                <i class="fas fa-times"></i>
                            </button>
                        </div>

                        <div class="ficha-modal-body">
                            <!-- Resumen superior con imagen del producto y descripción -->
                            <div class="ficha-overview-box">
                                <div class="ficha-overview-img-wrap">
                                    <img
                                        src="<?php echo esc_url( cvg_alcasa_media_url( 'img/productos/cilindros-tochos.jpg' ) ); ?>"
                                        alt="Producto CVG Alcasa"
                                        id="fichaImagenProducto"
                                    />
                                </div>
                                <div class="ficha-overview-info">
                                    <div class="ficha-overview-label">
                                        <i class="fas fa-circle-info"></i> Descripción General del Producto
                                    </div>
                                    <p id="fichaDescTexto">
                                        Cilindros de aluminio primario homogeneizados en aleación 6063/S6063 temple T5 y
                                        diámetro 7", cortados a medida para alimentar prensas de extrusión con máxima
                                        precisión metalúrgica.
                                    </p>
                                    <div class="ficha-spec-summary-pill" id="fichaSpecResumen">
                                        <i class="fas fa-microchip"></i> Aleación: 6063/S6063 | Temple: T5 | Diámetro:
                                        7" | Longitud: Cortados a medida | Homogenizado
                                    </div>
                                </div>
                            </div>

                            <!-- Cuadrícula ordenada de especificaciones técnicas -->
                            <div class="ficha-section-subtitle">
                                <i class="fas fa-sliders"></i> Especificaciones Metalúrgicas y Técnicas de Fábrica
                            </div>
                            <div class="ficha-grid">
                                <div class="ficha-item">
                                    <div class="ficha-item-title">
                                        <i class="fas fa-layer-group"></i> Aleación y Temple Oficial
                                    </div>
                                    <div class="ficha-item-value" id="fichaAleacionBox">
                                        Serie AA 6063 / S6063 — Temple T5 (Homogenizado)
                                    </div>
                                </div>
                                <div class="ficha-item">
                                    <div class="ficha-item-title">
                                        <i class="fas fa-flask"></i> Composición Química &amp; Acabado
                                    </div>
                                    <div class="ficha-item-value" id="fichaPureza">
                                        Aluminio primario aleado con Silicio (Si) y Magnesio (Mg) homogeneizado en
                                        hornos de tratamiento térmico
                                    </div>
                                </div>
                                <div class="ficha-item">
                                    <div class="ficha-item-title">
                                        <i class="fas fa-ruler-combined"></i> Dimensiones &amp; Presentaciones
                                    </div>
                                    <div class="ficha-item-value" id="fichaPresentaciones">
                                        Diámetro 7" (177,8 mm) | Longitud: Cortados a medida según requerimiento de
                                        prensa
                                    </div>
                                </div>
                                <div class="ficha-item">
                                    <div class="ficha-item-title">
                                        <i class="fas fa-boxes-stacked"></i> Propiedades &amp; Empaque por Bulto
                                    </div>
                                    <div class="ficha-item-value" id="fichaPropiedades">
                                        Estructura cristalina uniforme, alta fluidez de extrusión y excelente respuesta
                                        al anodizado
                                    </div>
                                </div>
                                <div class="ficha-item">
                                    <div class="ficha-item-title">
                                        <i class="fas fa-shield-halved"></i> Normas Técnicas &amp; Catálogo
                                    </div>
                                    <div class="ficha-item-value" id="fichaNormas">
                                        Catálogo Oficial CVG Alcasa 2025 / COVENIN 284 / ASTM B221
                                    </div>
                                </div>
                                <div class="ficha-item">
                                    <div class="ficha-item-title">
                                        <i class="fas fa-industry"></i> Usos &amp; Aplicaciones Industriales
                                    </div>
                                    <div class="ficha-item-value" id="fichaUsos">
                                        Materia prima directa para prensas extrusoras de perfilería arquitectónica,
                                        estructural y tubular.
                                    </div>
                                </div>
                            </div>

                            <!-- Tabla detallada de Códigos, Dimensiones, Piezas por Bulto y Peso -->
                            <div id="fichaTablaCodigosWrap" style="margin-top: 18px"></div>
                        </div>

                        <div class="ficha-actions">
                            <button
                                type="button"
                                class="btn-catalog-cotizar"
                                id="fichaBtnCotizar"
                                data-producto="Cilindros Tochos (Fundición)"
                                style="flex: 0 0 auto; padding: 11px 24px"
                            >
                                <i class="fas fa-file-invoice"></i> Cotizar esta Especificación
                            </button>
                            <a
                                href="<?php echo esc_url( cvg_alcasa_media_url( 'media/CATALOGO_CVG_ALCASA_2025.pdf' ) ); ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="btn-modal-secondary"
                            >
                                <i class="fas fa-file-pdf"></i> Catálogo PDF 2025
                            </a>
                            <button
                                type="button"
                                class="btn-modal-close"
                                id="fichaBtnCerrarFooter"
                                style="margin-left: auto"
                            >
                                <i class="fas fa-times"></i> Cerrar
                            </button>
                        </div>
                    </div>
                </div>

                <!-- CTA PRINCIPAL A LA SECCIÓN COMPLETA DE PRODUCTOS (33 PRODUCTOS EN ORDEN) -->
                <div class="productos-home-cta-banner">
                    <div class="productos-home-cta-text">
                        <h4>
                            <i class="fas fa-boxes-stacked" style="color: var(--alcasa-accent-light)"></i> Catálogo
                            Completo CVG Alcasa 2025 (33 Productos en Orden)
                        </h4>
                        <p>
                            Explora todos nuestros productos de Fundición (Cilindros), Extrusión (Tubos, Ángulos,
                            Ventanas, Puertas, Fachadas) y Laminación (Rollos y Láminas Noral / Frescalum) con imagen de
                            producto terminado y tablas técnicas.
                        </p>
                    </div>
                    <div class="productos-home-cta-buttons">
                        <a href="<?php echo esc_url( cvg_alcasa_page_url( 'productos' ) ); ?>" class="btn-ver-todos-productos">
                            <i class="fas fa-th-list"></i> Ver Todos los Productos (33)
                            <i class="fas fa-arrow-right"></i>
                        </a>
                        <a
                            href="<?php echo esc_url( cvg_alcasa_media_url( 'media/CATALOGO_CVG_ALCASA_2025.pdf' ) ); ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="btn-outline-corp btn-cta-banner-white"
                        >
                            <i class="fas fa-file-pdf"></i> Descargar Catálogo CVG Alcasa 2025 (PDF)
                        </a>
                    </div>
                </div>

                <!-- Enlaces directos por línea hacia la sección de productos -->
                <div class="productos-extra-links">
                    <a href="<?php echo esc_url( add_query_arg( array( 'linea' => 'Fundición' ), cvg_alcasa_page_url( 'productos' ) ) ); ?>" class="btn-outline-corp"
                        ><i class="fas fa-fire"></i> Cilindros / Fundición (2)</a
                    >
                    <a href="<?php echo esc_url( add_query_arg( array( 'linea' => 'Extrusión' ), cvg_alcasa_page_url( 'productos' ) ) ); ?>" class="btn-outline-corp"
                        ><i class="fas fa-cubes"></i> Perfilería / Extrusión (24)</a
                    >
                    <a href="<?php echo esc_url( add_query_arg( array( 'linea' => 'Laminación' ), cvg_alcasa_page_url( 'productos' ) ) ); ?>" class="btn-outline-corp"
                        ><i class="fas fa-layer-group"></i> Laminados / Laminación (7)</a
                    >
                </div>

                <!-- ACORDEÓN DE PREGUNTAS FRECUENTES (FAQ) -->
                <div class="faq-box" id="faq">
                    <div class="faq-box-header">
                        <h3 class="blur-text" data-delay="150" data-direction="top" data-animate-by="words">
                            <i class="fas fa-question-circle" style="color: var(--alcasa-accent)"></i> Preguntas
                            Frecuentes
                        </h3>
                        <p>Respuestas inmediatas a las consultas comerciales más habituales</p>
                    </div>

                    <div class="faq-grid">
                        <div class="faq-item open">
                            <div class="faq-question">
                                <span>¿Cómo puedo realizar un pedido?</span>
                                <i class="fas fa-chevron-down faq-icon"></i>
                            </div>
                            <div class="faq-answer">
                                Comunícate directamente con nuestro departamento de Comercialización a través del
                                formulario inferior o llamando a nuestros números directos. Se asignará un asesor
                                comercial que evaluará tu requerimiento, ficha técnica del producto, volumen solicitado
                                y condiciones de despacho.
                            </div>
                        </div>

                        <div class="faq-item">
                            <div class="faq-question">
                                <span>¿En cuánto tiempo obtendré mi pedido?</span>
                                <i class="fas fa-chevron-down faq-icon"></i>
                            </div>
                            <div class="faq-answer">
                                El tiempo de entrega depende del tipo de producto y el volumen requerido, pero los
                                despachos más comunes tardan entre <strong>10 a 12 días hábiles</strong> tras la
                                confirmación de la orden técnica y comercial.
                            </div>
                        </div>

                        <div class="faq-item">
                            <div class="faq-question">
                                <span>¿Cómo se gestiona la exportación y distribución nacional?</span>
                                <i class="fas fa-chevron-down faq-icon"></i>
                            </div>
                            <div class="faq-answer">
                                Para el sector transformador nacional despachamos directamente desde nuestras plantas en
                                Matanzas. En operaciones de exportación y convenios estratégicos, nuestro precio y
                                logística se coordinan con las normativas portuarias y aduaneras vigentes de la
                                República Bolivariana de Venezuela.
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- =========================================
             4. SECCIÓN: PULSO INDUSTRIAL CVG ALCASA (TOP 10 NOTICIAS CON MINIATURA, DESCRIPCIÓN, FECHA Y HORA)
             ========================================= -->
            <section id="prensa" class="fold-reveal">
                <div class="section-header">
                    <span class="prensa-section-kicker"
                        ><i class="fas fa-bolt"></i> Informativo Oficial en Tiempo Real · CVG Aluminio del Caroní,
                        S.A.</span
                    >
                    <h2 class="blur-text" data-delay="150" data-direction="top" data-animate-by="words">
                        Pulso Industrial CVG Alcasa
                    </h2>
                    <p>
                        Las 10 noticias, circulares y avances estratégicos más importantes de CVG Alcasa con miniatura,
                        resumen, fecha y hora oficial
                    </p>
                </div>

                <!-- Estado de conexión con la API de Noticias -->
                <div class="prensa-api-status" id="prensaApiCounter">
                    <i class="fas fa-spinner fa-spin" style="color: var(--alcasa-accent)"></i>
                    <span>Sincronizando las 10 noticias más importantes de CVG Alcasa...</span>
                </div>

                <!-- Ventana Flotante (Modal) de Vista Previa de Noticia -->
                <div
                    class="ficha-modal-backdrop"
                    id="noticiaDetailPanel"
                    style="display: none"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="noticiaPanelTitulo"
                >
                    <div class="ficha-modal-dialog noticia-modal-dialog">
                        <div class="ficha-header">
                            <div>
                                <div class="ficha-kicker-row">
                                    <span class="ficha-kicker-badge" id="noticiaPanelCategoria"
                                        ><i class="fas fa-tag"></i> Institucional</span
                                    >
                                    <span class="ficha-kicker-en" id="noticiaPanelMeta"></span>
                                </div>
                                <h4>
                                    <i class="fas fa-newspaper" style="color: var(--alcasa-accent-light)"></i>
                                    <span id="noticiaPanelTitulo">Comunicado Oficial CVG Alcasa</span>
                                </h4>
                            </div>
                            <button
                                type="button"
                                class="ficha-close-btn"
                                id="noticiaPanelCloseBtn"
                                aria-label="Cerrar vista rápida"
                            >
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <div class="ficha-modal-body">
                            <div class="noticia-panel-body">
                                <div class="noticia-panel-img-wrap">
                                    <img
                                        id="noticiaPanelImg"
                                        src="<?php echo esc_url( cvg_alcasa_media_url( 'img/placeholder.svg' ) ); ?>"
                                        alt="Imagen de la noticia CVG Alcasa"
                                    />
                                </div>
                                <div class="noticia-panel-text-wrap">
                                    <div class="ficha-overview-label" style="margin-bottom: 8px">
                                        <i class="fas fa-file-lines"></i> Resumen del Comunicado Oficial
                                    </div>
                                    <p id="noticiaPanelResumen"></p>
                                </div>
                            </div>
                        </div>
                        <div class="ficha-actions">
                            <a
                                id="noticiaPanelLink"
                                href="<?php echo esc_url( cvg_alcasa_news_portal_url() . '/?page=1' ); ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="btn-ver-todos-productos"
                            >
                                <i class="fas fa-up-right-from-square"></i> Abrir Nota Original en el Periódico Digital
                            </a>
                            <button
                                type="button"
                                class="btn-modal-close"
                                id="noticiaModalCloseFooterBtn"
                                style="margin-left: auto"
                            >
                                <i class="fas fa-times"></i> Cerrar Vista Previa
                            </button>
                        </div>
                    </div>
                </div>

                <?php
                /*
                 * Contenedor hidratado por app.js: consulta primero ALCASA_WP.noticiasUrl
                 * (/wp-json/alcasa/v1/noticias), degrada a noticiasFallbackUrl (noticias.json)
                 * y, si todo falla, activa el iframe diferido #prensaIframeFallback.
                 */
                ?>
                <!-- Contenedor dinámico donde se renderizan las 10 noticias más importantes (1 Destacada + 9 en Grilla 3x3) -->
                <div id="prensaNoticiasContainer">
                    <div class="prensa-layout-wrapper" id="prensaNoticiasGrid" data-max="10"></div>
                </div>

                <!-- Contenedor de iframe de respaldo si la API no responde -->
                <div class="prensa-iframe-fallback" id="prensaIframeFallback">
                    <iframe
                        data-src="<?php echo esc_url( cvg_alcasa_page_url( 'periodico' ) ); ?>"
                        id="prensaIframeEl"
                        title="Periódico Digital de CVG Alcasa"
                    ></iframe>
                </div>

                <div
                    style="
                        display: flex;
                        justify-content: center;
                        align-items: center;
                        gap: 16px;
                        flex-wrap: wrap;
                        margin-top: 28px;
                    "
                >
                    <button
                        type="button"
                        class="btn-outline-corp"
                        id="btnMostrarMasPrensa"
                        style="display: none; cursor: pointer"
                    >
                        <i class="fas fa-plus-circle"></i> Ver más noticias anteriores
                    </button>
                    <a href="<?php echo esc_url( cvg_alcasa_page_url( 'prensa' ) ); ?>" class="btn-prensa">
                        <i class="fas fa-newspaper"></i> Explorar Portal Informativo Completo
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
            </section>

            <!-- =========================================
             5. SECCIÓN: OPORTUNIDADES LABORALES (POSTULACIÓN DE CV CON /api/cv.php -> /contactos.html)
             ========================================= -->
            <section class="oportunidades-section fold-reveal" id="oportunidades">
                <div id="empleo"></div>
                <div class="section-header">
                    <h2 class="blur-text" data-delay="150" data-direction="top" data-animate-by="words">
                        Oportunidades Laborales
                    </h2>
                    <p>
                        Forma parte de la familia industrial pionera del aluminio en Venezuela. Postula tu síntesis
                        curricular (CV)
                    </p>
                </div>

                <div class="oportunidades-grid oportunidades-grid-single">
                    <!-- Formulario Único: Envía tu Síntesis Curricular (CV) -->
                    <div class="cv-form-card">
                        <h3><i class="fas fa-file-arrow-up"></i> Envía tu Síntesis Curricular (CV)</h3>
                        <p class="cv-form-subtitle">
                            Completa tus datos profesionales y adjunta tu currículum actualizado para optar por una
                            vacante.
                        </p>

                        <?php
                        /*
                         * En WordPress app.js intercepta el submit y envía FormData a ALCASA_WP.cvUrl
                         * (/wp-json/alcasa/v1/cv) con X-WP-Nonce; action="/api/cv.php" se mantiene
                         * únicamente por paridad con el portal estático raíz.
                         */
                        ?>
                        <form
                            id="formPostulacionCV"
                            class="cv-form"
                            action="<?php echo esc_url( rest_url( 'alcasa/v1/cv' ) ); ?>"
                            method="POST"
                            enctype="multipart/form-data"
                            autocomplete="off"
                        >
                            <div class="cv-form-row">
                                <div class="cv-field">
                                    <label for="cv-nombre">Nombres y Apellidos *</label>
                                    <input
                                        type="text"
                                        id="cv-nombre"
                                        name="nombre"
                                        required
                                        maxlength="120"
                                        placeholder="Ej. Carlos Rodríguez"
                                    />
                                </div>
                                <div class="cv-field">
                                    <label for="cv-cedula">Cédula de Identidad *</label>
                                    <input
                                        type="text"
                                        id="cv-cedula"
                                        name="cedula"
                                        required
                                        maxlength="20"
                                        placeholder="Ej. V-18.543.210"
                                    />
                                </div>
                            </div>

                            <div class="cv-form-row">
                                <div class="cv-field">
                                    <label for="cv-correo">Correo Electrónico *</label>
                                    <input
                                        type="email"
                                        id="cv-correo"
                                        name="correo"
                                        required
                                        maxlength="120"
                                        placeholder="tucorreo@ejemplo.com"
                                    />
                                </div>
                                <div class="cv-field">
                                    <label for="cv-telefono">Teléfono / WhatsApp *</label>
                                    <input
                                        type="tel"
                                        id="cv-telefono"
                                        name="telefono"
                                        required
                                        maxlength="35"
                                        placeholder="Ej. 0414-8501234"
                                    />
                                </div>
                            </div>

                            <div class="cv-form-row">
                                <div class="cv-field">
                                    <label for="cv-nivel">Nivel Académico / Título *</label>
                                    <select id="cv-nivel" name="nivel" required>
                                        <option value="">-- Selecciona tu nivel --</option>
                                        <option value="Ingeniero / Licenciado">Ingeniero / Licenciado</option>
                                        <option value="Técnico Superior Universitario (T.S.U.)">
                                            Técnico Superior Universitario (T.S.U.)
                                        </option>
                                        <option value="Técnico Medio / Oficio Industrial">
                                            Técnico Medio / Oficio Industrial
                                        </option>
                                        <option value="Especialista / Postgrado">Especialista / Postgrado</option>
                                        <option value="Pasante Universitario / Aprendiz INCES">
                                            Pasante Universitario / Aprendiz INCES
                                        </option>
                                    </select>
                                </div>
                                <div class="cv-field">
                                    <label for="cv-area">Área de Postulación *</label>
                                    <select id="cv-area" name="area" required>
                                        <option value="">-- Selecciona un área --</option>
                                        <option value="Operaciones de Planta (Fundición / Laminación / Extrusión)">
                                            Operaciones de Planta (Fundición / Laminación / Extrusión)
                                        </option>
                                        <option
                                            value="Mantenimiento Industrial (Mecánico / Eléctrico / Instrumentación)"
                                        >
                                            Mantenimiento Industrial (Mecánico / Eléctrico / Instrumentación)
                                        </option>
                                        <option value="Ingeniería, Metalurgia y Control de Calidad">
                                            Ingeniería, Metalurgia y Control de Calidad
                                        </option>
                                        <option value="Seguridad Industrial, Ambiente y Salud (SIAHO)">
                                            Seguridad Industrial, Ambiente y Salud (SIAHO)
                                        </option>
                                        <option value="Informática, Sistemas y Telecomunicaciones">
                                            Informática, Sistemas y Telecomunicaciones
                                        </option>
                                        <option value="Administración, Finanzas y Logística">
                                            Administración, Finanzas y Logística
                                        </option>
                                        <option value="Programa de Pasantías / Aprendices INCES">
                                            Programa de Pasantías / Aprendices INCES
                                        </option>
                                    </select>
                                </div>
                            </div>

                            <div class="cv-field">
                                <label for="cv-archivo">Adjuntar Síntesis Curricular (PDF, DOC, DOCX) *</label>
                                <div class="cv-file-dropzone" id="cvDropzone">
                                    <input
                                        type="file"
                                        id="cv-archivo"
                                        name="cv_archivo"
                                        accept=".pdf,.doc,.docx"
                                        required
                                    />
                                    <div class="cv-file-dropzone-content">
                                        <i class="fas fa-cloud-arrow-up" id="cvDropzoneIcon"></i>
                                        <span class="cv-file-dropzone-title" id="cvDropzoneTitle"
                                            >Haz clic o arrastra aquí tu archivo de CV</span
                                        >
                                        <span class="cv-file-dropzone-hint" id="cvDropzoneHint"
                                            >Formatos admitidos: PDF, DOC o DOCX (Máx. 10 MB)</span
                                        >
                                    </div>
                                </div>
                            </div>

                            <div class="cv-field">
                                <label for="cv-resumen">Resumen Profesional y Años de Experiencia</label>
                                <textarea
                                    id="cv-resumen"
                                    name="resumen"
                                    rows="3"
                                    maxlength="1200"
                                    placeholder="Describe brevemente tu profesión, especialidad técnica, años de experiencia y disponibilidad..."
                                ></textarea>
                            </div>

                            <div
                                style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap; margin-top: 4px"
                            >
                                <button
                                    type="submit"
                                    class="btn-contacto-enviar"
                                    id="btnEnviarCV"
                                    style="width: 100%; justify-content: center"
                                >
                                    <i class="fas fa-paper-plane"></i> Enviar Postulación y CV
                                </button>
                                <div
                                    class="contacto-mensaje"
                                    id="cvMensaje"
                                    role="status"
                                    style="width: 100%; text-align: center"
                                ></div>
                            </div>
                        </form>
                    </div>
                </div>
            </section>

            <!-- =========================================
             6. SECCIÓN: NUESTROS CLIENTES
             ========================================= -->
            <section class="clientes-section fold-reveal" id="clientes">
                <div class="section-header">
                    <h2 class="blur-text" data-delay="150" data-direction="top" data-animate-by="words">
                        Nuestros Clientes
                    </h2>
                    <p>Muestra de opiniones de clientes y aliados que confían en nuestro aluminio</p>
                </div>

                <div class="clientes-grid">
                    <div class="cliente-testimonio-card">
                        <div class="cliente-quote">
                            <i class="fas fa-quote-left"></i>
                            Una gran empresa con suministro oportuno y especificaciones exactas para grandes obras de
                            infraestructura en el país.
                        </div>
                        <div class="cliente-autor">
                            <div class="cliente-avatar">EA</div>
                            <div class="cliente-info">
                                <h5>Empresa Constructora</h5>
                                <span>Sector Infraestructura</span>
                            </div>
                        </div>
                    </div>

                    <div class="cliente-testimonio-card">
                        <div class="cliente-quote">
                            <i class="fas fa-quote-left"></i>
                            El aluminio es de calidad insuperable. La uniformidad de los perfiles extruidos y las
                            bobinas permite operar sin fallas en línea.
                        </div>
                        <div class="cliente-autor">
                            <div class="cliente-avatar">ED</div>
                            <div class="cliente-info">
                                <h5>Empresa Distribuidora</h5>
                                <span>Cadena de Suministro Nacional</span>
                            </div>
                        </div>
                    </div>

                    <div class="cliente-testimonio-card">
                        <div class="cliente-quote">
                            <i class="fas fa-quote-left"></i>
                            Excelente atención al cliente y gestión transparente de despachos para el sector
                            transformador nacional y de exportación.
                        </div>
                        <div class="cliente-autor">
                            <div class="cliente-avatar">EE</div>
                            <div class="cliente-info">
                                <h5>Empresa Exportadora</h5>
                                <span>Comercio Internacional</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- =========================================
             7. GALERÍA DE VIDEOS Y PROCESOS (ESTILO SALA DE PRENSA CON MINIATURA GIF)
             ========================================= -->
            <section id="galeria" class="fold-reveal">
                <div class="galeria-dashboard-header is-main">
                    <div class="galeria-dashboard-top">
                        <div class="galeria-dashboard-title-group">
                            <span class="galeria-subblock-kicker">
                                <i class="fas fa-photo-film"></i> Galería Audiovisual y Fotográfica · CVG Alcasa
                            </span>
                            <h2 class="blur-text" data-delay="150" data-direction="top" data-animate-by="words">
                                Galería de Procesos
                            </h2>
                        </div>
                        <span class="galeria-subblock-badge"><i class="fas fa-industry"></i> Videos y Fotografías</span>
                    </div>
                    <p class="galeria-dashboard-desc">
                        Conoce nuestras plantas en acción a través de videos institucionales y el registro fotográfico
                        de nuestras áreas productivas de <strong>Laminación</strong>, <strong>Fundición</strong>,
                        <strong>Extrusión</strong> y <strong>Compromiso Social</strong>.
                    </p>
                </div>

                <!-- Lista horizontal de videos institucionales -->
                <div class="prensa-list-horizontal" id="galeriaPrensaStyleList">
                    <!-- Video 1: Planta de Laminación -->
                    <article class="prensa-api-card prensa-card-horizontal is-top-news" data-video-index="0">
                        <div
                            class="prensa-api-thumb-wrap galeria-gif-thumb-wrap btn-ver-video"
                            data-video-index="0"
                            data-video-title="Planta de Laminación en Frío y Caliente"
                            data-video-badge="Planta de Laminación"
                            data-video-poster="<?php echo esc_url( cvg_alcasa_media_url( 'img/video-lami.jpg' ) ); ?>"
                            data-video-src="<?php echo esc_url( cvg_alcasa_media_url( 'media/videos/video-laminacion.mp4' ) ); ?>"
                            data-video-desc="Transformación continua del aluminio en láminas, bobinas y foil de alta precisión mediante trenes de laminación Clecim-Cosim y Laminador en Frío."
                            title="Clic para reproducir el video"
                        >
                            <img
                                src="<?php echo esc_url( cvg_alcasa_media_url( 'img/galeria/gif-laminacion.gif' ) ); ?>"
                                alt="Planta de Laminación en Frío y Caliente"
                                class="prensa-api-thumb"
                            />
                            <span class="galeria-gif-badge"><i class="fas fa-play"></i> 00:41</span>
                        </div>
                        <div class="prensa-api-card-body">
                            <div class="prensa-row-meta">
                                <span class="prensa-cat-badge"
                                    ><i class="fas fa-layer-group"></i> Planta de Laminación</span
                                >
                                <span class="prensa-strip-item"
                                    ><i class="fas fa-video"></i> Video Oficial del Proceso</span
                                >
                                <span class="prensa-strip-item"><i class="fas fa-clock"></i> Duración: 00:41 min</span>
                            </div>
                            <h3
                                class="prensa-api-title btn-ver-video"
                                data-video-index="0"
                                data-video-title="Planta de Laminación en Frío y Caliente"
                                data-video-badge="Planta de Laminación"
                                data-video-poster="<?php echo esc_url( cvg_alcasa_media_url( 'img/video-lami.jpg' ) ); ?>"
                                data-video-src="<?php echo esc_url( cvg_alcasa_media_url( 'media/videos/video-laminacion.mp4' ) ); ?>"
                                data-video-desc="Transformación continua del aluminio en láminas, bobinas y foil de alta precisión mediante trenes de laminación Clecim-Cosim y Laminador en Frío."
                            >
                                Planta de Laminación en Frío y Caliente
                            </h3>
                            <p class="prensa-api-excerpt">
                                Transformación continua del aluminio en láminas, bobinas y foil de alta precisión
                                mediante trenes de laminación que aseguran maleabilidad superior y calibrado
                                micrométrico.
                            </p>
                        </div>
                        <div class="prensa-api-footer">
                            <button
                                type="button"
                                class="btn-prensa-quickview-sm btn-ver-video"
                                data-video-index="0"
                                data-video-title="Planta de Laminación en Frío y Caliente"
                                data-video-badge="Planta de Laminación"
                                data-video-poster="<?php echo esc_url( cvg_alcasa_media_url( 'img/video-lami.jpg' ) ); ?>"
                                data-video-src="<?php echo esc_url( cvg_alcasa_media_url( 'media/videos/video-laminacion.mp4' ) ); ?>"
                                data-video-desc="Transformación continua del aluminio en láminas, bobinas y foil de alta precisión mediante trenes de laminación Clecim-Cosim y Laminador en Frío."
                            >
                                <i class="fas fa-play-circle"></i> Ver video
                            </button>
                            <a href="<?php echo esc_url( add_query_arg( array( 'cat' => 'Planta de Laminación' ), cvg_alcasa_page_url( 'galeria' ) ) ); ?>" class="btn-prensa-card">
                                Ver en Galería <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </article>

                    <!-- Video 2: Planta de Fundición -->
                    <article class="prensa-api-card prensa-card-horizontal" data-video-index="1">
                        <div
                            class="prensa-api-thumb-wrap galeria-gif-thumb-wrap btn-ver-video"
                            data-video-index="1"
                            data-video-title="Planta de Fundición y Hornos de Fusión"
                            data-video-badge="Planta de Fundición"
                            data-video-poster="<?php echo esc_url( cvg_alcasa_media_url( 'img/video-fund.jpg' ) ); ?>"
                            data-video-src="<?php echo esc_url( cvg_alcasa_media_url( 'media/videos/video-fundicion.mp4' ) ); ?>"
                            data-video-desc="Hornos de retención y colada vertical continua donde el aluminio primario se alea y purifica para la producción de cilindros tochos 6063 de calidad metalúrgica internacional."
                            title="Clic para reproducir el video"
                        >
                            <img
                                src="<?php echo esc_url( cvg_alcasa_media_url( 'img/galeria/gif-fundicion.gif' ) ); ?>"
                                alt="Planta de Fundición y Hornos de Fusión"
                                class="prensa-api-thumb"
                            />
                            <span class="galeria-gif-badge"><i class="fas fa-play"></i> 01:12</span>
                        </div>
                        <div class="prensa-api-card-body">
                            <div class="prensa-row-meta">
                                <span class="prensa-cat-badge"
                                    ><i class="fas fa-fire-burner"></i> Planta de Fundición</span
                                >
                                <span class="prensa-strip-item"
                                    ><i class="fas fa-video"></i> Video Oficial del Proceso</span
                                >
                                <span class="prensa-strip-item"><i class="fas fa-clock"></i> Duración: 01:12 min</span>
                            </div>
                            <h3
                                class="prensa-api-title btn-ver-video"
                                data-video-index="1"
                                data-video-title="Planta de Fundición y Hornos de Fusión"
                                data-video-badge="Planta de Fundición"
                                data-video-poster="<?php echo esc_url( cvg_alcasa_media_url( 'img/video-fund.jpg' ) ); ?>"
                                data-video-src="<?php echo esc_url( cvg_alcasa_media_url( 'media/videos/video-fundicion.mp4' ) ); ?>"
                                data-video-desc="Hornos de retención y colada vertical continua donde el aluminio primario se alea y purifica para la producción de cilindros tochos 6063 de calidad metalúrgica internacional."
                            >
                                Planta de Fundición y Hornos de Fusión
                            </h3>
                            <p class="prensa-api-excerpt">
                                Hornos de retención y colada vertical continua donde el aluminio primario se alea y
                                purifica para la producción de cilindros tochos 6063 homogeneizados de calidad
                                metalúrgica internacional.
                            </p>
                        </div>
                        <div class="prensa-api-footer">
                            <button
                                type="button"
                                class="btn-prensa-quickview-sm btn-ver-video"
                                data-video-index="1"
                                data-video-title="Planta de Fundición y Hornos de Fusión"
                                data-video-badge="Planta de Fundición"
                                data-video-poster="<?php echo esc_url( cvg_alcasa_media_url( 'img/video-fund.jpg' ) ); ?>"
                                data-video-src="<?php echo esc_url( cvg_alcasa_media_url( 'media/videos/video-fundicion.mp4' ) ); ?>"
                                data-video-desc="Hornos de retención y colada vertical continua donde el aluminio primario se alea y purifica para la producción de cilindros tochos 6063 de calidad metalúrgica internacional."
                            >
                                <i class="fas fa-play-circle"></i> Ver video
                            </button>
                            <a href="<?php echo esc_url( add_query_arg( array( 'cat' => 'Planta de Fundición' ), cvg_alcasa_page_url( 'galeria' ) ) ); ?>" class="btn-prensa-card">
                                Ver en Galería <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </article>

                    <!-- Video 3: Planta de Extrusión -->
                    <article class="prensa-api-card prensa-card-horizontal" data-video-index="2">
                        <div
                            class="prensa-api-thumb-wrap galeria-gif-thumb-wrap btn-ver-video"
                            data-video-index="2"
                            data-video-title="Planta de Extrusión y Prensas de Perfilería"
                            data-video-badge="Planta de Extrusión"
                            data-video-poster="<?php echo esc_url( cvg_alcasa_media_url( 'img/video-ext.jpg' ) ); ?>"
                            data-video-src="<?php echo esc_url( cvg_alcasa_media_url( 'media/videos/video-extrusion.mp4' ) ); ?>"
                            data-video-desc="Prensas de alta presión que moldean tochos en perfiles tubulares, angulares y arquitectónicos diseñados a medida para la industria de la construcción y el transporte."
                            title="Clic para reproducir el video"
                        >
                            <img
                                src="<?php echo esc_url( cvg_alcasa_media_url( 'img/galeria/gif-extrusion.gif' ) ); ?>"
                                alt="Planta de Extrusión y Prensas de Perfilería"
                                class="prensa-api-thumb"
                            />
                            <span class="galeria-gif-badge"><i class="fas fa-play"></i> 01:00</span>
                        </div>
                        <div class="prensa-api-card-body">
                            <div class="prensa-row-meta">
                                <span class="prensa-cat-badge"><i class="fas fa-cubes"></i> Planta de Extrusión</span>
                                <span class="prensa-strip-item"
                                    ><i class="fas fa-video"></i> Video Oficial del Proceso</span
                                >
                                <span class="prensa-strip-item"><i class="fas fa-clock"></i> Duración: 01:00 min</span>
                            </div>
                            <h3
                                class="prensa-api-title btn-ver-video"
                                data-video-index="2"
                                data-video-title="Planta de Extrusión y Prensas de Perfilería"
                                data-video-badge="Planta de Extrusión"
                                data-video-poster="<?php echo esc_url( cvg_alcasa_media_url( 'img/video-ext.jpg' ) ); ?>"
                                data-video-src="<?php echo esc_url( cvg_alcasa_media_url( 'media/videos/video-extrusion.mp4' ) ); ?>"
                                data-video-desc="Prensas de alta presión que moldean tochos en perfiles tubulares, angulares y arquitectónicos diseñados a medida para la industria de la construcción y el transporte."
                            >
                                Planta de Extrusión y Prensas de Perfilería
                            </h3>
                            <p class="prensa-api-excerpt">
                                Prensas de alta presión que moldean tochos en perfiles tubulares, angulares y
                                arquitectónicos diseñados a medida para la industria de la construcción y el transporte.
                            </p>
                        </div>
                        <div class="prensa-api-footer">
                            <button
                                type="button"
                                class="btn-prensa-quickview-sm btn-ver-video"
                                data-video-index="2"
                                data-video-title="Planta de Extrusión y Prensas de Perfilería"
                                data-video-badge="Planta de Extrusión"
                                data-video-poster="<?php echo esc_url( cvg_alcasa_media_url( 'img/video-ext.jpg' ) ); ?>"
                                data-video-src="<?php echo esc_url( cvg_alcasa_media_url( 'media/videos/video-extrusion.mp4' ) ); ?>"
                                data-video-desc="Prensas de alta presión que moldean tochos en perfiles tubulares, angulares y arquitectónicos diseñados a medida para la industria de la construcción y el transporte."
                            >
                                <i class="fas fa-play-circle"></i> Ver video
                            </button>
                            <a href="<?php echo esc_url( add_query_arg( array( 'cat' => 'Planta de Extrusión' ), cvg_alcasa_page_url( 'galeria' ) ) ); ?>" class="btn-prensa-card">
                                Ver en Galería <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </article>

                    <!-- Video 4: Taller Soberano de Ayudas Técnicas -->
                    <article class="prensa-api-card prensa-card-horizontal" data-video-index="3">
                        <div
                            class="prensa-api-thumb-wrap galeria-gif-thumb-wrap btn-ver-video"
                            data-video-index="3"
                            data-video-title="Taller Soberano de Ayudas Técnicas"
                            data-video-badge="Compromiso Social"
                            data-video-poster="<?php echo esc_url( cvg_alcasa_media_url( 'img/video-at.jpg' ) ); ?>"
                            data-video-src="<?php echo esc_url( cvg_alcasa_media_url( 'media/videos/video-ayudas-tecnicas.mp4' ) ); ?>"
                            data-video-desc="Fabricación de sillas de ruedas, andaderas, bastones y camas clínicas utilizando aluminio transformado en Guayana, brindando bienestar a familias y comunidades vulnerables."
                            title="Clic para reproducir el video"
                        >
                            <img
                                src="<?php echo esc_url( cvg_alcasa_media_url( 'img/galeria/gif-ayudas.gif' ) ); ?>"
                                alt="Taller Soberano de Ayudas Técnicas"
                                class="prensa-api-thumb"
                            />
                            <span class="galeria-gif-badge"><i class="fas fa-play"></i> 00:25</span>
                        </div>
                        <div class="prensa-api-card-body">
                            <div class="prensa-row-meta">
                                <span class="prensa-cat-badge"
                                    ><i class="fas fa-hands-helping"></i> Compromiso Social</span
                                >
                                <span class="prensa-strip-item"
                                    ><i class="fas fa-video"></i> Video Oficial del Proceso</span
                                >
                                <span class="prensa-strip-item"><i class="fas fa-clock"></i> Duración: 00:25 min</span>
                            </div>
                            <h3
                                class="prensa-api-title btn-ver-video"
                                data-video-index="3"
                                data-video-title="Taller Soberano de Ayudas Técnicas"
                                data-video-badge="Compromiso Social"
                                data-video-poster="<?php echo esc_url( cvg_alcasa_media_url( 'img/video-at.jpg' ) ); ?>"
                                data-video-src="<?php echo esc_url( cvg_alcasa_media_url( 'media/videos/video-ayudas-tecnicas.mp4' ) ); ?>"
                                data-video-desc="Fabricación de sillas de ruedas, andaderas, bastones y camas clínicas utilizando aluminio transformado en Guayana, brindando bienestar a familias y comunidades vulnerables."
                            >
                                Taller Soberano de Ayudas Técnicas
                            </h3>
                            <p class="prensa-api-excerpt">
                                Fabricación de sillas de ruedas, andaderas, bastones y camas clínicas utilizando
                                aluminio transformado en Guayana, brindando bienestar a familias y comunidades
                                vulnerables.
                            </p>
                        </div>
                        <div class="prensa-api-footer">
                            <button
                                type="button"
                                class="btn-prensa-quickview-sm btn-ver-video"
                                data-video-index="3"
                                data-video-title="Taller Soberano de Ayudas Técnicas"
                                data-video-badge="Compromiso Social"
                                data-video-poster="<?php echo esc_url( cvg_alcasa_media_url( 'img/video-at.jpg' ) ); ?>"
                                data-video-src="<?php echo esc_url( cvg_alcasa_media_url( 'media/videos/video-ayudas-tecnicas.mp4' ) ); ?>"
                                data-video-desc="Fabricación de sillas de ruedas, andaderas, bastones y camas clínicas utilizando aluminio transformado en Guayana, brindando bienestar a familias y comunidades vulnerables."
                            >
                                <i class="fas fa-play-circle"></i> Ver video
                            </button>
                            <a href="<?php echo esc_url( add_query_arg( array( 'cat' => 'Compromiso Social' ), cvg_alcasa_page_url( 'galeria' ) ) ); ?>" class="btn-prensa-card">
                                Ver en Galería <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </article>
                </div>

                <!-- Vitrina Fotográfica Institucional: Carrusel Coverflow de todas las imágenes -->
                <div class="galeria-home-colada-wrap" id="homeColadaSection">
                    <div class="galeria-dashboard-header">
                        <div class="galeria-dashboard-top">
                            <div class="galeria-dashboard-title-group">
                                <span class="galeria-subblock-kicker"
                                    ><i class="fas fa-camera-retro"></i> Registro Fotográfico Institucional · CVG
                                    Alcasa</span
                                >
                                <h3>Galería Fotográfica de Plantas y Talento</h3>
                            </div>
                            <span class="galeria-subblock-badge" id="homeGaleriaCountBadge"
                                >24 Fotografías · Plantas y Talento</span
                            >
                        </div>
                        <p class="galeria-dashboard-desc">
                            Recorre las fotografías oficiales de nuestras áreas productivas de
                            <strong>Laminación</strong>, <strong>Colada Continua</strong>, <strong>Fundición</strong>,
                            <strong>Extrusión</strong> y <strong>Compromiso Social</strong>. Haz clic en cualquier
                            imagen lateral para centrarla o en la principal para ampliarla.
                        </p>
                    </div>

                    <div
                        class="galeria-coverflow"
                        id="homeGaleriaCoverflow"
                        tabindex="0"
                        role="region"
                        aria-roledescription="carrusel"
                        aria-label="Galería fotográfica de CVG Alcasa"
                    >
                        <div class="galeria-coverflow-stage">
                            <button
                                type="button"
                                class="galeria-coverflow-nav prev"
                                id="homeGaleriaPrev"
                                aria-label="Fotografía anterior"
                            >
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="15 18 9 12 15 6"></polyline>
                                </svg>
                            </button>

                            <div class="galeria-coverflow-track" id="homeGaleriaTrack"></div>

                            <button
                                type="button"
                                class="galeria-coverflow-nav next"
                                id="homeGaleriaNext"
                                aria-label="Fotografía siguiente"
                            >
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="9 18 15 12 9 6"></polyline>
                                </svg>
                            </button>
                        </div>

                        <div class="galeria-coverflow-caption" aria-live="polite">
                            <div class="galeria-coverflow-caption-meta">
                                <span class="galeria-coverflow-cat" id="homeGaleriaCat">Galería CVG Alcasa</span>
                                <span class="galeria-coverflow-counter" id="homeGaleriaCounter">01 / 24</span>
                            </div>
                            <h4 class="galeria-coverflow-title" id="homeGaleriaTitle"></h4>
                            <p class="galeria-coverflow-desc" id="homeGaleriaDesc"></p>
                            <div class="galeria-coverflow-footer">
                                <div class="galeria-coverflow-progress" aria-hidden="true">
                                    <span class="galeria-coverflow-progress-bar" id="homeGaleriaProgressBar"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Botón de acceso a la Sección de Galería Completa (Videos + Fotografías) -->
                <div style="display: flex; justify-content: center; gap: 16px; flex-wrap: wrap; margin-top: 26px">
                    <a href="<?php echo esc_url( cvg_alcasa_page_url( 'galeria', 'galeriaColadaSection' ) ); ?>" class="btn-outline-corp">
                        <i class="fas fa-images"></i> Ver Serie de Colada Continua
                    </a>
                    <a href="<?php echo esc_url( cvg_alcasa_page_url( 'galeria' ) ); ?>" class="btn-ver-todos-productos">
                        <i class="fas fa-photo-film"></i> Explorar Galería Completa <i class="fas fa-arrow-right"></i>
                    </a>
                </div>

                <!-- Ventana Flotante (Lightbox) de Fotografías -->
                <div
                    class="ficha-modal-backdrop"
                    id="galeriaLightboxModal"
                    style="display: none"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="lightboxTitle"
                >
                    <div class="ficha-modal-dialog galeria-lightbox-dialog">
                        <div class="ficha-header">
                            <div>
                                <div class="ficha-kicker-row">
                                    <span class="ficha-kicker-badge" id="lightboxCatBadge"
                                        >Planta de Laminación · Colada Continua</span
                                    >
                                    <span class="ficha-kicker-en" id="lightboxCounter">Fotografía 1 de 9</span>
                                    <span class="galeria-lightbox-res" id="lightboxResBadge" style="display: none"></span>
                                </div>
                                <h4>
                                    <i class="fas fa-camera" style="color: var(--alcasa-accent-light)"></i>
                                    <span id="lightboxTitle">Línea de Colada Continua</span>
                                </h4>
                            </div>
                            <button
                                type="button"
                                class="ficha-close-btn"
                                id="lightboxCloseBtn"
                                aria-label="Cerrar fotografía"
                            >
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <div class="ficha-modal-body galeria-lightbox-body">
                            <div class="galeria-lightbox-stage" id="lightboxStage">
                                <button
                                    type="button"
                                    class="galeria-lightbox-nav prev"
                                    id="lightboxPrevBtn"
                                    aria-label="Fotografía anterior"
                                >
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
                                </button>
                                <img
                                    src="<?php echo esc_url( cvg_alcasa_media_url( 'img/galeria/colada-continua/colada-continua-06.jpg' ) ); ?>"
                                    alt="Fotografía CVG Alcasa"
                                    id="lightboxImage"
                                    class="galeria-lightbox-img"
                                    title="Clic para alternar resolución original 1:1"
                                />
                                <button
                                    type="button"
                                    class="galeria-lightbox-nav next"
                                    id="lightboxNextBtn"
                                    aria-label="Fotografía siguiente"
                                >
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                </button>
                            </div>
                            <p class="galeria-lightbox-desc" id="lightboxDesc"></p>
                            <div
                                class="galeria-lightbox-thumbs"
                                id="lightboxThumbs"
                                aria-label="Fotografías de la serie"
                            ></div>
                        </div>
                        <div class="ficha-actions">
                            <button type="button" class="btn-modal-secondary" id="lightboxNativeZoomBtn" aria-pressed="false">
                                <i class="fas fa-magnifying-glass-plus"></i> Ver 1:1 (Resolución Original)
                            </button>
                            <a
                                href="<?php echo esc_url( cvg_alcasa_media_url( 'img/galeria/colada-continua/colada-continua-06.jpg' ) ); ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="btn-modal-secondary"
                                id="lightboxOpenRawBtn"
                            >
                                <i class="fas fa-up-right-from-square"></i> Abrir Original
                            </a>
                            <a href="<?php echo esc_url( cvg_alcasa_page_url( 'galeria', 'galeriaColadaSection' ) ); ?>" class="btn-modal-secondary">
                                <i class="fas fa-photo-film"></i> Ir a Galería
                            </a>
                            <button
                                type="button"
                                class="btn-modal-close"
                                id="lightboxCloseFooterBtn"
                                style="margin-left: auto"
                            >
                                <i class="fas fa-times"></i> Cerrar Vista
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Ventana Flotante (Modal) de Reproducción de Video -->
                <div
                    class="ficha-modal-backdrop"
                    id="videoPlayerPanel"
                    style="display: none"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="videoPanelTitle"
                >
                    <div class="ficha-modal-dialog" style="max-width: 880px">
                        <div class="ficha-header">
                            <div>
                                <h4>
                                    <i class="fas fa-circle-play" style="color: var(--alcasa-accent-light)"></i>
                                    <span id="videoPanelTitle">Proceso Productivo</span>
                                </h4>
                                <div class="ficha-sub" id="videoPanelBadge">Galería Audiovisual CVG Alcasa</div>
                            </div>
                            <button
                                type="button"
                                class="ficha-close-btn"
                                id="videoPanelCloseBtn"
                                aria-label="Cerrar reproductor"
                            >
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <div class="ficha-modal-body">
                            <div id="videoPanelMedia" style="margin-bottom: 16px"></div>
                            <p
                                id="videoPanelDesc"
                                style="color: #334155; font-size: 0.96rem; line-height: 1.65; margin: 0"
                            ></p>
                        </div>
                        <div class="ficha-actions">
                            <a
                                href="<?php echo esc_url( cvg_alcasa_page_url( 'galeria' ) ); ?>"
                                class="btn-ver-todos-productos"
                                style="padding: 10px 20px; font-size: 0.88rem"
                            >
                                <i class="fas fa-photo-film"></i> Ir a la Galería Completa
                            </a>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <!-- =========================================
         8. SISTEMA DE ATENCIÓN AL CIUDADANO (OAC) — BANDA INSTITUCIONAL INDEPENDIENTE
         ========================================= -->
        <section id="oac-ciudadano" class="oac-band-section" aria-labelledby="oacTitulo">
            <div class="container">
                <div class="atencion-ciudadano-box">
                    <div class="atencion-ciudadano-content">
                        <div class="atencion-ciudadano-icon" aria-hidden="true">
                            <i class="fas fa-user-shield"></i>
                        </div>
                        <div class="atencion-ciudadano-texto">
                            <span class="oac-kicker-badge">
                                <i class="fas fa-landmark"></i> Oficina de Atención al Ciudadano · Plataforma Oficial en
                                Línea
                            </span>
                            <h2 id="oacTitulo" class="blur-text" data-delay="150" data-direction="top">
                                Sistema de Atención al Ciudadano (OAC)
                            </h2>
                            <p>
                                Registra tus peticiones, quejas, reclamos, sugerencias y denuncias en línea. Obtén un
                                número único con código QR para dar seguimiento a tu caso desde cualquier dispositivo.
                            </p>
                            <div class="oac-feature-pills">
                                <span><i class="fas fa-file-signature"></i> Peticiones y Reclamos</span>
                                <span><i class="fas fa-comments"></i> Sugerencias y Denuncias</span>
                                <span><i class="fas fa-qrcode"></i> Seguimiento con Código QR</span>
                            </div>
                        </div>
                    </div>
                    <div class="oac-cta-col">
                        <a
                            href="http://190.202.49.114:5050/"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="btn-atencion-ciudadano"
                        >
                            <i class="fas fa-external-link-alt"></i> Acceder al sistema OAC
                        </a>
                        <span class="oac-external-note">Abre el portal externo de gestión ciudadana</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- =========================================
         9. CONTÁCTANOS DIRECTAMENTE (/api/contacto.php) — BANDA CLARA DEDICADA
         ========================================= -->
        <section id="contacto-directo" class="contacto-band-section" aria-labelledby="contactoDirectoTitulo">
            <div class="container">
                <div class="contacto-band-header">
                    <span class="contacto-band-kicker">
                        <i class="fas fa-headset"></i> Comunicación Comercial y Atención Directa
                    </span>
                    <h2 id="contactoDirectoTitulo" class="contacto-band-title">Contáctanos Directamente</h2>
                    <p class="contacto-band-lead">
                        ¿Deseas cotizar productos, consultar disponibilidad o comunicarte con nuestro equipo de
                        comercialización? Déjanos tus datos y te responderemos a la brevedad.
                    </p>
                </div>

                <div class="contacto-directo-card fold-reveal">
                    <aside class="contacto-info-aside" aria-label="Canales directos de CVG Alcasa">
                        <div class="contacto-aside-head">
                            <span class="contacto-aside-eyebrow">Canales Oficiales</span>
                            <h3>Atención Comercial e Institucional</h3>
                            <p>
                                Este formulario envía tu solicitud directamente a la bandeja de atención de CVG Alcasa.
                            </p>
                        </div>

                        <ul class="contacto-aside-list">
                            <li>
                                <span class="contacto-aside-icon"><i class="fas fa-envelope"></i></span>
                                <div>
                                    <strong>Correo de Comercialización</strong>
                                    <span>comercializacion@alcasa.com.ve</span>
                                </div>
                            </li>
                            <li>
                                <span class="contacto-aside-icon"><i class="fas fa-phone-alt"></i></span>
                                <div>
                                    <strong>Teléfonos Corporativos</strong>
                                    <span>+58 (0286) 9801476 / +58 (0412) 2522272</span>
                                </div>
                            </li>
                            <li>
                                <span class="contacto-aside-icon"><i class="fas fa-clock"></i></span>
                                <div>
                                    <strong>Horario de Atención</strong>
                                    <span>Lunes a Viernes · 7:00 am – 4:00 pm</span>
                                </div>
                            </li>
                            <li>
                                <span class="contacto-aside-icon"><i class="fas fa-map-marker-alt"></i></span>
                                <div>
                                    <strong>Sede Principal</strong>
                                    <span>Zona Industrial Matanzas, Ciudad Guayana, Edo. Bolívar</span>
                                </div>
                            </li>
                        </ul>

                        <div class="contacto-aside-note">
                            <i class="fas fa-info-circle"></i>
                            <span>
                                Para denuncias, quejas o reclamos ciudadanos con código QR, utiliza el
                                <a href="#oac-ciudadano">Sistema OAC</a> ubicado en la sección superior.
                            </span>
                        </div>
                    </aside>

                    <div class="contacto-form-wrapper">
                        <div class="contacto-form-head">
                            <h3 class="contacto-titulo">
                                <i class="fas fa-envelope-open-text"></i> Envíanos tu Mensaje
                            </h3>
                            <p class="contacto-subtitulo">
                                Completa los campos obligatorios (*) y selecciona la línea o producto de tu interés.
                            </p>
                        </div>

                        <?php // Interceptado por app.js: envía JSON a ALCASA_WP.contactoUrl (/alcasa/v1/contacto) con X-WP-Nonce. ?>
                        <form id="formContacto" class="contacto-form" autocomplete="off">
                            <div class="contacto-row">
                                <div class="contacto-field">
                                    <label for="contacto-nombre">Nombre completo *</label>
                                    <input
                                        type="text"
                                        id="contacto-nombre"
                                        name="nombre"
                                        required
                                        maxlength="120"
                                        placeholder="Tu nombre y apellido"
                                    />
                                </div>
                                <div class="contacto-field">
                                    <label for="contacto-correo">Correo electrónico *</label>
                                    <input
                                        type="email"
                                        id="contacto-correo"
                                        name="correo"
                                        required
                                        maxlength="120"
                                        placeholder="tucorreo@ejemplo.com"
                                    />
                                </div>
                            </div>

                            <div class="contacto-row">
                                <div class="contacto-field">
                                    <label for="contacto-empresa">Empresa u Organización</label>
                                    <input
                                        type="text"
                                        id="contacto-empresa"
                                        name="empresa"
                                        maxlength="120"
                                        placeholder="Nombre de tu empresa"
                                    />
                                </div>
                                <div class="contacto-field">
                                    <label for="contacto-interes">Línea o Producto de interés</label>
                                    <select id="contacto-interes" name="interes">
                                        <option value="">-- Selecciona una opción --</option>
                                        <option value="Cilindros Tochos (Fundición)">
                                            Cilindros Tochos (Fundición)
                                        </option>
                                        <option value="Cilindros 120 a 220 pulgadas (Fundición)">
                                            Cilindros 120" a 220" (Fundición)
                                        </option>
                                        <option value="Rollo de aluminio liso o stucco (Laminación)">
                                            Rollo de aluminio liso o stucco (Laminación)
                                        </option>
                                        <option value="Rollo de aluminio liso 3-6mm (Laminación)">
                                            Rollo de aluminio liso 3-6 mm (Laminación)
                                        </option>
                                        <option value="Rollo liso o stucco espesor medio 1-2.99mm (Laminación)">
                                            Rollo liso o stucco espesor medio 1-2.99 mm (Laminación)
                                        </option>
                                        <option value="Láminas de aluminio a tamaño lisa o stucco (Laminación)">
                                            Láminas de aluminio lisa o stucco (Laminación)
                                        </option>
                                        <option value="Láminas de aluminio Noral Trapezoidal (Laminación)">
                                            Láminas Noral Trapezoidal (Laminación)
                                        </option>
                                        <option value="Láminas de aluminio Frescalum Sinusoidal (Laminación)">
                                            Láminas Frescalum Sinusoidal (Laminación)
                                        </option>
                                        <option value="Rollo Cinta (Laminación)">
                                            Rollo Cinta (Laminación)
                                        </option>
                                        <option value="Tubería Redonda, Rectangular y Cuadrada (Extrusión)">
                                            Tubería Redonda, Rectangular y Cuadrada (Extrusión)
                                        </option>
                                        <option value="Ángulos, Barandas y Cortineras (Extrusión)">
                                            Ángulos, Barandas y Cortineras (Extrusión)
                                        </option>
                                        <option
                                            value="Sistemas de Ventanas 744, Ecobel, Panorámica, Caroní, Proyectante (Extrusión)"
                                        >
                                            Sistemas de Ventanas (744, Ecobel, Panorámica, Caroní, Proyectante)
                                        </option>
                                        <option value="Fachadas, Vidrieras, Cielo Raso y Puertas (Extrusión)">
                                            Fachadas, Vidrieras, Cielo Raso y Puertas (Extrusión)
                                        </option>
                                        <option value="Registro de Proveedor">Registro de Proveedor</option>
                                        <option value="Comercialización General">Comercialización General</option>
                                        <option value="Otro">Otro</option>
                                    </select>
                                </div>
                            </div>

                            <div class="contacto-field contacto-field-full">
                                <label for="contacto-comentario">Comentario o Requerimiento</label>
                                <textarea
                                    id="contacto-comentario"
                                    name="comentario"
                                    rows="4"
                                    maxlength="2000"
                                    placeholder="Cuéntanos en qué podemos ayudarte..."
                                ></textarea>
                            </div>

                            <div class="contacto-actions">
                                <button type="submit" class="btn-contacto-enviar" id="btnContactoEnviar">
                                    <i class="fas fa-paper-plane"></i> Enviar Mensaje
                                </button>
                                <div class="contacto-mensaje" id="contactoMensaje" role="status"></div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </section>
<?php
get_footer();
