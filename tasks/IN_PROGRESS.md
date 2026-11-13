# tasks/IN_PROGRESS.md — Trabajo en Curso

> **Actualizado:** 2026-11-12 (Sprint 0: correcciones QA + ADR-014..018)

---

## En curso: Sprint 0 — correcciones QA + ADRs (2026-11-12)

**Objetivo:** cerrar los blockers de QA de 014–019, formalizar las decisiones ADR-014..018 y dejar el Sprint 0 con re-QA aprobado y listo para commit.

| # | Elemento | Estado | Evidencia |
|---|----------|--------|-----------|
| 1 | Spec 014 | Corregido | GOV-02 alineado a 7 gates; `composer audit` recomendado/local y job `security` pendiente; §6/§9/§10/§18 |
| 2 | Spec 015 | Corregido | BR-14/`manual_input`; ADR-015 aceptado; O-01 fase 2 planificada |
| 3 | Spec 016 | Corregido | Cadena de moneda, `CostLayerAllocationService`, CAs 19–23, §7/§9 |
| 4 | Spec 017 | Corregido | Eventos pause/resume/revoke, §5 callers, §9 wiring, §11 scheduler/CLI; B-01 resuelto por ADR-014 |
| 5 | Spec 018 | Corregido | `MigrationIdMap` rollback/unique generado, CA-LM32, Q-LM11, `MigrationIdMapStatus` |
| 6 | Spec 019 | Corregido | `analytics_export_download`, `ImportPortRegistry`, `StockOpeningImportPort`, `ExportFileStorageInterface`, Q11/Q12 |
| 7 | ADR-014..018 | Creados | Tracking, Parts migration, ARP, CRM y Analytics; índice ADR y `docs/architecture.md` actualizados |
| 8 | Gates | OK | `composer check` verde (2026-11-12): 2.165 tests / 5.867 assertions; PHPStan 0; CS 0/2.404; wiring 348/0; spec 22/22; OpenAPI OK; validate 28 OK/6 baseline |
| 9 | Re-QA | Aprobado | 014–019 aprobados por QA (2026-11-12); 016/017/018/019 con observaciones no bloqueantes resueltas |
| 10 | Commit | OK | `30eebe4` — cierre Sprint 0 + ADR-014..018; working tree limpio |

**Próximo paso:** commit del Sprint 0 (gates finales verdes y re-QA aprobado); después implementar ERP core 016+018 y desbloquear 018 con dump legacy/plantilla Excel. Luego cerrar G-01/G-03 de Inventory, perfiles de import Organization y destinatarios Notification; construir frontend separado (ADR-012) sobre la API; reanudar 020. Visión ERP/CRM + ARP registrada: CRM planificado como `specs/022-crm-core` (no urgente) después de ERP core + frontend/analytics.

**Bloqueos:** 017 B-02..B-04; 018 B-01..B-03; 014 DD-3/T29; 016 seeds/ADR redondeo; 019 seed permisos; frontend 020 no iniciado.

---

## Cerrado: cierre documental inicial specs 014–019 (2026-11-06)

> Estado vigente: ver **Sprint 0** arriba. Esta sección conserva la evidencia del cierre inicial.

**Objetivo:** dejar los specs 014–019 completos, alineados a ADR-013 y listos para QA final, tras la primera revisión del QA-Reviewer.

| # | Elemento | Estado | Evidencia |
|---|----------|--------|-----------|
| 1 | Spec 014 | Corregido | `## 2. Business Rules` (GOV-01..GOV-12), secciones renumeradas 1–19; baseline sin `missing-business-rules`; DD-3/T29 pendiente |
| 2 | Spec 015 | Corregido | return con `destinationLocationId?`; scrap con `disposition` (`scrapped`, `lost`, `consumed`); 016 puede extender `ConfirmEntryHandler` |
| 3 | Spec 016 | Reescrito | ADR-013: `Entry` + `EntryProcurement` 1:1, sin `GoodsReceipt`; `CostLayer` con `entryId`/`entryItemId` nullable + `source`; fórmula `baseUnitCost`/`landedUnitCost`; eventos con consumidores concretos |
| 4 | Spec 017 | Completo | Secciones 4–13 (Aggregates, Commands, Queries, Events, Cross-BC, Wiring, API, Console, Open Questions, DoD); bloqueado por B-01..B-04 |
| 5 | Spec 018 | Corregido | Referencias de deuda `§12.5` → `§12.3`; stock opening vía `Entry`; bloqueado por B-01..B-03 |
| 6 | Spec 019 | Corregido | 10 preguntas resueltas; `client_portal` sin analytics v1; unique key con `dimension_id` NOT NULL + centinela `""`; export POST + download GET; importadores a `ImportStockOpeningCommand`; `ProcessImportMessage` async; `SeedAnalyticsPermissionsCommand` |
| 7 | Gate spec | OK | `php bin/spec-check.php`: 22/22 OK; baseline 9; 0 warnings de status |
| 8 | QA inicial | Con observaciones | 014/015/016/019 rechazados y corregidos; 017/018 aprobados con observaciones; re-QA final pendiente |
| 9 | Commit | OK | `79023d1` — 192 archivos; working tree limpio |

