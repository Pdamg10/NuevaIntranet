<?php
/**
 * Endpoint público (POST multipart/form-data) para recepción de postulaciones laborales con CV adjunto.
 *
 * Flujo y controles de seguridad:
 * 1. Valida y sanitiza metadatos del postulante (`clean()` con límites por campo y `valid_mail()`).
 * 2. Verifica la carga del archivo `cv_archivo`: estado `UPLOAD_ERR_OK`, tope de 10 MB,
 *    lista blanca de extensiones (`pdf`, `doc`, `docx`) e inspección de tipo MIME real con `finfo`.
 * 3. Almacena el documento en `storage/cv/` (bloqueado a acceso HTTP directo por `.htaccess` y `web.config`)
 *    bajo un nombre aleatorio generado por el servidor, evitando sobrescrituras y path traversal.
 * 4. Anexa el registro en `storage/postulaciones.csv`, notifica opcionalmente a RRHH y devuelve
 *    el resumen estructurado para feedback inmediato en el frontend.
 */
require __DIR__ . '/_lib.php';
must_post();

// Mapa de campos permitidos y su longitud máxima en caracteres (UTF-8).
$campos = [
    'nombre'   => 120,
    'cedula'   => 20,
    'correo'   => 120,
    'telefono' => 35,
    'nivel'    => 80,
    'area'     => 100,
    'resumen'  => 1200
];

$d = [];
foreach ($campos as $k => $x) {
    $d[$k] = clean($_POST[$k] ?? '', $x);
}

// Todos los campos son obligatorios excepto `resumen`, que es opcional.
if (!$d['nombre'] || !$d['cedula'] || !$d['telefono'] || !$d['nivel'] || !$d['area'] || !valid_mail($d['correo'])) {
    out(false, ['error' => 'Por favor completa todos los campos obligatorios (*).'], 400);
}

// Validación de presencia e integridad básica de la subida HTTP.
$u = $_FILES['cv_archivo'] ?? null;
if (!$u || $u['error'] !== UPLOAD_ERR_OK) {
    out(false, ['error' => 'Por favor adjunta tu síntesis curricular (PDF, DOC o DOCX).'], 400);
}

// Límite estricto de tamaño en servidor: 10 MB (independiente de la validación en cliente).
if ($u['size'] > 10 * 1024 * 1024) {
    out(false, ['error' => 'El archivo supera el límite máximo de 10 MB.'], 400);
}

// Lista blanca extensión -> tipos MIME aceptados.
// Nota: DOC/DOCX incluyen `application/octet-stream` y `application/zip` (OOXML) por cómo libmagic
// suele clasificar documentos de Office dependiendo de la versión instalada en el servidor.
$ext = strtolower(pathinfo($u['name'], PATHINFO_EXTENSION));
$ok = [
    'pdf'  => ['application/pdf'],
    'doc'  => ['application/msword', 'application/octet-stream'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream']
];

// Inspecciona el contenido real del archivo temporal mediante Fileinfo (fallback al MIME enviado por el navegador si finfo no existe).
$mime = class_exists('finfo') ? (new finfo(FILEINFO_MIME_TYPE))->file($u['tmp_name']) : ($u['type'] ?? '');
if (!isset($ok[$ext]) || ($mime && !in_array($mime, $ok[$ext], true))) {
    out(false, ['error' => 'Formato no permitido. Solo se admiten archivos PDF, DOC o DOCX.'], 400);
}

// Crea `storage/cv/` con permisos restrictivos (0750) solo si no existe.
$dir = STORAGE . '/cv';
if (!is_dir($dir)) {
    mkdir($dir, 0750, true);
}

// Descarta el nombre original del usuario y genera un identificador único no predecible
// para evitar colisiones, caracteres peligrosos e intentos de path traversal.
$name = date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext; // nombre aleatorio seguro
if (!move_uploaded_file($u['tmp_name'], "$dir/$name")) {
    out(false, ['error' => 'No se pudo guardar el archivo en el servidor.'], 500);
}

// Registra la postulación en `storage/postulaciones.csv` referenciando únicamente el nombre seguro guardado.
csv_append(
    'postulaciones.csv',
    ['Fecha', 'Nombre', 'Cedula', 'Correo', 'Telefono', 'Nivel', 'Area', 'Resumen', 'Archivo', 'IP'],
    [date('Y-m-d H:i:s'), $d['nombre'], $d['cedula'], $d['correo'], $d['telefono'], $d['nivel'], $d['area'], $d['resumen'], $name, $_SERVER['REMOTE_ADDR'] ?? '']
);

notify(MAIL_RRHH, 'Nueva postulación (CV) - CVG Alcasa', "{$d['nombre']} | {$d['area']} | archivo: $name");

// Devuelve además el objeto `registro` normalizado para que la UI pueda reflejar la postulación sin recargar.
out(true, [
    'mensaje'  => "¡Postulación recibida con éxito! Tu Síntesis Curricular ha sido registrada para el área de {$d['area']}.",
    'archivo'  => $name,
    'registro' => [
        'fecha'      => date('Y-m-d H:i:s'),
        'nombre'     => "{$d['nombre']} (C.I: {$d['cedula']})",
        'correo'     => $d['correo'],
        'telefono'   => $d['telefono'],
        'empresa'    => "Postulación CV — {$d['nivel']}",
        'interes'    => "Oportunidad Laboral: {$d['area']}",
        'comentario' => "Teléfono: {$d['telefono']} | Archivo CV adjunto: $name | Resumen: " . ($d['resumen'] ?: 'Sin resumen adicional'),
        'archivo'    => $name
    ]
]);
