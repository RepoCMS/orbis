# Orbis — Contexto Maestro (fuente única de estado)

> **Propósito:** única fuente de verdad del estado actual. Reglas en [`AGENTS.md`](./AGENTS.md); protocolo de trabajo en [`docs/ai-protocol.md`](./docs/ai-protocol.md).
>
> **Actualizado:** 2026-10-28

---

## 0. Estado de sesión

| Campo | Valor |
|---|---|
| Rama | `main` (origin: `https://github.com/RepoCMS/orbis.git`) |
| Último commit | `7d1a22d` — estado post-purga (push OK) |
| Working tree | Cambios sin commit: spec 021 implementado API-first (Domain → Application → Infra → API + tests); UI web Twig legacy revertida por decisión de separación frontend/backend (ADR-012/020); auditoría documental de specs base 001–013/010a-b + 014; backend 020 pausado; G-11/G-21/G-10 implementados en Support/Identity; G-07 persistencia Inventory implementada; gates verdes |
| Tarea activa | Spec 021 implementado (G-08: entrada unificada con/sin OC, ADR-013); API `/api/v1/inventory/entries` operativa; UI web legacy no se modifica (frontend separado pendiente); G-07 cerrado; backend 020 pausado |
| Próximo paso | Cerrar G-01/G-03 de Inventory, perfiles de import Organization y destinatarios Notification; construir el frontend separado (ADR-012) sobre la API; reanudar 020 |
| Blockers | `frontend/` no iniciado; subdominio test 404; `employees`/`contracts` no visibles en dump legacy; plantilla Excel de stock pendiente; S3 no implementado; credenciales expuestas; #42 |
| BD local | `cmscomec_orbis` y `cmscomec_orbis_test` migradas a `Version20261028120000`; 6 tablas `inventory_*` nuevas; columnas `source_type`/`origin_reference`/costos y unicidad global de serial aplicadas; 11 roles + 105 permisos sembrados en dev; `ticket.view_own` activo en `client_portal`; admin y usuarios demo (`coordinador`, `tecnico`, `supervisor`) creados; `cmscomec_legacy` staging importado |
| Pruebas UI | `docs/testing/frontend-test-checklist.md` (frontend separado) y `docs/testing/ui-test-checklist.md` (Twig legado) |
| Última actualización | 2026-10-30 |

**Al iniciar sesión:** leer solo esta sección + [`tasks/IN_PROGRESS.md`](./tasks/IN_PROGRESS.md). Usar CodeGraph antes de abrir archivos.

---

## 1. Resumen ejecutivo

| Métrica | Valor |
|---|---|
| BCs activos | 13 + Shared Kernel |
| Archivos indexados (CodeGraph) | 2.382 |
| Test files | 471 (medido 2026-10-30) |
| Specs | 22 (incl. `014-governance`, `015-parts-lifecycle`, `016-procurement-costing`, `017-field-tracking`, `018-legacy-migration`, `019-analytics-bi`, `020-frontend-shell`, `021-inventory-stock-entry`) |
| Reportes | 14 |
| Importers | 11 |
| Comandos huérfanos | 0 nuevos; 20 en baseline (`wiring-baseline.txt`) |
| Baseline de tests | 2.165 tests / 5.867 assertions (2026-10-30) |
| Spec-check | 22 specs, 0 errores; 10 violaciones en baseline; 0 warnings de status (2026-10-28) |
| PHPStan | Nivel 5 + baseline; 0 errores nuevos |
| Gates CI | test, stan, cs, wiring, spec, openapi, validate + security |
| Contrato de calidad | [`specs/014-governance/spec.md`](./specs/014-governance/spec.md) |

---

## 2. Estado por BC

| BC | Status | Tests | Commands | Queries | Controllers | Reportes | Importers | Dashboard |
|---|---:|---:|---:|---:|---:|---:|---:|---|
| **Identity** | ~85% | 78 | 32 | 13 | 16 | 1 | 1 | Web + API |
| **Client** | ~95% | 86 | 35 | 15 | 18 | 2 | 4 | Web + API |
| **Organization** | ~95% | 61 | 33 | 8 | 8 | 3 | 1 | Web + API |
| **Support** | ~85% | 95 | 35 | 22 | 12 | 2 | 0 | Web + API |
| **Inventory** | ~95% | 101 | 59 | 29 | 28 | 4 | 3 | API + Web |
| **Expense** | 100% base (rediseño viáticos) | 30 | 15 | 8 | 5 | 2 | 1 | Web + API |
| **Location** | ~95% | 7 | — | — | 1 | — | — | API-only |
| **Notification** | ~85% | 12 | 8 | 5 | 8 | — | — | Web + API |
| **Cross-BC** | ~85% | — | — | — | — | — | — | — |
| **010a Employee-User** | ~95% | 8 | — | — | — | — | — | — |
| **010b SparePart Scope** | SP-01 (SP-02/03 target) | 1 | — | — | — | — | — | — |
| **011 Notifications Stock** | ~80% | — | — | — | — | — | — | — |
| **012 Multi-Item Request** | 100% | 75 | — | — | — | — | — | — |
| **013 ATM Module Tree** | ~95% | 18 | — | — | — | — | — | Web |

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
| Tareas | [`tasks/TODO.md`](./tasks/TODO.md), [`tasks/IN_PROGRESS.md`](./tasks/IN_PROGRESS.md), [`tasks/DONE.md`](./tasks/DONE.md) |
| Spec de la tarea | `specs/{id}/spec.md` |
| Historial y deuda | [`docs/history.md`](./docs/history.md) |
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

> **Test DB (2026-10-22):** `.env.test` apunta a la BD base `cmscomec_orbis`; Doctrine agrega el sufijo `_test` (`config/packages/doctrine.yaml:236`). `cmscomec_orbis_test` existe con 68 tablas.

---

## 5. Próximos pasos

1. Rotar credenciales expuestas (`APP_SECRET`, DB, OpenRouter).
2. Cerrar G-01/G-03 de Inventory, perfiles de import Organization y destinatarios Notification.
3. Reanudar el backend del spec 020 (auth cookie/CSRF, CORS, OpenAPI, findings/RMA, tests funcionales) y luego scaffold de `frontend/`.
4. Corregir `compose.yaml` (MySQL 8) o eliminarlo.
5. Implementar gaps restantes de Notification `G-01..G-05` (ver `docs/history.md`).
6. Completar Identity Dashboard KPIs.

---

## 6. Reglas de lectura

- No leer documentos completos si basta una sección; usar la tabla de referencias.
- CodeGraph primero para símbolos/estructura; `rg` para texto literal.
- Leer solo el `specs/{id}/spec.md` de la tarea activa.
- Actualizar §0 al cerrar cada sesión.
