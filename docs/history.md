# Orbis — Historial y Deuda Técnica

> **Origen:** extraído de AGENTS.md (2026-08-05) — historial de issues resueltos y deuda técnica pendiente. Referencia bajo demanda, no se carga en cada sesión.
> El detalle completo de las 102 inconsistencias resueltas vive en git history (AGENTS.md previo al refactor de 2026-08-05).

---

## 1. Issues Conocidos VIGENTES (2026-08-05)

| # | Issue | Estado |
|---|-------|--------|
| 1 | **Forgot-password email no enviado**: `LoggerForgotPasswordEmailSender` solo logea el token. `MAILER_DSN=null://null`. Se necesita provider real (Mailtrap/SMTP) o exponer token vía endpoint dev | ❌ Pendiente |
| 2 | **Client BC UI**: importers y dashboard KPIs pendientes (ver CONTEXT.md §2) | ❌ Parcial |
| 3 | **Location BC API-only**: revisar si requiere interfaz web | ❌ Pendiente |
| 4 | **SendNotification sin caller ni tests** (Notification BC) | ⚠️ Verificar |
| 5 | **Twig enum comparisons**: verificar templates con comparaciones de enum values (correcto: lowercase `in_transit`) | ⚠️ Auditoría |
| 6 | **EntryConfirmed sin publisher**: el evento existe y Notification lo consume, pero ningún handler lo publica; cableado fuera del spec 021 | ❌ Pendiente |
| 7 | **Importers de stock crean stock directo**: `ImportSerializedStockHandler`/`ImportNonserializedStockHandler` no crean `Entry`; deuda para 018/016 (ADR-013) | ❌ Pendiente |

## 2. Deuda Técnica Pendiente (del Apéndice B original)

| # | Problema | Dónde | Acción |
|---|----------|-------|--------|
| 4 | Factory methods inconsistentes | Mix de `create`, `register`, `hire`, `add` | Unificar en próxima refactorización |
| 5 | Controller naming inconsistente | `LocationController` vs `ApiIdentityUserController` | Unificar: `Api{BC}{Entity}Controller` |
| 6 | Patrón de Domain Events dual | Identity (externo) vs Support/Expense (interno) | Unificar: array interno + `pullDomainEvents()` |
| 7 | Doctrine table prefix inconsistente | Identity/Client sin prefijo | Agregar prefijo `identity_`, `client_` (baja prioridad) |

## 3. Historial de Correcciones (resumen)

**2026-11-12 — Sprint 0: re-QA y correcciones de blockers:**
- 014: GOV-02 alineado a 7 gates; CI con 6 jobs y `openapi:check` como step de `validate`; `docs/ai-protocol.md` actualizado; `composer audit` recomendado/local y job `security` pendiente.
- 015: BR-14/`manual_input`; ADR-015 aceptado; O-01 fase 2 planificada.
- 016: cadena única de moneda, `CostLayerAllocationService`, CAs 19–23 y wiring FIFO; callers de transformación apuntan a `TransformPartHandler` (Target 015); `reconditionCount` canónico con `repairCount` legacy espejo.
- 017: eventos pause/resume/revoke, §5 callers, §9 wiring, §11 scheduler/CLI; B-01 resuelto por ADR-014; nombres de ADR-014 alineados, columnas generadas para shift/consent activos y lectura cross-BC explícita; `TrackingAccessLogWriter` documentado.
- 018: rollback/unique generado de `MigrationIdMap` (`active_id_map_key`), CA-LM32, Q-LM11 y `MigrationIdMapStatus`; carve-out para import HTTP de 019 vía `ImportStockOpeningCommand`.
- 019: `analytics_export_download`, `ImportPortRegistry`, `StockOpeningImportPort`, `ExportFileStorageInterface` con `store`/`read`/`delete`, ruteo stock a `ImportStockOpeningCommand`, ADR-018 y Q11/Q12.
- ADR-014 Tracking, ADR-015 Parts migration, ADR-016 ARP, ADR-017 CRM y ADR-018 Analytics creados; `docs/adr/README.md` y `docs/architecture.md` actualizados (8 BCs activos + 6 filas transversales, BCs target).
- Re-QA final aprobó 014–019 (016/017/018/019 con observaciones no bloqueantes); observaciones documentales resueltas (porcentajes de arquitectura, `active_run_key`, actor de import stock, dry-run, columnas generadas y CI validate). `spec-check` 22/22 y `wiring-check` 348/0 verdes antes de los últimos fixes; `composer check` verde tras las correcciones; commit pendiente.

