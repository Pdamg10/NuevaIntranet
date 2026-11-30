<?php
/**
 * Librería compartida del backend PHP de la Intranet CVG Alcasa (destino final: WordPress).
 *
 * Responsabilidades:
 * - Centralizar configuración de correos de notificación y ruta de almacenamiento privado (`storage/`).
 * - Proveer helpers estandarizados de respuesta JSON (`out`, `fail`) y control de método HTTP (`must_post`).
 * - Normalizar la lectura de payloads híbridos (`$_POST` o cuerpo JSON) y sanitizar texto contra CSV Injection.
 * - Gestionar escritura concurrente segura en archivos CSV con precarga automática desde semillas (`data/*-semilla.csv`).
 */

// PENDIENTE: definir los correos de destino en producción (vacío = no se envía correo).
const MAIL_CONTACTO = '';
const MAIL_RRHH = '';

// Directorio privado de persistencia (CSVs, CVs subidos, usuarios y bitácoras).
// Protegido vía storage/.htaccess (Apache) y web.config (IIS); en producción debe moverse FUERA de la raíz web.
const STORAGE = __DIR__ . '/../storage';

/**
 * Envía una respuesta JSON estandarizada y finaliza la ejecución del endpoint.
 *
 * @param bool  $ok   Indica si la operación fue exitosa (clave `success`).
 * @param array $data Campos adicionales fusionados en el objeto JSON raíz.
 * @param int   $code Código de estado HTTP a retornar.
 */
function out($ok, $data = [], $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    // El operador '+' preserva siempre 'success' aunque $data contenga la misma clave.
    echo json_encode(['success' => $ok] + $data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Atajo semántico para respuestas de error JSON con terminación inmediata.
 */
function fail($msg, $code = 400) {
    out(false, ['error' => $msg], $code);
}

/**
 * Guardia HTTP: restringe el endpoint exclusivamente a peticiones POST (405 en caso contrario).
 */
function must_post() {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        out(false, ['error' => 'Método no permitido'], 405);
    }
}

/**
 * Extrae datos de entrada soportando formularios tradicionales (`$_POST`) y peticiones `application/json`.
 * Prioriza `$_POST` para mantener compatibilidad con formularios `multipart/form-data` y `urlencoded`.
 */
function input_data() {
    if (!empty($_POST)) {
        return $_POST;
    }
    $raw = file_get_contents('php://input');
    if ($raw) {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            return $json;
        }
    }
    return [];
}

/**
 * Sanitiza texto proveniente del cliente para persistencia segura en CSV y JSON.
 *
 * - Reemplaza saltos de línea y comillas dobles por espacio para no romper filas CSV ni cabeceras de correo.
 * - Trunca de forma segura para UTF-8 (`mb_substr`) al límite especificado.
 * - Mitiga CSV Injection (Formula Injection): si el texto comienza con `=`, `+`, `-` o `@`,
 *   antepone una comilla simple (`'`) para impedir la ejecución de fórmulas al abrir el CSV en Excel/Calc.
 */
function clean($s, $max) {
    $s = mb_substr(trim(preg_replace('/[\r\n"]+/', ' ', (string)$s)), 0, $max);
    return ($s !== '' && strpos('=+-@', $s[0]) !== false) ? "'" . $s : $s;
}

/**
 * Valida sintácticamente una dirección de correo electrónico mediante filtro estándar de PHP.
 */
function valid_mail($m) {
    return (bool) filter_var($m, FILTER_VALIDATE_EMAIL);
}

/**
 * Anexa una fila a un archivo CSV dentro de `STORAGE` con precarga de semilla y bloqueo de concurrencia.
 *
 * Flujo:
 * 1. Crea el directorio `STORAGE` con permisos restrictivos (`0750`) si aún no existe.
 * 2. Si el CSV destino no existe todavía, busca una semilla versionada en `data/<nombre>-semilla.csv`
 *    para inicializar el archivo vivo con datos base (garantizando salto de línea final y escritura `LOCK_EX`).
 * 3. Abre el archivo en modo append (`'a'`) y adquiere un bloqueo exclusivo (`flock` con `LOCK_EX`)
 *    para evitar líneas intercaladas ante envíos simultáneos; escribe la cabecera solo si sigue vacío.
 */
function csv_append($file, $head, $row) {
    if (!is_dir(STORAGE)) {
        mkdir(STORAGE, 0750, true);
    }
    $f = STORAGE . '/' . $file;
    $new = !is_file($f);
    if ($new) {
        // Precarga opcional desde semilla versionada (p. ej. contactos.csv -> data/contactos-semilla.csv).
        $seed = __DIR__ . '/../data/' . pathinfo($file, PATHINFO_FILENAME) . '-semilla.csv';
        if (is_file($seed)) {
            $rawSeed = (string)file_get_contents($seed);
            // Asegura que el nuevo registro no quede pegado a la última fila de la semilla.
            if ($rawSeed !== '' && substr($rawSeed, -1) !== "\n") {
                $rawSeed .= "\n";
            }
            @file_put_contents($f, $rawSeed, LOCK_EX);
            $new = !is_file($f) || filesize($f) === 0;
        }
    }
    $h = fopen($f, 'a');
    if ($h) {
        // Bloqueo exclusivo de archivo para serializar escrituras concurrentes entre peticiones PHP.
        flock($h, LOCK_EX);
        if ($new) {
            fputcsv($h, $head);
        }
        fputcsv($h, $row);
        flock($h, LOCK_UN);
        fclose($h);
    }
}

/**
 * Envía una notificación simple por correo en texto plano (best-effort).
 * No realiza envío si el destinatario está vacío (comportamiento esperado en desarrollo/pruebas).
 */
function notify($to, $subject, $body) {
    if ($to !== '') {
        @mail($to, $subject, $body, 'Content-Type: text/plain; charset=utf-8');
    }
}
