# 05 — Verification Evidence: Fase C (`Ubuntu :8080 + Microsoft Azure One-Command Deploy`)

- **Fecha:** 2026-11-27
- **Directorios creados:** `wordpress/scripts/`, `wordpress/deploy/`, `wordpress/.gitignore` (versión HTML/PHP actual en raíz intacta — `git diff --stat` vacío).

---

## 1. Artefactos creados para instalación y actualización en 1 comando

### Operación en Linux Ubuntu (`:8080`)
- `wordpress/scripts/install-ubuntu-8080.sh` — Instalación idempotente en 1 comando: valida Docker, genera `wordpress/.env` con contraseñas aleatorias seguras (permisos `600`), abre puerto `8080/tcp` en UFW con `--open-firewall`, levanta MySQL 8 + WordPress PHP 8.2, activa `cvg-alcasa` y `cvg-alcasa-core`, crea las 6 páginas y verifica HTTP `200`.
- `wordpress/scripts/update-ubuntu-8080.sh` — Actualización en 1 comando tras cada `git push` (`git pull --ff-only`, refresco de tema/plugin, limpieza de transients/caché y rewrite flush, conservando MySQL y CVs privados intactos).
- `wordpress/scripts/check-network.sh` — Diagnóstico rápido de SO, herramientas, puerto `8080`, UFW y conectividad real hacia `http://alcasa.com.ve:5001/?page=1`.
- `wordpress/deploy/UBUNTU_8080_QUICKSTART.md` — Guía rápida de operación en Ubuntu.

### Operación en Microsoft Azure (App Service Linux + MySQL Flexible Server + Blob Storage)
- `wordpress/deploy/azure.env.example` — Plantilla parametrizada sin secretos reales (protegido vía `wordpress/.gitignore`).
- `wordpress/deploy/azure-provision.sh` — Aprovisionamiento completo en 1 comando vía Azure CLI (`Resource Group`, `MySQL Flexible Server`, `Storage Account + Blob Container`, `App Service Plan Linux`, `Web App PHP 8.2`, `HTTPS Only`, `App Settings` y slot `staging`).
- `wordpress/scripts/package-release.sh` — Empaquetado limpio en `wordpress/dist/` (`cvg-alcasa-theme.zip`, `cvg-alcasa-core-plugin.zip`, `cvg-alcasa-azure-bundle.zip`) excluyendo datos personales (`cumpleaneros.json`, `storage/`) y secretos (`.env`, `azure.env`), con fallback automático en Python si no está `zip`.
- `wordpress/scripts/deploy-azure.sh` — Despliegue y actualización en 1 comando (`--pull`, `--sync-media`, `--slot staging`, `--swap`), excluyendo los 9 PNG originales de 25 MB sin optimizar al sincronizar a Blob Storage.
- `wordpress/deploy/AZURE_MIGRATION_RUNBOOK.md` — Runbook completo de migración, staging, swap, rollback y actualización diaria.
- `wordpress/.gitignore` — Bloquea `.env`, `deploy/azure.env`, `dist/` y `*.log`.

---

## 2. Evidencia ejecutada

1. **Sintaxis Bash (`bash -n`) en los 7 scripts:**
   - `check-network.sh`, `deploy-azure.sh`, `install-ubuntu-8080.sh`, `package-release.sh`, `setup-local.sh`, `update-ubuntu-8080.sh`, `azure-provision.sh` → **7/7 BASH OK**.
2. **Ejecución real de `package-release.sh` y auditoría de contenido ZIP:**
   - `cvg-alcasa-theme.zip` (`109 KB`) — verificado completo (`style.css`, `functions.php`, `header.php`, `footer.php`, `front-page.php`).
   - `cvg-alcasa-core-plugin.zip` (`18 KB`) — verificado completo (`cvg-alcasa-core.php` + 5 clases en `includes/`).
   - `cvg-alcasa-azure-bundle.zip` (`153 KB`) — verificado tema + plugin + `alcasa-data/{contenido,noticias}.json` y **0 archivos personales/secretos** (`cumpleaneros.json`, `.env`, `storage/`).
3. **Ejecución real de `check-network.sh`:** salida limpia en 5 secciones verificando herramientas, puerto `8080` y conectividad `:5001`.
4. **Integridad del portal actual:** `git diff --stat` vacío en archivos de raíz.

---

## 3. Qué NO se verificó (brechas explícitas)
- Ejecución en vivo de `azure-provision.sh` / `deploy-azure.sh` contra una suscripción real de Microsoft Azure (no hay `az` ni credenciales de suscripción en este entorno; se ejecuta desde el equipo Ubuntu con `az login`).
- Ejecución en vivo de `install-ubuntu-8080.sh` / `update-ubuntu-8080.sh` contra daemon Docker (se ejecuta directamente en el equipo Ubuntu destino).

---

## Handoff: verify (Fase C — Fin de migración)

- **Status:** complete
- **Produced:** Suite completa `wordpress/` (Fases A + B + C) y `artifacts/migracion-wordpress-azure/05_verify_fase_c.md`
- **Decisions made:** Incluir fallback Python en `package-release.sh` para no fallar si Ubuntu no tiene `zip`, y filtrar `assets/img/productos/*.png` en `deploy-azure.sh --sync-media`.
- **Risks identified:** Ninguno sobre el portal operativo actual en `copia`.
- **Open questions:** Confirmación de Pham para actualizar `INFORME_DE_CAMBIOS.md` con el paquete WordPress + Azure y subir `wordpress/` a GitHub (`copia`).
- **Next phase needs:** Revisión/aprobación de Pham → actualizar `INFORME_DE_CAMBIOS.md` y push a `origin/copia` para que el equipo Ubuntu pueda clonar y ejecutar en 1 comando.
