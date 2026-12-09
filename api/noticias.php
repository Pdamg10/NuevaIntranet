<?php
/**
 * Proxy y agregador enriquecido de noticias para el portal CVG Alcasa (GET público).
 *
 * Arquitectura y flujo de datos:
 * - Consume en tiempo real el servicio del Periódico Digital (`http://alcasa.com.ve:5001`),
 *   combinando su API JSON (`/api/noticias`) con scraping HTML de listados y detalle.
 * - Fusiona el contenido remoto con noticias gestionadas localmente en `data/noticias.json`
 *   (`local_edit = true`) y excluye IDs ocultos en `storage/noticias_ocultas.json`.
 * - Sanitiza todo HTML de `cuerpo` vía `alcasa_sanitize_html()` para prevenir XSS.
 * - Almacena caché acotada en `storage/cache/` (TTL 120 s, sin cachear búsquedas `?q=` arbitrarias
 *   y restringiendo `?nocache` exclusivamente a sesiones de administrador).
 * - Puede cargarse como librería (`define('ALCASA_NOTICIAS_LIB', true)`) desde `api/prensa_admin.php`
 *   sin emitir cabeceras HTTP ni invocar `exit`.
 */
require_once __DIR__ . '/_lib.php';

if (!defined('ALCASA_NOTICIAS_BASE')) {
    define('ALCASA_NOTICIAS_BASE', 'http://alcasa.com.ve:5001');
}
if (!defined('ALCASA_NOTICIAS_TTL')) {
    define('ALCASA_NOTICIAS_TTL', 120);
}

/**
 * Ejecuta una petición HTTP GET vía cURL hacia el servidor de prensa remoto (`:5001`)
 * sin seguir redirecciones abiertas (mitigación SSRF) y con protocolos restringidos.
 */
function alcasa_noticias_http_get(string $url, int $timeout = 6): string {
    if (!function_exists('curl_init')) {
        return '';
    }
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => min(4, $timeout),
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ];
    if (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
        $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
    }
    curl_setopt_array($ch, $opts);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($code === 200 && is_string($res)) ? $res : '';
}

/**
 * Normaliza la nomenclatura institucional ("CVG Alcasa" / "CVG Aluminio del Caroní, S.A.").
 */
function alcasa_normalizar_texto_cvg(string $txt): string {
    if ($txt === '') {
        return '';
    }
    $txt = (string)preg_replace('/(?<!CVG\s)(?<!CVG-)Aluminios?\s+del\s+Caron[íi],?\s*S\.?A\.?/iu', 'CVG Aluminio del Caroní, S.A.', $txt);
    $txt = (string)preg_replace('/(?<!CVG\s)(?<!CVG-)(?<![.@\/])\bAlcasa\b/u', 'CVG Alcasa', $txt);
    $txt = (string)preg_replace('/\bCVG\s+CVG\s+/iu', 'CVG ', $txt);
    return $txt;
}

/**
 * Guarda en `storage/cache/` con poda simple cuando supera 150 archivos para evitar agotamiento de disco.
 */
