<?php
/**
 * Endpoint administrativo protegido (GET) para consulta de contactos, postulaciones y descarga de CVs.
 *
 * Modelo de seguridad y separación de acceso:
 * - Todo el archivo es privado: exige sesión PHP activa `$_SESSION['alcasa_user']`, iniciada
 *   previamente en `api/prensa_admin.php?action=login` contra `storage/usuarios_config.json`.
 * - Modo `tipo=descargar_cv`: permite descarga controlada desde `storage/cv/` a usuarios con rol `admin`
 *   o permiso explícito `cv`, validando el nombre con expresión regular estricta y sirviendo como
 *   `attachment` con `X-Content-Type-Options: nosniff` y `Content-Security-Policy: sandbox`.
 * - Modo consulta JSON (por defecto `tipo=resumen`): restringido exclusivamente al rol `admin`.
 */
declare(strict_types=1);

require_once __DIR__ . '/_lib.php';
alcasa_start_session();

// Barrera de autenticación: rechaza cualquier petición sin sesión iniciada.
if (empty($_SESSION['alcasa_user'])) {
    header('Content-Type: application/json; charset=utf-8');
    fail('No autenticado. Inicia sesión primero.', 401);
}

$permisos = $_SESSION['alcasa_user']['permisos'] ?? [];
$esAdmin = (($_SESSION['alcasa_user']['rol'] ?? '') === 'admin');
$tipo = $_GET['tipo'] ?? 'resumen';

/**
 * Parsea un archivo CSV en un arreglo asociativo normalizado (claves en minúscula).
 */
function leerCsvComoArray(string $path): array {
    if (!is_file($path)) return [];
    $fp = fopen($path, 'rb');
    if (!$fp) return [];
    $headers = [];
    $rows = [];
    $lineIdx = 0;
    while (($data = fgetcsv($fp)) !== false) {
        if ($lineIdx === 0) {
            foreach ($data as $h) {
                $hClean = preg_replace('/^\xEF\xBB\xBF/', '', trim((string)$h));
                $headers[] = strtolower($hClean);
            }
        } else {
            if (count($data) < 2) continue;
            $item = [];
            foreach ($headers as $i => $key) {
                $item[$key] = trim((string)($data[$i] ?? ''));
            }
            $rows[] = $item;
        }
        $lineIdx++;
    }
    fclose($fp);
    return array_reverse($rows);
}

/* La tabla en vivo se guarda en storage/. Mientras no exista (o para entornos
 * de prueba) se sirve la semilla sintética en data/. */
function leerCsvDeFuente(string $archivo, string $semilla): array {
    if (is_file(STORAGE . '/' . $archivo)) {
        return leerCsvComoArray(STORAGE . '/' . $archivo);
    }
    return leerCsvComoArray(__DIR__ . '/../data/' . $semilla);
}

// =========================================================================
// MODO DESCARGA SEGURA DE CV (?tipo=descargar_cv&archivo=...)
// =========================================================================
if ($tipo === 'descargar_cv') {
    if (!$esAdmin && !in_array('cv', $permisos, true)) {
        header('Content-Type: application/json; charset=utf-8');
        fail('No tienes permisos para descargar currículums.', 403);
    }
    $archivo = basename((string)($_GET['archivo'] ?? ''));
    // Validación estricta del formato generado por api/cv.php (previene path traversal y nombres arbitrarios).
    if (!preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{8}\.(pdf|docx?)$/i', $archivo)) {
        http_response_code(400);
        echo 'Nombre de archivo CV inválido.';
        exit;
    }
    $fullPath = STORAGE . '/cv/' . $archivo;
    if (!is_file($fullPath)) {
        http_response_code(404);
        echo 'Archivo CV no encontrado.';
        exit;
    }
    $ext = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
    $mime = $ext === 'pdf' ? 'application/pdf' : 'application/octet-stream';
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('X-Content-Type-Options: nosniff');
    header('Content-Security-Policy: sandbox');
    header('Cache-Control: private, no-store');
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $archivo . '"');
    header('Content-Length: ' . filesize($fullPath));
    readfile($fullPath);
    exit;
}

// =========================================================================
// MODO CONSULTA DE TABLAS ADMINISTRATIVAS (solo rol `admin`)
// =========================================================================
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');

$puedeContactos = $esAdmin;
$puedeCV = $esAdmin;

// Autorización estricta: únicamente la cuenta exclusiva `admin` puede leer contactos y postulaciones.
if (!$esAdmin) {
    fail('Acceso restringido exclusivamente al Administrador General.', 403);
}

$contactos = $puedeContactos ? leerCsvDeFuente('contactos.csv', 'contactos-semilla.csv') : [];
$postulaciones = $puedeCV ? leerCsvDeFuente('postulaciones.csv', 'postulaciones-semilla.csv') : [];

echo json_encode([
    'success'        => true,
    'csrf_token'     => alcasa_csrf_token(),
    'user'           => $_SESSION['alcasa_user'],
    'permisos_vista' => [
        'contactos' => $puedeContactos,
        'cv'        => $puedeCV
    ],
    'contactos'      => $contactos,
    'postulaciones'  => $postulaciones
], JSON_UNESCAPED_UNICODE);
