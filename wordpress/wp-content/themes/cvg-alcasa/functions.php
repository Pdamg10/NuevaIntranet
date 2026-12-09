<?php
/**
 * Funciones del tema CVG Alcasa v2 (exclusivamente capa de presentación y encolado).
 *
 * Arquitectura del tema:
 * - Desacoplamiento tema/plugin: toda la lógica de negocio, tablas MySQL, carga
 *   de archivos y endpoints REST (`alcasa/v1`) reside en el plugin `cvg-alcasa-core`.
 *   Este tema detecta su presencia mediante `CVG_ALCASA_CORE_VERSION` y degrada
 *   de forma transparente a archivos JSON estáticos en `/alcasa-data` si el plugin
 *   no está activo.
 * - Portabilidad multi-entorno: las rutas multimedia, de datos y del portal externo
 *   de noticias se resuelven con prioridad `constante PHP -> variable de entorno ->
 *   valor por defecto`, eliminando cualquier acoplamiento al puerto heredado `:8070`
 *   y permitiendo operar igual en Docker/Ubuntu (`:8080`) o Azure App Service.
 * - Contrato frontend: inyecta `window.ALCASA_WP` vía `wp_localize_script()` con
 *   endpoints REST, URLs resueltas de páginas WP y nonce `wp_rest` para `app.js`,
 *   `periodico.js` y `cumpleanos.js`.
 *
 * @package CVG_Alcasa
 */

// Bloquea el acceso directo al archivo fuera del ciclo de carga de WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Versión de respaldo para cache-busting si un asset no existe en disco.
define( 'CVG_ALCASA_THEME_VERSION', '2.0.0' );

/**
 * Configuración base del tema WordPress (hook `after_setup_theme`).
 *
 * Delega el renderizado de `<title>` al núcleo de WordPress (`title-tag`),
 * habilita miniaturas y marcado HTML5 semántico, y registra la ubicación de
 * menú `primary` (aunque `header.php` conserva el menú corporativo fijo para
 * preservar atributos `data-tab-target` y filtros query-string del portal raíz).
 */
function cvg_alcasa_theme_setup(): void {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support(
		'html5',
		array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' )
	);

	register_nav_menus(
		array(
			'primary' => __( 'Menú Principal Institucional', 'cvg-alcasa' ),
		)
	);
}
add_action( 'after_setup_theme', 'cvg_alcasa_theme_setup' );

/**
 * Resuelve la URL base portable para archivos multimedia compartidos.
 *
 * Orden de precedencia:
 * 1. Constante `ALCASA_MEDIA_BASE_URL` definida en `wp-config.php`.
 * 2. Variable de entorno `ALCASA_MEDIA_BASE_URL` (Docker Compose / Azure App Settings).
 * 3. Ruta relativa `/alcasa-media` (volumen compartido en despliegue local `:8080`).
 *
 * En Azure permite apuntar a Azure Blob Storage o Azure Front Door sin editar plantillas.
 */
function cvg_alcasa_media_base_url(): string {
	$base = defined( 'ALCASA_MEDIA_BASE_URL' ) ? (string) ALCASA_MEDIA_BASE_URL : '';
	if ( '' === $base ) {
		$env = getenv( 'ALCASA_MEDIA_BASE_URL' );
		$base = is_string( $env ) ? $env : '';
	}
	if ( '' === $base ) {
		$base = '/alcasa-media';
	}
	return rtrim( $base, '/' );
}

/**
 * Construye la URL final de un recurso multimedia (`img/...` o `media/...`).
 *
 * Retira un posible prefijo heredado `assets/` para mantener compatibilidad con
 * rutas provenientes del portal raíz estático (`assets/img/...`, `assets/media/...`).
 * Nota de seguridad: los invocadores en plantillas deben envolver el retorno en `esc_url()`.
 */
function cvg_alcasa_media_url( string $relative_path ): string {
	$clean = ltrim( $relative_path, '/' );
	if ( strpos( $clean, 'assets/' ) === 0 ) {
		$clean = substr( $clean, strlen( 'assets/' ) );
	}
	return cvg_alcasa_media_base_url() . '/' . $clean;
}