**Próximo paso:** re-ejecutar QA-Reviewer 014-019; ADR-014 (Tracking) y ADR-015 (Parts migration) ya resueltos; después cerrar G-01/G-03 de Inventory, perfiles de import Organization y destinatarios Notification; construir frontend separado (ADR-012) sobre la API; reanudar 020. Visión ERP/CRM + ARP registrada: CRM planificado como `specs/022-crm-core` (no urgente) después de ERP core + frontend/analytics.

**Bloqueos de implementación:** 017 B-01..B-04; 018 B-01..B-03; 014 DD-3/T29; 016 seeds/ADR redondeo; 019 QA/seed permisos.

---

## Cerrado: Spec 021 — Entrada de stock con/sin OC (2026-10-30)

**Objetivo:** unificar el registro de stock en una sola `Entry` con `sourceType` obligatorio y OC opcional, eliminando el circuito `RegisterDirectStock` sin auditoría/origen.

| # | Elemento | Estado | Evidencia |
|---|----------|--------|-----------|
| 1 | Spec 021 | Approved | `specs/021-inventory-stock-entry/spec.md`; G-08 de `specs/004-inventory/spec.md` enlazado |
| 2 | Alcance | API-first | Modos `purchase_order` y `opening/found/donation/return/unknown`; `purchaseOrderId` de cabecera; costos total/unitario; serial global; `Movement` → `EntryItem`. UI web Twig legacy fuera de alcance por ADR-012/020 |
| 3 | Gate spec | OK | `php bin/spec-check.php`: 22 specs / 22 OK / 0 errores |
| 4 | QA-Reviewer | Aprobado | B1–B9 corregidos; R1–R4 corregidos; sin blockers restantes |
| 5 | ADR-013 | Accepted | `docs/adr/ADR-013.md`; 016/018/architecture alineados |
| 6 | Implementación backend | OK | Domain → Application → Infra → API; `RegisterDirectStockCommand/Handler` eliminados; producto conserva redirect legacy a entrada |
| 7 | Tests | OK | `ApiInventoryEntryControllerTest` (21 tests / 92 assertions); `LegacyEntryConfirmationTest` (3 tests / 14 assertions); unitarios Inventory 482 OK |
| 8 | Migración | OK | `Version20261028120000` aplicada en `cmscomec_orbis` y `cmscomec_orbis_test` |
| 9 | Gates | OK | `composer check`: 2.165 tests / 5.867 assertions; PHPStan 0; CS 0/2.404; wiring 348/0; spec 22/22; validate 28 OK/6 warnings baseline |
| 10 | UI web legacy | Revertida | Templates Twig de 021 restaurados; no se modifica UI legacy (frontend separado ADR-012) |

**Próximo paso:** re-ejecutar QA-Reviewer 014-019; ADR-014 (Tracking) y ADR-015 (Parts migration) ya resueltos; después cerrar G-01/G-03 de Inventory, perfiles de import Organization y destinatarios Notification; construir frontend separado (ADR-012) sobre la API; reanudar 020. Visión ERP/CRM + ARP registrada: CRM planificado como `specs/022-crm-core` (no urgente) después de ERP core + frontend/analytics.

**Deuda registrada:** `EntryConfirmed` sin publisher; importers de stock crean stock directo (ADR-013/018); CAs web de 021 diferidas al frontend separado.

---

## Cerrado: persistencia Inventory G-07 (2026-10-27)

**Objetivo:** eliminar las 6 entidades de Inventory sin ORM mapping ni tabla (`Consumable`, `PhysicalCount`, `PhysicalCountItem`, `RepairEvidence`, `SubLocation`, `TechnicianLoan`).

| # | Elemento | Estado | Evidencia |
|---|----------|--------|-----------|
| 1 | ORM mappings | OK | 6 `.orm.xml` en `Inventory/Infrastructure/Persistence/Doctrine/Mapping/` con tablas `inventory_*` |
| 2 | Migración | OK | `Version20261027120000`; aplicada en `cmscomec_orbis` y `cmscomec_orbis_test` |
| 3 | Test de integración | OK | `InventoryPersistenceTest`: 5 tests / 65 assertions; persistencia y recarga de las 6 entidades |
| 4 | Gates | OK | `composer check`: 2.108 tests / 5.726 assertions; PHPStan 0; CS 0/2.390; wiring 349/0; spec 21/21; validate 28 OK/6 baseline |
| 5 | Specs y docs | OK | `specs/004-inventory/spec.md` y `tasks.md` actualizados; G-02/G-07 cerrados; G-03 limitado a aplicación de stock |

