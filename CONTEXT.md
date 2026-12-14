# Orbis — Contexto Maestro (fuente única de estado)

> **Propósito:** única fuente de verdad del estado actual. Reglas en [`AGENTS.md`](./AGENTS.md); protocolo de trabajo en [`docs/ai-protocol.md`](./docs/ai-protocol.md).
>
> **Actualizado:** 2026-12-14

---

## 0. Estado de sesión

| Campo | Valor |
|---|---|
| Rama | `main` (origin: `https://github.com/RepoCMS/orbis.git`) |
| Último commit | Checkpoint cierre 023 (2026-12-14) — ver `git log -1` |
| Working tree | Limpio tras el commit de cierre de 023; sin cambios pendientes intencionales |
| Tarea activa | 023 completa (fases 1-5): Application, migraciones, UI/API, notificaciones y retiro de `EmployeeSpecialPeriod*`; gates verdes (2291 tests / 6501 assertions) |
| Próximo paso | Continuar 022 Fase 3 (backfill + `userId NOT NULL`) o backlog TODO: 016 tolerancia, 015, 017-020 |
| Blockers | Push a GitHub sin auth (`remote: Invalid username or token`); 016 tolerancia default 0; 017 B-02..B-04; 018 B-01..B-03; 014 DD-3/T29; 019 seed permisos; `frontend/` no iniciado; subdominio test 404; S3 no implementado; credenciales expuestas; #42 |
| BD local | `cmscomec_orbis` y `cmscomec_orbis_test` en `Version20261214100000` (49 migraciones); 11 roles + 116 permisos en dev/test; admin y usuarios demo creados; `cmscomec_legacy` staging importado |
| Pruebas UI | `docs/testing/frontend-test-checklist.md` (frontend separado) y `docs/testing/ui-test-checklist.md` (Twig legado). 023 agrega períodos de permiso en `employee/show.html.twig` |
| Última actualización | 2026-12-14 |

**Al iniciar sesión:** leer solo esta sección + [`tasks/BOARD.md`](./tasks/BOARD.md). Usar CodeGraph antes de abrir archivos.

---

## 1. Resumen ejecutivo

| Métrica | Valor |
|---|---|
| BCs activos | 8 BCs + 6 filas transversales + Shared Kernel (14 filas en §2) |
| Archivos indexados (CodeGraph) | 2.382 |
| Test files | 471 (medido 2026-10-30) |
| Specs | 24 (incl. `014-governance`, `015-parts-lifecycle`, `016-procurement-costing`, `017-field-tracking`, `018-legacy-migration`, `019-analytics-bi`, `020-frontend-shell`, `021-inventory-stock-entry`, `022-person-user-identity`, `023-organization-special-periods`) |
| Reportes | 14 |
| Importers | 11 |
| Comandos huérfanos | 0 nuevos; 20 en baseline (`wiring-baseline.txt`) |
| Baseline de tests | 2.291 tests / 6.501 assertions (2026-12-14) |
| Spec-check | 27 checks OK, 0 errores; 9 violaciones en baseline; 1 warning no bloqueante (2026-12-14) |
| Wiring-check | 394 targets, 0 huérfanos; 20 en baseline (2026-12-14) |
| PHPStan | Nivel 5 + baseline; 0 errores nuevos |
| Gates CI | test, stan, cs, wiring, spec, openapi, validate (7 gates). `composer check` verde 2026-12-14; `composer audit` es recomendado/local; job `security` pendiente |
| Contrato de calidad | [`specs/014-governance/spec.md`](./specs/014-governance/spec.md) |

### 1.1 Visión de producto (2026-11-11)

Orbis evoluciona a un **ERP/CRM completo con capa agentica (ARP: Agentic Resource Planning)**. Orden recomendado:

1. **ERP core:** cerrar 016 (compras/costos), 018 (migración legacy) y 019 (analytics) sobre datos limpios.
2. **Frontend/analytics:** 020 sobre `/api/v1`; Twig queda como legacy.
3. **CRM (no urgente, planificado):** `specs/022-crm-core`; extiende `Client`/`Support`, no duplica cuentas ni contactos.
4. **Capa agentica:** BC de soporte `Agent` que invoca Commands/Queries existentes con permisos, auditoría y aprobación humana; empieza read-only.

Reglas de la visión:
- El CRM no se implementa hasta cerrar el ERP core y el frontend/analytics.
- Los agentes no acceden al Domain ni a repositorios/BD; solo a la capa Application vía herramientas.
- Toda acción de escritura de un agente requiere autorización y auditoría; autonomía total no está aprobada.
- “Completo” se define por matriz de capacidades y releases, no por un único entregable.

**Decisiones formalizadas:** ADR-014 (Tracking), ADR-015 (migración de partes), ADR-016 (capa agentica ARP), ADR-017 (CRM como BC de soporte sobre Client/Support), ADR-018 (Analytics como módulo transversal read-only) y ADR-019 (redondeo de costos FIFO).

---

## 2. Estado por BC