**2026-11-06 — Cierre documental specs 014–019 + commit 021 API-first:**
- Spec 014: Business Rules GOV-01..GOV-12, secciones 1–19, baseline sin `missing-business-rules`; DD-3/T29 pendiente.
- Spec 015: return con `destinationLocationId?`, scrap con `disposition`; 016 puede extender `ConfirmEntryHandler`.
- Spec 016: reescrito ADR-013 (`Entry` + `EntryProcurement` 1:1, sin `GoodsReceipt`), `CostLayer` nullable para opening/manual + `source`, fórmula `baseUnitCost`/`landedUnitCost`, eventos con consumidores concretos.
- Spec 017: completado (Aggregates/Commands/Queries/Events/Cross-BC/Wiring/API/Console/DoD); blockers B-01..B-04.
- Spec 018: referencias `§12.5` → `§12.3`; stock opening vía `Entry`; blockers B-01..B-03.
- Spec 019: 10 preguntas resueltas, `client_portal` sin analytics, unique key `dimension_id` NOT NULL + centinela, export POST + download GET, importadores a `migration:stock-opening` (018), `ProcessImportMessage` async, `SeedAnalyticsPermissionsCommand`.
- `spec-check`: 22/22 OK, baseline 9; QA inicial con 4 rechazos corregidos y 2 aprobaciones con observaciones; re-QA final pendiente.
- Commit `79023d1` (192 archivos); working tree limpio. Colisión ADR-014 detectada (Tracking BC vs migración de partes).
- Visión ERP/CRM + capa agentica (ARP) registrada en `CONTEXT.md` §1.1 y `ROADMAP.md` §1.1; CRM planificado como `specs/022-crm-core` (no urgente), después de ERP core + frontend/analytics.

**2026-10-30 — Spec 021 implementado (API-first):**
- `Entry`/`EntryItem` con `sourceType`, `purchaseOrderId`, `originReference`, costos y seriales múltiples; `ConfirmEntry` transaccional con recálculo de OC (`PARTIAL`/`COMPLETED`) y `Movement.sourceEntryItemId`.
- `RegisterDirectStockCommand/Handler` eliminados; la ficha de producto conserva un redirect legacy a la entrada prellenada.
- API `/api/v1/inventory/entries` (list/create/show/add item/confirm/cancel) con códigos 404/409/422 y filtros por `sourceType`/`status`.
- Tests: `ApiInventoryEntryControllerTest` (21/92) y `LegacyEntryConfirmationTest` (3/14, BR-21).
- `MfaSubscriber` exime `/api/` para no redirigir llamadas JWT a `/2fa/setup`.
- UI web Twig de 021 revertida: la separación frontend/backend (ADR-012/spec 020) deja Twig como legacy y difiere las CAs web al frontend nuevo.
- Gates: `composer check` 2.165 tests / 5.867 assertions; PHPStan 0; CS 0/2.404; wiring 348/0; spec 22/22; migración `Version20261028120000` aplicada en dev/test.

**2026-10-28 — Spec 021 (approved, implementación posterior):**
- Entrada unificada con/sin OC: `sourceType`, `purchaseOrderId`, `originReference`, costos total/unitario, alta múltiple de seriales, serial global y `Movement.sourceEntryItemId`.
- ADR-013: `Entry` es la recepción canónica; `GoodsReceipt` de 016 no se implementa como agregado paralelo.
- `RegisterDirectStock` se elimina; la ficha de producto enlaza a la entrada prellenada.
- QA-Reviewer rechazó la primera versión; tras corregir B1–B9 y R1–R4, el spec quedó aprobado por QA y por el humano (status `approved`).

