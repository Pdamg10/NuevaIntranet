<?php
/**
 * Plugin Name: CVG Alcasa Core
 * Plugin URI: https://github.com/Pdamg10/NuevaIntranet
 * Description: Lógica de negocio, tablas MySQL ($wpdb), API REST (/wp-json/alcasa/v1/*), proxy resiliente de noticias (:5001), almacenamiento privado de CVs y panel administrativo en wp-admin para el portal CVG Alcasa v2.
 * Version: 2.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: CVG Aluminio del Caroní, S.A. (CVG Alcasa)
 * Text Domain: cvg-alcasa-core
 *
 * @package CVG_Alcasa_Core
 */

// Evita la ejecución directa del archivo fuera del entorno de WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Constantes globales del plugin.
 * CVG_ALCASA_CORE_VERSION se reutiliza en User-Agent HTTP y diagnóstico (/health y wp-admin).
 */
define( 'CVG_ALCASA_CORE_VERSION', '2.0.0' );
define( 'CVG_ALCASA_CORE_PATH', plugin_dir_path( __FILE__ ) );
define( 'CVG_ALCASA_CORE_URL', plugin_dir_url( __FILE__ ) );

/*
 * Carga secuencial de los módulos internos del plugin:
 * 1. Persistencia MySQL ($wpdb + dbDelta).
 * 2. Almacenamiento privado y validación de CVs.
 * 3. Proxy resiliente de noticias hacia :5001 con caché y fallback local.
 * 4. Controlador de endpoints REST (/wp-json/alcasa/v1/*).
 * 5. Interfaz y acciones administrativas en wp-admin.
 * El orden asegura disponibilidad de dependencias entre clases (p. ej. DB -> CV_Storage).
 */
require_once CVG_ALCASA_CORE_PATH . 'includes/class-db.php';
require_once CVG_ALCASA_CORE_PATH . 'includes/class-cv-storage.php';
require_once CVG_ALCASA_CORE_PATH . 'includes/class-news-proxy.php';
require_once CVG_ALCASA_CORE_PATH . 'includes/class-rest-api.php';
require_once CVG_ALCASA_CORE_PATH . 'includes/class-admin-page.php';

/**
 * Resuelve la ruta en disco hacia los archivos JSON/CSV de datos compartidos (contenido, noticias, semillas).
 *
 * Orden de precedencia diseñado para portabilidad entre desarrollo local, Docker y Azure App Service:
 * 1. Constante PHP `ALCASA_DATA_DIR` (wp-config.php).
 * 2. Variable de entorno `ALCASA_DATA_DIR`.
 * 3. `ABSPATH . 'alcasa-data'` (volumen montado junto a WordPress).
 * 4. `dirname(ABSPATH) . '/alcasa-data'` (fuera del webroot, p. ej. /home/site/alcasa-data).
 * 5. Carpeta `data/` embebida dentro del propio plugin como último recurso.
 *
 * Si ninguno existe aún, devuelve la ruta por defecto bajo ABSPATH sin crear directorios.
 *
 * @return string Ruta absoluta normalizada sin barra final.
 */
function cvg_alcasa_core_data_dir(): string {
	$candidates = array();

	if ( defined( 'ALCASA_DATA_DIR' ) && is_string( ALCASA_DATA_DIR ) && '' !== ALCASA_DATA_DIR ) {
		$candidates[] = ALCASA_DATA_DIR;
	}
	$env_dir = getenv( 'ALCASA_DATA_DIR' );
	if ( is_string( $env_dir ) && '' !== $env_dir ) {
		$candidates[] = $env_dir;
	}

	// Volumen estándar en Docker (:8080) y despliegue en Azure App Service.
	$candidates[] = ABSPATH . 'alcasa-data';
	$candidates[] = dirname( ABSPATH ) . '/alcasa-data';
	$candidates[] = CVG_ALCASA_CORE_PATH . 'data';

	foreach ( $candidates as $dir ) {
		if ( is_dir( $dir ) ) {
			return rtrim( $dir, '/\\' );
		}
	}

	return rtrim( ABSPATH . 'alcasa-data', '/\\' );
}

/**
 * Normaliza menciones institucionales a CVG Alcasa / CVG Aluminio del Caroní, S.A.
 *
 * Usa lookbehinds negativos para evitar duplicar el prefijo "CVG " y para no alterar
 * dominios, correos electrónicos o rutas URL que contengan "alcasa" (p. ej. alcasa.com.ve).
 *
 * @param string $text Texto de entrada proveniente del scraping o del respaldo JSON.
 * @return string Texto con denominación institucional homogeneizada.
 */
