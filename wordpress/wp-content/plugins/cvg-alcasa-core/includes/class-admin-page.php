<?php
/**
 * Panel unificado en `wp-admin` para gestionar Contactos Comerciales, Postulaciones (CV)
 * y diagnóstico del portal (MySQL, almacenamiento privado y conectividad `:5001`).
 *
 * Controles de seguridad aplicados en todo el módulo:
 * - Solo se enganchan acciones `admin_post_*` (nunca `admin_post_nopriv_*`), exigiendo sesión
 *   autenticada en WordPress.
 * - Cada handler y la vista validan explícitamente `current_user_can( 'manage_options' )`.
 * - Toda descarga, exportación y eliminación verifica un nonce contextual (`check_admin_referer`)
 *   vinculado al ID o tipo específico de operación para mitigar CSRF.
 * - Toda salida HTML se escapa según contexto (`esc_html`, `esc_attr`, `esc_url`).
 *
 * @package CVG_Alcasa_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CVG_Alcasa_Admin_Page {

	/** Slug único de la página principal en `wp-admin/admin.php?page=...`. */
	const MENU_SLUG = 'cvg-alcasa-bandejas';

	/**
	 * Registra el menú administrativo y los endpoints autenticados de `admin-post.php`.
	 * Se invoca únicamente cuando `is_admin()` es verdadero desde `cvg_alcasa_core_boot()`.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_cvg_alcasa_download_cv', array( __CLASS__, 'handle_download_cv' ) );
		add_action( 'admin_post_cvg_alcasa_export_csv', array( __CLASS__, 'handle_export_csv' ) );
		add_action( 'admin_post_cvg_alcasa_delete_item', array( __CLASS__, 'handle_delete_item' ) );
	}

	/**
	 * Añade el ítem de nivel superior "CVG Alcasa" al menú lateral de `wp-admin` (posición 26, tras Comentarios).
	 */
	public static function add_menu(): void {
		add_menu_page(
			'CVG Alcasa — Bandejas',
			'CVG Alcasa',
			'manage_options',
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-building',
			26
		);
	}

	/**
	 * Descarga segura de CV únicamente para administradores autenticados.
	 *
	 * Flujo de seguridad:
	 * 1. Verifica capacidad `manage_options` y nonce específico `cvg_alcasa_dl_cv_{id}`.
	 * 2. Busca la postulación en MySQL y resuelve la ruta física con `resolve_safe_path()`
	 *    (bloquea path traversal, symlinks fuera del directorio y nombres manipulados).
	 * 3. Fuerza descarga (`Content-Disposition: attachment`) con `nocache_headers()` y
	 *    `X-Content-Type-Options: nosniff` para evitar ejecución/renderizado inline en el navegador.
	 */
	public static function handle_download_cv(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos para descargar currículos.', 'cvg-alcasa-core' ), 403 );
		}

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'cvg_alcasa_dl_cv_' . $id );

		$row = CVG_Alcasa_DB::get_postulacion_by_id( $id );
		if ( ! $row || empty( $row['archivo'] ) ) {
			wp_die( esc_html__( 'Postulación o archivo no encontrado.', 'cvg-alcasa-core' ), 404 );
		}

		$path = CVG_Alcasa_CV_Storage::resolve_safe_path( (string) $row['archivo'] );
		if ( null === $path ) {
			wp_die( esc_html__( 'Archivo CV no disponible en el almacenamiento privado.', 'cvg-alcasa-core' ), 404 );
		}

		// Sanitiza el nombre sugerido de descarga para evitar inyección de cabeceras HTTP o comillas.
		$download_name = sanitize_file_name( (string) ( $row['archivo_original'] ?: $row['archivo'] ) );
		$ext           = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$mime_map      = array(
			'pdf'  => 'application/pdf',
			'doc'  => 'application/msword',
			'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		);
		$mime = $mime_map[ $ext ] ?? 'application/octet-stream';

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: attachment; filename="' . $download_name . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Security-Policy: sandbox' );

		readfile( $path );
		exit;
	}

	/**
	 * Exportación CSV segura (con protección anti-formula injection `= + - @` vía `cvg_alcasa_core_csv_safe()`).
	 *
	 * - Protegida por `manage_options` y nonce específico `cvg_alcasa_export_{tipo}`.
	 * - Emite BOM UTF-8 (`\xEF\xBB\xBF`) al inicio del stream para que Microsoft Excel reconozca
	 *   tildes y caracteres en español sin corrupción de codificación.
	 * - Exporta hasta los 1000 registros más recientes de la bandeja solicitada.
	 */
	public static function handle_export_csv(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado.', 'cvg-alcasa-core' ), 403 );
		}

		$tipo   = isset( $_GET['tipo'] ) ? sanitize_key( wp_unslash( $_GET['tipo'] ) ) : 'contactos';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		check_admin_referer( 'cvg_alcasa_export_' . $tipo );

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="cvg-alcasa-' . $tipo . '-' . gmdate( 'Ymd' ) . '.csv"' );

		$out = fopen( 'php://output', 'wb' );
		// BOM UTF-8 para apertura directa con tildes en Excel.
		fwrite( $out, "\xEF\xBB\xBF" );

		$batch_size = 500;
		$offset     = 0;

		if ( 'postulaciones' === $tipo ) {
			fputcsv( $out, array( 'ID', 'Fecha', 'Nombre', 'Cedula', 'Correo', 'Telefono', 'Nivel', 'Area', 'Resumen', 'Archivo' ) );
			do {
				$batch = CVG_Alcasa_DB::list_postulaciones( $search, '', $batch_size, $offset );
				foreach ( $batch as $r ) {
					fputcsv(
						$out,
						array(
							$r['id'],
							cvg_alcasa_core_csv_safe( (string) $r['fecha'] ),
							cvg_alcasa_core_csv_safe( (string) $r['nombre'] ),
							cvg_alcasa_core_csv_safe( (string) $r['cedula'] ),
							cvg_alcasa_core_csv_safe( (string) $r['correo'] ),
							cvg_alcasa_core_csv_safe( (string) $r['telefono'] ),
							cvg_alcasa_core_csv_safe( (string) $r['nivel'] ),
							cvg_alcasa_core_csv_safe( (string) $r['area'] ),
							cvg_alcasa_core_csv_safe( (string) $r['resumen'] ),
							cvg_alcasa_core_csv_safe( (string) $r['archivo'] ),
						)
					);
				}
				$offset += $batch_size;
			} while ( count( $batch ) === $batch_size );
		} else {
			fputcsv( $out, array( 'ID', 'Fecha', 'Nombre', 'Correo', 'Empresa', 'Interes', 'Comentario' ) );
			do {
				$batch = CVG_Alcasa_DB::list_contactos( $search, '', $batch_size, $offset );
				foreach ( $batch as $r ) {
					fputcsv(
						$out,
						array(
							$r['id'],
							cvg_alcasa_core_csv_safe( (string) $r['fecha'] ),
							cvg_alcasa_core_csv_safe( (string) $r['nombre'] ),
							cvg_alcasa_core_csv_safe( (string) $r['correo'] ),
							cvg_alcasa_core_csv_safe( (string) $r['empresa'] ),
							cvg_alcasa_core_csv_safe( (string) $r['interes'] ),
							cvg_alcasa_core_csv_safe( (string) $r['comentario'] ),
						)
					);
				}
				$offset += $batch_size;
			} while ( count( $batch ) === $batch_size );
		}

		fclose( $out );
		exit;
	}

	/**
	 * Eliminación autenticada de registro individual (y de su archivo CV en disco si es postulación).
	 *
	 * Verifica `manage_options` y nonce contextual `cvg_alcasa_del_{tipo}_{id}`, ejecuta el borrado
	 * y redirige con `wp_safe_redirect()` (previene Open Redirect) hacia la pestaña de origen.
	 */
	public static function handle_delete_item(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado.', 'cvg-alcasa-core' ), 403 );
		}
		if ( 'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die( esc_html__( 'Método HTTP no permitido. Las eliminaciones requieren POST.', 'cvg-alcasa-core' ), 405 );
		}

		$tipo = isset( $_POST['tipo'] ) ? sanitize_key( wp_unslash( $_POST['tipo'] ) ) : 'contactos';
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( 'cvg_alcasa_del_' . $tipo . '_' . $id );

		if ( 'postulaciones' === $tipo ) {
			CVG_Alcasa_DB::delete_postulacion( $id );
		} else {
			CVG_Alcasa_DB::delete_contacto( $id );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::MENU_SLUG,
					'tab'     => $tipo,
					'deleted' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Renderiza la pantalla con 3 pestañas (`contactos`, `postulaciones`, `sistema`).
	 *
	 * Seguridad en capa de vista:
	 * - Revalida `current_user_can( 'manage_options' )` como defensa en profundidad.
	 * - Sanitiza parámetros GET (`tab` vía `sanitize_key`, búsqueda `s` vía `sanitize_text_field`).
	 * - Genera URLs firmadas con `wp_nonce_url()` por cada acción (exportar, descargar CV, eliminar).
	 * - Escapa toda interpolación dinámica con `esc_html`, `esc_attr` y `esc_url` contra XSS almacenado.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'contactos';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$counts = CVG_Alcasa_DB::counts();
		$base   = admin_url( 'admin.php?page=' . self::MENU_SLUG );
		?>
		<div class="wrap">
			<h1>CVG Alcasa — Panel Unificado de Contactos y Postulaciones (CV)</h1>

			<?php if ( ! empty( $_GET['deleted'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Registro eliminado correctamente.</p></div>
			<?php endif; ?>

			<h2 class="nav-tab-wrapper">
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'contactos', $base ) ); ?>" class="nav-tab <?php echo 'contactos' === $tab ? 'nav-tab-active' : ''; ?>">
					Contactos Comerciales (<?php echo esc_html( (string) $counts['contactos'] ); ?>)
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'postulaciones', $base ) ); ?>" class="nav-tab <?php echo 'postulaciones' === $tab ? 'nav-tab-active' : ''; ?>">
					Postulaciones de CV (<?php echo esc_html( (string) $counts['postulaciones'] ); ?>)
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'sistema', $base ) ); ?>" class="nav-tab <?php echo 'sistema' === $tab ? 'nav-tab-active' : ''; ?>">
					Estado del Sistema y Red (:5001)
				</a>
			</h2>

			<?php if ( 'sistema' === $tab ) : ?>
				<?php
				// Diagnóstico bajo demanda: solo prueba conectividad HTTP hacia :5001 al abrir esta pestaña.
				$storage = CVG_Alcasa_CV_Storage::health_status();
				$news    = CVG_Alcasa_News_Proxy::check_connectivity();
				?>
				<div class="card" style="max-width: 820px; margin-top: 18px;">
					<h2>Diagnóstico Operativo (WordPress / Azure)</h2>
					<table class="widefat striped">
						<tbody>
							<tr>
								<th>Plugin CVG Alcasa Core</th>
								<td>v<?php echo esc_html( CVG_ALCASA_CORE_VERSION ); ?> · PHP <?php echo esc_html( PHP_VERSION ); ?></td>
							</tr>
							<tr>
								<th>Base de datos MySQL ($wpdb)</th>
								<td>Activa · <?php echo esc_html( (string) $counts['contactos'] ); ?> contactos · <?php echo esc_html( (string) $counts['postulaciones'] ); ?> postulaciones</td>
							</tr>
							<tr>
								<th>Almacenamiento privado de CVs</th>
								<td>
									<?php echo $storage['writable'] ? 'Escribible' : 'Sin permisos de escritura'; ?>
									(modo: <code><?php echo esc_html( $storage['storage_mode'] ); ?></code>)
								</td>
							</tr>
							<tr>
								<th>Servidor de Noticias (:5001)</th>
								<td>
									<strong><?php echo $news['reachable'] ? 'CONECTADO (En vivo)' : 'NO ALCANZABLE (Respaldo noticias.json activo)'; ?></strong><br />
									URL: <code><?php echo esc_html( $news['url'] ); ?></code> · HTTP <?php echo esc_html( (string) $news['status'] ); ?> · <?php echo esc_html( (string) $news['latency_ms'] ); ?> ms<br />
									<em><?php echo esc_html( $news['detail'] ); ?></em>
								</td>
							</tr>
						</tbody>
					</table>
				</div>

			<?php elseif ( 'postulaciones' === $tab ) : ?>
				<?php
				$rows       = CVG_Alcasa_DB::list_postulaciones( $search );
				$export_url = wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'cvg_alcasa_export_csv',
							'tipo'   => 'postulaciones',
							's'      => $search,
						),
						admin_url( 'admin-post.php' )
					),
					'cvg_alcasa_export_postulaciones'
				);
				?>
				<form method="get" style="margin: 16px 0; display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
					<input type="hidden" name="tab" value="postulaciones" />
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Buscar por nombre, cédula, área..." class="regular-text" />
					<button type="submit" class="button">Filtrar</button>
					<a href="<?php echo esc_url( $export_url ); ?>" class="button button-primary">Exportar CSV</a>
				</form>

				<table class="widefat striped">
					<thead>
						<tr>
							<th>Fecha</th>
							<th>Postulante</th>
							<th>Contacto</th>
							<th>Nivel y Área</th>
							<th>Resumen</th>
							<th>Acciones</th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $rows ) ) : ?>
							<tr><td colspan="6">No hay postulaciones registradas.</td></tr>
						<?php else : ?>
							<?php foreach ( $rows as $r ) : ?>
								<?php
								// Nonces únicos por registro para aislar cada descarga de CV y cada borrado por POST.
								$dl_url = wp_nonce_url( admin_url( 'admin-post.php?action=cvg_alcasa_download_cv&id=' . (int) $r['id'] ), 'cvg_alcasa_dl_cv_' . (int) $r['id'] );
								?>
								<tr>
									<td><?php echo esc_html( (string) $r['fecha'] ); ?></td>
									<td><strong><?php echo esc_html( (string) $r['nombre'] ); ?></strong><br /><small>C.I.: <?php echo esc_html( (string) $r['cedula'] ); ?></small></td>
									<td><a href="mailto:<?php echo esc_attr( (string) $r['correo'] ); ?>"><?php echo esc_html( (string) $r['correo'] ); ?></a><br /><?php echo esc_html( (string) $r['telefono'] ); ?></td>
									<td><strong><?php echo esc_html( (string) $r['area'] ); ?></strong><br /><small><?php echo esc_html( (string) $r['nivel'] ); ?></small></td>
									<td><?php echo esc_html( wp_trim_words( (string) $r['resumen'], 20 ) ); ?></td>
									<td>
										<a href="<?php echo esc_url( $dl_url ); ?>" class="button button-small button-primary">Descargar CV</a>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;" onsubmit="return confirm('¿Eliminar esta postulación y su archivo CV?');">
											<input type="hidden" name="action" value="cvg_alcasa_delete_item" />
											<input type="hidden" name="tipo" value="postulaciones" />
											<input type="hidden" name="id" value="<?php echo esc_attr( (string) (int) $r['id'] ); ?>" />
											<?php wp_nonce_field( 'cvg_alcasa_del_postulaciones_' . (int) $r['id'] ); ?>
											<button type="submit" class="button button-small">Eliminar</button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>

			<?php else : ?>
				<?php
				$rows       = CVG_Alcasa_DB::list_contactos( $search );
				$export_url = wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'cvg_alcasa_export_csv',
							'tipo'   => 'contactos',
							's'      => $search,
						),
						admin_url( 'admin-post.php' )
					),
					'cvg_alcasa_export_contactos'
				);
				?>
				<form method="get" style="margin: 16px 0; display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
					<input type="hidden" name="tab" value="contactos" />
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Buscar por nombre, correo, empresa, producto..." class="regular-text" />
					<button type="submit" class="button">Filtrar</button>
					<a href="<?php echo esc_url( $export_url ); ?>" class="button button-primary">Exportar CSV</a>
				</form>

				<table class="widefat striped">
					<thead>
						<tr>
							<th>Fecha</th>
							<th>Nombre y Empresa</th>
							<th>Correo</th>
							<th>Interés / Producto</th>
							<th>Comentario</th>
							<th>Acciones</th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $rows ) ) : ?>
							<tr><td colspan="6">No hay contactos comerciales registrados.</td></tr>
						<?php else : ?>
							<?php foreach ( $rows as $r ) : ?>
								<tr>
									<td><?php echo esc_html( (string) $r['fecha'] ); ?></td>
									<td><strong><?php echo esc_html( (string) $r['nombre'] ); ?></strong><br /><small><?php echo esc_html( (string) $r['empresa'] ); ?></small></td>
									<td><a href="mailto:<?php echo esc_attr( (string) $r['correo'] ); ?>"><?php echo esc_html( (string) $r['correo'] ); ?></a></td>
									<td><?php echo esc_html( (string) $r['interes'] ); ?></td>
									<td><?php echo esc_html( wp_trim_words( (string) $r['comentario'], 24 ) ); ?></td>
									<td>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;" onsubmit="return confirm('¿Eliminar este registro de contacto?');">
											<input type="hidden" name="action" value="cvg_alcasa_delete_item" />
											<input type="hidden" name="tipo" value="contactos" />
											<input type="hidden" name="id" value="<?php echo esc_attr( (string) (int) $r['id'] ); ?>" />
											<?php wp_nonce_field( 'cvg_alcasa_del_contactos_' . (int) $r['id'] ); ?>
											<button type="submit" class="button button-small">Eliminar</button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