**Próximo paso:** re-ejecutar QA-Reviewer 014-019; ADR-014 (Tracking) y ADR-015 (Parts migration) ya resueltos; después cerrar G-01/G-03 de Inventory, perfiles de import Organization y destinatarios Notification; construir frontend separado (ADR-012) sobre la API; reanudar 020. Visión ERP/CRM + ARP registrada: CRM planificado como `specs/022-crm-core` (no urgente) después de ERP core + frontend/analytics.

---

## En curso: cierre de gaps Support/Identity (2026-10-27)

**Objetivo:** desbloquear tickets/020 corrigiendo seed de `ticket.view_own`, SQL legacy de Support y gates de la web legacy/portal.

| # | Elemento | Estado | Evidencia |
|---|----------|--------|-----------|
| 1 | G-11 seed `ticket.view_own` | OK | `SeedPermissionsCommand` + `SeedRolesCommand`; `app:permissions:seed` 1 nuevo/104 existentes; `app:roles:seed` 0 creados/11 sync |
| 2 | G-21 SQL Support canónico | OK | `client_terminal_assignments`/`client_terminals`/`client_sites`/`client_clients`, `tickets`/`ticket_assignments`, `employees`; status `operative`/`technician`; `COLLATE` para tablas legacy |
| 3 | G-10 gates web/portal | OK | `TicketController::list/show` → `ticket.view_all`; `ClientPortalController` → `ticket.view_own`; API mantiene gate OR |
| 4 | Wiring de handlers Support | OK | `GetActiveTerminalAssignmentsHandler` cableado en `TicketController::new/edit`; `GetCatCodeComponentsHandler` en `TicketActionController::approve` |
| 5 | Tests y gates | OK | `composer check` verde: 2.103 tests / 5.661 assertions; PHPStan 0; CS 0/2.388; wiring 349/0; spec 21/21; validate 28 OK/6 baseline |
| 6 | Verificación SQL real | OK | `dbal:run-sql` contra `cmscomec_orbis`; queries de terminales, CAT, dashboard y reporte técnico sin error |

**Próximo paso:** re-ejecutar QA-Reviewer 014-019; ADR-014 (Tracking) y ADR-015 (Parts migration) ya resueltos; después cerrar G-01/G-03 de Inventory, perfiles de import Organization y destinatarios Notification; construir frontend separado (ADR-012) sobre la API; reanudar 020. Visión ERP/CRM + ARP registrada: CRM planificado como `specs/022-crm-core` (no urgente) después de ERP core + frontend/analytics.

**Riesgos residuales (fuera de este paquete):**
- `TicketActionController` solo exige `IS_AUTHENTICATED` en varias acciones (`start-journey`, `register-finding`, `cancel`, `delete`, etc.); un `client_portal` podría mutar tickets ajenos conociendo el ID. Revisar gates por acción en el hardening de 020.
- Client conserva SQL legacy `terminal_assignments` en `ApiClientTerminalAssignmentController`, `TerminalsByClientReportGenerator` y `GetClientDashboardSummaryHandler`.

---

## En curso previo: RBAC/OpenAPI + preparación del frontend separado (2026-10-26)

**Objetivo:** dejar los 11 roles base operativos, publicar el contrato OpenAPI inicial (auth + tickets) y preparar el frontend Expo separado (sin Twig) con checklist de pruebas UI.

| # | Elemento | Estado | Evidencia |
|---|----------|--------|-----------|
| 1 | Matriz de 11 roles base | OK | `docs/roles-permissions.md` |
| 2 | Permisos usados por código agregados al seed | OK | 104 permisos en ese momento; hoy 105 con `ticket.view_own` (2026-10-27) |
| 3 | Seed de roles idempotente | OK | `app:roles:seed` 10 creados/1 sync; segunda corrida 0/11 |
| 4 | Endpoint de capacidades | OK | `GET /api/v1/auth/me` (`ApiIdentityMeController`) |
| 5 | OpenAPI 3.1 auth + tickets | OK | `zircote/swagger-php` 6.18; `public/openapi.json`; 5 paths |
| 6 | Gate OpenAPI | OK | `composer openapi:check` + job CI |
| 7 | OpenAPI tickets restantes, partes y tracking | Pendiente | Anotar controllers y regenerar contrato |
| 8 | Scoping de `client_portal` | OK (2026-10-27) | Gate `ticket.view_own` + filtro por `Contact` en `ClientPortalController`; falta prueba funcional de aislamiento antes de producción |
| 9 | Migración 018 staging/dry-run | Pendiente | Falta plantilla Excel de stock y validar fuente employees/contracts |
| 10 | Frontend separado Expo | No iniciado | No existe `frontend/`; ADR-012 define el monorepo |
| 11 | Checklist de pruebas UI del frontend | OK | `docs/testing/frontend-test-checklist.md`; Twig marcado como legacy |
| 12 | Admin local para pruebas | OK | `var/local-access.md`; usuario `admin` sembrado en `cmscomec_orbis` |
| 13 | Spec 019 Analytics/BI | Rechazado por QA | `specs/019-analytics-bi/spec.md`; corregir hallazgos antes de implementar |
| 14 | Auth local (login + `/auth/me`) | OK | `Invoke-RestMethod` contra `php -S`; `admin` devuelve token y 104 permisos; CORS preflight 200 |
| 15 | Seed de usuarios demo | OK | `app:seed:demo-users`; `coordinador`, `tecnico`, `supervisor` |
| 16 | Spec 020 frontend shell | APROBADO por QA (2026-10-26) | `specs/020-frontend-shell/spec.md`; blockers cerrados; `spec-check` 0 errores; QA task `ses_e86d43c15ffeqB7WNCHJXMpDIo` |

