/* ==========================================================================
   MÓDULO NUESTROS CUMPLEAÑEROS — TEMA WORDPRESS CVG ALCASA
   --------------------------------------------------------------------------
   Responsabilidades:
   - Listar cumpleañeros por día/mes consumiendo datos desde WordPress
     (REST API de cvg-alcasa-core o JSON estático de respaldo).
   - Resolver rutas de fotografías adaptadas a MEDIA_BASE del tema con
     fallback heurístico a silueta masculina/femenina según el nombre.
   - Renderizar un modal con tarjeta conmemorativa escalable (proporción 9:16)
     exportable bajo demanda a PNG (html2canvas) y PDF (jsPDF).
   - Disparar confeti respetando preferencias de movimiento reducido.

   Integración WordPress:
   - Encolado únicamente en page-cumpleaneros.php (dependencias: cvg-alcasa-app
     y canvas-confetti). Hereda el objeto global `window.ALCASA_WP` inyectado
     por functions.php vía wp_localize_script().
   - Datos origen: WP.cumpleanerosDataUrl (/wp-json/alcasa/v1/cumpleaneros o
     /alcasa-data/cumpleaneros.json) con respaldo legado /data/cumpleaneros.json.
   - Seguridad: toda inserción de datos en el DOM usa `textContent` o
     `createTextNode` (cero `innerHTML` con datos de empleados) para evitar XSS.
   ========================================================================== */