**2026-10-27 — Inventory G-07 (persistencia completa):**
- 6 ORM mappings nuevos con naming target ADR-011: `inventory_repair_consumables`, `inventory_physical_counts`, `inventory_physical_count_items`, `inventory_repair_evidences`, `inventory_sub_locations`, `inventory_technician_loans`.
- Migración `Version20261027120000` aplicada en dev y test; FKs para `PhysicalCount.items` y jerarquía `SubLocation.parent`.
- `InventoryPersistenceTest` (5 tests / 65 assertions) cubre persistencia y recarga de las 6 entidades, incluyendo estado de conteo y filtro de préstamos por status.
- G-02 y G-07 cerrados; G-03 queda limitado a aplicar cantidad al stock; G-01/G-06 siguen abiertos.
- Gates: 2.108 tests / 5.726 assertions; PHPStan 0; CS 0/2.390; wiring 349/0; spec 21/21; validate 28 OK/6 warnings baseline.

**2026-08-05 — Refactor de contexto:**
- AGENTS.md compactado (62.5 KB → ~15 KB). Apéndice F → `docs/analytics.md`, historial → este archivo.
- CONTEXT.md establecido como única fuente de verdad de estado.
- CLAUDE.md raíz creado para que Claude Code lea la fuente de verdad.
- `.env*` con secrets fuera de git; plantillas `.example` creadas.
- node_modules (387 archivos, 20 MB) fuera de tracking.
- 7 agent configs de opencode creados en `.opencode/agent/`.

**2026-07-30 (última verificación previa):**
- 6 specs con % incorrectos corregidos (007, 010a, 010b, 011, 004, 012).
- 9 orphan commands wireados (MonitorSla, EvaluateScheduledMaintenance, CheckOverdueCashAdvances vía scheduler; RevokePermissionFromRole, ActivateUser, ChangePermissionDescription, RegisterEmergencyPartUsage, CreateNotificationTemplate, SendNotification vía controllers).
- Test count corregido (1626 inflados → 452 reales).
- Importers P2 completados: Usuarios, Modelos de Terminal, Órdenes de Compra.
- Reportes P1 completados: Gastos por Período, Adelantos Pendientes, Personal Activo.

**Resueltos en su totalidad (referencia para evitar regresiones):**
- strict_types en 100% de archivos PHP (verificado).
- Enums en lowercase en todos los BCs.
- Enums mapeados con custom DBAL types (PHP 8.4, ya no `type="string"`).
- Permisos seedeados: `identity.view_dashboard`, `auth_log.view`, `organization.view_dashboard`, `organization.import`, `inventory.report`, `support.report`, `expense.report`, `organization.report`, `spare_part.*`, `ticket.assistance`, `ticket.approve`, `inventory.manage`.
- Scoping de stock/movimientos/spare parts con ViewScopeResolver.
- Integration tests cross-BC: EmployeeDeactivationCascadeTest (12 scenarios), ClientDeactivationCascadeTest (7 scenarios).
- Dashboards: KPIs agregados en Organization (4), Support (1), Inventory (2), Expense (1).
- 7 reportes P2/P3 generados: vacaciones, horas extras, tickets por cliente, devolución renuncia, conteos, eventos seguridad, contratos por vencer.
- Import Model Parts (10 archivos) + Import Operating Expenses (5 archivos).

---

## 4. Discrepancias históricas (2026-08-07)

### 4.1 BCs vs AGENTS.md pre-refactor

