<?php
/**
 * Plantilla de respaldo obligatoria del tema CVG Alcasa v2.
 *
 * Jerarquía de plantillas de WordPress:
 * - Es el último nivel de fallback exigido por el núcleo para que el tema sea válido.
 * - Atiende cualquier ruta sin plantilla dedicada (páginas creadas libremente en
 *   wp-admin sin Template Name, entradas del blog, archivos o errores 404).
 * - Renderiza el Loop estándar de WordPress dentro del contenedor institucional
 *   `.content-wrapper > .page-header-box` heredando `header.php` y `footer.php`
 *   con `body#pagina-alcasa`.
 *
 * @package CVG_Alcasa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main class="content-wrapper">
	<section class="page-header-box">
		<div class="page-content">
			<?php // Loop estándar de WordPress para entradas/páginas sin plantilla a medida. ?>
			<?php if ( have_posts() ) : ?>
				<?php
				while ( have_posts() ) :
					the_post();
					?>
					<article id="post-<?php the_ID(); ?>" <?php post_class(); ?>>
						<h1><?php the_title(); ?></h1>
						<div class="entry-content">
							<?php the_content(); ?>
						</div>
					</article>
				<?php endwhile; ?>
			<?php else : ?>
				<?php // Estado vacío / 404 con textos escapados y retorno portable a la portada. ?>
				<h1><?php esc_html_e( 'Contenido no encontrado', 'cvg-alcasa' ); ?></h1>
				<p><?php esc_html_e( 'La sección solicitada no está disponible en este momento.', 'cvg-alcasa' ); ?></p>
				<p>
					<a href="<?php echo esc_url( cvg_alcasa_page_url( 'inicio' ) ); ?>" class="btn-prensa">
						<i class="fas fa-arrow-left"></i> Volver al Inicio
					</a>
				</p>
			<?php endif; ?>
		</div>
	</section>
</main>
<?php
get_footer();