function alcasa_noticias_cache_write(string $cacheFile, string $json): void {
    $dir = dirname($cacheFile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $existing = glob($dir . '/cvg_alcasa_noticias_v5*.json') ?: [];
    if (count($existing) >= 150) {
        usort($existing, function ($a, $b) {
            return (@filemtime($a) ?: 0) <=> (@filemtime($b) ?: 0);
        });
        foreach (array_slice($existing, 0, 50) as $old) {
            @unlink($old);
        }
    }
    $tmp = $cacheFile . '.tmp.' . bin2hex(random_bytes(3));
    if (@file_put_contents($tmp, $json, LOCK_EX) !== false) {
        @chmod($tmp, 0640);
        @rename($tmp, $cacheFile);
    } else {
        @unlink($tmp);
    }
}

/**
 * Sanitiza el cuerpo HTML de una noticia (si es texto plano lo convierte en párrafos escapados).
 */
function alcasa_noticias_clean_body(string $raw): string {
    $txt = trim($raw);
    if ($txt === '') {
        return '';
    }
    if (strpos($txt, '<p') !== false || strpos($txt, '<div') !== false || strpos($txt, '<br') !== false) {
        return alcasa_sanitize_html($txt);
    }
    return '<p>' . nl2br(htmlspecialchars($txt, ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '</p>';
}

/**
 * Resuelve la consulta de noticias en cualquiera de los 3 modos (detalle, paginado o feed general)
 * retornando `['status' => int, 'json' => string]` sin efectos secundarios sobre cabeceras/exit.
 */
function alcasa_obtener_noticias_payload(array $params = []): array {
    $base = ALCASA_NOTICIAS_BASE;
    $ttl = ALCASA_NOTICIAS_TTL;

    $includeAll = !empty($params['include_all']);
    $reqIdRaw = isset($params['id']) ? trim((string)$params['id']) : '';
    $reqId = ($reqIdRaw !== '' && preg_match('/^[a-zA-Z0-9_-]{1,32}$/', $reqIdRaw)) ? $reqIdRaw : '';
    if ($reqIdRaw !== '' && $reqId === '') {
        return ['status' => 400, 'json' => (string)json_encode(['error' => 'Identificador de noticia inválido'], JSON_UNESCAPED_UNICODE)];
    }

    $reqPage = isset($params['page']) ? min(200, max(1, (int)$params['page'])) : 0;
    $qFilter = mb_substr(trim((string)($params['q'] ?? '')), 0, 120);
    $fechaFilter = mb_substr(trim((string)($params['fecha'] ?? '')), 0, 20);
    $mesFilter = preg_replace('/[^0-9]/', '', (string)($params['mes'] ?? ''));
    $anioFilter = preg_replace('/[^0-9]/', '', (string)($params['anio'] ?? ''));
    $hasFilters = ($qFilter !== '' || $fechaFilter !== '' || $mesFilter !== '' || $anioFilter !== '');

    // Solo administradores autenticados pueden forzar bypass de caché (?nocache).
    $noCache = !empty($params['nocache']) && !empty($params['allow_nocache']);

    // No persistir en disco búsquedas arbitrarias por texto (?q=) para evitar saturación de caché.
    $cacheable = ($qFilter === '');
    $filterHash = ($hasFilters && $cacheable)
        ? '_' . substr(md5($fechaFilter . '|' . $mesFilter . '|' . $anioFilter), 0, 8)
        : '';
    $cacheDir = alcasa_cache_dir();
    $cache = $cacheDir . '/cvg_alcasa_noticias_v5'
        . ($reqId !== '' ? '_id_' . $reqId : (($includeAll ? '_all' : '') . ($reqPage > 0 ? '_p' . $reqPage : '') . $filterHash))
        . '.json';
    $fallbackLocal = __DIR__ . '/../data/noticias.json';

    if ($cacheable && !$noCache && is_file($cache) && (time() - (int)filemtime($cache)) < $ttl) {
        $cached = @file_get_contents($cache);
        if (is_string($cached) && $cached !== '') {
            return ['status' => 200, 'json' => $cached];
        }
    }

    // Carga única de respaldo local (`data/noticias.json`) y lista de IDs ocultos (`storage/noticias_ocultas.json`).
    $localBackupMap = [];
    $localCustomNew = [];
    $ocultasFile = STORAGE . '/noticias_ocultas.json';
    $ocultasIds = [];
    if (is_file($ocultasFile)) {
        $ocArr = json_decode((string)file_get_contents($ocultasFile), true);
        if (is_array($ocArr)) {
            $ocultasIds = array_map('strval', $ocArr);
        }
    }

    if (is_file($fallbackLocal)) {
        $localArr = json_decode((string)file_get_contents($fallbackLocal), true);
        if (is_array($localArr)) {
            foreach ($localArr as $ln) {
                if (!empty($ln['id'])) {
                    $lid = (string)$ln['id'];
                    if (in_array($lid, $ocultasIds, true)) {
                        continue;
                    }
                    $localBackupMap[$lid] = $ln;
                    if (!empty($ln['local_edit'])) {
                        $localCustomNew[$lid] = $ln;
                    }
                }
            }
        }
    }

    $fallbackPool = [
        '/assets/img/noticias/noticia-761.jpg',
        '/assets/img/noticias/noticia-760.jpg',
        '/assets/img/noticias/noticia-759.jpg',
        '/assets/img/noticias/noticia-758.jpg',
        '/assets/img/noticias/noticia-757.jpg',
        '/assets/img/noticias/noticia-753.jpg',
        '/assets/img/noticias/noticia-752.jpg',
        '/assets/img/noticias/noticia-751.jpg',
        '/assets/img/noticias/noticia-750.jpg',
        '/assets/img/noticias/noticia-749.jpg',
        '/assets/img/noticias/noticia-748.jpg',
        '/assets/img/noticias/noticia-739.jpg'
    ];

    $abs = function ($u) use ($base): string {
        $u = trim((string)$u);
        if ($u === '') {
            return '';
        }
        if (strpos($u, 'http://') === 0 || strpos($u, 'https://') === 0 || strpos($u, '/assets/') === 0) {
            return alcasa_safe_url($u);
        }
        return ($u[0] === '/' && (strlen($u) === 1 || $u[1] !== '/')) ? ($base . $u) : alcasa_safe_url($u);
    };

    // =========================================================================
    // MODO 1: DETALLE INDIVIDUAL (`?id=N`) — consumido por `minimal.html`
    // =========================================================================
    if ($reqId !== '') {
        if (in_array($reqId, $ocultasIds, true)) {
            return ['status' => 404, 'json' => (string)json_encode(['error' => 'Noticia no disponible'], JSON_UNESCAPED_UNICODE)];
        }

        if (isset($localCustomNew[$reqId])) {
            $ln = $localCustomNew[$reqId];
            $imgs = (!empty($ln['imagenes']) && is_array($ln['imagenes'])) ? $ln['imagenes'] : [['url' => $ln['imagen'] ?? '']];
            $imgUrl = $abs((string)($imgs[0]['url'] ?? ($ln['imagen'] ?? '/assets/img/noticias/noticia-761.jpg'))) ?: '/assets/img/noticias/noticia-761.jpg';
            $detJson = (string)json_encode([
                'id'            => $reqId,
                'esVivo'        => false,
                'url'           => $base . '/noticia/' . rawurlencode($reqId),
                'titulo'        => alcasa_normalizar_texto_cvg((string)($ln['titulo'] ?? 'Comunicado')),
                'subtitulo'     => alcasa_normalizar_texto_cvg((string)($ln['subtitulo'] ?? '')),
                'categoria'     => alcasa_normalizar_texto_cvg((string)($ln['categoria'] ?? 'Institucional')),
                'autor'         => (string)($ln['autor'] ?? 'Comunicación Estratégica'),
                'fecha'         => trim(((string)($ln['fecha_solo'] ?? '')) . ' ' . ((string)($ln['hora_solo'] ?? ''))),
                'imagen'        => $imgUrl,
                'nombreArchivo' => basename($imgUrl),
                'cuerpo'        => alcasa_noticias_clean_body((string)($ln['cuerpo'] ?? ($ln['resumen'] ?? '')))
            ], JSON_UNESCAPED_UNICODE);
            if ($cacheable) {
                alcasa_noticias_cache_write($cache, $detJson);
            }
            return ['status' => 200, 'json' => $detJson];
        }

        $detHtml = alcasa_noticias_http_get($base . '/noticia/' . rawurlencode($reqId), 6);
        if ($detHtml !== '' && preg_match('/<article class="detalle-noticia">(.*?)<\/article>/s', $detHtml, $artM)) {
            $artHtml = $artM[1];
            $tit = '';
            if (preg_match('/<h1>(.*?)<\/h1>/s', $artHtml, $m)) {
                $tit = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            $sub = '';
            if (preg_match('/<h2 class="subtitulo-detalle">(.*?)<\/h2>/s', $artHtml, $m)) {
                $sub = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            $aut = 'Comunicación Estratégica';
            if (preg_match('/👤\s*([^<]+)/u', $artHtml, $m)) {
                $aut = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            $fec = '';
            if (preg_match('/📅\s*([0-9\/]+\s*[0-9:]*)/u', $artHtml, $m)) {
                $fec = trim($m[1]);
            }
            $cat = 'Institucional';
            if (preg_match('/<span class="categoria">(.*?)<\/span>/s', $artHtml, $m)) {
                $cat = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            $img = '';
            if (preg_match('/<div class="imagen-principal">.*?<img\s+src="([^"]+)"/s', $artHtml, $m)) {
                $img = $abs(trim($m[1]));
            }
            $nomArchivo = '';
            if (preg_match('/<div class="nombre-archivo"[^>]*>(.*?)<\/div>/s', $artHtml, $m)) {
                $nomArchivo = trim(str_replace('📎', '', html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            }
            $cuerpo = '';
            if (preg_match('/<div class="texto-principal">(.*?)<\/div>\s*<\/div>\s*<div class="acciones-detalle">/s', $artHtml, $m) ||
                preg_match('/<div class="texto-principal">(.*?)<\/div>/s', $artHtml, $m)) {
                $cuerpoRaw = trim($m[1]);
                $cuerpoRaw = (string)preg_replace_callback('/\b(src|href)="(\/[^"]+)"/i', function ($mm) use ($base) {
                    return $mm[1] . '="' . $base . $mm[2] . '"';
                }, $cuerpoRaw);
                $cuerpo = alcasa_sanitize_html($cuerpoRaw);
            }

            $detJson = (string)json_encode([
                'id'            => $reqId,
                'esVivo'        => true,
                'url'           => $base . '/noticia/' . rawurlencode($reqId),
                'titulo'        => $tit ?: ('Comunicado #' . $reqId),
                'subtitulo'     => $sub,
                'categoria'     => $cat,
                'autor'         => $aut,
                'fecha'         => $fec,
                'imagen'        => $img,
                'nombreArchivo' => $nomArchivo,
                'cuerpo'        => $cuerpo
            ], JSON_UNESCAPED_UNICODE);
            if ($cacheable) {
                alcasa_noticias_cache_write($cache, $detJson);
            }
            return ['status' => 200, 'json' => $detJson];
        }

        if (isset($localBackupMap[$reqId])) {
            $bk = $localBackupMap[$reqId];
            $imgs = (!empty($bk['imagenes']) && is_array($bk['imagenes'])) ? $bk['imagenes'] : [['url' => $bk['imagen'] ?? '']];
            $imgUrl = $abs((string)($imgs[0]['url'] ?? ($bk['imagen'] ?? '/assets/img/noticias/noticia-761.jpg'))) ?: '/assets/img/noticias/noticia-761.jpg';
            $detJson = (string)json_encode([
                'id'            => $reqId,
                'esVivo'        => false,
                'url'           => $base . '/noticia/' . rawurlencode($reqId),
                'titulo'        => alcasa_normalizar_texto_cvg((string)($bk['titulo'] ?? 'Comunicado')),
                'subtitulo'     => alcasa_normalizar_texto_cvg((string)($bk['subtitulo'] ?? '')),
                'categoria'     => alcasa_normalizar_texto_cvg((string)($bk['categoria'] ?? 'Institucional')),
                'autor'         => (string)($bk['autor'] ?? 'Comunicación Estratégica'),
                'fecha'         => trim(((string)($bk['fecha_solo'] ?? ($bk['fecha'] ?? ''))) . ' ' . ((string)($bk['hora_solo'] ?? ''))),
                'imagen'        => $imgUrl,
                'nombreArchivo' => basename($imgUrl),
                'cuerpo'        => alcasa_noticias_clean_body((string)($bk['cuerpo'] ?? ($bk['resumen'] ?? '')))
            ], JSON_UNESCAPED_UNICODE);
            return ['status' => 200, 'json' => $detJson];
        }

        return ['status' => 404, 'json' => (string)json_encode(['error' => 'Noticia no encontrada'], JSON_UNESCAPED_UNICODE)];
    }

    // =========================================================================
    // MODO 2: LISTADO PAGINADO Y/O FILTRADO (`?page=N`, `q`, `fecha`, `mes`, `anio`)
    // =========================================================================
    if ($reqPage > 0 || $hasFilters) {
        $effPage = $reqPage > 0 ? $reqPage : 1;
        $queryParams = ['page' => $effPage];
        if ($qFilter !== '') $queryParams['q'] = $qFilter;
        if ($fechaFilter !== '') $queryParams['fecha'] = $fechaFilter;
        if ($mesFilter !== '') $queryParams['mes'] = $mesFilter;
        if ($anioFilter !== '') $queryParams['anio'] = $anioFilter;

        $pageHtml = alcasa_noticias_http_get($base . '/?' . http_build_query($queryParams), 6);
        $totalPages = $hasFilters ? 1 : 72;
        $pageItems = [];

        if ($pageHtml !== '') {
            if (preg_match_all('/[?&]page=(\d+)/', $pageHtml, $pm) && !empty($pm[1])) {
                $maxP = max(array_map('intval', $pm[1]));
                if ($maxP > 0) $totalPages = max($effPage, $maxP);
            }

            if ($effPage === 1 && !$hasFilters && !empty($localCustomNew)) {
                foreach ($localCustomNew as $ln) {
                    $estado = strtolower(trim((string)($ln['estado'] ?? 'publicada')));
                    if ($estado !== 'publicada') continue;
                    $ln['cuerpo'] = alcasa_noticias_clean_body((string)($ln['cuerpo'] ?? ($ln['resumen'] ?? '')));
                    $pageItems[] = $ln;
                }
            }

            if (preg_match_all('/<article class="noticia-card">(.*?)<\/article>/s', $pageHtml, $matches)) {
                foreach ($matches[1] as $cardHtml) {
                    if (!preg_match('/href="\/noticia\/(\d+)"/', $cardHtml, $idM)) continue;
                    $nid = (string)$idM[1];
                    if (in_array($nid, $ocultasIds, true)) continue;

                    $backup = $localBackupMap[$nid] ?? [];
                    $titOrig = '';
                    if (preg_match('/<h2><a[^>]*>(.*?)<\/a><\/h2>/s', $cardHtml, $tm)) {
                        $titOrig = trim(html_entity_decode(strip_tags($tm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    }
                    $subOrig = '';
                    if (preg_match('/<p class="subtitulo">(.*?)<\/p>/s', $cardHtml, $sm)) {
                        $subOrig = trim(html_entity_decode(strip_tags($sm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    }
                    $catOrig = '';
                    if (preg_match('/<span class="categoria">(.*?)<\/span>/s', $cardHtml, $cm)) {
                        $catOrig = trim(html_entity_decode(strip_tags($cm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    }
                    $fecOrig = '';
                    if (preg_match('/📅\s*([0-9\/]+\s+[0-9:]+)/u', $cardHtml, $fm)) {
                        $fecOrig = trim($fm[1]);
                    }
                    $autOrig = 'Gerencia de Comunicación Estratégica';
                    if (preg_match('/👤\s*([^<]+)/u', $cardHtml, $am)) {
                        $autOrig = trim(html_entity_decode($am[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    }
                    $resOrig = '';
                    if (preg_match('/<p class="resumen">(.*?)<\/p>/s', $cardHtml, $rm)) {
                        $resOrig = trim(html_entity_decode(strip_tags($rm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        $resOrig = (string)preg_replace('/\xC2\xA0|\s+/u', ' ', $resOrig);
                    }
                    $imgOrig = '';
                    if (preg_match('/<img\s+src="([^"]+)"\s+class="noticia-imagen"/i', $cardHtml, $im)) {
                        $imgOrig = $abs(trim($im[1]));
                    }

                    $localThumbRel = '/assets/img/noticias/noticia-' . $nid . '.jpg';
                    $localThumbAbs = __DIR__ . '/..' . $localThumbRel;
                    if (is_file($localThumbAbs)) {
                        $imagenFinal = $localThumbRel;
                    } elseif ($imgOrig !== '') {
                        $imagenFinal = $imgOrig;
                    } elseif (!empty($backup['imagen'])) {
                        $imagenFinal = $abs((string)$backup['imagen']);
                    } else {
                        $imagenFinal = $fallbackPool[abs((int)$nid) % count($fallbackPool)];
                    }

                    $tituloFinal = !empty($backup['titulo']) ? (string)$backup['titulo'] : ($titOrig ?: ('Comunicado Oficial #' . $nid));
                    $resumenFinal = (!empty($backup['resumen']) && mb_strlen((string)$backup['resumen']) >= mb_strlen($resOrig))
                        ? (string)$backup['resumen']
                        : ($resOrig ?: ($subOrig ? $subOrig . '. Comunicado oficial de CVG Alcasa.' : $tituloFinal));

                    $partesF = preg_split('/\s+/', $fecOrig, 2);
                    $imgsArr = (!empty($backup['imagenes']) && is_array($backup['imagenes']))
                        ? $backup['imagenes']
                        : [['url' => $imagenFinal, 'pie' => $tituloFinal]];

                    $pageItems[] = [
                        'id'         => $nid,
                        'estado'     => 'publicada',
                        'categoria'  => alcasa_normalizar_texto_cvg($catOrig ?: ($backup['categoria'] ?? ($subOrig ?: 'Comunicado Oficial'))),
                        'subtitulo'  => alcasa_normalizar_texto_cvg($subOrig),
                        'titulo'     => alcasa_normalizar_texto_cvg($tituloFinal),
                        'resumen'    => alcasa_normalizar_texto_cvg($resumenFinal),
                        'cuerpo'     => alcasa_noticias_clean_body(alcasa_normalizar_texto_cvg((string)($backup['cuerpo'] ?? $resumenFinal))),
                        'autor'      => $autOrig,
                        'imagen'     => $imgsArr[0]['url'] ?? $imagenFinal,
                        'imagenes'   => $imgsArr,
                        'fecha'      => $fecOrig,
                        'fecha_solo' => $partesF[0] ?? $fecOrig,
                        'hora_solo'  => $partesF[1] ?? '',
                        'url'        => $base . '/noticia/' . $nid
                    ];
                }
            }
        }

        if ($pageHtml === '' && empty($pageItems) && !empty($localBackupMap)) {
            $allLocal = array_values($localBackupMap);
            if ($hasFilters) {
                $allLocal = array_values(array_filter($allLocal, function ($it) use ($qFilter, $fechaFilter, $mesFilter, $anioFilter) {
                    if ($qFilter !== '') {
                        $hay = mb_strtolower(($it['titulo'] ?? '') . ' ' . ($it['resumen'] ?? '') . ' ' . ($it['categoria'] ?? '') . ' ' . ($it['autor'] ?? ''), 'UTF-8');
                        if (mb_strpos($hay, mb_strtolower($qFilter, 'UTF-8')) === false) return false;
                    }
                    $fSolo = (string)($it['fecha_solo'] ?? ($it['fecha'] ?? ''));
                    if ($fechaFilter !== '') {
                        $pF = explode('-', $fechaFilter);
                        $fTarget = count($pF) === 3 ? ($pF[2] . '/' . $pF[1] . '/' . $pF[0]) : $fechaFilter;
                        if (strpos($fSolo, $fTarget) === false) return false;
                    }
                    if ($mesFilter !== '' && !preg_match('/^\d{2}\/' . preg_quote($mesFilter, '/') . '\//', $fSolo)) {
                        return false;
                    }
                    if ($anioFilter !== '' && strpos($fSolo, $anioFilter) === false) {
                        return false;
                    }
                    return true;
                }));
            }
            $perPage = 10;
            $totalPages = max(1, (int)ceil(count($allLocal) / $perPage));
            $pageItems = array_slice($allLocal, ($effPage - 1) * $perPage, $perPage);
        }

        $respJson = (string)json_encode([
            'page'        => $effPage,
            'total_pages' => $totalPages,
            'noticias'    => $pageItems
        ], JSON_UNESCAPED_UNICODE);
        if ($cacheable) {
            alcasa_noticias_cache_write($cache, $respJson);
        }
        return ['status' => 200, 'json' => $respJson];
    }

    // =========================================================================
    // MODO 3: FEED GENERAL ENRIQUECIDO (portada y `prensa_admin.php?action=list_all`)
    // =========================================================================
    $rawApi = alcasa_noticias_http_get($base . '/api/noticias', 7);
    $d = $rawApi ? json_decode($rawApi, true) : null;

    if (!is_array($d) || empty($d)) {
        if ($cacheable && is_file($cache)) {
            $cached = @file_get_contents($cache);
            if (is_string($cached) && $cached !== '') {
                return ['status' => 200, 'json' => $cached];
            }
        }
        if (is_file($fallbackLocal)) {
            $rawLoc = @file_get_contents($fallbackLocal);
            if (is_string($rawLoc) && $rawLoc !== '') {
                return ['status' => 200, 'json' => $rawLoc];
            }
        }
        return ['status' => 502, 'json' => '[]'];
    }

    $htmlMeta = [];
    foreach ([$base . '/?page=1', $base . '/?page=2', $base . '/?page=3', $base . '/?page=4', $base . '/?page=5'] as $pageUrl) {
        $html = alcasa_noticias_http_get($pageUrl, 5);
        if (!$html) continue;
        if (preg_match_all('/<article class="noticia-card">(.*?)<\/article>/s', $html, $matches)) {
            foreach ($matches[1] as $cardHtml) {
                if (!preg_match('/href="\/noticia\/(\d+)"/', $cardHtml, $idM)) continue;
                $nid = (string)$idM[1];
                $img = '';
                if (preg_match('/<img\s+src="([^"]+)"\s+class="noticia-imagen"/i', $cardHtml, $imgM)) {
                    $img = trim($imgM[1]);
                }
                $cat = '';
                if (preg_match('/<span class="categoria">(.*?)<\/span>/s', $cardHtml, $catM)) {
                    $cat = trim(html_entity_decode(strip_tags($catM[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
                $res = '';
                if (preg_match('/<p class="resumen">(.*?)<\/p>/s', $cardHtml, $resM)) {
                    $res = trim(html_entity_decode(strip_tags($resM[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $res = (string)preg_replace('/\xC2\xA0|\s+/u', ' ', $res);
                }
                $htmlMeta[$nid] = [
                    'imagen'    => $img,
                    'categoria' => $cat,
                    'resumen'   => $res
                ];
            }
        }
    }

    $list = isset($d['noticias']) && is_array($d['noticias']) ? $d['noticias'] : $d;
    $pick = function ($n, $ks) {
        foreach ($ks as $k) {
            if (!empty($n[$k])) {
                return $n[$k];
            }
        }
        return '';
    };

    $out = [];
    $seenIds = [];

    foreach ($localCustomNew as $lid => $ln) {
        $seenIds[$lid] = true;
        $estado = strtolower(trim((string)($ln['estado'] ?? 'publicada')));
        if (!$includeAll && $estado !== 'publicada') {
            continue;
        }
        $imgPortada = $abs((string)($ln['imagen'] ?: '/assets/img/noticias/noticia-761.jpg')) ?: '/assets/img/noticias/noticia-761.jpg';
        $imgs = [];
        if (!empty($ln['imagenes']) && is_array($ln['imagenes'])) {
            foreach (array_slice($ln['imagenes'], 0, 20) as $im) {
                if (is_string($im) && trim($im) !== '') {
                    $u = $abs($im);
                    if ($u !== '') $imgs[] = ['url' => $u, 'pie' => ''];
                } elseif (is_array($im) && !empty($im['url'])) {
                    $u = $abs((string)$im['url']);
                    if ($u !== '') $imgs[] = ['url' => $u, 'pie' => (string)($im['pie'] ?? '')];
                }
            }
        }
        if (empty($imgs)) {
            $imgs[] = ['url' => $imgPortada, 'pie' => (string)($ln['pie_foto'] ?? '')];
        }
        $imgPortada = $imgs[0]['url'] ?? $imgPortada;

        $out[] = [
            'id'           => $lid,
            'estado'       => $estado ?: 'publicada',
            'categoria'    => alcasa_normalizar_texto_cvg((string)($ln['categoria'] ?? 'Gestión Industrial')),
            'subtitulo'    => alcasa_normalizar_texto_cvg((string)($ln['subtitulo'] ?? '')),
            'titulo'       => alcasa_normalizar_texto_cvg((string)($ln['titulo'] ?? '')),
            'resumen'      => alcasa_normalizar_texto_cvg((string)($ln['resumen'] ?? '')),
            'cuerpo'       => alcasa_noticias_clean_body(alcasa_normalizar_texto_cvg((string)($ln['cuerpo'] ?? ($ln['resumen'] ?? '')))),
            'imagen'       => $imgPortada,
            'imagenes'     => $imgs,
            'pie_foto'     => (string)($ln['pie_foto'] ?? ($imgs[0]['pie'] ?? '')),
            'autor'        => (string)($ln['autor'] ?? 'Redacción CVG Alcasa'),
            'programacion' => (string)($ln['programacion'] ?? ''),
            'etiquetas'    => is_array($ln['etiquetas'] ?? null) ? $ln['etiquetas'] : [],
            'fecha'        => (string)($ln['fecha'] ?? ''),
            'fecha_solo'   => (string)($ln['fecha_solo'] ?? ''),
            'hora_solo'    => (string)($ln['hora_solo'] ?? ''),
            'url'          => $abs((string)($ln['url'] ?? '')) ?: ($base . '/minimal')
        ];
    }

    foreach ($list as $n) {
        if (!is_array($n)) continue;
        $id = (string)$pick($n, ['id', 'noticia_id']);
        if ($id !== '' && (isset($seenIds[$id]) || in_array($id, $ocultasIds, true))) {
            continue;
        }
        $meta = $htmlMeta[$id] ?? [];
        $backup = $localBackupMap[$id] ?? [];

        $tituloOrig = trim((string)$pick($n, ['titulo', 'title']));
        $subOrig = trim((string)$pick($n, ['subtitulo', 'categoria', 'category']));
        $titulosGenericos = ['circular', 'información', 'informacion', 'invitación', 'invitacion', 'aviso', 'comunicado'];
        if (!empty($backup['titulo'])) {
            $tituloFinal = $backup['titulo'];
        } elseif (in_array(mb_strtolower($tituloOrig, 'UTF-8'), $titulosGenericos, true) && $subOrig !== '') {
            $tituloFinal = $tituloOrig . ': ' . $subOrig;
        } else {
            $tituloFinal = $tituloOrig;
        }

        $categoria = ($meta['categoria'] ?? '')
            ?: ($backup['categoria'] ?? '')
            ?: ($pick($n, ['categoria', 'category']) ?: ($subOrig && mb_strlen($subOrig) <= 42 ? $subOrig : 'Comunicado Oficial'));

        $metaResumen = $meta['resumen'] ?? '';
        $backupResumen = $backup['resumen'] ?? '';
        if ($backupResumen !== '' && ($metaResumen === '' || substr($metaResumen, -3) === '...' || mb_strlen($backupResumen) >= mb_strlen($metaResumen))) {
            $resumen = $backupResumen;
        } else {
            $resumen = $metaResumen ?: $pick($n, ['resumen', 'descripcion', 'extracto']);
        }
        if (!$resumen || stripos($resumen, 'se anexa información de interés colectivo') !== false) {
            if (!empty($backup['resumen']) && stripos($backup['resumen'], 'se anexa información') === false) {
                $resumen = $backup['resumen'];
            } elseif ($subOrig !== '') {
                $resumen = $subOrig . '. Comunicado oficial emitido por la Gerencia de Comunicación Estratégica de CVG Alcasa para conocimiento de toda la clase trabajadora.';
            }
        }

        $localThumbRel = '/assets/img/noticias/noticia-' . $id . '.jpg';
        $localThumbAbs = __DIR__ . '/..' . $localThumbRel;
        if ($id !== '' && is_file($localThumbAbs)) {
            $imagen = $localThumbRel;
        } elseif (!empty($meta['imagen'])) {
            $imagen = $abs($meta['imagen']);
        } elseif (!empty($backup['imagen'])) {
            $imagen = $abs((string)$backup['imagen']);
        } else {
            $imagen = $abs($pick($n, ['imagen', 'portada', 'miniatura', 'imagen_url', 'thumbnail', 'foto']));
        }
        if ($imagen === '') {
            $imagen = $fallbackPool[abs((int)$id) % count($fallbackPool)];
        }

        $fechaRaw = trim((string)$pick($n, ['fecha', 'created_at', 'date']));
        $partesFecha = preg_split('/\s+/', $fechaRaw, 2);
        $fechaSolo = $partesFecha[0] ?? $fechaRaw;
        $horaSolo  = $partesFecha[1] ?? '';

        $imgsRem = [];
        if (!empty($backup['imagenes']) && is_array($backup['imagenes'])) {
            foreach (array_slice($backup['imagenes'], 0, 20) as $im) {
                if (is_string($im) && trim($im) !== '') {
                    $u = $abs($im);
                    if ($u !== '') $imgsRem[] = ['url' => $u, 'pie' => ''];
                } elseif (is_array($im) && !empty($im['url'])) {
                    $u = $abs((string)$im['url']);
                    if ($u !== '') $imgsRem[] = ['url' => $u, 'pie' => (string)($im['pie'] ?? '')];
                }
            }
        }
        if (empty($imgsRem)) {
            $imgsRem[] = ['url' => $imagen, 'pie' => (string)($backup['pie_foto'] ?? '')];
        }

        $estadoRem = strtolower(trim((string)($backup['estado'] ?? 'publicada')));
        if (!$includeAll && $estadoRem !== 'publicada') {
            continue;
        }

        $out[] = [
            'id'           => $id,
            'estado'       => $estadoRem ?: 'publicada',
            'categoria'    => alcasa_normalizar_texto_cvg($categoria),
            'subtitulo'    => alcasa_normalizar_texto_cvg($subOrig),
            'titulo'       => alcasa_normalizar_texto_cvg($tituloFinal),
            'resumen'      => alcasa_normalizar_texto_cvg($resumen),
            'cuerpo'       => alcasa_noticias_clean_body(alcasa_normalizar_texto_cvg((string)($backup['cuerpo'] ?? $resumen))),
            'imagen'       => $imgsRem[0]['url'] ?? $imagen,
            'imagenes'     => $imgsRem,
            'pie_foto'     => (string)($backup['pie_foto'] ?? ($imgsRem[0]['pie'] ?? '')),
            'autor'        => (string)($backup['autor'] ?? 'Gerencia de Comunicación Estratégica'),
            'programacion' => (string)($backup['programacion'] ?? ''),
            'etiquetas'    => is_array($backup['etiquetas'] ?? null) ? $backup['etiquetas'] : ['CVG Alcasa', 'Prensa'],
            'fecha'        => $fechaRaw,
            'fecha_solo'   => $fechaSolo,
            'hora_solo'    => $horaSolo,
            'url'          => $abs($pick($n, ['url', 'enlace', 'link'])) ?: ($base . '/minimal')
        ];
    }

    $json = (string)json_encode($out, JSON_UNESCAPED_UNICODE);
    if ($cacheable) {
        alcasa_noticias_cache_write($cache, $json);
    }
    return ['status' => 200, 'json' => $json];
}

// Ejecución directa como endpoint HTTP (no se ejecuta cuando es incluido con ALCASA_NOTICIAS_LIB).
if (!defined('ALCASA_NOTICIAS_LIB')) {
    header('Content-Type: application/json; charset=utf-8');
    $allowNocache = false;
    if (isset($_GET['nocache']) && !empty($_COOKIE[session_name()])) {
        alcasa_start_session();
        $allowNocache = (($_SESSION['alcasa_user']['rol'] ?? '') === 'admin');
    }
    $params = $_GET;
    $params['allow_nocache'] = $allowNocache;
    $res = alcasa_obtener_noticias_payload($params);
    http_response_code($res['status']);
    echo $res['json'];
}
