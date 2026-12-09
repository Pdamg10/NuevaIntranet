<?php
/**
 * Librería compartida del backend PHP de la Intranet CVG Alcasa (destino final: WordPress).
 *
 * Responsabilidades:
 * - Centralizar configuración de correos de notificación y ruta de almacenamiento privado (`storage/`).
 * - Proveer sesiones seguras (`alcasa_start_session`), protección CSRF (`alcasa_csrf_token`/`alcasa_verify_csrf`)
 *   y limitación de tasa por ventana fija (`alcasa_rate_limit`).
 * - Proveer helpers estandarizados de respuesta JSON (`out`, `fail`), control HTTP (`must_post`)
 *   y lectura híbrida de payloads (`input_data`).
 * - Validar archivos subidos en modo fail-closed (MIME real + firmas mágicas para PDF/DOC/DOCX e imágenes).
 * - Sanitizar texto contra CSV Injection (`clean`) y HTML contra XSS (`alcasa_sanitize_html`).
 * - Gestionar escritura concurrente segura en CSV (`csv_append`) y escrituras atómicas JSON (`alcasa_atomic_write_json`).
 */

// PENDIENTE: definir los correos de destino en producción (vacío = no se envía correo).
const MAIL_CONTACTO = '';
const MAIL_RRHH = '';

// Directorio privado de persistencia (CSVs, CVs subidos, caché, usuarios y bitácoras).
// Protegido vía storage/.htaccess (Apache) y web.config (IIS); en producción debe moverse FUERA de la raíz web.
const STORAGE = __DIR__ . '/../storage';

/**
 * Determina si la petición actual llegó sobre HTTPS (directo o tras proxy confiable).
 */
function alcasa_is_https(): bool {
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }
    if (getenv('ALCASA_TRUST_PROXY') === '1') {
        $proto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        if ($proto === 'https') {
            return true;
        }
    }
    return false;
}

/**
 * Obtiene la IP del cliente respetando cabeceras de proxy únicamente cuando `ALCASA_TRUST_PROXY=1`.
 */
function alcasa_client_ip(): string {
    if (getenv('ALCASA_TRUST_PROXY') === '1') {
        foreach (['HTTP_X_CLIENT_IP', 'HTTP_X_FORWARDED_FOR'] as $hdr) {
            if (!empty($_SERVER[$hdr])) {
                $parts = explode(',', (string)$_SERVER[$hdr]);
                $candidate = trim((string)($parts[0] ?? ''));
                $candidate = preg_replace('/:\d+$/', '', $candidate);
                if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                    return $candidate;
                }
            }
        }
    }
    $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
}

/**
 * Inicia la sesión PHP con banderas endurecidas de cookies (`HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS).
 */
function alcasa_start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    @ini_set('session.use_only_cookies', '1');
    @ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => alcasa_is_https(),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

/**
 * Obtiene o genera el token CSRF por sesión para proteger mutaciones administrativas.
 */
function alcasa_csrf_token(): string {
    alcasa_start_session();
    if (empty($_SESSION['alcasa_csrf']) || !is_string($_SESSION['alcasa_csrf'])) {
        $_SESSION['alcasa_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['alcasa_csrf'];
}

/**
 * Verifica el token CSRF recibido vía cabecera `X-CSRF-Token` o campo `csrf_token`.
 */
function alcasa_verify_csrf(?array $in = null): void {
    alcasa_start_session();
    $expected = (string)($_SESSION['alcasa_csrf'] ?? '');
    $provided = trim((string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if ($provided === '' && is_array($in) && isset($in['csrf_token'])) {
        $provided = trim((string)$in['csrf_token']);
    }
    if ($provided === '' && isset($_POST['csrf_token'])) {
        $provided = trim((string)$_POST['csrf_token']);
    }
    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        fail('Token de seguridad (CSRF) inválido o ausente. Recarga la página e intenta de nuevo.', 403);
    }
}

/**
 * Garantiza y devuelve el subdirectorio privado `storage/cache/` con permisos restrictivos (`0750`).
 */
function alcasa_cache_dir(): string {
    $dir = STORAGE . '/cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir;
}

/**
 * Limitador de tasa por IP y bucket con ventana fija persistido en `storage/cache/` con `flock`.
 */
function alcasa_rate_limit(string $bucket, int $maxAttempts, int $windowSeconds): void {
    $dir = alcasa_cache_dir();
    $key = hash('sha256', $bucket . '|' . alcasa_client_ip());
    $file = $dir . '/rl_' . substr($key, 0, 24) . '.json';
    $now = time();

    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return;
    }
    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $state = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($state) || !isset($state['reset_at'], $state['count']) || $now >= (int)$state['reset_at']) {
        $state = ['count' => 0, 'reset_at' => $now + $windowSeconds];
    }

    if ((int)$state['count'] >= $maxAttempts) {
        $retry = max(1, (int)$state['reset_at'] - $now);
        flock($fp, LOCK_UN);
        fclose($fp);
        header('Retry-After: ' . $retry);
        fail('Demasiadas solicitudes. Intenta nuevamente en unos minutos.', 429);
    }

    $state['count'] = (int)$state['count'] + 1;
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, (string)json_encode($state));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

/**
 * Escribe JSON de forma atómica (archivo temporal en el mismo directorio + `rename`) con verificación de error.
 */
function alcasa_atomic_write_json(string $path, $data, int $perms = 0640): bool {
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
        return false;
    }
    $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($encoded === false) {
        return false;
    }
    $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $encoded, LOCK_EX) === false) {
        @unlink($tmp);
        return false;
    }
    @chmod($tmp, $perms);
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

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
 * - Mitiga CSV Injection (Formula/DDE Injection): si el texto comienza con `=`, `+`, `-`, `@` o `|`,
 *   antepone una comilla simple (`'`) para impedir la ejecución de fórmulas al abrir el CSV en Excel/Calc.
 */