| # | BC | AGENTS.md decía | Real | Impacto |
|---|----|-----------------|------|---------|
| 1 | **Client** | ~96% | ~92% (antes ~70%) | Spec `002-client` alineada 2026-08-07 (T03). Discrepancia residual de 4 puntos por gaps funcionales (G-04, G-10, G-11). |
| 2 | **Organization** | ~99% | ~90% (antes ~67%) | Spec `001-organization-spec` alineada 2026-08-07 (T02). Discrepancia residual de 9 puntos (G-06 crítico bloquea list API). |
| 3 | **Notification** | ~95% | ~75% (antes ~60%) | Spec `006-notification` alineada 2026-08-07 (T01). Cadena cross-BC ~55% funcional (68/107 con destinatario, 53/107 con plantilla). |
| 4 | **Identity** | ~97% | ~85% | AGENTS.md sobreestima en 12 puntos; dashboards y KPIs pendientes. |
| 5 | **Support** | ~98% | ~85% | AGENTS.md sobreestima en 13 puntos. |
| 6 | **Support tests** | 89 files | 93 files | AGENTS.md subestima. |
| 7 | **Client commands** | 34 (36 handlers) | 37 | AGENTS.md subestima. |

### 4.2 Specs vs código

| Spec | Status en spec.md | Estado real del código | Nota |
|------|-------------------|------------------------|------|
| `007-expense` | Implementado (100%) | Completo | Match |
| `010a-employee-user-invariant` | Implementado (~95%) | Completo (UI pending) | Match |
| `010b-sparepart-request-scope` | Implementado (~95%) | Completo | Match |
| `011-notifications-stock-requests` | Implementado (100%) | Completo | Match |
| `012-multi-item-request` | Implementado (100%) | Completo | Match |
| `013-atm-module-tree` | Implementado (100%) | Completo | Match |
| `001-identity-spec` | In Development (~85%) | Dashboard KPIs pendientes | AGENTS.md decía ~97% |
| `001-organization-spec` | Aprobado (~90%) | Reportes P2 + gaps G-06..G-14 | Spec alineada (T02) |
| `002-client` | Aprobado (~92%) | 43 rutas API, 4 importers, 84 tests; gaps G-04, G-10, G-11 | Spec alineada (T03) |
| `003-support` | In Development (~85%) | Scoping parcial | AGENTS.md decía ~98% |
| `004-inventory` | Implementado (~95%) | Casi completo | AGENTS.md decía ~96% |
| `005-location` | Completado ~95% | API-only, sin tests | AGENTS.md decía 100% |
| `006-notification` | Aprobado (~75%) | Cross-BC wiring ~55%; gaps G-01..G-05 | Spec alineada (T01) |
| `009-cross-bc` | Completado ~90% | Integration tests OK | AGENTS.md decía ~98% |

---

## 5. Inventario de reportes e importers (2026-08-07)

### 5.1 Reportes implementados

| Reporte | BC | Archivo | Status |
|---------|----|---------|--------|
| ContractsExpiring | Client | `Client/Application/Report/ContractsExpiring/ContractsExpiringReportGenerator.php` | ✅ |
| TerminalsByClient | Client | `Client/Application/Report/TerminalsByClient/TerminalsByClientReportGenerator.php` | ✅ |
| ActivePersonnel | Organization | `Organization/Application/Report/ActivePersonnel/ActivePersonnelReportGenerator.php` | ✅ |
| Overtime | Organization | `Organization/Application/Report/Overtime/OvertimeReportGenerator.php` | ✅ |
| ScheduledVacations | Organization | `Organization/Application/Report/ScheduledVacations/ScheduledVacationsReportGenerator.php` | ✅ |
| Expense | Expense | `Expense/Application/Report/Expense/ExpenseReportGenerator.php` | ✅ |
| Advance | Expense | `Expense/Application/Report/Advance/AdvanceReportGenerator.php` | ✅ |
| ValuedInventory | Inventory | `Inventory/Application/Report/ValuedInventory/ValuedInventoryReportGenerator.php` | ✅ |
| Movement | Inventory | `Inventory/Application/Report/Movement/MovementReportGenerator.php` | ✅ |
| ResignationReturn | Inventory | `Inventory/Application/Report/ResignationReturn/ResignationReturnReportGenerator.php` | ✅ |
| PhysicalCount | Inventory | `Inventory/Application/Report/PhysicalCount/PhysicalCountReportGenerator.php` | ✅ |
| Technician | Support | `Support/Application/Report/Technician/TechnicianReportGenerator.php` | ✅ |
| TicketsByClient | Support | `Support/Application/Report/TicketsByClient/TicketsByClientReportGenerator.php` | ✅ |
| SecurityEvents | Identity | `Identity/Application/Report/SecurityEvents/SecurityEventsReportGenerator.php` | ✅ |