/**
 * Resuelve la URL base para los archivos JSON de datos estáticos y respaldo
 * (`contenido.json`, `noticias.json`, `cumpleaneros.json`).
 *
 * Sigue la misma precedencia portable (`constante -> env -> /alcasa-data`),
 * evitando rutas absolutas con dominio/puerto fijos.
 */
function cvg_alcasa_data_base_url(): string {
	$base = defined( 'ALCASA_DATA_BASE_URL' ) ? (string) ALCASA_DATA_BASE_URL : '';
	if ( '' === $base ) {
		$env = getenv( 'ALCASA_DATA_BASE_URL' );
		$base = is_string( $env ) ? $env : '';
	}
	if ( '' === $base ) {
		$base = '/alcasa-data';
	}
	return rtrim( $base, '/' );
}

/**
 * Resuelve la URL del portal externo de noticias (`:5001` por defecto).
 *
 * Configurable vía `ALCASA_NEWS_URL` (constante o variable de entorno) para
 * entornos detrás de proxy inverso o despliegue en Azure.
 */
function cvg_alcasa_news_portal_url(): string {
	$url = defined( 'ALCASA_NEWS_URL' ) ? (string) ALCASA_NEWS_URL : '';
	if ( '' === $url ) {
		$env = getenv( 'ALCASA_NEWS_URL' );
		$url = is_string( $env ) ? $env : '';
	}
	if ( '' === $url ) {
		$url = 'http://alcasa.com.ve:5001';
	}
	return rtrim( $url, '/' );
}

/**
 * Resuelve la URL de una página institucional de WordPress a partir de su slug.
 *
 * Usa `get_page_by_path()` + `get_permalink()` para respetar la estructura de
 * enlaces permanentes configurada en WP y cae en `home_url('/{slug}/')` si la
 * página aún no existe en base de datos. Acepta un fragmento opcional `#hash`
 * para enlaces a secciones internas de la portada (`#empresa`, `#faq`, etc.).
 */
function cvg_alcasa_page_url( string $slug, string $hash = '' ): string {
	if ( 'inicio' === $slug || '' === $slug ) {
		$url = home_url( '/' );
	} else {
		$page = get_page_by_path( $slug );
		$url  = $page ? get_permalink( $page ) : home_url( '/' . trim( $slug, '/' ) . '/' );
	}

	if ( '' !== $hash ) {
		$url .= '#' . ltrim( $hash, '#' );
	}

	return $url;
}

/**
 * Devuelve la URL del panel administrativo de Contactos y Postulaciones en `wp-admin`.
 *
 * Si `cvg-alcasa-core` está activo dirige a la pantalla unificada `cvg-alcasa-bandejas`;
 * de lo contrario redirige al escritorio estándar de WordPress sin generar enlaces rotos.
 */
function cvg_alcasa_admin_panel_url(): string {
	if ( defined( 'CVG_ALCASA_CORE_VERSION' ) ) {
		return admin_url( 'admin.php?page=cvg-alcasa-bandejas' );
	}
	return admin_url();
}

/**
 * Devuelve el ID semántico de `<body>` esperado por `main.css` y `app.js` según la vista activa.
 *
 * Contrato crítico con el frontend: `app.js` y `main.css` inspeccionan este ID
 * (equivalente al `body[id]` de las páginas estáticas del portal raíz) para
 * activar estilos de sección y lógica específica de cada módulo.
 * Nota: `is_page_template()` depende de que la página tenga la plantilla asignada
 * en wp-admin (no basta con coincidencia por slug).
 */
function cvg_alcasa_body_id(): string {
	if ( is_front_page() ) {
		return 'inicio';
	}
	if ( is_page_template( 'page-productos.php' ) ) {
		return 'pagina-productos';
	}
	if ( is_page_template( 'page-galeria.php' ) ) {
		return 'pagina-galeria';
	}
	if ( is_page_template( 'page-prensa.php' ) ) {
		return 'pagina-prensa';
	}
	if ( is_page_template( 'page-cumpleaneros.php' ) ) {
		return 'pagina-cumpleanos';
	}
	return 'pagina-alcasa';
}

