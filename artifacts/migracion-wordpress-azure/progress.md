# Progreso — Migración a WordPress + Microsoft Azure (`migracion-wordpress-azure`)

- [x] **Fase 1 (`understand`):** Auditoría del repositorio, inventario de módulos/endpoints/peso de media y captura de restricciones → `01_problem.md`
- [x] **Fase 2 (`propose`):** Arquitectura Tema `cvg-alcasa` + Plugin `cvg-alcasa-core` + estrategia de media/MySQL/Azure → `02_proposal.md`
- [x] **Checkpoint usuaria:** Aprobar propuesta `02_proposal.md` para arrancar Fase A
- [x] **Fase A (specify + design + implement + verify):** Base WordPress local (`:8080`) + Tema visual completo `wordpress/wp-content/themes/cvg-alcasa/` → `03_04_spec_design_fase_a.md`, `05_verify_fase_a.md`
- [x] **Fase B (specify + design + implement + verify):** Plugin funcional `wordpress/wp-content/plugins/cvg-alcasa-core/` (MySQL `$wpdb`, REST API, noticias `:5001` con fallback, CVs privados, panel `wp-admin`, cumpleañeros) → `03_04_spec_design_fase_b.md`, `05_verify_fase_b.md`
- [x] **Fase C (implement + verify):** Scripts y runbook de despliegue en Microsoft Azure (App Service Linux + MySQL Flexible Server + Blob Storage) y guía Linux Ubuntu `:8080` → `05_verify_fase_c.md`
- [x] **Cierre:** Actualizados `INFORME_DE_CAMBIOS.md`, `README.md`, `MANUAL_DE_USUARIO.md`, `MANUAL_DE_ADMINISTRADOR.md` y subida a `origin/copia`

## Siguiente paso inmediato
Probar instalación en 1 comando en el equipo Ubuntu (`./wordpress/scripts/install-ubuntu-8080.sh`) y provisión/despliegue en Microsoft Azure (`./wordpress/deploy/azure-provision.sh` y `./wordpress/scripts/deploy-azure.sh`).
