<?php
/**
 * Almacenamiento privado y validación estricta de Síntesis Curriculares (PDF/DOC/DOCX <= 10 MB).
 *
 * Arquitectura de seguridad:
 * - Prioriza almacenar archivos en disco FUERA de la raíz web pública (p. ej. `/home/site/alcasa-private`
 *   en Azure App Service Linux o ruta configurada en `ALCASA_PRIVATE_STORAGE`).
 * - Cuando cae en el fallback dentro de `wp-content/uploads/alcasa-private`, crea `.htaccess`
 *   (Apache 2.2/2.4) e `index.php` para bloquear descargas directas y listado de directorios.
 * - Las descargas nunca ocurren por URL directa; siempre pasan por `admin-post.php` validando
 *   capacidad `manage_options`, nonce por registro y resolución anti path-traversal.
 *
 * @package CVG_Alcasa_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CVG_Alcasa_CV_Storage {

	/** Límite máximo de carga por archivo: 10 MiB exactos (10 * 1024 * 1024). */
	const MAX_BYTES = 10485760; // 10 MB

	/**
	 * Mapa estricto de extensiones permitidas y tipos MIME reales (sin `application/octet-stream`).
	 * Se complementa con verificación de firmas mágicas binarias en `store_upload()`.
	 */
	const ALLOWED_MIMES = array(
		'pdf'  => array( 'application/pdf' ),
		'doc'  => array( 'application/msword', 'application/CDFV2', 'application/vnd.ms-office' ),
		'docx' => array(
			'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'application/zip',
		),
	);

	/**
	 * Devuelve el directorio privado de almacenamiento de CVs (fuera de la raíz web cuando es posible).
	 *
	 * Orden de resolución:
	 * 1. Constante PHP `ALCASA_PRIVATE_STORAGE` (wp-config.php).
	 * 2. Variable de entorno `ALCASA_PRIVATE_STORAGE`.
	 * 3. `/home/site/alcasa-private` (almacenamiento persistente fuera de `wwwroot` en Azure App Service Linux).
	 * 4. Fallback en `wp-content/uploads/alcasa-private` (requiere protección de servidor web).
	 *
	 * @return string Ruta absoluta al subdirectorio `/cv`.
	 */
	public static function base_dir(): string {
		$root = '';
		if ( defined( 'ALCASA_PRIVATE_STORAGE' ) && is_string( ALCASA_PRIVATE_STORAGE ) && '' !== ALCASA_PRIVATE_STORAGE ) {
			$root = ALCASA_PRIVATE_STORAGE;
		} else {
			$env = getenv( 'ALCASA_PRIVATE_STORAGE' );
			if ( is_string( $env ) && '' !== $env ) {
				$root = $env;
			}
		}

		// En Azure App Service Linux, /home/site es persistente y está fuera de /home/site/wwwroot.
		if ( '' === $root && is_dir( '/home/site' ) && is_writable( '/home/site' ) ) {
			$root = '/home/site/alcasa-private';
		}

		if ( '' === $root ) {
			$uploads = wp_upload_dir();
			$root    = rtrim( (string) ( $uploads['basedir'] ?? ( WP_CONTENT_DIR . '/uploads' ) ), '/\\' ) . '/alcasa-private';
		}

		return rtrim( $root, '/\\' ) . '/cv';
	}

	/**
	 * Crea y protege el directorio privado (`.htaccess` + `index.php` en caso de fallback dentro de uploads).
	 *
	 * Escribe directivas compatibles tanto con Apache 2.4 (`mod_authz_core`) como con Apache 2.2
	 * y coloca archivos `index.php` vacíos en el directorio padre y en `/cv` para prevenir indexación.
	 * En servidores Nginx/IIS el bloqueo HTTP directo depende de que `base_dir()` esté fuera de `ABSPATH`
	 * o de reglas equivalentes en la configuración del servidor.
	 *
	 * @return bool `true` si el directorio existe y tiene permisos de escritura.
	 */
	public static function ensure_private_directory(): bool {
		$dir = self::base_dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$parent   = dirname( $dir );
		$htaccess = $parent . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			$rules = "# Bloqueo de acceso HTTP directo a archivos privados de CVG Alcasa\n"
				. "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n";
			@file_put_contents( $htaccess, $rules );
		}

		foreach ( array( $parent, $dir ) as $d ) {
			$idx = $d . '/index.php';
			if ( ! file_exists( $idx ) ) {
				@file_put_contents( $idx, "<?php\n// Silencio.\n" );
			}
		}

		return is_dir( $dir ) && is_writable( $dir );
	}

	/**
	 * Valida y guarda un archivo subido en `$_FILES['cv_archivo']`.
	 *
	 * Pipeline de validación y almacenamiento:
	 * 1. Verifica ausencia de errores PHP de carga (`UPLOAD_ERR_OK`) y tamaño en `(0, MAX_BYTES]`.
	 * 2. Sanitiza el nombre original y valida la extensión contra la lista blanca `ALLOWED_MIMES`.
	 * 3. Confirma con `is_uploaded_file()` que la ruta temporal proviene legítimamente de un POST multipart.
	 * 4. Inspecciona el tipo MIME real del binario vía `finfo` (o `$file['type']` si falta la extensión).
	 * 5. Genera un nombre determinísticamente validable (`YYYYMMDD-HHMMSS-<8hex>.<ext>`) para evitar
	 *    colisiones, caracteres peligrosos o exposición del nombre original en disco.
	 * 6. Mueve el archivo con `move_uploaded_file()` y restringe permisos a `0640` (sin acceso a `others`).
	 *
	 * @param array $file Elemento de `$_FILES` recibido desde `WP_REST_Request::get_file_params()`.
	 * @return array|WP_Error Datos (`archivo`, `archivo_original`, `archivo_tamano`) o `WP_Error` con código HTTP.
	 */
	public static function store_upload( array $file ) {
		if ( empty( $file ) || ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new WP_Error( 'cv_missing', 'Por favor adjunta tu síntesis curricular (PDF, DOC o DOCX).', array( 'status' => 400 ) );
		}

		$size = isset( $file['size'] ) ? (int) $file['size'] : 0;
		if ( $size <= 0 || $size > self::MAX_BYTES ) {
			return new WP_Error( 'cv_size', 'El archivo supera el límite máximo permitido de 10 MB.', array( 'status' => 400 ) );
		}

		$orig_name = sanitize_file_name( (string) ( $file['name'] ?? '' ) );
		$ext       = strtolower( pathinfo( $orig_name, PATHINFO_EXTENSION ) );
		if ( ! isset( self::ALLOWED_MIMES[ $ext ] ) ) {
			return new WP_Error( 'cv_ext', 'Formato no permitido. Solo se admiten archivos PDF, DOC o DOCX.', array( 'status' => 400 ) );
		}

		$tmp = (string) ( $file['tmp_name'] ?? '' );
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			return new WP_Error( 'cv_invalid', 'Archivo de carga inválido.', array( 'status' => 400 ) );
		}

		// Verificación de firma mágica binaria (evita binarios arbitrarios o políglotas renombrados).
		$head = @file_get_contents( $tmp, false, null, 0, 8 );
		if ( ! is_string( $head ) || strlen( $head ) < 4 ) {
			return new WP_Error( 'cv_corrupt', 'El archivo está vacío o dañado.', array( 'status' => 400 ) );
		}
		if ( 'pdf' === $ext && 0 !== strncmp( $head, '%PDF-', 5 ) ) {
			return new WP_Error( 'cv_magic', 'El archivo no corresponde a un documento PDF válido.', array( 'status' => 400 ) );
		}
		if ( 'doc' === $ext && 0 !== strncmp( $head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1", 8 ) ) {
			return new WP_Error( 'cv_magic', 'El archivo no corresponde a un documento DOC (OLE2) válido.', array( 'status' => 400 ) );
		}
		if ( 'docx' === $ext ) {
			if ( 0 !== strncmp( $head, "PK\x03\x04", 4 ) ) {
				return new WP_Error( 'cv_magic', 'El archivo no corresponde a un documento DOCX válido.', array( 'status' => 400 ) );
			}
			if ( class_exists( 'ZipArchive' ) ) {
				$zip = new ZipArchive();
				if ( true !== $zip->open( $tmp ) || false === $zip->locateName( '[Content_Types].xml' ) ) {
					$zip->close();
					return new WP_Error( 'cv_magic', 'El archivo DOCX no posee una estructura Office válida.', array( 'status' => 400 ) );
				}
				$zip->close();
			}
		}

		// Validación MIME fail-closed del lado servidor (`fileinfo`); nunca confiar en `$file['type']` del cliente.
		if ( ! class_exists( 'finfo' ) ) {
			return new WP_Error( 'cv_finfo', 'El servidor no dispone de la extensión fileinfo para validar documentos.', array( 'status' => 500 ) );
		}
		$finfo = new finfo( FILEINFO_MIME_TYPE );
		$mime  = (string) $finfo->file( $tmp );
		if ( '' === $mime || ! in_array( $mime, self::ALLOWED_MIMES[ $ext ], true ) ) {
			return new WP_Error( 'cv_mime', 'El contenido del archivo no corresponde a un documento PDF, DOC o DOCX válido.', array( 'status' => 400 ) );
		}

		if ( ! self::ensure_private_directory() ) {
			return new WP_Error( 'cv_storage', 'No se pudo inicializar el almacenamiento privado de archivos.', array( 'status' => 500 ) );
		}

		// Entropía aleatoria de 4 bytes (8 caracteres hexadecimales) exigidos por `resolve_safe_path()`.
		try {
			$rand = bin2hex( random_bytes( 4 ) );
		} catch ( Exception $e ) {
			$rand = substr( md5( wp_generate_password( 32, true, true ) . microtime( true ) ), 0, 8 );
		}

		$safe_name = gmdate( 'Ymd-His' ) . '-' . strtolower( $rand ) . '.' . $ext;
		$dest      = self::base_dir() . '/' . $safe_name;

		if ( ! @move_uploaded_file( $tmp, $dest ) ) {
			return new WP_Error( 'cv_move', 'No se pudo guardar el archivo en el servidor.', array( 'status' => 500 ) );
		}

		@chmod( $dest, 0640 );

		return array(
			'archivo'          => $safe_name,
			'archivo_original' => $orig_name,
			'archivo_tamano'   => $size,
		);
	}

	/**
	 * Resuelve de forma segura la ruta absoluta de un CV (protegido contra path traversal y symlinks).
	 *
	 * Capas de contención:
	 * 1. `basename()` descarta cualquier componente de directorio (`../`, barras).
	 * 2. Expresión regular estricta: solo acepta el patrón exacto generado por `store_upload()`.
	 * 3. `realpath()` resuelve enlaces simbólicos y rutas canónicas tanto del directorio base como del archivo.
	 * 4. Comprueba que `$file_real` comience estrictamente con `$dir_real . DIRECTORY_SEPARATOR`
	 *    (el separador final impide bypass por directorios hermanos con prefijo común, p. ej. `/cv-otros`).
	 * 5. Verifica que sea un archivo regular legible (`is_file` + `is_readable`).
	 *
	 * @param string $filename Nombre interno almacenado en la columna `archivo`.
	 * @return string|null Ruta absoluta canónica lista para lectura/borrado, o `null` si es inválida/inexistente.
	 */
	public static function resolve_safe_path( string $filename ): ?string {
		$base = basename( $filename );
		if ( ! preg_match( '/^[0-9]{8}-[0-9]{6}-[a-f0-9]{8}\.(pdf|docx?)$/i', $base ) ) {
			return null;
		}

		$dir_real  = realpath( self::base_dir() );
		$file_real = realpath( self::base_dir() . '/' . $base );

		if ( false === $dir_real || false === $file_real ) {
			return null;
		}
		if ( strpos( $file_real, $dir_real . DIRECTORY_SEPARATOR ) !== 0 ) {
			return null;
		}
		if ( ! is_file( $file_real ) || ! is_readable( $file_real ) ) {
			return null;
		}

		return $file_real;
	}

	/**
	 * Elimina de forma segura un archivo CV tras validar su ruta canónica con `resolve_safe_path()`.
	 * Se invoca al borrar una postulación o al hacer rollback si falla el `INSERT` en MySQL.
	 */
	public static function delete_file( string $filename ): bool {
		$path = self::resolve_safe_path( $filename );
		if ( null === $path ) {
			return false;
		}
		return @unlink( $path );
	}

	/**
	 * Reporta el estado operativo del almacenamiento para `/wp-json/alcasa/v1/health` y la pestaña Sistema.
	 *
	 * Indica si el directorio es escribible y si efectivamente reside fuera de `ABSPATH` (modo óptimo
	 * `private-outside-wwwroot`) o dentro de `uploads` protegido por `.htaccess`.
	 *
	 * @return array{writable:bool, outside_wwwroot:bool, storage_mode:string}
	 */
	public static function health_status(): array {
		$dir = self::base_dir();
		$ok  = self::ensure_private_directory();
		$outside_wwwroot = ( strpos( str_replace( '\\', '/', $dir ), str_replace( '\\', '/', ABSPATH ) ) !== 0 );

		return array(
			'writable'        => $ok,
			'outside_wwwroot' => $outside_wwwroot,
			'storage_mode'    => $outside_wwwroot ? 'private-outside-wwwroot' : 'uploads-htaccess-protected',
		);
	}
}
