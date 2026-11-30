<?php
/**
 * Endpoint administrativo protegido (GET) para consulta de contactos, postulaciones y descarga de CVs.
 *
 * Modelo de seguridad y separación de acceso:
 * - Todo el archivo es privado: exige sesión PHP activa `$_SESSION['alcasa_user']`, iniciada
 *   previamente en `api/prensa_admin.php?action=login` contra `storage/usuarios_config.json`.
 * - Modo `tipo=descargar_cv`: permite descarga controlada desde `storage/cv/` a usuarios con rol `admin`
 *   o permiso explícito `cv`, aplicando `basename()` para neutralizar ataques de Path Traversal (`../`).
 * - Modo consulta JSON (por defecto `tipo=resumen`): restringido exclusivamente al rol `admin`
 *   (Administrador General); ningún editor remoto de `:5001` (rol `prensa`) puede leer datos personales.
 */
declare(strict_types=1);
session_start();

require_once __DIR__ . '/_lib.php';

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
 *
 * - Limpia el BOM UTF-8 (`\xEF\xBB\xBF`) que suelen incluir exportaciones de Excel.
 * - Descarta líneas vacías o malformadas (menos de 2 columnas).
 * - Invierte el orden (`array_reverse`) para entregar los registros más recientes primero.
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
 * de prueba) se sirve la semilla versionada en data/ (copiada del servidor vivo / rama main). */
function leerCsvDeFuente(string $archivo, string $semilla): array {
    if (is_file(STORAGE . '/' . $archivo)) {
        return leerCsvComoArray(STORAGE . '/' . $archivo);
    }
    return leerCsvComoArray(__DIR__ . '/../data/' . $semilla);
}

// =========================================================================
// MODO DESCARGA SEGURA DE CV (?tipo=descargar_cv&archivo=...)
// Proxy de lectura sobre `storage/cv/`, que está bloqueado al acceso HTTP directo.
// =========================================================================
if ($tipo === 'descargar_cv') {
    if (!$esAdmin && !in_array('cv', $permisos, true)) {
        header('Content-Type: application/json; charset=utf-8');
        fail('No tienes permisos para descargar currículums.', 403);
    }
    // `basename()` elimina cualquier segmento de directorio (`../`, `/`, `\`) para prevenir path traversal.
    $archivo = basename((string)($_GET['archivo'] ?? ''));
    $fullPath = STORAGE . '/cv/' . $archivo;
    if ($archivo === '' || !is_file($fullPath)) {
        http_response_code(404);
        echo 'Archivo CV no encontrado.';
        exit;
    }
    // PDFs se sirven con visualización inline; DOC/DOCX como flujo binario descargable.
    $ext = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
    $mime = $ext === 'pdf' ? 'application/pdf' : 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline; filename="' . $archivo . '"');
    header('Content-Length: ' . filesize($fullPath));
    readfile($fullPath);
    exit;
}

// =========================================================================
// MODO CONSULTA DE TABLAS ADMINISTRATIVAS (solo rol `admin`)
// =========================================================================
header('Content-Type: application/json; charset=utf-8');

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
    'user'           => $_SESSION['alcasa_user'],
    'permisos_vista' => [
        'contactos' => $puedeContactos,
        'cv'        => $puedeCV
    ],
    'contactos'      => $contactos,
    'postulaciones'  => $postulaciones
], JSON_UNESCAPED_UNICODE);
