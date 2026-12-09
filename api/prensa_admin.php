<?php
/**
 * Backend administrativo unificado de autenticación y gestión de noticias (Sala de Prensa).
 *
 * Controles de seguridad vigentes (endurecidos en auditoría 2026-12-09):
 * - Cero contraseñas hardcodeadas ni endpoint público de volcado de cuentas (`action=accounts` eliminado).
 * - Credenciales verificadas vía `password_verify()` contra `storage/usuarios_config.json` (no versionado)
 *   o variables de entorno (`ALCASA_ADMIN_USER` + `ALCASA_ADMIN_PASS_HASH`).
 * - Sesiones endurecidas (`alcasa_start_session` + `session_regenerate_id(true)` en login),
 *   limitación de tasa contra fuerza bruta (`alcasa_rate_limit`) y protección CSRF (`alcasa_verify_csrf`)
 *   en todas las acciones que alteran estado (`POST` obligatorio).
 * - Validación de imágenes con `finfo` + `getimagesize()`, sanitización HTML de `cuerpo`,
 *   escrituras JSON atómicas (`alcasa_atomic_write_json`) e invalidación real de caché `v5`.
 */
declare(strict_types=1);

require_once __DIR__ . '/_lib.php';
alcasa_start_session();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');

const REMOTE_PRESS_BASE = 'http://alcasa.com.ve:5001';
const MAX_IMAGES_PER_NEWS = 20;

$storageDir = STORAGE;
if (!is_dir($storageDir)) {
    @mkdir($storageDir, 0750, true);
}

$usersFile = $storageDir . '/usuarios_config.json';
$noticiasFile = __DIR__ . '/../data/noticias.json';
$ocultasFile = $storageDir . '/noticias_ocultas.json';
$historialFile = $storageDir . '/noticias_historial.json';

/**
 * Invalida los archivos de caché de noticias (`v5` en `storage/cache/` y restos legados en `/tmp`).
 */
function limpiarCachesNoticias(): void {
    $patterns = [
        alcasa_cache_dir() . '/cvg_alcasa_noticias_v5*.json',
        sys_get_temp_dir() . '/cvg_alcasa_noticias_v*.json'
    ];
    foreach ($patterns as $pat) {
        $files = glob($pat) ?: [];
        foreach ($files as $cf) {
            if (is_file($cf)) {
                @unlink($cf);
            }
        }
    }
}

/**
 * Devuelve la ruta privada del cookie jar remoto (`storage/cache/`, permisos 0600).
 */
function alcasa_cookie_jar_path(): string {
    $sid = preg_replace('/[^a-zA-Z0-9_-]/', '', session_id());
    if ($sid === '') {
        $sid = 'anon';
    }
    return alcasa_cache_dir() . '/alcasa_5001_session_' . hash('sha256', $sid) . '.txt';
}

/**
 * Lee los usuarios configurados desde `storage/usuarios_config.json` y opcionalmente desde entorno.
 */
function cargarUsuarios(string $file): array {
    $usuarios = [];
    if (is_file($file)) {
        $data = json_decode((string)file_get_contents($file), true);
        if (is_array($data)) {
            $usuarios = $data;
        }
    }
    $envUser = trim((string)(getenv('ALCASA_ADMIN_USER') ?: ''));
    $envHash = trim((string)(getenv('ALCASA_ADMIN_PASS_HASH') ?: ''));
    if ($envUser !== '' && $envHash !== '') {
        $usuarios[] = [
            'usuario'       => $envUser,
            'password_hash' => $envHash,
            'nombre'        => 'Administrador General CVG Alcasa',
            'nivel'         => 'Administrador General (Contactos y Postulaciones de CV)',
            'rol'           => 'admin',
            'permisos'      => ['contactos', 'cv']
        ];
    }
    return $usuarios;
}

/**
 * Lee el mapa completo de historial editorial (`noticia_id => lista de snapshots`).
 */