**Próximo paso:** re-ejecutar QA-Reviewer 014-019; ADR-014 (Tracking) y ADR-015 (Parts migration) ya resueltos; después cerrar G-01/G-03 de Inventory, perfiles de import Organization y destinatarios Notification; construir frontend separado (ADR-012) sobre la API; reanudar 020. Visión ERP/CRM + ARP registrada: CRM planificado como `specs/022-crm-core` (no urgente) después de ERP core + frontend/analytics.

---

## Bitácora de sesión — handoff (2026-10-26)

> Append-only. Cada cambio deja comando, evidencia y siguiente paso para que otro agente pueda continuar si se agota la cuota.

| # | Cambio | Evidencia | Estado |
|---|---|---|---|
| 1 | Smoke auth local | `POST /api/v1/auth/jwt/login` + `GET /api/v1/auth/me` con `Invoke-RestMethod`; `admin` devuelve token y 104 permisos | PASS |
| 2 | CORS preflight | `OPTIONS /api/v1/auth/jwt/login` con `Origin: http://localhost:8081` → 200 y `Access-Control-Allow-Origin` | PASS |
| 3 | Nota de herramienta | `curl.exe` en PowerShell elimina las comillas internas del JSON; usar `Invoke-RestMethod` o `--data-binary` con archivo | Registrado |
| 4 | Documentación de handoff | `CONTEXT.md`, este tablero y `docs/testing/frontend-test-checklist.md` actualizados | OK |
| 5 | QA del spec 020 | `qa-reviewer` rechazó B1–B10: scoping tickets, paginación/fechas, refresh storage, `MeQuery` inexistente, contrato OpenAPI, envelope de errores, tests/CI, seeds, dependencias/docs | RECHAZADO |
| 6 | Decisiones del humano | B1 scoping ahora (técnico por Employee, cliente por Contact); B3 cookie `httpOnly` + CSRF; B8 Jest + RNTL + Playwright + contrato; B2/B6 fixes backend | APROBADO |
| 7 | Spec 020 reescrito | Alcance, BR/CA, scoping, cookie/CSRF, paginación, errores JSON, seeds, versiones, tests/CI y DoD; `php bin/spec-check.php` OK | draft |
| 8 | 2ª QA spec 020 | RECHAZADO: gate `ticket.view` vs `ticket.view_all`, resolver no debe inyectar seguridad, detalle sin scope, y cambio de `ListTicketsHandler` rompe `TicketController`/`ClientPortalController`; lista completa truncada | RECHAZADO |
| 9 | Spec 020 v3 | Gate OR con `Expression`; contrato `userId`+`hasViewAll`; `SearchTicketsHandler` nuevo sin tocar web; scope en detalle; cookies/CSRF domain, logout firewall, native trust boundary; OpenAPI/CI/seeds/docs; `spec-check` 0 errores | draft |
| 10 | QA final spec 020 | APROBADO sin blockers; 4 ciclos de corrección (backfill, reassign y contrato cross-BC) | APROBADO |

**Siguiente acción:** spec 020 aprobado. Implementar backend mínimo (dominio/migraciones de tickets, scope resolver, auth cookie/CSRF, seeds, OpenAPI) y después el scaffold Expo. No se requiere otra QA de spec.

---

## Cerrado: Validación de requisitos y specs (2026-10-22)

**Objetivo:** contrastar specs/BCs con el negocio real y cerrar el diseño antes de implementar.

