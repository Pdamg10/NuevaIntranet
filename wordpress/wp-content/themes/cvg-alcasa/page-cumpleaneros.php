<?php
/**
 * Template Name: Nuestros Cumpleañeros
 *
 * Directorio de cumpleaños del personal de CVG Alcasa con tarjeta descargable PNG/PDF.
 *
 * Jerarquía WP, assets condicionales y equivalencia:
 * - Equivale a `sitio/Empresa/CA/index.html` del portal raíz estático.
 * - Al estar asignada esta plantilla en wp-admin, `cvg_alcasa_body_id()` emite
 *   `id="pagina-cumpleanos"` y `functions.php` encola adicionalmente `cumpleanos.css`,
 *   `canvas-confetti` y `cumpleanos.js` (dependiendo de `cvg-alcasa-app`).
 *
 * Flujo de datos y contenedores DOM consumidos por `cumpleanos.js`:
 * - Nómina de personal: consultada desde `ALCASA_WP.cumpleanerosDataUrl`
 *   (`/wp-json/alcasa/v1/cumpleaneros` cuando `cvg-alcasa-core` está activo, o
 *   respaldo `/alcasa-data/cumpleaneros.json`). Las fotos del personal se resuelven
 *   bajo `ALCASA_WP.mediaBaseUrl`.
 * - Filtros y listado: `#cumple-dia`, `#cumple-mes`, `#cumple-consultar`, banner
 *   `#cumple-mensaje` (`#cumple-titulo`, `#cumple-texto`) y grilla `#cumple-grid`.
 * - Modal de tarjeta descargable (`#cumple-modal` / `#cumple-tarjeta`): utiliza el
 *   fondo corporativo `plantilla-cumpleanos.png` (vía `cvg_alcasa_media_url()`),
 *   puebla `#ct-foto`, `#ct-nombre`, `#ct-ficha`, `#ct-depto`, `#ct-gcia`, `#ct-fecha`,
 *   y expone exportación en imagen (`#cumple-btn-img`) o PDF (`#cumple-btn-pdf`).
 *
 * @package CVG_Alcasa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main class="content-wrapper cumple-main">
	<h1 class="cumple-sr">Cumpleañeros CVG Alcasa</h1>

	<?php // Controles de fecha poblados por cumpleanos.js (por defecto selecciona el día actual). ?>
	<section class="cumple-filtros" aria-label="Buscar cumpleañeros">
		<select id="cumple-dia" aria-label="Día"></select>
		<select id="cumple-mes" aria-label="Mes"></select>
		<button type="button" id="cumple-consultar" class="cumple-btn-consultar">Consultar</button>
	</section>

	<section class="cumple-mensaje" id="cumple-mensaje" hidden>
		<h2>
			<span class="cumple-emoji">🎂</span>
			<span class="cumple-titulo-grad" id="cumple-titulo">¡Feliz Cumpleaños te desea CVG Alcasa!</span>
			<span class="cumple-emoji">🎂</span>
		</h2>
		<p class="cumple-msg-personal" id="cumple-texto"></p>
		<p class="cumple-hint">
			<i class="fas fa-hand-pointer"></i> Haz clic en cualquier tarjeta para generar la felicitación personalizada y descargarla.
		</p>
	</section>

	<?php // Grilla de fichas individuales renderizada dinámicamente (aria-live anuncia resultados de búsqueda). ?>
	<section id="cumple-grid" class="cumple-grid" aria-live="polite" aria-label="Cumpleañeros"></section>
</main>

<?php // Modal de tarjeta de felicitación exportable a PNG o PDF (controlado por cumpleanos.js). ?>
<div class="cumple-modal" id="cumple-modal" role="dialog" aria-modal="true" aria-label="Tarjeta de cumpleaños" aria-hidden="true">
	<div class="cumple-modal-caja">
		<button type="button" class="cumple-modal-cerrar" id="cumple-cerrar" aria-label="Cerrar">
			<i class="fas fa-xmark"></i>
		</button>

		<div class="cumple-tarjeta" id="cumple-tarjeta">
			<img class="ct-fondo" src="<?php echo esc_url( cvg_alcasa_media_url( 'img/plantilla-cumpleanos.png' ) ); ?>" alt="" />
			<img class="ct-foto" id="ct-foto" alt="" />
			<div class="ct-texto">
				<h2 class="ct-nombre" id="ct-nombre"></h2>
				<span class="ct-ficha" id="ct-ficha"></span>
				<div class="ct-info">
					<div><b>DEPARTAMENTO</b><span id="ct-depto"></span></div>
					<div><b>GERENCIA</b><span id="ct-gcia"></span></div>
				</div>
				<p class="ct-msg">
					En este día tan especial, <strong id="ct-fecha"></strong>, CVG Aluminio del Caroní, S.A. se une a la celebración de tu cumpleaños y te desea un año lleno de salud, éxitos y bendiciones. ¡Gracias por tu valiosa labor y compromiso!
				</p>
			</div>
		</div>

		<div class="cumple-modal-acciones">
			<button type="button" class="cumple-btn-descarga" id="cumple-btn-img">
				<i class="fas fa-image"></i> Descargar imagen
			</button>
			<button type="button" class="cumple-btn-descarga cumple-btn-pdf" id="cumple-btn-pdf">
				<i class="fas fa-file-pdf"></i> Descargar PDF
			</button>
		</div>
	</div>
</div>
<?php
get_footer();