/**
 * Calcula la versión de caché de un asset del tema usando `filemtime()`.
 *
 * Garantiza invalidación automática en navegadores y proxies (Nginx/Azure) cada
 * vez que cambia un CSS o JS sin necesidad de incrementar manualmente la versión.
 */
function cvg_alcasa_asset_version( string $relative_path ): string {
	$full = get_template_directory() . '/' . ltrim( $relative_path, '/' );
	return file_exists( $full ) ? (string) filemtime( $full ) : CVG_ALCASA_THEME_VERSION;
}

/**
 * Construye el payload global `window.ALCASA_WP` inyectado vía `wp_localize_script()`.
 *
 * Decisiones clave de arquitectura y seguridad:
 * - `restUrl` se genera con `rest_url('alcasa/v1')` para respetar dominio, puerto
 *   (`:8080`, HTTPS en Azure) y prefijo de permalinks de WordPress.
 * - `nonce` (`wp_create_nonce('wp_rest')`) habilita protección CSRF en peticiones
 *   autenticadas o verificadas contra la REST API (`X-WP-Nonce`).
 * - Degradación controlada: cuando `cvg-alcasa-core` no está activo (`$plugin_active === false`),
 *   `contenidoUrl` y `cumpleanerosDataUrl` apuntan directamente a `/alcasa-data/*.json`
 *   y los endpoints exclusivos del backend (`noticiasUrl`, `contactoUrl`, `cvUrl`)
 *   quedan vacíos para que `app.js` aplique sus respaldos locales.
 */
function cvg_alcasa_frontend_config(): array {
	$plugin_active = defined( 'CVG_ALCASA_CORE_VERSION' );
	$rest_base     = rtrim( rest_url( 'alcasa/v1' ), '/' );
	$data_base     = cvg_alcasa_data_base_url();

	return array(
		'isWordPress'         => true,
		'pluginActive'        => $plugin_active,
		'homeUrl'             => rtrim( home_url( '/' ), '/' ),
		'themeUrl'            => get_template_directory_uri(),
		'mediaBaseUrl'        => cvg_alcasa_media_base_url(),
		'dataBaseUrl'         => $data_base,
		'restUrl'             => $rest_base,
		// Solo inyecta nonce `wp_rest` cuando existe sesión autenticada: para visitantes anónimos
		// un nonce caducado (>24h o página cacheada) haría que WP rechazara POST /contacto y /cv con 403.
		'nonce'               => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
		'newsPortalUrl'       => cvg_alcasa_news_portal_url(),
		'contenidoUrl'        => $plugin_active ? ( $rest_base . '/contenido' ) : ( $data_base . '/contenido.json' ),
		'noticiasUrl'         => $plugin_active ? ( $rest_base . '/noticias' ) : '',
		'noticiasFallbackUrl' => $data_base . '/noticias.json',
		'contactoUrl'         => $plugin_active ? ( $rest_base . '/contacto' ) : '',
		'cvUrl'               => $plugin_active ? ( $rest_base . '/cv' ) : '',
		'cumpleanerosDataUrl' => $plugin_active ? ( $rest_base . '/cumpleaneros' ) : ( $data_base . '/cumpleaneros.json' ),
		'pages'               => array(
			'inicio'       => cvg_alcasa_page_url( 'inicio' ),
			'productos'    => cvg_alcasa_page_url( 'productos' ),
			'galeria'      => cvg_alcasa_page_url( 'galeria' ),
			'prensa'       => cvg_alcasa_page_url( 'prensa' ),
			'periodico'    => cvg_alcasa_page_url( 'periodico' ),
			'cumpleaneros' => cvg_alcasa_page_url( 'cumpleaneros' ),
			'adminPanel'   => cvg_alcasa_admin_panel_url(),
		),
	);
}

/**
 * Encola hojas de estilo y scripts siguiendo la carga condicional por plantilla.
 *
 * Flujo de carga en tres ramas:
 * 1. Base común: tipografía Inter, Font Awesome 6.4 y `assets/css/main.css`.
 * 2. Rama `page-periodico.php`: plantilla editorial autónoma; encola `periodico.css`
 *    y `periodico.js` con `ALCASA_WP` y retorna temprano para NO cargar `app.js`
 *    (evita listeners y manipulación DOM del header/footer corporativo inexistentes ahí).
 * 3. Resto de vistas: carga `app.js` en el footer (`in_footer = true`) con `ALCASA_WP`,
 *    y en `page-cumpleaneros.php` añade `cumpleanos.css`, `canvas-confetti` y
 *    `cumpleanos.js` (declarando dependencia explícita de `cvg-alcasa-app` y `canvas-confetti`).
 */