function cargarHistorial(string $file): array {
    if (!is_file($file)) return [];
    $data = json_decode((string)file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

/**
 * Agrega un snapshot inmutable al historial de una noticia (máx. 25 versiones recientes).
 */
function registrarVersionHistorial(string $file, string $id, array $registro, string $usuario, string $notaAccion = 'Guardado'): array {
    $todo = cargarHistorial($file);
    $listaId = isset($todo[$id]) && is_array($todo[$id]) ? $todo[$id] : [];
    $numVer = count($listaId) + 1;
    $snap = [
        'version' => $numVer,
        'fecha'   => date('d/m/Y H:i:s'),
        'usuario' => $usuario,
        'accion'  => $notaAccion,
        'estado'  => $registro['estado'] ?? 'publicada',
        'datos'   => $registro
    ];
    array_unshift($listaId, $snap);
    $todo[$id] = array_slice($listaId, 0, 25);
    alcasa_atomic_write_json($file, $todo);
    return $todo[$id];
}

/**
 * Normaliza la galería de imágenes validando esquemas seguros de URL.
 */
function normalizarGaleriaImagenes($rawImagenes, string $fallbackPortada = '/assets/img/noticias/noticia-761.jpg', string $fallbackPie = ''): array {
    $out = [];
    if (is_string($rawImagenes) && trim($rawImagenes) !== '') {
        $decoded = json_decode($rawImagenes, true);
        if (is_array($decoded)) {
            $rawImagenes = $decoded;
        }
    }
    if (is_array($rawImagenes)) {
        foreach ($rawImagenes as $item) {
            if (count($out) >= MAX_IMAGES_PER_NEWS) break;
            if (is_string($item) && trim($item) !== '') {
                $safe = alcasa_safe_url($item);
                if ($safe !== '') {
                    $out[] = ['url' => $safe, 'pie' => ''];
                }
            } elseif (is_array($item) && !empty($item['url'])) {
                $safe = alcasa_safe_url((string)$item['url']);
                if ($safe !== '') {
                    $out[] = [
                        'url' => $safe,
                        'pie' => clean((string)($item['pie'] ?? ''), 240)
                    ];
                }
            }
        }
    }
    if (empty($out) && $fallbackPortada !== '') {
        $safeFb = alcasa_safe_url($fallbackPortada);
        if ($safeFb !== '') {
            $out[] = ['url' => $safeFb, 'pie' => $fallbackPie];
        }
    }
    return array_slice($out, 0, MAX_IMAGES_PER_NEWS);
}

/**
 * Procesa y persiste imágenes subidas en `assets/img/noticias/` validando extensión,
 * tamaño (<= 10 MB), MIME real (`finfo`) y estructura de imagen (`getimagesize()`).
 */
function guardarArchivosImagenSubidos(string $keyName, string $noticiaId = 'temp'): array {
    $guardadas = [];
    if (empty($_FILES[$keyName])) return $guardadas;

    $imgDir = __DIR__ . '/../assets/img/noticias';
    if (!is_dir($imgDir)) {
        @mkdir($imgDir, 0755, true);
    }

    $files = $_FILES[$keyName];
    $isMulti = is_array($files['name']);
    $count = $isMulti ? count($files['name']) : 1;
    $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '', $noticiaId) ?: 'noti';

    for ($i = 0; $i < $count && count($guardadas) < MAX_IMAGES_PER_NEWS; $i++) {
        $err = $isMulti ? ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) : ($files['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) continue;

        $size = (int)($isMulti ? $files['size'][$i] : $files['size']);
        $name = (string)($isMulti ? $files['name'][$i] : $files['name']);
        $tmp  = (string)($isMulti ? $files['tmp_name'][$i] : $files['tmp_name']);

        if ($size <= 0 || $size > 10 * 1024 * 1024) continue;
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) continue;
        if (!alcasa_validate_image_upload($tmp, $ext)) continue;

        $extNorm = ($ext === 'jpeg') ? 'jpg' : $ext;
        $fileName = 'noticia-' . $safeId . '-' . time() . '-' . ($i + 1) . '-' . bin2hex(random_bytes(3)) . '.' . $extNorm;
        $absDest = $imgDir . '/' . $fileName;
        if (move_uploaded_file($tmp, $absDest)) {
            @chmod($absDest, 0644);
            $guardadas[] = [
                'url' => '/assets/img/noticias/' . $fileName,
                'pie' => '',
                'abs' => $absDest
            ];
        }
    }
    return $guardadas;
}

/**
 * Intenta autenticar contra `:5001/login` almacenando la cookie remota en `storage/cache/` (`0600`).
 */
function intentarLoginRemoto5001(string $user, string $pass): array {
    if (!function_exists('curl_init')) {
        return ['conectado' => false, 'detalle' => 'Extensión cURL no disponible'];
    }
    $cookieJar = alcasa_cookie_jar_path();
    $ch = curl_init(REMOTE_PRESS_BASE . '/login');
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query(['username' => $user, 'password' => $pass]),
        CURLOPT_COOKIEJAR      => $cookieJar,
        CURLOPT_COOKIEFILE     => $cookieJar,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 2,
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ];
    if (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
        $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        $opts[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
    }
    curl_setopt_array($ch, $opts);
    $html = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (is_file($cookieJar)) {
        @chmod($cookieJar, 0600);
    }

    if ($code === 200 && $html !== '' && stripos($html, 'Usuario o contraseña incorrectos') === false && stripos($html, 'logout') !== false) {
        return ['conectado' => true, 'detalle' => 'Autenticado también en servidor remoto :5001'];
    }
    if (is_file($cookieJar)) {
        @unlink($cookieJar);
    }
    return ['conectado' => false, 'detalle' => 'Modo local activo (servidor :5001 requiere credencial propia o solo lectura)'];
}

/**
 * Replica best-effort una noticia recién publicada hacia `:5001/nueva`.
 */
function publicarRemoto5001(array $noticia, ?string $imagenAbsPath): bool {
    if (!function_exists('curl_init')) return false;
    $cookieJar = alcasa_cookie_jar_path();
    if (!is_file($cookieJar)) return false;

    $textoCuerpo = $noticia['cuerpo'] ?? ($noticia['resumen'] ?? '');
    $postFields = [
        'titulo'    => $noticia['titulo'] ?? '',
        'subtitulo' => $noticia['subtitulo'] ?? ($noticia['categoria'] ?? ''),
        'categoria' => $noticia['categoria'] ?? 'Institucional',
        'resumen'   => $noticia['resumen'] ?? '',
        'contenido' => '<p>' . nl2br(htmlspecialchars(strip_tags((string)$textoCuerpo), ENT_QUOTES, 'UTF-8')) . '</p>'
    ];
    if ($imagenAbsPath && is_file($imagenAbsPath)) {
        $postFields['imagen'] = new CURLFile($imagenAbsPath);
    }

    $ch = curl_init(REMOTE_PRESS_BASE . '/nueva');
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $postFields,
        CURLOPT_COOKIEFILE     => $cookieJar,
        CURLOPT_COOKIEJAR      => $cookieJar,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 6,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ];
    if (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
        $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
    }
    curl_setopt_array($ch, $opts);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($code >= 200 && $code < 400);
}