| # | Elemento | Estado | Evidencia |
|---|----------|--------|-----------|
| 1 | Auditoría Client vs spec 002 | ✅ | Hallazgos CL-02..CL-09 + gaps G-14..G-18 |
| 2 | Rediseño de clasificación Support (spec 003) | ✅ spec, ☐ aprobación | Taxonomía, review status, billing, partes, wiring |
| 3 | Rediseño de viáticos Expense (spec 007) | ⏸ parkeado | Se simplificará a trazabilidad mínima; no bloquea 002/003 |
| 4 | Decisión `requestedServiceType` / `executedServiceType` | ✅ | Spec 003 D-14 y SU-12 |
| 5 | ADR del nuevo modelo | ☐ | Requerido antes de código |
| 6 | Preguntas abiertas de negocio | ☐ | SLA, ámbito coordinador, billing, evidencia, proyección histórica y auditoría de gastos |
| 7 | Revisión 002 Client | ✅ | Contrato de datos SLA/cobertura, Site.terminalId legacy, warranty 30/15/5, conteos y gaps corregidos |
| 8 | Revisión 003 Support | ✅ spec, ⏳ aprobación | Checklist configurable, CAT, billing por ticket, ciclos SLA, mejoras e imágenes |
| 9 | Checklist/mejoras en 003 | ✅ spec | Plantillas, items, campañas, `TerminalImprovement`, imágenes |
| 10 | Imágenes en catálogo/stock | ✅ spec target | 002 modelo/parte, 013 módulo, 004 foto real de stock |
| 11 | Trazabilidad de partes | ✅ spec, ⏳ aprobación | `015-parts-lifecycle`: part number history, instalación, reparación, transformación, límite, BOM y censo progresivo |
| 12 | Compras y costeo histórico | ✅ spec | `016-procurement-costing`: recepciones parciales, landed cost, capas FIFO y precios históricos |
| 13 | Tracking diferido y rutas | ✅ spec | `017-field-tracking`: jornada, breadcrumbs offline, batch idempotente, rutas históricas sin WebSocket |
| 14 | Contrato OpenAPI gratuito | ✅ decisión | `swagger-php` + `openapi-typescript` + `openapi-fetch`; sin servicios pagos |
| 15 | Migración legacy | ✅ spec, ⏳ alcance | `018-legacy-migration`: ciudades/zonas/clientes/sitios/terminales/assignments/partes; sin tickets; stock por Excel |

**Próximo paso:** re-ejecutar QA-Reviewer 014-019; ADR-014 (Tracking) y ADR-015 (Parts migration) ya resueltos; después cerrar G-01/G-03 de Inventory, perfiles de import Organization y destinatarios Notification; construir frontend separado (ADR-012) sobre la API; reanudar 020. Visión ERP/CRM + ARP registrada: CRM planificado como `specs/022-crm-core` (no urgente) después de ERP core + frontend/analytics.

---

## Cerrado: Mejoras iniciales de gobernanza (2026-10-22)

**Objetivo:** cerrar falsos verdes y hacer verificable la estructura de specs.

| # | Elemento | Estado | Evidencia |
|---|----------|--------|-----------|
| 1 | Gate `validate` ya no se auto-aprueba (`--gate`, sin `\|\| exit 0`) | ✅ | `bin/validate-project.php --gate` exit 0 |
| 2 | BD de test aislada | ✅ | `.env.test` usa `cmscomec_orbis`; Doctrine agrega `_test`; `cmscomec_orbis_test` con 68 tablas |
| 3 | `spec-check` + baseline + CI + `composer spec` | ✅ | `php bin/spec-check.php` exit 0; job `spec` en CI |
| 4 | Guía y plantilla de specs | ✅ | `specs/README.md`, `specs/_template.md` |
| 5 | Docs sincronizados (AGENTS, CONTEXT, ai-protocol, spec 014) | ✅ | diff pendiente de commit |
| 6 | Gates completos | ✅ | `composer check` exit 0 (test 2091/5615, stan 0, cs 0, wiring 0 nuevos, spec 0 errores, validate 0 errores) |

**Próximo paso:** re-ejecutar QA-Reviewer 014-019; ADR-014 (Tracking) y ADR-015 (Parts migration) ya resueltos; después cerrar G-01/G-03 de Inventory, perfiles de import Organization y destinatarios Notification; construir frontend separado (ADR-012) sobre la API; reanudar 020. Visión ERP/CRM + ARP registrada: CRM planificado como `specs/022-crm-core` (no urgente) después de ERP core + frontend/analytics.

---

## Cerrado: Consolidación de contexto IA (2026-10-22)

**Objetivo:** un solo entry point, eliminar duplicados, optimizar tokens.

| # | Elemento | Estado |
|---|----------|--------|
| 1 | Fusionar PROJECT_CONTEXT/HANDOFF en docs | ✅ |
| 2 | CONTEXT.md con §0 estado de sesión | ✅ |
| 3 | Eliminar `.ai/`, `.codex/`, `.specify/` y Spec Kit | ✅ |
| 4 | Eliminar `CLAUDE.md` y `.claude/` (solo opencode) | ✅ |
| 5 | Actualizar AGENTS.md, folder-structure, validator, .gitignore | ✅ |
| 6 | Validar gates, commit y push | ✅ |
| 7 | Purgar secretos del historial (`.env*`, OpenRouter key) | ✅ |

**Próximo paso:** re-ejecutar QA-Reviewer 014-019; ADR-014 (Tracking) y ADR-015 (Parts migration) ya resueltos; después cerrar G-01/G-03 de Inventory, perfiles de import Organization y destinatarios Notification; construir frontend separado (ADR-012) sobre la API; reanudar 020. Visión ERP/CRM + ARP registrada: CRM planificado como `specs/022-crm-core` (no urgente) después de ERP core + frontend/analytics.

---

