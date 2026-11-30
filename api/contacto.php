<?php
/**
 * Endpoint público (POST) para la recepción de mensajes del formulario de contacto corporativo.
 *
 * Flujo:
 * 1. Exige método POST y lee datos de `$_POST` o cuerpo JSON (`input_data()`).
 * 2. Sanitiza todos los campos con límites de longitud y protección anti CSV-Injection (`clean()`),
 *    validando obligatoriamente `nombre` y `correo`.
 * 3. Registra la solicitud con marca temporal e IP de origen en `storage/contactos.csv`
 *    (precargando `data/contactos-semilla.csv` si es la primera escritura).
 * 4. Envía notificación opcional por correo (`MAIL_CONTACTO`) y retorna JSON de confirmación.
 */
require __DIR__ . '/_lib.php';
must_post();

$in = input_data();
$n = clean($in['nombre'] ?? '', 120);
$m = clean($in['correo'] ?? '', 120);

// Validación mínima obligatoria: nombre no vacío y correo con sintaxis válida.
if ($n === '' || !valid_mail($m)) {
    out(false, ['error' => 'Nombre y correo electrónico válidos son obligatorios.'], 400);
}

// Orden de columnas alineado con la cabecera de `storage/contactos.csv` y `data/contactos-semilla.csv`.
$r = [
    date('Y-m-d H:i:s'),
    $n,
    $m,
    clean($in['empresa'] ?? '', 120),
    clean($in['interes'] ?? '', 120),
    clean($in['comentario'] ?? '', 2000),
    $_SERVER['REMOTE_ADDR'] ?? ''
];

// Persistencia protegida en storage/ (fuera de acceso HTTP directo) y notificación opcional.
csv_append('contactos.csv', ['Fecha', 'Nombre', 'Correo', 'Empresa', 'Interes', 'Comentario', 'IP'], $r);
notify(MAIL_CONTACTO, 'Nuevo contacto web - CVG Alcasa', implode("\n", $r));
out(true, ['mensaje' => '¡Gracias! Hemos recibido tu mensaje. Nos pondremos en contacto contigo a la brevedad.']);