> El nombre real es `ContractsExpiringReportGenerator` (no `ClientContractExpiringReportGenerator`).

### 5.2 Importers implementados

| Importer | BC | Archivos | Status |
|----------|----|---------|--------|
| Import Clientes | Client | 10+ archivos | ✅ |
| Import Terminales | Client | ✅ | ✅ |
| Import Modelos de Terminal | Client | ✅ | ✅ |
| Import Productos | Inventory | ✅ | ✅ |
| Import Stock serializado | Inventory | ✅ | ✅ |
| Import Stock no serializado | Inventory | ✅ | ✅ |
| Import Empleados | Organization | ✅ | ✅ |
| Import Usuarios | Identity | ✅ | ✅ |
| Import Órdenes de Compra | Inventory | ✅ | ✅ |
| Import Gastos Operativos | Expense | ✅ | ✅ |
| Import Partes de Modelo | Client | 10+ archivos | ✅ |

---

## 6. Hitos de implementación (2026-08-12 a 2026-08-20)

- **T30 (G-06):** `ListEmployeesQuery` con paginación real + filtros (`serviceZoneId`/`page`/`limit`); desbloquea API list de Organization y cross-BC. Commit `b5a860e`.
- **T31 (G-04 Client):** cascada Contact→User operativa (handlers publican `ContactDeactivated`/`ContactReactivated`/`ContactUserLinked`). Commit `d15eab3`.
- **T32:** fix punto ciego de `bin/wiring-check.php` (stem-based matching; 22 huérfanos detectados).
- **T33 (G-03):** `RetryNotificationHandler` re-despacha `SendNotificationMessage` vía `MessageBusInterface`.
- **T34 (G-07/G-08/G-09):** `EmploymentPeriod::start()` en Create/Reactivate, `SpecialPeriodAutoProcessed` desde cron `org:process-special-periods`.
- **T35 (G-10/G-11):** bug SQL `contacts`→`client_contacts` corregido; `ListContactsByClientQuery` reparada.
- **T36:** fix `UserContactResolver` tests, `AbstractUlid::equals()`, baseline PHPStan 159 → 142. CI verde: PHPUnit 2082, PHPStan 0, CS 0, Wiring 0, Validate exit 2. Commit `bbd052f`.

---

## 7. Consolidación de contexto IA (2026-10-22)

Se eliminaron puntos de entrada duplicados para reducir ~75k tokens de documentación potencial y dejar una sola fuente por tema:

- `PROJECT_CONTEXT.md` → contenido vigente fusionado en `docs/architecture.md` (arquitectura/setup) y `CONTEXT.md` (estado). Estaba desactualizado (ORM 2.x, Alpine.js).
- `HANDOFF.md` → reemplazado por `docs/ai-protocol.md` + `CONTEXT.md` §0.
- `.ai/` → eliminado; los agentes globales (`~/.agents/agents/`) usan `AGENTS.md` + `docs/ai-protocol.md`.
- `.codex/agents/` → eliminado (solo se usa opencode).
- Spec Kit (`.specify/`, `.github/agents|prompts/speckit.*`, `constitution.md`, `.github/copilot-instructions.md`) → eliminado; el flujo real usa `specs/` + `docs/ai-protocol.md`.
- `CLAUDE.md` y `.claude/` → eliminados (solo se usa opencode).
- `TODOS.md`, `validate_reports.*`, `validate_importers.*` → eliminados (obsoletos).
- Caches locales (`.phpunit.cache`, `.php-cs-fixer.cache`, `var/cache`) → eliminados.