## Histórico: Enforcement de máquina — ciclo de bases (spec 014, 2026-08-06) + ciclo de alineación de specs T01-T03

**Objetivo:** el agente propone, la máquina decide. Contrato (DoR/DoD), calidad estática y CI como gates en cada PR.

### Checklist del plan (specs/014-governance/tasks.md)

| # | Elemento | Estado | Evidencia |
|---|----------|--------|-----------|
| 1 | PHPStan + PHP-CS-Fixer instalados | ✅ | composer require-dev (2026-08-06) |
| 2 | `phpstan.neon` nivel 5 + baseline (159 errores) | ✅ | `phpstan-baseline.neon` versionado |
| 3 | `.php-cs-fixer.dist.php` PSR-12 + reglas | ✅ | 2020/2360 archivos normalizados |
| 4 | Composer scripts (test, stan, cs, wiring, validate, audit, check) | ✅ | composer.json |
| 5 | `bin/wiring-check.php` — 346 targets, 0 huérfanos | ✅ | exit 0 verificado 2026-08-07 |
| 6 | `bin/validate-project.php` + baseline — 0 errores, 6 warnings | ✅ | exit 2 verificado 2026-08-07 |
| 7 | `.github/workflows/ci.yml` (5 jobs) | ✅ | archivo creado |
| 8 | `.github/workflows/security.yml` (composer audit) | ✅ | archivo creado |
| 9 | AGENTS.md gates + DoD referenciados | ✅ | §Workflow + Regla de gates |
| 10 | CONTEXT.md + tasks/ + CHANGELOG_AI v1.3.0 | ✅ | actualizados |
| 11 | Commit + push a main | ✅ | commit `29c4d83` (2026-08-06) |

### Ciclo T01-T03 (2026-08-07): alineación de specs con discrepancia

| Tarea | Spec | Estado | Evidencia |
|-------|------|--------|-----------|
| T01 | `006-notification` (~60% → ~75%) | ✅ Aprobada por QA-Reviewer | spec.md + 81 tests OK |
| T02 | `001-organization-spec` (~67% → ~90%) | ✅ Aprobada (corrección G-09: 3 archivos basura) | spec.md + gates verdes |
| T03 | `002-client` (~92%, antes ~70%) | ✅ Aprobada (corrección G-11: falso negativo wiring-check) | spec.md + tasks.md + 84 tests OK |

### Próximos pasos inmediatos

1. ✅ **G-06 (crítico)** implementado — `ListEmployeesQuery` con paginación real + filtros (`serviceZoneId`/`page`/`limit`); API list de Organization + cross-BC desbloqueadas. → commit `b5a860e` (T30)
2. ✅ **G-04 Client** implementado — cascada Contact→User operativa (REQ-CST-002). → commit `d15eab3` (T31)
3. ✅ **T32** — Fix punto ciego `bin/wiring-check.php` (stem-based matching). Verificado: 22 orfanos detectados.
4. ✅ **T33 (parcial)** — Notification G-03: `RetryNotificationHandler` re-despacha `SendNotificationMessage`. Tests 5/5 verdes.
5. ✅ **T34 (parcial)** — Organization G-07/G-08/G-09: `EmploymentPeriod::start()` en Create/Reactivate, `SpecialPeriodAutoProcessed` desde cron, 3 archivos basura eliminados.
6. ✅ **T35 (parcial)** — Client G-10/G-11: bug SQL `contacts`→`client_contacts` corregido, `ListContactsByClientQuery` reparada.
7. ✅ **T35-G06** — Tests para handlers de Client: `ImportModelPartsHandlerTest.php` (6 test cases). Commit `7de182c` pusheado a origin main 2026-08-17.
8. ✅ **CI fix** — Root cause de fallos: falta `doctrine:migrations:migrate` en job test. Agregado + debug output removido. Commits `8b98100`, `39fa197` pusheados 2026-08-17.
9. Deuda detectada por gates: T24-T29 (enums UPPERCASE, VOs, baseline PHPStan, dompdf, coverage).
10. Pendientes en backlog: T33 (G-01/G-02/G-04/G-05), T34 (G-10..G-14).
11. ✅ Commits del ciclo: `7d8e4fa` (specs T01-T03), `b5a860e` (T30), `d15eab3` (T31), `7de182c` (T35-G06), `8b98100` (CI fix), `39fa197` (CI cleanup), `bbd052f` (UserContactResolver tests + AbstractUlid::equals) pusheados a origin main.
12. ✅ **T36** — Fix UserContactResolver tests (Notification BC): convert string to UserIdValueObject, add AbstractUlid::equals(), fix test data. Commit `bbd052f` 2026-08-20.
13. ✅ **T28** — Fix composer audit advisories: update `dompdf/dompdf` ^3.1.6 (6 CVEs fixed), `phpoffice/phpspreadsheet` ^5.9.0 (3 high CVEs fixed), `phpunit/phpunit` ^11.5.50 (1 high CVE fixed). All CI gates green: PHPUnit 2082 tests, PHPStan 0 errors, CS-Fixer 0 files, Wiring 0 orphans, Validate exit 2. Composer audit: 0 advisories. Commit `67c4eec` pushed to origin main 2026-08-20.
14. ✅ **MFA Dev Bypass** — Disable MFA check in dev environment for both JWT API (`JwtApiController`) and web session (`MfaSubscriber`). Allows testing without MFA configuration.
15. ✅ **Dashboard Template Components** — Created missing Twig components: `_export_buttons.html.twig`, `_date_filter.html.twig`, `_empty_state.html.twig`. Fixed undefined variable errors with `is defined` checks.
16. ✅ **Full Auth Flow Working** — Verified: web login (`/login` → `/dashboard`), JWT API login (`/api/v1/auth/jwt/login`), seed data (`admin/Orbis2026!`, `carlos/Orbis2026!`).
17. ✅ **All Tests Passing** — 2082 tests, 5601 assertions, 0 failures.