function cvg_alcasa_core_normalize_brand( string $text ): string {
	if ( '' === $text ) {
		return '';
	}
	$text = (string) preg_replace( '/(?<!CVG\s)(?<!CVG-)Aluminios?\s+del\s+Caron[íi],?\s*S\.?A\.?/iu', 'CVG Aluminio del Caroní, S.A.', $text );
	$text = (string) preg_replace( '/(?<!CVG\s)(?<!CVG-)(?<![.@\/])\bAlcasa\b/u', 'CVG Alcasa', $text );
	// Salvaguarda final ante entradas que ya contenían "CVG CVG" de origen.
	$text = (string) preg_replace( '/\bCVG\s+CVG\s+/iu', 'CVG ', $text );
	return $text;
}

/**
 * Sanitiza un campo de texto para prevenir inyección de fórmulas (CSV Injection / DDE) en exportaciones CSV.
 *
 * Aplana saltos de línea para mantener integridad de fila y antepone una comilla simple (`'`)
 * cuando el primer carácter es un disparador de fórmula en Excel/LibreOffice (`=`, `+`, `-`, `@`, Tab, CR).
 *
 * @param string $value Valor crudo a exportar en una celda CSV.
 * @return string Valor neutralizado seguro para hojas de cálculo.
 */
function cvg_alcasa_core_csv_safe( string $value ): string {
	$clean = trim( preg_replace( '/[\r\n]+/', ' ', $value ) ?? '' );
	if ( '' !== $clean && in_array( $clean[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
		return "'" . $clean;
	}
	return $clean;
}

/**
 * Devuelve un hash no reversible de la IP del cliente para rate-limit y auditoría sin guardar PII cruda.
 *
 * Se utiliza HMAC-SHA256 con `AUTH_SALT` (de wp-config.php) truncado a 24 caracteres hexadecimales
 * para producir un identificador seudonimizado estable por IP. Lee `REMOTE_ADDR` directamente
 * (sin confiar en cabeceras `X-Forwarded-For` falsificables por el cliente).
 *
 * @return string Hash hexadecimal truncado de 24 caracteres.
 */
function cvg_alcasa_core_client_ip_hash(): string {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
	$salt = defined( 'AUTH_SALT' ) ? (string) AUTH_SALT : 'cvg-alcasa-salt';
	return substr( hash_hmac( 'sha256', $ip, $salt ), 0, 24 );
}

/**
 * Hook de activación del plugin (`register_activation_hook`).
 *
 * Se ejecuta una única vez al activar el plugin desde wp-admin o WP-CLI:
 * 1. Crea o actualiza las tablas personalizadas en MySQL vía `dbDelta()`.
 * 2. Inicializa y blinda el directorio privado de CVs (.htaccess + index.php).
 * 3. Importa el histórico inicial `contactos-semilla.csv` solo si la tabla de contactos está vacía.
 *
 * Nota: Intencionalmente no existe hook de desactivación destructivo para preservar los datos
 * de contactos y postulaciones ante reactivaciones o actualizaciones del plugin.
 */
function cvg_alcasa_core_activate(): void {
	CVG_Alcasa_DB::install();
	CVG_Alcasa_CV_Storage::ensure_private_directory();
	CVG_Alcasa_DB::seed_contacts_if_empty();
}
register_activation_hook( __FILE__, 'cvg_alcasa_core_activate' );

/**
 * Bootstrap principal ejecutado en `plugins_loaded`.
 *
 * - Verifica cambios de versión del esquema de BD (`maybe_upgrade`) para soportar despliegues
 *   por código sin necesidad de desactivar/reactivar el plugin.
 * - Registra los endpoints REST bajo `/wp-json/alcasa/v1/`.
 * - Carga los hooks de `wp-admin` únicamente en peticiones del panel administrativo para reducir
 *   sobrecarga en tráfico público y REST.
 */
function cvg_alcasa_core_boot(): void {
	CVG_Alcasa_DB::maybe_upgrade();
	CVG_Alcasa_REST_API::register();
	if ( is_admin() ) {
		CVG_Alcasa_Admin_Page::register();
	}
}
add_action( 'plugins_loaded', 'cvg_alcasa_core_boot' );