function clean($s, $max) {
    $s = mb_substr(trim(preg_replace('/[\r\n"]+/', ' ', (string)$s)), 0, $max);
    return ($s !== '' && strpos('=+-@|', $s[0]) !== false) ? "'" . $s : $s;
}

/**
 * Valida sintácticamente una dirección de correo electrónico mediante filtro estándar de PHP.
 */
function valid_mail($m) {
    return (bool) filter_var($m, FILTER_VALIDATE_EMAIL);
}

/**
 * Valida que una URL sea segura (solo `https://`, `http://` o ruta relativa `/`).
 */
function alcasa_safe_url(string $url): string {
    $u = trim($url);
    if ($u === '') {
        return '';
    }
    if ($u[0] === '/' && (strlen($u) === 1 || $u[1] !== '/')) {
        return $u;
    }
    if (preg_match('/^https?:\/\/[^\s"<>\']+$/i', $u)) {
        return $u;
    }
    return '';
}

/**
 * Sanitiza fragmentos HTML editoriales mediante lista blanca estricta (`DOMDocument`),
 * neutralizando etiquetas peligrosas (`<script>`, `<iframe>`, `<style>`, etc.), manejadores `on*`
 * y esquemas de URL peligrosos (`javascript:`, `data:`).
 */
function alcasa_sanitize_html(string $html): string {
    $html = trim($html);
    if ($html === '') {
        return '';
    }
    if (!class_exists('DOMDocument')) {
        return '<p>' . nl2br(htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '</p>';
    }

    $allowedTags = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u',
        'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'h5',
        'blockquote', 'a', 'img', 'figure', 'figcaption', 'span', 'div'
    ];
    $allowedAttrs = [
        'a'   => ['href', 'title', 'target', 'rel'],
        'img' => ['src', 'alt', 'title', 'loading']
    ];
    $dropSubtree = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'svg', 'math'];

    $dom = new DOMDocument('1.0', 'UTF-8');
    $prevErrors = libxml_use_internal_errors(true);
    $dom->loadHTML(
        '<?xml encoding="utf-8" ?><div id="__alcasa_root__">' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );
    libxml_clear_errors();
    libxml_use_internal_errors($prevErrors);

    $root = $dom->getElementById('__alcasa_root__');
    if (!$root) {
        return '<p>' . nl2br(htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '</p>';
    }

    $walk = function (DOMNode $node) use (&$walk, $allowedTags, $allowedAttrs, $dropSubtree): void {
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }
        foreach ($children as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $node->removeChild($child);
                continue;
            }
            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            /** @var DOMElement $child */
            $tag = strtolower($child->tagName);
            if (in_array($tag, $dropSubtree, true)) {
                $node->removeChild($child);
                continue;
            }
            $walk($child);
            if (!in_array($tag, $allowedTags, true)) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            $validForTag = $allowedAttrs[$tag] ?? [];
            $attrNames = [];
            foreach ($child->attributes as $attr) {
                $attrNames[] = $attr->name;
            }
            foreach ($attrNames as $attrName) {
                $lower = strtolower($attrName);
                if (!in_array($lower, $validForTag, true)) {
                    $child->removeAttribute($attrName);
                    continue;
                }
                if ($lower === 'href' || $lower === 'src') {
                    $safe = alcasa_safe_url($child->getAttribute($attrName));
                    if ($safe === '') {
                        $child->removeAttribute($attrName);
                    } else {
                        $child->setAttribute($attrName, $safe);
                    }
                } elseif ($lower === 'target') {
                    if ($child->getAttribute($attrName) === '_blank') {
                        $child->setAttribute('rel', 'noopener noreferrer');
                    } else {
                        $child->removeAttribute($attrName);
                    }
                }
            }
        }
    };

    $walk($root);
    $outHtml = '';
    foreach ($root->childNodes as $child) {
        $outHtml .= $dom->saveHTML($child);
    }
    return trim($outHtml);
}

/**
 * Valida en modo fail-closed un CV subido (`pdf`, `doc`, `docx`): extensión, MIME real (`finfo`)
 * y firma mágica de contenido (sin aceptar `application/octet-stream` genérico).
 *
 * @return array{ok:bool,ext:string,error:string}
 */