---

## Sesión 2026-10-27 — Auditoría de specs y encoding

1. **Spec 001-identity actualizado** contra el código: auth documentada como JWT API + sesión web; agregados C-26..C-32 (AssignPermissionToRole, ChangePermissionDescription, ChangeUsername, GenerateBackupCodes, ImportUsers, RevokePermissionFromRole, VerifyUser) y Q-12/Q-13 (`FindPermissionsByIds`, `FindRoleBySlug`); wiring de commands/queries agregado; endpoints `/auth/me`, forgot/reset, `activate-user`, permisos y rutas web de backup codes agregados; callers de C-03..C-10, C-17, C-22..C-25 y C-32 corregidos; G-10 documenta las 2 queries sin caller de producción.
2. **Spec 001-organization actualizado**: §9 marca Queries como Implementado y G-06 resuelto; §10.3 corrige que el cron `org:process-special-periods` sí publica `SpecialPeriodAutoProcessed`; §11 cierra G-04..G-09 con evidencia y deja G-10..G-14 como pendientes; conteos verificados (33 commands, 8 queries, 8 controllers, 25 eventos, 7 mappings, 61 tests) y fechas de revisión 2026-10-27.
3. **Specs de estado corregidos**: `019-analytics-bi` = rejected by QA (correcciones pendientes); `020-frontend-shell` = approved by QA (implementación pendiente). `CONTEXT.md` ya no dice que 020 está en QA. `AGENTS.md` corrige la decisión de forgot-password: usa `EmailForgotPasswordEmailSender` (Mailer), no el logger.
4. **Encoding reparado**: `EmployeeRowValidator.php` (CP1252) e `ImportEmployeesHandler.php` (CP1252 + UTF-8 doble) convertidos a UTF-8; comentarios dobles de 5 mappings de Inventory corregidos; bullet `mojibake` corregido en `templates/inventory/product/form.html.twig`; los 11 U+FFFD de `CrossBcDomainEventHandlerTest.php` reemplazados por texto correcto; BOM UTF-8 eliminado de 16 archivos XML/Twig. Verificación: 0 archivos inválidos UTF-8, 0 mojibake, 0 BOM en `src/`, `tests/`, `config/`, `templates/`, `specs/`, `docs/`, `tasks/`, `migrations/`, `public/`, `bin/`, `assets/`.
5. **Evidencia**: `php vendor/bin/phpunit tests/Unit/Notification/...CrossBcDomainEventHandlerTest.php tests/Unit/Organization/...ImportEmployeesHandlerTest.php` → 33 tests, 122 assertions, 0 failures (3 deprecations); `lint:twig` → 7 archivos OK; parseo XML de los 9 mappings de Inventory OK; `php -l` de los 3 PHP modificados OK.
6. **Backend de tickets (avance)**: implementado `GetTicketApiDetailHandler` con scope (`view_all`, cliente o empleado con asignación activa); `ApiSupportTicketController::list()` usa `SearchTicketsHandler` + `TicketViewScopeResolver` y `show()` usa el detalle API con redacción; gate OR `ticket.view`/`ticket.view_all`/`ticket.view_own`; respuestas 403/422/404. Actualizados los test doubles de `TicketRepositoryInterface` (3 tests) y agregado `GetTicketApiDetailHandlerTest` (5 casos). Evidencia: `wiring-check` 0 huérfanos y `tests/Unit/Support` 396 tests / 1048 assertions.
7. **Siguiente paso**: continuar backend del spec 020: auth cookie/CSRF, CORS exacto, seeds `ticket.view_own`, OpenAPI, endpoints de findings/RMA y tests funcionales; después scaffold de `frontend/`.

---

## Sesión 2026-10-27 — Cierre documental de specs base

