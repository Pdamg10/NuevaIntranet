<?php
/**
 * Endpoint público (POST multipart/form-data) para recepción de postulaciones laborales con CV adjunto.
 *
 * Flujo y controles de seguridad:
 * 1. Exige método POST, aplica limitación de tasa por IP y valida campo honeypot anti-spam.
 * 2. Valida y sanitiza metadatos del postulante (`clean()` con límites por campo y `valid_mail()`).
 * 3. Verifica la carga de `cv_archivo` en modo fail-closed: `UPLOAD_ERR_OK`, tope de 10 MB,
 *    lista blanca de extensiones (`pdf`, `doc`, `docx`), firma mágica binaria y MIME real (`finfo`).
 * 4. Almacena el documento en `storage/cv/` bajo un nombre aleatorio seguro y anexa el registro
 *    en `storage/postulaciones.csv` verificando el éxito de escritura.
 */
require __DIR__ . '/_lib.php';
must_post();
alcasa_rate_limit('cv', 8, 600);

// Campo trampa anti-spam (honeypot).
if (trim((string)($_POST['website'] ?? $_POST['empresa_web'] ?? '')) !== '') {
    out(false, ['error' => 'Solicitud rechazada por validación anti-spam.'], 400);
}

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

// Validación fail-closed (extensión + firma mágica binaria + MIME real con finfo).
$check = alcasa_validate_cv_upload($u);
if (!$check['ok']) {
    out(false, ['error' => $check['error']], 400);
}
$ext = $check['ext'];

// Crea `storage/cv/` con permisos restrictivos (0750) solo si no existe.
$dir = STORAGE . '/cv';
if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
    out(false, ['error' => 'No se pudo preparar el directorio de almacenamiento.'], 500);
}

// Descarta el nombre original del usuario y genera un identificador único no predecible.
$name = date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
if (!move_uploaded_file($u['tmp_name'], "$dir/$name")) {
    out(false, ['error' => 'No se pudo guardar el archivo en el servidor.'], 500);
}
@chmod("$dir/$name", 0640);

// Registra la postulación en `storage/postulaciones.csv` verificando el éxito de persistencia.
$okCsv = csv_append(
    'postulaciones.csv',
    ['Fecha', 'Nombre', 'Cedula', 'Correo', 'Telefono', 'Nivel', 'Area', 'Resumen', 'Archivo', 'IP'],
    [date('Y-m-d H:i:s'), $d['nombre'], $d['cedula'], $d['correo'], $d['telefono'], $d['nivel'], $d['area'], $d['resumen'], $name, alcasa_client_ip()]
);
if (!$okCsv) {
    @unlink("$dir/$name");
    out(false, ['error' => 'No se pudo registrar la postulación en el servidor.'], 500);
}

notify(MAIL_RRHH, 'Nueva postulación (CV) - CVG Alcasa', "{$d['nombre']} | {$d['area']} | archivo: $name");

// Devuelve además el objeto `registro` normalizado para que la UI pueda reflejar la postulación sin recargar.
out(true, [
    'mensaje'  => "¡Postulación recibida con éxito! Tu Síntesis Curricular ha sido registrada para el área de {$d['area']}.",
    'registro' => [
        'fecha'      => date('Y-m-d H:i:s'),
        'nombre'     => "{$d['nombre']} (C.I: {$d['cedula']})",
        'correo'     => $d['correo'],
        'telefono'   => $d['telefono'],
        'empresa'    => "Postulación CV — {$d['nivel']}",
        'interes'    => "Oportunidad Laboral: {$d['area']}",
        'comentario' => "Teléfono: {$d['telefono']} | Resumen: " . ($d['resumen'] ?: 'Sin resumen adicional')
    ]
]);