| BC | Status | Tests | Commands | Queries | Controllers | Reportes | Importers | Dashboard |
|---|---:|---:|---:|---:|---:|---:|---:|---|
| **Identity** | ~85% | 78 | 32 | 13 | 16 | 1 | 1 | Web + API |
| **Client** | ~95% | 86 | 35 | 15 | 18 | 2 | 4 | Web + API |
| **Organization** | ~97% (023 implementado) | 61 | 33 | 13 | 8 | 3 | 1 | Web + API |
| **Support** | ~85% | 95 | 35 | 22 | 12 | 2 | 0 | Web + API |
| **Inventory** | ~98% (015 implementado, 016 en curso) | 582 | 83 | 31 | 40 | 4 | 3 | API + Web |
| **Expense** | 100% base (rediseño viáticos) | 30 | 15 | 8 | 5 | 2 | 1 | Web + API |
| **Location** | ~95% | 7 | — | — | 1 | — | — | API-only |
| **Notification** | ~85% | 12 | 8 | 5 | 8 | — | — | Web + API |
| **Cross-BC** | ~85% | — | — | — | — | — | — | — |
| **010a Employee-User** | ~95% | 8 | — | — | — | — | — | — |
| **010b SparePart Scope** | SP-01 (SP-02/03 target) | 1 | — | — | — | — | — | — |
| **011 Notifications Stock** | ~80% | — | — | — | — | — | — | — |
| **012 Multi-Item Request** | 100% | 75 | — | — | — | — | — | — |
| **013 ATM Module Tree** | ~95% | 18 | — | — | — | — | — | Web |

> Las filas `Cross-BC`, `010a`, `010b`, `011`, `012` y `013` son módulos/features transversales, no BCs independientes. Los 8 BCs de negocio son Identity, Client, Organization, Support, Inventory, Expense, Location y Notification.

> Detalle de specs, gaps históricos e inventario de reportes/importers: [`docs/history.md`](./docs/history.md). Estado por BC y specs: `specs/{id}/spec.md`.

---

## 3. Referencias canónicas

| Necesitas... | Documento |
|---|---|
| Reglas de código | [`AGENTS.md`](./AGENTS.md) |
| Protocolo de trabajo | [`docs/ai-protocol.md`](./docs/ai-protocol.md) |
| Arquitectura | [`docs/architecture.md`](./docs/architecture.md) |
| Estándares de código | [`docs/coding-standards.md`](./docs/coding-standards.md) |
| Decisiones | [`docs/adr/README.md`](./docs/adr/README.md) |
| Tareas | [`tasks/BOARD.md`](./tasks/BOARD.md) (TODO / IN PROGRESS / DONE) |
| Spec de la tarea | `specs/{id}/spec.md` |
| Historial y deuda | [`docs/history.md`](./docs/history.md) |
| Pruebas manuales | [`docs/testing/manual-test-plan.md`](./docs/testing/manual-test-plan.md) |
| CodeGraph | [`docs/codegraph.md`](./docs/codegraph.md) |

---

## 4. Blockers activos

| # | Issue | Impacto | Estado |
|---|---|---|---|
| 1 | `compose.yaml` define PostgreSQL 16 | Confunde el setup; la app usa MySQL 8 | ⚠️ Corregir o eliminar |
| 2 | `#42` bcrypt vs argon2 | Password hashing | ❓ Pendiente |
| 3 | Credenciales en historial antiguo | `APP_SECRET`, DB y OpenRouter key | ✅ Purgado del historial; ⚠️ rotar credenciales |
| 4 | `test.orbis.cms.com.ec` responde 404 | No se puede validar login/API en test | ⚠️ Revisar document root/deploy |
| 5 | Frontend Expo no iniciado | No hay UI separada para probar | ⚠️ Spec 020 aprobado por QA; scaffold pendiente |
| 6 | Inventory G-01/G-03 | Movimientos sin scoping; ajustes de conteo no aplican stock | ⚠️ Implementar |
| 7 | Re-QA specs 014–019 | Aprobado por QA (2026-11-12); implementación pendiente | ✅ Sin blocker de contrato |
| 8 | 017 B-02..B-04 | Team scoping, seed `tracking.*` y captura real en 020 | ⚠️ Bloquea implementación 017 |
| 9 | 018 B-01..B-03 | Dump legacy, conditions `repaired`/`refurbished`, plantilla Excel | ⚠️ Bloquea implementación 018 |
| 10 | 016 seeds/ADR/redondeo | 11 permisos `inventory.purchase_order.*`/`inventory.cost.*`/`inventory.price.*` sembrados; `PermissionKeyValueObject` acepta 3 segmentos; ADR-019 aceptado; FIFO/`LandedCost`/`CostLayer` implementados | OK (2026-12-03) |
| 11 | 019 seed permisos | Permisos `analytics.*` para endpoints/export/import | ⚠️ Pendiente |

> **Test DB (2026-10-22):** `.env.test` apunta a la BD base `cmscomec_orbis`; Doctrine agrega el sufijo `_test` (`config/packages/doctrine.yaml:236`). `cmscomec_orbis_test` existe con 68 tablas.

---

## 5. Próximos pasos

1. Ejecutar gates finales y commit del Sprint 0 (specs + ADR-014..018 + arquitectura) con re-QA aprobado.
2. Implementar ERP core 016+018; desbloquear 018 con dump legacy, conditions y plantilla Excel.
3. Cerrar G-01/G-03 de Inventory, perfiles de import Organization y destinatarios Notification.
4. Reanudar el backend del spec 020 (auth cookie/CSRF, CORS, OpenAPI, findings/RMA, tests funcionales) y luego scaffold de `frontend/`.
5. Rotar credenciales expuestas (`APP_SECRET`, DB, OpenRouter).
6. Corregir `compose.yaml` (MySQL 8) o eliminarlo; completar Identity Dashboard KPIs y gaps Notification.

---

## 6. Reglas de lectura

- No leer documentos completos si basta una sección; usar la tabla de referencias.
- CodeGraph primero para símbolos/estructura; `rg` para texto literal.
- Leer solo el `specs/{id}/spec.md` de la tarea activa.
- Actualizar §0 al cerrar cada sesión.