$action = (string)($_GET['action'] ?? $_POST['action'] ?? 'status');

// =========================================================================
// BLOQUE PÚBLICO: acciones de sesión (`status`, `logout`, `login`)
// =========================================================================

if ($action === 'status') {
    if (!empty($_SESSION['alcasa_user'])) {
        echo json_encode([
            'success'       => true,
            'authenticated' => true,
            'csrf_token'    => alcasa_csrf_token(),
            'user'          => $_SESSION['alcasa_user']
        ], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode([
            'success'       => true,
            'authenticated' => false
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if ($action === 'logout') {
    must_post();
    if (!empty($_SESSION['alcasa_user'])) {
        alcasa_verify_csrf();
    }
    $cookieJar = alcasa_cookie_jar_path();
    if (is_file($cookieJar)) {
        @unlink($cookieJar);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'] ?? '/',
            'domain'   => $params['domain'] ?? '',
            'secure'   => (bool)($params['secure'] ?? false),
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    echo json_encode(['success' => true, 'mensaje' => 'Sesión cerrada correctamente.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'login') {
    must_post();
    alcasa_rate_limit('admin_login', 10, 600);

    $in = input_data();
    $u = trim((string)($in['usuario'] ?? $in['username'] ?? ''));
    $p = trim((string)($in['password'] ?? ''));

    if ($u === '' || $p === '') {
        fail('Ingresa usuario y contraseña.');
    }

    // 1. Validar contra `storage/usuarios_config.json` (preferencia por `password_hash` con `password_verify`).
    $usuarios = cargarUsuarios($usersFile);
    $encontrado = null;
    $necesitaMigracionHash = false;
    foreach ($usuarios as $idx => $usr) {
        if (strcasecmp((string)($usr['usuario'] ?? ''), $u) !== 0) {
            continue;
        }
        $hash = (string)($usr['password_hash'] ?? '');
        $legacyPlain = (string)($usr['password'] ?? '');
        if ($hash !== '' && password_verify($p, $hash)) {
            $encontrado = $usr;
            break;
        }
        if ($hash === '' && $legacyPlain !== '' && hash_equals($legacyPlain, $p)) {
            $encontrado = $usr;
            $usuarios[$idx]['password_hash'] = password_hash($p, PASSWORD_DEFAULT);
            unset($usuarios[$idx]['password']);
            $necesitaMigracionHash = true;
            break;
        }
    }
    if ($necesitaMigracionHash && is_file($usersFile)) {
        alcasa_atomic_write_json($usersFile, $usuarios, 0600);
    }

    // 2. Intentar login contra `:5001/login` para sincronización remota o editores de prensa.
    $remoto = intentarLoginRemoto5001($u, $p);
    if (!$encontrado && $remoto['conectado']) {
        $encontrado = [
            'usuario'  => $u,
            'nombre'   => 'Editor Remoto Periódico Digital (:5001)',
            'nivel'    => 'Nivel 2 — Editor de Sala de Prensa (:5001)',
            'rol'      => 'prensa',
            'permisos' => ['prensa']
        ];
    }

    if (!$encontrado) {
        fail('Usuario o contraseña incorrectos.', 401);
    }

    // Previene Session Fixation regenerando el identificador de sesión y renovando el token CSRF.
    session_regenerate_id(true);
    $_SESSION['alcasa_csrf'] = bin2hex(random_bytes(32));
    $_SESSION['alcasa_user'] = [
        'usuario'        => $encontrado['usuario'],
        'nombre'         => $encontrado['nombre'],
        'nivel'          => $encontrado['nivel'],
        'rol'            => $encontrado['rol'],
        'permisos'       => $encontrado['permisos'],
        'remoto_5001'    => $remoto['conectado'],
        'remoto_detalle' => $remoto['detalle']
    ];

    echo json_encode([
        'success'    => true,
        'mensaje'    => 'Bienvenido, ' . $encontrado['nombre'],
        'csrf_token' => $_SESSION['alcasa_csrf'],
        'user'       => $_SESSION['alcasa_user']
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// =========================================================================
// BARRERA DE AUTENTICACIÓN Y AUTORIZACIÓN (endpoints editoriales protegidos)
// =========================================================================
if (empty($_SESSION['alcasa_user'])) {
    fail('Debes iniciar sesión para realizar esta acción.', 401);
}
$permisos = $_SESSION['alcasa_user']['permisos'] ?? [];
if (!in_array('prensa', $permisos, true) && ($_SESSION['alcasa_user']['rol'] ?? '') !== 'admin') {
    fail('Tu cuenta no tiene permisos para publicar o modificar noticias.', 403);
}

$listaLocal = [];
if (is_file($noticiasFile)) {
    $parsed = json_decode((string)file_get_contents($noticiasFile), true);
    if (is_array($parsed)) $listaLocal = $parsed;
}

// =========================================================================
// ACCIONES EDITORIALES PROTEGIDAS
// =========================================================================

if ($action === 'list_all') {
    $histAll = cargarHistorial($historialFile);
    if (!defined('ALCASA_NOTICIAS_LIB')) {
        define('ALCASA_NOTICIAS_LIB', true);
    }
    require_once __DIR__ . '/noticias.php';
    $feedRes = alcasa_obtener_noticias_payload(['include_all' => true]);
    $feed = json_decode($feedRes['json'] ?? '[]', true);
    if (!is_array($feed)) {
        $feed = $listaLocal;
    }

    $seen = [];
    $merged = [];
    foreach ($listaLocal as $ln) {
        $lid = (string)($ln['id'] ?? '');
        if ($lid === '') continue;
        $seen[$lid] = true;
        $imgs = normalizarGaleriaImagenes($ln['imagenes'] ?? [], (string)($ln['imagen'] ?? '/assets/img/noticias/noticia-761.jpg'), (string)($ln['pie_foto'] ?? ''));
        $ln['imagenes'] = $imgs;
        $ln['imagen'] = $imgs[0]['url'] ?? ($ln['imagen'] ?? '/assets/img/noticias/noticia-761.jpg');
        $ln['estado'] = strtolower(trim((string)($ln['estado'] ?? 'publicada')));
        $ln['cuerpo'] = (string)($ln['cuerpo'] ?? ($ln['resumen'] ?? ''));
        $ln['autor'] = (string)($ln['autor'] ?? 'Gerencia de Comunicación Estratégica');
        $ln['etiquetas'] = is_array($ln['etiquetas'] ?? null) ? $ln['etiquetas'] : ['CVG Alcasa', 'Prensa'];
        $ln['versiones_count'] = isset($histAll[$lid]) && is_array($histAll[$lid]) ? count($histAll[$lid]) : 1;
        $ln['historial'] = $histAll[$lid] ?? [];
        $merged[] = $ln;
    }
    foreach ($feed as $fn) {
        $fid = (string)($fn['id'] ?? '');
        if ($fid === '' || isset($seen[$fid])) continue;
        $seen[$fid] = true;
        $imgs = normalizarGaleriaImagenes($fn['imagenes'] ?? [], (string)($fn['imagen'] ?? '/assets/img/noticias/noticia-761.jpg'), (string)($fn['pie_foto'] ?? ''));
        $fn['imagenes'] = $imgs;
        $fn['imagen'] = $imgs[0]['url'] ?? ($fn['imagen'] ?? '/assets/img/noticias/noticia-761.jpg');
        $fn['estado'] = strtolower(trim((string)($fn['estado'] ?? 'publicada')));
        $fn['cuerpo'] = (string)($fn['cuerpo'] ?? ($fn['resumen'] ?? ''));
        $fn['autor'] = (string)($fn['autor'] ?? 'Gerencia de Comunicación Estratégica');
        $fn['etiquetas'] = is_array($fn['etiquetas'] ?? null) ? $fn['etiquetas'] : ['CVG Alcasa', 'Prensa'];
        $fn['versiones_count'] = isset($histAll[$fid]) && is_array($histAll[$fid]) ? count($histAll[$fid]) : 1;
        $fn['historial'] = $histAll[$fid] ?? [];
        $merged[] = $fn;
    }

    echo json_encode([
        'success'  => true,
        'noticias' => $merged
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'upload_images') {
    must_post();
    alcasa_verify_csrf();
    $idTarget = trim((string)($_POST['id'] ?? $_GET['id'] ?? 'galeria'));
    $subidas = guardarArchivosImagenSubidos('imagenes', $idTarget);
    if (empty($subidas)) {
        $subidas = guardarArchivosImagenSubidos('imagen_archivo', $idTarget);
    }
    if (empty($subidas)) {
        fail('No se recibieron imágenes válidas (formatos permitidos: JPG, PNG, WEBP, GIF reales, máx. 10 MB c/u).');
    }
    $cleanList = array_map(function ($it) {
        return ['url' => $it['url'], 'pie' => $it['pie']];
    }, $subidas);

    echo json_encode([
        'success'  => true,
        'imagenes' => $cleanList,
        'mensaje'  => count($cleanList) . ' imagen(es) subida(s) al carrusel.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'history') {
    $idH = trim((string)($_GET['id'] ?? $_POST['id'] ?? ''));
    $histAll = cargarHistorial($historialFile);
    echo json_encode([
        'success'   => true,
        'id'        => $idH,
        'historial' => $histAll[$idH] ?? []
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'create' || $action === 'update' || $action === 'save_draft') {
    must_post();
    $in = input_data();
    alcasa_verify_csrf($in);

    $idEdit = trim((string)($in['id'] ?? ''));
    $estado = strtolower(trim((string)($in['estado'] ?? ($action === 'save_draft' ? 'borrador' : 'publicada'))));
    if (!in_array($estado, ['publicada', 'borrador', 'revision', 'archivada'], true)) {
        $estado = 'publicada';
    }

    $titulo = clean($in['titulo'] ?? '', 260);
    $categoria = clean($in['categoria'] ?? 'Gestión Industrial', 90);
    $subtitulo = clean($in['subtitulo'] ?? '', 280);
    $resumen = clean($in['resumen'] ?? ($subtitulo ?: ''), 2500);
    $cuerpo = alcasa_sanitize_html(trim((string)($in['cuerpo'] ?? $resumen)));
    if ($resumen === '' && $cuerpo !== '') {
        $resumen = clean(strip_tags($cuerpo), 420);
    }
    if ($subtitulo === '' && $resumen !== '') {
        $subtitulo = clean($resumen, 180);
    }

    $autor = clean($in['autor'] ?? ($_SESSION['alcasa_user']['nombre'] ?? 'Gerencia de Comunicación Estratégica'), 120);
    $programacion = clean($in['programacion'] ?? '', 60);
    $pieFoto = clean($in['pie_foto'] ?? '', 240);
    $urlExt = alcasa_safe_url((string)($in['url'] ?? ''));
    $fechaInput = trim((string)($in['fecha'] ?? ''));

    $etiquetasRaw = $in['etiquetas'] ?? [];
    if (is_string($etiquetasRaw)) {
        $decodedTags = json_decode($etiquetasRaw, true);
        if (is_array($decodedTags)) {
            $etiquetasRaw = $decodedTags;
        } else {
            $etiquetasRaw = array_filter(array_map('trim', explode(',', $etiquetasRaw)));
        }
    }
    $etiquetas = [];
    if (is_array($etiquetasRaw)) {
        foreach (array_slice($etiquetasRaw, 0, 15) as $tg) {
            $tClean = clean((string)$tg, 40);
            if ($tClean !== '') $etiquetas[] = $tClean;
        }
    }

    if ($titulo === '') {
        fail('El titular de la noticia es obligatorio.');
    }
    if ($resumen === '' && $cuerpo === '') {
        fail('Debes escribir una bajada/resumen o el cuerpo de la noticia.');
    }

    if ($idEdit !== '') {
        $nuevoId = $idEdit;
    } else {
        $maxId = 775;
        foreach ($listaLocal as $item) {
            $num = (int)($item['id'] ?? 0);
            if ($num > $maxId) $maxId = $num;
        }
        $nuevoId = (string)($maxId + 1);
    }

    $galeriaExistente = normalizarGaleriaImagenes(
        $in['imagenes_json'] ?? ($in['imagenes'] ?? []),
        trim((string)($in['imagen_actual'] ?? '')),
        $pieFoto
    );

    $nuevasSubidasMulti = guardarArchivosImagenSubidos('imagenes_archivos', $nuevoId);
    $nuevasSubidasSingle = guardarArchivosImagenSubidos('imagen_archivo', $nuevoId);
    $todasSubidas = array_merge($nuevasSubidasMulti, $nuevasSubidasSingle);

    $imagenAbsGuardada = null;
    foreach ($todasSubidas as $sub) {
        if ($imagenAbsGuardada === null && !empty($sub['abs'])) {
            $imagenAbsGuardada = $sub['abs'];
        }
        $galeriaExistente[] = [
            'url' => $sub['url'],
            'pie' => $pieFoto
        ];
    }

    if (count($galeriaExistente) > 1) {
        $galeriaExistente = array_values(array_filter($galeriaExistente, function ($im) {
            return !empty($im['url']);
        }));
    }
    if (empty($galeriaExistente)) {
        $galeriaExistente = [['url' => '/assets/img/noticias/noticia-761.jpg', 'pie' => $pieFoto]];
    }
    $galeriaFinal = array_slice($galeriaExistente, 0, MAX_IMAGES_PER_NEWS);
    if ($pieFoto !== '' && empty($galeriaFinal[0]['pie'])) {
        $galeriaFinal[0]['pie'] = $pieFoto;
    }
    $imagenPortada = $galeriaFinal[0]['url'];

    $ahoraFecha = $fechaInput !== '' ? $fechaInput : date('d/m/Y H:i');
    $partesF = preg_split('/\s+/', $ahoraFecha, 2);
    $fechaSolo = $partesF[0] ?? date('d/m/Y');
    $horaSolo = $partesF[1] ?? date('H:i');

    $registro = [
        'id'           => $nuevoId,
        'estado'       => $estado,
        'categoria'    => $categoria ?: 'Gestión Industrial',
        'subtitulo'    => $subtitulo ?: $categoria,
        'titulo'       => $titulo,
        'resumen'      => $resumen,
        'cuerpo'       => $cuerpo,
        'imagen'       => $imagenPortada,
        'imagenes'     => $galeriaFinal,
        'pie_foto'     => $pieFoto ?: ($galeriaFinal[0]['pie'] ?? ''),
        'autor'        => $autor,
        'programacion' => $programacion,
        'etiquetas'    => $etiquetas,
        'fecha'        => $ahoraFecha,
        'fecha_solo'   => $fechaSolo,
        'hora_solo'    => $horaSolo,
        'url'          => $urlExt !== '' ? $urlExt : (REMOTE_PRESS_BASE . '/noticia/' . $nuevoId),
        'local_edit'   => true,
        'updated_at'   => date('Y-m-d H:i:s')
    ];

    $actualizado = false;
    foreach ($listaLocal as $k => $item) {
        if ((string)($item['id'] ?? '') === $nuevoId) {
            $listaLocal[$k] = $registro;
            $actualizado = true;
            break;
        }
    }
    if (!$actualizado) {
        array_unshift($listaLocal, $registro);
    }

    if (!alcasa_atomic_write_json($noticiasFile, $listaLocal)) {
        fail('No se pudo persistir el archivo de noticias en el servidor.', 500);
    }

    if ($estado === 'publicada' && is_file($ocultasFile)) {
        $oc = json_decode((string)file_get_contents($ocultasFile), true);
        if (is_array($oc) && in_array($nuevoId, $oc, true)) {
            $oc = array_values(array_diff($oc, [$nuevoId]));
            alcasa_atomic_write_json($ocultasFile, $oc);
        }
    }

    limpiarCachesNoticias();

    $accionHist = ($estado === 'borrador') ? 'Borrador guardado' : (($estado === 'archivada') ? 'Archivada' : ($actualizado ? 'Publicación actualizada' : 'Publicación inicial'));
    $historialId = registrarVersionHistorial(
        $historialFile,
        $nuevoId,
        $registro,
        (string)($_SESSION['alcasa_user']['usuario'] ?? 'editor'),
        $accionHist
    );

    $remotoOk = false;
    if ($estado === 'publicada' && !empty($_SESSION['alcasa_user']['remoto_5001'])) {
        $remotoOk = publicarRemoto5001($registro, $imagenAbsGuardada);
    }

    $registro['versiones_count'] = count($historialId);
    $registro['historial'] = $historialId;

    $msgEstado = $estado === 'borrador'
        ? 'Borrador guardado correctamente (no visible en el portal público hasta publicar).'
        : ($estado === 'archivada'
            ? 'Noticia movida al archivo.'
            : ($actualizado ? 'Noticia actualizada y publicada correctamente.' : 'Noticia publicada exitosamente en todo el portal.'));

    echo json_encode([
        'success'     => true,
        'mensaje'     => $msgEstado . ($remotoOk ? ' (Sincronizada también en :5001)' : ''),
        'noticia'     => $registro,
        'historial'   => $historialId,
        'remoto_sync' => $remotoOk
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'delete') {
    must_post();
    $in = input_data();
    alcasa_verify_csrf($in);

    if (($_SESSION['alcasa_user']['rol'] ?? '') !== 'admin' && !in_array('prensa_eliminar', $permisos, true)) {
        fail('Solo el Super Administrador (Nivel 1) puede eliminar noticias permanentemente. Puedes cambiar su estado a Borrador o Archivada.', 403);
    }
    $idDel = trim((string)($in['id'] ?? ''));
    if ($idDel === '') {
        fail('ID de noticia no especificado.');
    }

    $nuevas = [];
    foreach ($listaLocal as $item) {
        if ((string)($item['id'] ?? '') !== $idDel) {
            $nuevas[] = $item;
        }
    }
    if (!alcasa_atomic_write_json($noticiasFile, $nuevas)) {
        fail('No se pudo actualizar el archivo de noticias en el servidor.', 500);
    }

    $ocultas = [];
    if (is_file($ocultasFile)) {
        $o = json_decode((string)file_get_contents($ocultasFile), true);
        if (is_array($o)) $ocultas = $o;
    }
    if (!in_array($idDel, $ocultas, true)) {
        $ocultas[] = $idDel;
        if (!alcasa_atomic_write_json($ocultasFile, $ocultas)) {
            fail('No se pudo registrar la ocultación en el servidor.', 500);
        }
    }

    limpiarCachesNoticias();

    echo json_encode([
        'success' => true,
        'mensaje' => 'Noticia #' . $idDel . ' eliminada de la Sala de Prensa.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

fail('Acción no reconocida: ' . htmlspecialchars($action, ENT_QUOTES, 'UTF-8'));