1. **Alcance aprobado:** solo documentación de specs base 001–013 + 010a/b; sin implementar features nuevas. Spec 020 queda aprobado pero pausado hasta cerrar esta base.
2. **Estados normalizados** a `implemented`/`draft` con porcentaje y gaps reales. `php bin/spec-check.php`: 21/21 OK, 0 errores, 0 warnings (baseline 10).
3. **Identity:** `UserMfaBackupCode` documentado, `Role.slug`, permisos singulares (`user.*`, `role.*`, `permission.*`), endpoint de reporte, G-02 cerrado, tests 77 y G-11 (`ticket.view_own` no seedeado).
4. **Organization:** bug de `ListEmployeesQuery` marcado resuelto, 25 eventos, 20+5 excepciones, CLI de períodos especiales sin cron asumido, G-15 (perfiles de import vs enum).
5. **Client:** tablas separadas en implementado vs target (campos de `TerminalAssignment`, `Site`, `TerminalWarranty`), G-11 reabierto (query sin caller), conteos 18 VOs / 9 repos / 24 excepciones / 86 tests.
6. **Support:** nota de alcance target vs base, `ReviewStatus` y snapshots marcados target, rutas `register-finding`, 22 queries, G-09/G-10 parciales y G-21 (SQL de Support usa tablas legacy de Client).
7. **Inventory:** estado ~90% por 6 entidades sin ORM/tabla, movement scoping sin cablear, import CSV-only, G-04/G-05 cerrados y G-07 de persistencia.
8. **Notification:** 103/107 eventos con plantilla, 4 sin plantilla, retry y migraciones cerrados, tests 12/123, wiring 349/0.
9. **Expense/011/013:** comandos reales (15), eventos no publicados en solicitudes, G-07/G-19 cerrados; árbol ATM persistido y estado ~95%.
10. **Evidencia:** `spec-check` 0/0; `wiring-check` 349 targets / 0 huérfanos; encoding 0 inválidos / 0 mojibake / 0 BOM en `specs/`; PHPUnit 2.096 tests / 5.625 assertions; `composer check` verde (tests, PHPStan, CS, wiring, spec, OpenAPI, validate). Se corrigieron 4 errores PHPStan del backend 020 pausado: dependencia `symfony/expression-language`, null-coalesce en `TicketApiResponse` y CS en 4 archivos.
11. **Siguiente paso:** decidir qué gaps críticos se implementan antes de reanudar 020 — mínimo: G-21 Support, persistencia Inventory, `ticket.view_own`, perfiles de import Organization y destinatarios Notification.

---

## Sesión 2026-10-27 — Implementación G-11 / G-21 / G-10

1. **G-11 seed:** agregado `ticket.view_own` al catálogo y a `client_portal`; retirado `ticket.view` de ese rol; agregado `ticket.view` a los roles con `ticket.view_all` (`coordinador`, `supervisor_tecnico`, `encargado_laboratorio`, `financiero`). `app:permissions:seed` creó 1 permiso; `app:roles:seed` sincronizó 11 roles.
2. **G-21 SQL:** `GetActiveTerminalAssignmentsHandler` ahora consulta `client_terminal_assignments` + `client_terminals` + `client_sites` con status `operative`; `GetCatCodeComponentsHandler` usa `tickets` + tablas `client_*` + `client_clients.name`; se corrigieron dashboard y reporte técnico (`support_tickets`/`support_ticket_assignments`/`org_employees` → `tickets`/`ticket_assignments`/`employees`, perfil `technician`).
3. **Colaciones:** `dbal:run-sql` detectó `Illegal mix of collations` entre `tickets` (unicode_ci) y tablas `client_*` (0900_ai_ci); se agregó `COLLATE utf8mb4_unicode_ci` en los joins y se verificaron las queries reales.
4. **Wiring:** `TicketController::new/edit` usan `GetActiveTerminalAssignmentsHandler`; `TicketActionController::approve` usa `GetCatCodeComponentsHandler` y captura `ApplicationException`.
5. **G-10 gates:** `TicketController::list/show` exigen `ticket.view_all`; `ClientPortalController::list/show` exigen `ticket.view_own`, alineado con spec 020.
6. **Tests nuevos/actualizados:** `SeedCatalogTest`, SQL de ambos handlers, dashboard y `TechnicianReportGeneratorTest`.
7. **Evidencia:** `composer check` verde (2.103 tests/5.661 assertions, 6 deprecations; PHPStan 0; CS 0/2.388; wiring 349/0; spec 21/21; validate 28 OK/6 baseline). Sin commit.
8. **Siguiente paso:** Inventory (6 entidades), import Organization y destinatarios Notification; después reanudar 020.

---

## Instrucciones de mantenimiento

1. **Un solo trabajo "en curso" por archivo de sección** — cuando un ítem del checklist se completa, se mueve a la sección de completados (o a `DONE.md` si es un hito) y se actualiza la fecha.
2. Todo checklist se marca ✅ **solo con evidencia** (archivo existente, commit, test verde). Sin evidencia: `⬜` o `🔄`.
3. Al terminar un trabajo, abrir la siguiente línea del ROADMAP (fase corta, §4.1) y mover aquí las tareas que se empiecen.
