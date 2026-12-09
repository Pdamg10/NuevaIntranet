<?php
/**
 * Bloque de configuración obligatorio para `wp-config.php` en Azure App Service Linux (PHP 8.2)
 * con Azure Database for MySQL Flexible Server.
 *
 * Pegar ANTES de la línea: `/* That's all, stop editing! Happy publishing. * /`
 */

// 1. Detección de HTTPS detrás del proxy inverso de Azure App Service (evita bucles en /wp-admin/).
if ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === strtolower( (string) $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) {
	$_SERVER['HTTPS'] = 'on';
}

// 2. Conexión cifrada TLS/SSL obligatoria hacia Azure Database for MySQL Flexible Server.
if ( ! defined( 'MYSQL_CLIENT_FLAGS' ) ) {
	define( 'MYSQL_CLIENT_FLAGS', MYSQLI_CLIENT_SSL );
}

// 3. URLs y constantes de entorno del Portal CVG Alcasa v2.
define( 'WP_HOME', getenv( 'WP_HOME' ) ?: 'https://cvg-alcasa-portal.azurewebsites.net' );
define( 'WP_SITEURL', getenv( 'WP_SITEURL' ) ?: 'https://cvg-alcasa-portal.azurewebsites.net' );
define( 'ALCASA_MEDIA_BASE_URL', getenv( 'ALCASA_MEDIA_BASE_URL' ) ?: '/alcasa-media' );
define( 'ALCASA_DATA_BASE_URL', getenv( 'ALCASA_DATA_BASE_URL' ) ?: '/alcasa-data' );
define( 'ALCASA_DATA_DIR', getenv( 'ALCASA_DATA_DIR' ) ?: '/home/site/alcasa-data' );
define( 'ALCASA_PRIVATE_STORAGE', getenv( 'ALCASA_PRIVATE_STORAGE' ) ?: '/home/site/alcasa-private' );
define( 'ALCASA_NEWS_URL', getenv( 'ALCASA_NEWS_URL' ) ?: 'http://alcasa.com.ve:5001' );
define( 'ALCASA_TRUST_PROXY', '1' === getenv( 'ALCASA_TRUST_PROXY' ) );
define( 'ALCASA_CUMPLEANEROS_REQUIRE_AUTH', '1' === getenv( 'ALCASA_CUMPLEANEROS_REQUIRE_AUTH' ) );