function alcasa_validate_cv_upload(array $u): array {
    $ext = strtolower(pathinfo((string)($u['name'] ?? ''), PATHINFO_EXTENSION));
    $allowedMimes = [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword', 'application/CDFV2', 'application/vnd.ms-office'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip']
    ];
    if (!isset($allowedMimes[$ext])) {
        return ['ok' => false, 'ext' => '', 'error' => 'Formato no permitido. Solo se admiten archivos PDF, DOC o DOCX.'];
    }
    $tmp = (string)($u['tmp_name'] ?? '');
    if ($tmp === '' || !is_file($tmp)) {
        return ['ok' => false, 'ext' => '', 'error' => 'No se pudo verificar el archivo temporal subido.'];
    }

    // Inspección de firma mágica (primeros 8 bytes) independiente de libmagic.
    $head = @file_get_contents($tmp, false, null, 0, 8);
    if (!is_string($head) || strlen($head) < 4) {
        return ['ok' => false, 'ext' => '', 'error' => 'El archivo está vacío o dañado.'];
    }

    if ($ext === 'pdf' && strncmp($head, '%PDF-', 5) !== 0) {
        return ['ok' => false, 'ext' => '', 'error' => 'El archivo no corresponde a un documento PDF válido.'];
    }
    if ($ext === 'doc' && strncmp($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1", 8) !== 0) {
        return ['ok' => false, 'ext' => '', 'error' => 'El archivo no corresponde a un documento DOC (OLE2) válido.'];
    }
    if ($ext === 'docx') {
        if (strncmp($head, "PK\x03\x04", 4) !== 0) {
            return ['ok' => false, 'ext' => '', 'error' => 'El archivo no corresponde a un documento DOCX válido.'];
        }
        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($tmp) !== true || $zip->locateName('[Content_Types].xml') === false) {
                $zip->close();
                return ['ok' => false, 'ext' => '', 'error' => 'El archivo DOCX no posee una estructura Office válida.'];
            }
            $zip->close();
        }
    }

    // Validación fail-closed con finfo (sin confiar en $u['type'] del navegador).
    if (!class_exists('finfo')) {
        return ['ok' => false, 'ext' => '', 'error' => 'El servidor no dispone de validación MIME (fileinfo).'];
    }
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if ($mime === '' || !in_array($mime, $allowedMimes[$ext], true)) {
        return ['ok' => false, 'ext' => '', 'error' => 'Formato MIME no permitido. Solo se admiten archivos PDF, DOC o DOCX reales.'];
    }

    return ['ok' => true, 'ext' => $ext, 'error' => ''];
}

/**
 * Valida una imagen subida mediante `finfo` + `getimagesize()` (evita políglotas renombrados).
 */
function alcasa_validate_image_upload(string $tmpPath, string $ext): bool {
    $map = [
        'jpg'  => ['mimes' => ['image/jpeg'], 'type' => IMAGETYPE_JPEG],
        'jpeg' => ['mimes' => ['image/jpeg'], 'type' => IMAGETYPE_JPEG],
        'png'  => ['mimes' => ['image/png'],  'type' => IMAGETYPE_PNG],
        'webp' => ['mimes' => ['image/webp'], 'type' => IMAGETYPE_WEBP],
        'gif'  => ['mimes' => ['image/gif'],  'type' => IMAGETYPE_GIF]
    ];
    if (!isset($map[$ext]) || !is_file($tmpPath) || !class_exists('finfo')) {
        return false;
    }
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
    if ($mime === '' || !in_array($mime, $map[$ext]['mimes'], true)) {
        return false;
    }
    $info = @getimagesize($tmpPath);
    if (!is_array($info) || ($info[2] ?? null) !== $map[$ext]['type']) {
        return false;
    }
    return true;
}

/**
 * Anexa una fila a un archivo CSV dentro de `STORAGE` con bloqueo exclusivo previo (`c+` + `flock`)
 * para eliminar condiciones de carrera TOCTOU en la precarga de semilla y cabecera.
 *
 * @return bool `true` si la escritura fue persistida correctamente.
 */
function csv_append($file, $head, $row): bool {
    if (!is_dir(STORAGE) && !@mkdir(STORAGE, 0750, true)) {
        return false;
    }
    $f = STORAGE . '/' . $file;
    $h = @fopen($f, 'c+');
    if (!$h) {
        return false;
    }
    if (!flock($h, LOCK_EX)) {
        fclose($h);
        return false;
    }

    $stat = fstat($h);
    $isEmpty = (!is_array($stat) || (int)$stat['size'] === 0);
    if ($isEmpty) {
        $seed = __DIR__ . '/../data/' . pathinfo($file, PATHINFO_FILENAME) . '-semilla.csv';
        if (is_file($seed)) {
            $rawSeed = (string)file_get_contents($seed);
            if ($rawSeed !== '') {
                if (substr($rawSeed, -1) !== "\n") {
                    $rawSeed .= "\n";
                }
                fwrite($h, $rawSeed);
                $isEmpty = false;
            }
        }
        if ($isEmpty) {
            fputcsv($h, $head);
        }
    }

    fseek($h, 0, SEEK_END);
    $ok = fputcsv($h, $row) !== false;
    fflush($h);
    flock($h, LOCK_UN);
    fclose($h);
    return $ok;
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