(function () {
    'use strict';

    // Configuración inyectada por WordPress (functions.php); si se ejecuta fuera
    // de WP, cae en las rutas estáticas del portal raíz.
    var WP = window.ALCASA_WP || {};
    var MEDIA_BASE = (WP.mediaBaseUrl || '/assets').replace(/\/$/, '');
    var DATA_URL = WP.cumpleanerosDataUrl || '/data/cumpleaneros.json';
    var FOTOS_URL = MEDIA_BASE + '/img/cumpleaneros/';
    // Librerías externas cargadas de forma perezosa (solo al pulsar Descargar)
    var H2C_URL = 'https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js';
    var JSPDF_URL = 'https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js';
    var SALIDA_ANCHO = 810; // px de la imagen/PDF descargados (proporción 9:16 de la plantilla)
    var MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
                 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    var $ = function (id) { return document.getElementById(id); };
    var lista = [];       // Colección completa de cumpleañeros cargada en memoria
    var actual = null;    // Registro actualmente abierto en el modal
    var ultimoFoco = null;// Elemento disparador para restaurar el foco accesible al cerrar el modal
    var hoy = new Date();
    var scripts = {};     // Caché de promesas por URL para evitar recargar scripts CDN duplicados

    /**
     * Crea un nodo DOM con clase y texto seguro.
     * Utiliza `textContent` para garantizar que los datos nunca se interpreten como HTML (protección XSS).
     */
    function el(tag, className, text) {
        var n = document.createElement(tag);
        if (className) n.className = className;
        if (text !== undefined) n.textContent = text; // textContent: los datos nunca se interpretan como HTML
        return n;
    }
    function cap(s) { return s.charAt(0).toUpperCase() + s.slice(1); }
    function pad(n) { return String(n).padStart(2, '0'); }

    /* ---------- Resolución de fotografías y silueta heurística por género ---------- */
    // Excepciones de nombres masculinos terminados en "A" y nombres femeninos que no terminan en "A"
    var MASCULINOS_EN_A = ['JOSHUA', 'LUCA', 'NOA', 'ELIA'];
    var FEMENINOS = ['BEATRIZ', 'CARMEN', 'ISABEL', 'RAQUEL', 'SHEYLA', 'GLADYS', 'MERCEDES', 'ESTHER'];

    /**
     * Determina la silueta de respaldo (femenina o masculina) a partir del primer nombre
     * cuando el registro no cuenta con fotografía individual o esta falla al cargar.
     */
    function silueta(nombre) {
        var primero = (nombre || '').split(' ')[0].toUpperCase();
        var fem = (/A$/.test(primero) && MASCULINOS_EN_A.indexOf(primero) < 0) || FEMENINOS.indexOf(primero) >= 0;
        return FOTOS_URL + (fem ? 'silueta_femenina.png' : 'silueta_masculina.png');
    }

    /**
     * Asigna la foto del trabajador adaptando rutas heredadas `/assets/` hacia `MEDIA_BASE`
     * de WordPress. Anula `onerror` tras el primer fallo para evitar bucles infinitos
     * si la silueta tampoco estuviera disponible.
     */
    function ponerFoto(img, p) {
        img.onerror = function () { this.onerror = null; this.src = silueta(p.nombre); };
        var rawFoto = p.foto ? String(p.foto).replace(/^\/assets\//, MEDIA_BASE + '/') : (FOTOS_URL + p.ficha + '.jpg');
        img.src = rawFoto;
    }

    /* ---------- Filtros de fecha y renderizado del listado ---------- */
    function poblarFiltros() {
        var d = $('cumple-dia'), m = $('cumple-mes');
        // Opción '0' habilita la vista completa del mes seleccionado
        d.appendChild(new Option('Todos los días', '0'));
        for (var i = 1; i <= 31; i++) d.appendChild(new Option(String(i), String(i)));
        MESES.forEach(function (n, i) { m.appendChild(new Option(cap(n), String(i + 1))); });
        d.value = String(hoy.getDate());
        m.value = String(hoy.getMonth() + 1);
        d.addEventListener('change', buscar);
        m.addEventListener('change', buscar);
        $('cumple-consultar').addEventListener('click', buscar);
    }

    /**
     * Construye la ficha interactiva (<button>) de un cumpleañero.
     * Muestra la fecha dentro de la tarjeta solo cuando el filtro está en "Todos los días".
     */
    function tarjeta(p, mostrarFecha) {
        var b = el('button', 'cumple-card');
        b.type = 'button';
        b.setAttribute('aria-label', 'Ver tarjeta de cumpleaños de ' + p.nombre);

        var fw = el('div', 'cumple-card-foto');
        var img = el('img');
        img.alt = ''; img.loading = 'lazy';
        ponerFoto(img, p);
        fw.appendChild(img);

        var info = el('div', 'cumple-card-info');
        info.appendChild(el('p', 'cumple-card-ficha', 'FICHA: ' + p.ficha));
        info.appendChild(el('h3', 'cumple-card-nombre', p.nombre));
        var dep = el('p', 'cumple-card-dato'); dep.appendChild(el('b', null, 'DEPARTAMENTO')); dep.appendChild(document.createTextNode(p.departamento || '—'));
        var ger = el('p', 'cumple-card-dato'); ger.appendChild(el('b', null, 'GERENCIA'));     ger.appendChild(document.createTextNode(p.gerencia || '—'));
        info.appendChild(dep); info.appendChild(ger);
        if (mostrarFecha) info.appendChild(el('p', 'cumple-card-fecha', p.dia + ' de ' + MESES[p.mes - 1]));

        b.appendChild(fw); b.appendChild(info);
        b.addEventListener('click', function () { abrir(p, b); });
        return b;
    }

    /**
     * Filtra la colección en memoria por mes y día, ordena cronológicamente (desempatando
     * alfabéticamente en español), inyecta los nodos en bloque vía DocumentFragment
     * y dispara la animación de confeti cuando existen resultados.
     */
    function buscar() {
        var dia = parseInt($('cumple-dia').value, 10);
        var mes = parseInt($('cumple-mes').value, 10);
        var grid = $('cumple-grid');
        grid.textContent = '';

        var res = lista.filter(function (p) { return p.mes === mes && (dia === 0 || p.dia === dia); })
                       .sort(function (a, b) { return a.dia - b.dia || a.nombre.localeCompare(b.nombre, 'es'); });

        $('cumple-mensaje').hidden = !res.length;
        if (!res.length) {
            grid.appendChild(el('p', 'cumple-vacio', 'No se encontraron cumpleañeros para esta fecha.'));
            return;
        }
        var frag = document.createDocumentFragment();
        res.forEach(function (p) { frag.appendChild(tarjeta(p, dia === 0)); });
        grid.appendChild(frag);
        celebrar();
    }

    /**
     * Dispara la ráfaga de confeti (canvas-confetti) si la librería fue encolada
     * y el usuario no tiene activada la preferencia de movimiento reducido.
     */
    function celebrar() {
        if (typeof window.confetti !== 'function') return;
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        window.confetti({ particleCount: 150, spread: 70, origin: { y: 0.6 }, zIndex: 99999 });
    }

    /* ---------- Modal emergente con tarjeta proporcional 9:16 ---------- */
    /**
     * Ajusta dinámicamente las dimensiones de `#cumple-tarjeta` manteniendo la relación 9:16
     * exacta de la plantilla de fondo y actualiza la unidad CSS `--u` (1% del ancho)
     * para escalar proporcionalmente textos, márgenes y retrato en cualquier viewport.
     */
    function ajustarTarjeta() {
        var w = Math.min(480, (window.innerHeight - 116) * 9 / 16, window.innerWidth * 0.94);
        w = Math.max(220, Math.floor(w));
        var t = $('cumple-tarjeta');
        t.style.width = w + 'px';
        t.style.height = Math.round(w * 16 / 9) + 'px';
        t.style.setProperty('--u', (w / 100) + 'px');
    }

    /**
     * Puebla la tarjeta conmemorativa del modal, bloquea el scroll de fondo
     * y transfiere el foco al botón de cierre para accesibilidad por teclado.
     */
    function abrir(p, disparador) {
        actual = p;
        ultimoFoco = disparador || null;
        ponerFoto($('ct-foto'), p);
        $('ct-nombre').textContent = p.nombre;
        $('ct-ficha').textContent = 'FICHA: ' + p.ficha;
        $('ct-depto').textContent = p.departamento || '—';
        $('ct-gcia').textContent = p.gerencia || '—';
        $('ct-fecha').textContent = pad(p.dia) + '/' + pad(p.mes) + '/' + hoy.getFullYear();
        ajustarTarjeta();
        var m = $('cumple-modal');
        m.classList.add('activo');
        m.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        $('cumple-cerrar').focus();
    }

    /**
     * Cierra el modal, restaura el scroll del documento y devuelve el foco
     * a la tarjeta que originó la apertura.
     */
    function cerrar() {
        var m = $('cumple-modal');
        m.classList.remove('activo');
        m.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        if (ultimoFoco) ultimoFoco.focus();
    }

    /* ---------- Exportación bajo demanda (PNG y PDF) ---------- */
    /**
     * Inyecta dinámicamente un script externo (html2canvas o jsPDF) la primera vez que se requiere.
     * Si la carga falla (ej. corte temporal de red), limpia la caché para permitir reintentos.
     */
    function cargarScript(url) {
        if (!scripts[url]) {
            scripts[url] = new Promise(function (ok, fallo) {
                var s = document.createElement('script');
                s.src = url; s.onload = ok;
                s.onerror = function () { delete scripts[url]; fallo(new Error('No se pudo cargar ' + url)); };
                document.head.appendChild(s);
            });
        }
        return scripts[url];
    }

    /**
     * Espera a que todas las imágenes dentro de la tarjeta terminen de decodificarse
     * (o resuelvan con fallback) antes de invocar html2canvas, evitando capturas vacías.
     */
    function esperarImagenes(raiz) {
        return Promise.all(Array.prototype.map.call(raiz.querySelectorAll('img'), function (img) {
            if (img.complete && img.naturalWidth > 0) return null;
            return new Promise(function (r) { img.addEventListener('load', r, { once: true }); img.addEventListener('error', r, { once: true }); });
        }));
    }

    /**
     * Rasteriza `#cumple-tarjeta` a un `<canvas>` con ancho normalizado (`SALIDA_ANCHO` = 810px)
     * sin importar el tamaño actual del viewport, removiendo bordes redondeados y sombras
     * en el clon de captura para producir un arte limpio.
     */
    function capturar() {
        var t = $('cumple-tarjeta');
        return cargarScript(H2C_URL).then(function () { return esperarImagenes(t); }).then(function () {
            return window.html2canvas(t, {
                scale: SALIDA_ANCHO / t.offsetWidth, useCORS: true, backgroundColor: null,
                logging: false, scrollX: 0, scrollY: 0,
                onclone: function (doc) { // esquinas cuadradas y sin sombra en el archivo descargado
                    var c = doc.getElementById('cumple-tarjeta');
                    c.style.borderRadius = '0'; c.style.boxShadow = 'none';
                }
            });
        });
    }

    /**
     * Genera un nombre de archivo seguro (ASCII sin tildes ni caracteres especiales)
     * mediante normalización Unicode NFD.
     */
    function nombreArchivo() {
        return 'Feliz-Cumpleanos-' + actual.nombre.normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-zA-Z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    }

    /**
     * Envuelve una tarea asíncrona de exportación deshabilitando ambos botones de descarga
     * para evitar ejecuciones simultáneas y restaurando su estado original al finalizar.
     */
    function conEstado(btn, tarea) {
        var html = btn.innerHTML;
        $('cumple-btn-img').disabled = $('cumple-btn-pdf').disabled = true;
        btn.textContent = 'Generando…';
        return tarea().catch(function (e) {
            console.error(e);
            alert('No se pudo generar el archivo. Verifica la conexión (se necesitan librerías externas) e inténtalo de nuevo.');
        }).then(function () {
            btn.innerHTML = html;
            $('cumple-btn-img').disabled = $('cumple-btn-pdf').disabled = false;
        });
    }

    /**
     * Exporta la tarjeta como imagen PNG mediante Blob temporal y revoca la Object URL
     * tras iniciar la descarga para liberar memoria del navegador.
     */
    function descargarImagen() {
        if (!actual) return;
        conEstado($('cumple-btn-img'), function () {
            return capturar().then(function (canvas) {
                return new Promise(function (ok) {
                    canvas.toBlob(function (blob) {
                        var a = document.createElement('a');
                        a.href = URL.createObjectURL(blob); a.download = nombreArchivo() + '.png';
                        document.body.appendChild(a); a.click(); a.remove();
                        setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
                        ok();
                    }, 'image/png');
                });
            });
        });
    }

    /**
     * Carga en paralelo la captura en canvas y la librería jsPDF, y empaqueta la tarjeta
     * en un PDF de una sola página ajustado exactamente a las dimensiones del canvas (JPEG 95%).
     */
    function descargarPDF() {
        if (!actual) return;
        conEstado($('cumple-btn-pdf'), function () {
            return Promise.all([capturar(), cargarScript(JSPDF_URL)]).then(function (r) {
                var c = r[0], jsPDF = window.jspdf.jsPDF;
                var pdf = new jsPDF({ orientation: 'portrait', unit: 'px', format: [c.width, c.height], compress: true });
                pdf.addImage(c.toDataURL('image/jpeg', 0.95), 'JPEG', 0, 0, c.width, c.height);
                pdf.save(nombreArchivo() + '.pdf');
            });
        });
    }

    /* ---------- Arranque del módulo ---------- */
    /**
     * Inicializa controles, listeners de cierre accesible (backdrop, Escape, resize)
     * y descarga los datos desde `DATA_URL` (`cache: 'no-cache'` para reflejar actualizaciones
     * recientes en WordPress o en el JSON de respaldo).
     */
    function init() {
        if (!$('cumple-grid')) return;
        poblarFiltros();
        $('cumple-cerrar').addEventListener('click', cerrar);
        $('cumple-modal').addEventListener('click', function (e) { if (e.target === this) cerrar(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && $('cumple-modal').classList.contains('activo')) cerrar(); });
        window.addEventListener('resize', function () { if ($('cumple-modal').classList.contains('activo')) ajustarTarjeta(); });
        $('cumple-btn-img').addEventListener('click', descargarImagen);
        $('cumple-btn-pdf').addEventListener('click', descargarPDF);

        fetch(DATA_URL, { cache: 'no-cache' })
            .then(function (r) {
                if (r.status === 401 || r.status === 403) {
                    throw new Error('AUTH_REQUIRED');
                }
                if (!r.ok) throw new Error(r.status);
                return r.json();
            })
            .then(function (d) {
                var titulo = d.titulo || (d.mensaje && typeof d.mensaje === 'object' ? d.mensaje.titulo : '');
                var texto = typeof d.mensaje === 'string'
                    ? d.mensaje
                    : (d.mensaje && typeof d.mensaje === 'object' ? d.mensaje.texto : '');
                if (titulo) $('cumple-titulo').textContent = titulo;
                if (texto) $('cumple-texto').textContent = '"' + texto + '"';
                lista = Array.isArray(d.cumpleaneros) ? d.cumpleaneros : [];
                buscar();
            })
            .catch(function (err) {
                var msg = (err && err.message === 'AUTH_REQUIRED')
                    ? 'Inicia sesión en el portal corporativo para consultar el directorio de Nuestros Cumpleañeros.'
                    : (WP.isWordPress
                        ? 'No se pudo cargar el padrón de cumpleañeros desde el servidor. Verifica que cumpleaneros.json esté disponible en ALCASA_DATA_DIR.'
                        : 'No se pudo cargar ' + DATA_URL + '. Abre el sitio con un servidor local (php -S localhost:8080).');
                $('cumple-grid').appendChild(el('p', 'cumple-vacio', msg));
            });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
