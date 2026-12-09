# Decisions — NuevaIntranet (CVG Alcasa v2)

> ADR-lite. One entry per relevant decision, newest first.

## 2026-12-09 — Política de remediación integral de auditoría (PII, alcance raíz+WP y acceso a Cumpleañeros)

**Context:** La auditoría integral del `2026-12-09` detectó credenciales `admin` expuestas, PII real trackeado en Git (`data/cumpleaneros.json`, 3.355 fotos en `assets/img/cumpleaneros/`, `data/contactos-semilla.csv`), blockers de runtime en Docker Ubuntu `:8080` y Microsoft Azure App Service, y deuda funcional/de seguridad en el portal raíz y WordPress.

**Alternatives considered:**
- Mantener la raíz congelada y corregir solo `wordpress/` — dejaría expuestas vulnerabilidades críticas (`action=accounts`, XSS, CSRF) mientras la raíz siga operativa.
- Dejar `cumpleaneros` siempre público o siempre privado — rompería la experiencia de intranet local o expondría el directorio de 3.543 empleados en internet público (Azure).

**Decision:**
1. Sacar `data/cumpleaneros.json`, `assets/img/cumpleaneros/*.jpg` (conservando siluetas genéricas) y `storage/usuarios_config.json` del índice de Git (`git rm --cached`, conservando copia local en disco) y reemplazar `data/contactos-semilla.csv` con datos sintéticos (RFC 2606 / RFC 5737).
2. Ejecutar remediación completa (`P0 → P3`) tanto en `wordpress/` como en el portal raíz HTML/PHP.
3. Mantener `/wp-json/alcasa/v1/cumpleaneros` público por defecto en intranet local Ubuntu `:8080`, controlado por la constante/variable `ALCASA_CUMPLEANEROS_REQUIRE_AUTH` (activada a `true` en el aprovisionamiento de Microsoft Azure).

**Expected result:** Repositorio libre de secretos y PII personal, portal raíz endurecido mientras siga activo y paquete `wordpress/` listo para Ubuntu `:8080` y Azure App Service.

---

## 2026-11-27 — Arquitectura de migración a WordPress (Tema + Plugin) en `wordpress/` rumbo a Microsoft Azure

**Context:** Se confirmó el destino productivo de CVG Alcasa en **Microsoft Azure** (**Azure App Service Linux + Azure Database for MySQL Flexible Server**) con consolidación en **WordPress**, manteniendo pruebas locales en **Docker / Linux Ubuntu en el puerto `8080`** y sin alterar la versión HTML/PHP operativa actual en la rama `copia`.

**Alternatives considered:**
- Volcar archivos PHP sueltos dentro de `wp-content` — acopla negocio a vistas, rompe mantenibilidad y conserva auth/CSV inseguros.
- Reemplazar in-place los archivos de la raíz — alto riesgo de romper el portal operativo antes de completar la validación en staging.

**Decision:** Construir la migración dentro de una carpeta dedicada `wordpress/` con separación estricta **Tema a medida (`cvg-alcasa`)** para presentación/plantillas/encolado + **Plugin funcional (`cvg-alcasa-core`)** para endpoints REST (`/wp-json/alcasa/v1/*`), tablas MySQL (`$wpdb`), CVs privados, proxy de noticias `:5001` con Transients/fallback y panel en `wp-admin`. Evitar duplicar los 174 MB de media en Git mediante volúmenes en local y `ALCASA_MEDIA_BASE_URL` configurable hacia Azure Blob Storage. Ejecutar en 3 fases: A (Base + Tema), B (Plugin + MySQL), C (Azure + Ubuntu `:8080`).

**Expected result:** Portal WordPress limpio, seguro y portable hacia Azure App Service sin tocar ni romper la versión HTML/PHP actual.

---

## 2026-11-21 — Alcance restringido a Página Principal y Galería con objetivo WordPress / puerto 8080

**Context:** Se inicia una etapa de actualización visual y funcional del portal de CVG Alcasa, operando actualmente en el puerto `8070` con meta de pasar a WordPress y publicar en el puerto `8080`.

**Alternatives considered:**
- Intervenir transversalmente en todos los módulos del portal — riesgo innecesario de regresiones en módulos estables (Productos, Prensa, Panel Administrativo, Cumpleañeros).

**Decision:** Limitar los cambios estrictamente a la página principal (`index.html`) y la galería (`galeria.html`), dejando intactos los demás módulos hasta autorización explícita del usuario. Cuidar portabilidad de rutas y estructura pensando en WordPress y la transición `8070` → `8080`.

**Expected result:** Cambios acotados, menor riesgo de regresión y transición limpia hacia WordPress y puerto `8080`.

---

## 2026-11-21 — Español en todo el repositorio y registro obligatorio en INFORME_DE_CAMBIOS.md

**Context:** Las reglas globales de AIEF (`02_programming.md`) establecen inglés por defecto para identificadores, comentarios y commits, mientras que el proyecto ya existe íntegramente en español y requiere trazabilidad formal de cambios.

**Alternatives considered:**
- Adoptar inglés para nuevos commits y comentarios — introduciría inconsistencia con el código y documentación existentes.
- Llevar registro de cambios solo en el historial de git — insuficiente para el control limpio solicitado por el usuario.

**Decision:** Mantener todo el proyecto en español (código, comentarios, UI, commits y documentación) y actualizar `INFORME_DE_CAMBIOS.md` siempre después de cada modificación confirmada y aprobada por el usuario.

**Expected result:** Consistencia idiomática en todo el repositorio y un historial de cambios claro y auditable en `INFORME_DE_CAMBIOS.md`.

---
