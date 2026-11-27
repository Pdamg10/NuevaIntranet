# Conventions — NuevaIntranet (CVG Alcasa v2)

> Confirmado con el usuario el 2026-11-21.

## Naming

- Idioma **español** en todo el proyecto: nombres de páginas (`productos.html`, `galeria.html`, `prensa.html`, `contactos.html`), endpoints (`api/contacto.php`, `api/noticias.php`), utilidades (`tools/generar_cumpleaneros.py`), documentación, comentarios y UI. Prevalece sobre el inglés por defecto de `.aief/rules/02_programming.md`.
- Minúsculas con guion medio (`kebab-case`) para recursos/semillas (`contactos-semilla.csv`, `colada-continua-01.jpg`) y `snake_case` para scripts PHP/Python (`admin_datos.php`, `prensa_admin.php`, `generar_cumpleaneros.py`).

## Structure

- Páginas principales en la raíz (`/*.html`), módulo heredado en `sitio/Empresa/CA/`.
- Backend PHP en `api/` con lógica compartida en `api/_lib.php`.
- Estáticos en `assets/{css,js,img,media}`; datos y semillas en `data/`; archivos privados en runtime en `storage/`; scripts utilitarios en `tools/`.
- Todo nuevo cambio visual/funcional del portal reutiliza las variables corporativas de `assets/css/main.css` (paleta azul `#367EC6`/`#236EB8`/`#054A91` y acento acero `#4F6B80`) y evita acoplarse a rutas fijas del puerto `8070` para facilitar la migración a WordPress y despliegue en el puerto `8080`.

## Code style

- Stack vanilla sin bundler ni frameworks frontend (HTML5, CSS3, JS puro, PHP puro), manteniendo compatibilidad con servidor PHP local (`php -S`) y modo estático parcial.
- Cache-busting manual mediante parámetro de versión en enlaces a assets (`main.css?v=2026w`, `app.js?v=2026y`).
- Sin linter/formatter automático configurado en el repositorio.

## Commits, changelog and versioning

- Trabajo activo en la rama `copia`.
- Mensajes de commit en español en formato descriptivo libre.
- **Informe de cambios obligatorio:** después de cada modificación **confirmada y aprobada** por el usuario, registrar el cambio de forma limpia en `INFORME_DE_CAMBIOS.md`.
- Datos personales generados (`storage/*.csv`, `storage/cv/`, `data/cumpleaneros.json`) nunca se versionan (`.gitignore`).

## Testing

- No hay suite de tests automatizados; la verificación se realiza manualmente levantando servidor local PHP (`php -d upload_max_filesize=12M -d post_max_size=25M -S localhost:8070`, o `8080` en despliegue objetivo) o `python3 -m http.server` para vista estática.