function cvg_alcasa_enqueue_assets(): void {
	$theme_uri = get_template_directory_uri();

	// Tipografía corporativa e iconos (requieren conectividad externa a CDN).
	wp_enqueue_style(
		'cvg-alcasa-google-fonts',
		'https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap',
		array(),
		null
	);

	wp_enqueue_style(
		'cvg-alcasa-fontawesome',
		'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css',
		array(),
		'6.4.0'
	);

	// Hoja principal del portal (depende de fuentes e iconos para orden de cascada).
	wp_enqueue_style(
		'cvg-alcasa-main',
		$theme_uri . '/assets/css/main.css',
		array( 'cvg-alcasa-google-fonts', 'cvg-alcasa-fontawesome' ),
		cvg_alcasa_asset_version( 'assets/css/main.css' )
	);

	// Plantilla autónoma Periódico Digital: carga su hoja y script dedicados sin app.js.
	if ( is_page_template( 'page-periodico.php' ) ) {
		wp_enqueue_style(
			'cvg-alcasa-periodico',
			$theme_uri . '/assets/css/periodico.css',
			array( 'cvg-alcasa-main' ),
			cvg_alcasa_asset_version( 'assets/css/periodico.css' )
		);

		wp_enqueue_script(
			'cvg-alcasa-periodico',
			$theme_uri . '/assets/js/periodico.js',
			array(),
			cvg_alcasa_asset_version( 'assets/js/periodico.js' ),
			true
		);

		wp_localize_script( 'cvg-alcasa-periodico', 'ALCASA_WP', cvg_alcasa_frontend_config() );
		return;
	}

	// Motor principal del portal en el resto de vistas (cargado al final del <body>).
	wp_enqueue_script(
		'cvg-alcasa-app',
		$theme_uri . '/assets/js/app.js',
		array(),
		cvg_alcasa_asset_version( 'assets/js/app.js' ),
		true
	);

	wp_localize_script( 'cvg-alcasa-app', 'ALCASA_WP', cvg_alcasa_frontend_config() );

	// Recursos específicos del módulo Nuestros Cumpleañeros (ejecutados tras app.js y confetti).
	if ( is_page_template( 'page-cumpleaneros.php' ) ) {
		wp_enqueue_style(
			'cvg-alcasa-cumpleanos',
			$theme_uri . '/assets/css/cumpleanos.css',
			array( 'cvg-alcasa-main' ),
			cvg_alcasa_asset_version( 'assets/css/cumpleanos.css' )
		);

		wp_enqueue_script(
			'canvas-confetti',
			'https://cdn.jsdelivr.net/npm/canvas-confetti@1.5.1/dist/confetti.browser.min.js',
			array(),
			'1.5.1',
			true
		);

		wp_enqueue_script(
			'cvg-alcasa-cumpleanos',
			$theme_uri . '/assets/js/cumpleanos.js',
			array( 'cvg-alcasa-app', 'canvas-confetti' ),
			cvg_alcasa_asset_version( 'assets/js/cumpleanos.js' ),
			true
		);
	}
}
add_action( 'wp_enqueue_scripts', 'cvg_alcasa_enqueue_assets' );

/**
 * Inyecta el favicon institucional servido desde la ruta multimedia compartida.
 *
 * Se ejecuta con prioridad 2 en `wp_head` para declararse temprano en `<head>`,
 * siempre escapando la URL resuelta con `esc_url()`.
 */
function cvg_alcasa_head_icons(): void {
	$favicon_png = esc_url( cvg_alcasa_media_url( 'img/favicon.png' ) );
	echo '<link rel="icon" type="image/png" href="' . $favicon_png . '">' . "\n";
	echo '<link rel="apple-touch-icon" href="' . $favicon_png . '">' . "\n";
}
add_action( 'wp_head', 'cvg_alcasa_head_icons', 2 );
