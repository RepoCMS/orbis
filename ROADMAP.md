# ROADMAP.md — Hoja de Ruta del Proyecto Orbis

> **Propósito:** Visión de fases, estado real por BC y objetivos por horizonte de tiempo.
> **Fuente de verdad de estado:** `CONTEXT.md` (2026-11-12) — toda cifra de % proviene de allí.
> **Actualizado:** 2026-11-12
> **Último commit referenciado:** `e3aaa33` (visión ERP/CRM + ARP)

---

## 1. Fases del Proyecto

| Fase | Nombre | Período | Estado | Evidencia |
|------|--------|---------|--------|-----------|
| **0** | Fundación | 2026-05-13 → 2026-07-30 | ✅ Completada | `6f1c10c` (template Specify), `ba15d8c` (Support REST API), `0245a71` (alineación specs/código, wiring, importers, reportes) |
| **1** | Refactor de contexto | 2026-08-05 | ✅ Completada | `a7b59c6` (CONTEXT.md), `a59b778` (split AGENTS.md), `d71b25f` (roles opencode), `a68eabc` (env cleanup + validación) |
| **2** | **Transición AI-Native Repository** | 2026-08-06 → 2026-10-22 | ✅ Completada | `AGENTS.md` + `CONTEXT.md` + `docs/ai-protocol.md`; entry points duplicados eliminados (ver `docs/history.md` §7) |
| **3** | Cerrar specs con discrepancia | próximos meses | ⬜ Pendiente | `docs/history.md` §4 |
| **4** | Reportes / importers / deuda técnica | fase media | ⬜ Pendiente | Reportes P2/P3 restantes, Location tests, prefijos de tablas (ADR-011) |
| **5** | Seguridad e infraestructura | fase media/larga | ⬜ Pendiente | Decisión bcrypt vs argon2 (#42), provider email real |
| **6** | **ERP/CRM completo + capa agentica (ARP)** | 2026-11 → 2027 | ⬜ Pendiente | Visión 2026-11-11; orden ERP core → frontend/analytics → CRM (no urgente) → agentic read-only |

### 1.1 Visión ERP/CRM + ARP (2026-11-11)

**Objetivo:** evolucionar Orbis a un ERP/CRM completo con capa agentica, sin romper DDD/Hexagonal/CQRS.

| Fase | Alcance | Estado |
|---|---|---|
| **ERP core** | 016 compras/costos, 018 migración legacy, 019 analytics sobre datos limpios | Specs en corrección final; implementación pendiente |
| **Frontend/analytics** | 020 frontend separado sobre `/api/v1`; Twig legacy | Pendiente |
| **CRM (no urgente)** | `specs/022-crm-core`: leads, oportunidades, pipeline, actividades, cotizaciones; extiende Client/Support (ADR-017) | Planificado |
| **Agentic (ARP)** | BC de soporte `Agent`: tool registry, permisos, auditoría, aprobación humana; read-only primero (ADR-016) | Planificado |

**Reglas:**
- El CRM no se implementa hasta cerrar ERP core + frontend/analytics.
- El CRM extiende `Client`/`Support`; no duplica cuentas, contactos ni tickets.
- Los agentes solo invocan Commands/Queries de la capa Application; no acceden a Domain, repositorios ni BD.
- Escritura de agentes: autorización + auditoría + aprobación humana. Autonomía total no aprobada.
- “Completo” se define por matriz de capacidades y releases.

---

## 2. Estado por BC

Ver [`CONTEXT.md`](./CONTEXT.md) §2 (fuente única). Este documento no duplica el estado por BC.

---

## 3. Hitos Completados

| Hito | Fecha | Fuente |
|------|-------|--------|
| MFA backup codes (#75) — recovery route + rutas exentas en MfaSubscriber | ✅ Resuelto (verificado 2026-08-05) | docs/history.md |
| Seed permissions (#70) — `identity.view_dashboard`, `client.report`, etc. | ✅ Resuelto (verificado 2026-08-05) | docs/history.md |
| Corrección AGENTS.md — % de 5 BCs con discrepancia | ✅ 2026-08-05 | docs/history.md §4 |
| Corrección nombre `ClientContractExpiringReportGenerator` → `ContractsExpiringReportGenerator` | ✅ 2026-08-05 | docs/history.md §5 |
| CONTEXT.md como única fuente de verdad | ✅ 2026-08-05 | git `a7b59c6` |
| Split AGENTS.md (62.5 KB → ~15 KB) + docs/analytics.md + docs/history.md | ✅ 2026-08-05 | git `a59b778` |
| 7 agent configs opencode (`.opencode/agent/`) | ✅ 2026-08-05 | git `d71b25f` |
| Env cleanup (secrets fuera de git) + scripts de validación | ✅ 2026-08-05 | git `a68eabc` |
| ADR-001..008 (DDD+Hexagonal, CQRS, ULID, DBAL types, Doctrine, Messenger, Shared Kernel, Soft Delete) | ✅ 2026-08-06 | git `5b49841`, `26d84d0` |
| ADR-009 (TransactionManager), ADR-010 (Event Cascade), ADR-011 (Table Prefixes), ADR-012 (API-first), ADR-013 (Entry), ADR-014..018 (Tracking/Parts/ARP/CRM/Analytics) | ✅ Indexados en `docs/adr/README.md` (2026-11-12) | CHANGELOG.md, ADRs |
| 8 módulos documentados (`docs/modules/`: client, expense, identity, inventory, location, notification, organization, support) | ✅ Verificado 2026-08-06 | filesystem |
| Support REST API: 15 endpoints del ciclo de ticket + dashboard | ✅ 2026-05-19 | git `ba15d8c`, CHANGELOG.md |

---

## 4. Objetivos por Horizonte

### 4.1 Fase corta — próximo mes (transición AI-Native + cierre de specs)

| # | Objetivo | Estado | Fuente |
|---|----------|--------|--------|
| 1 | Consolidar infraestructura AI-Native (entry point único, docs bajo demanda) | ✅ Completada 2026-10-22 | `docs/history.md` §7 |
| 2 | Configurar remote GitHub | ✅ Completado 2026-08-06 | git |
| 3 | Completar spec de **Notification BC** (~75% → objetivo 95%) | ⬜ Pendiente | `CONTEXT.md` §2, `docs/history.md` §4 |
| 4 | Completar spec de **Organization BC** (~95% → objetivo 95%) | ⚠️ Verificar gaps | `CONTEXT.md` §2, `docs/history.md` §4 |
| 5 | Completar spec de **Client BC** (~95% → objetivo 95%) | ⚠️ Verificar gaps | `CONTEXT.md` §2, `docs/history.md` §4 |
| 6 | Decidir bcrypt vs argon2 (#42) | ❓ Pendiente | `CONTEXT.md` §4 |
| 7 | Cerrar Sprint 0: re-QA 014-019, ADR-014..018 y commit | ✅ Re-QA aprobado; commit pendiente | `CONTEXT.md` §0 |

### 4.2 Fase media — 3 meses

| # | Objetivo | Estado | Fuente |
|---|----------|--------|--------|
| 1 | Identity Dashboard KPIs (6 KPIs según docs/analytics.md F.1.2) | ⬜ Pendiente | `CONTEXT.md` §5, `docs/analytics.md` F.1.2 |
| 2 | Tests para Location BC (hoy 7 tests, API-only, sin interfaz web) | ⬜ Pendiente | `CONTEXT.md` §2, `docs/history.md` §1 |
| 3 | Migración de prefijos de tablas: Inventory BC (`stock_`/`serial_`/`inventory_` → `{bc}_`) | ⬜ Pendiente | CHANGELOG.md ADR-011, docs/history.md deuda #7 |
| 4 | Cerrar deuda técnica de naming (factory methods, controllers, domain events dual) | ⬜ Pendiente | docs/history.md §2 |
| 5 | Mantener índice ADR actualizado (ADR-001..017); ADR-009/010 existen | ✅ Completado 2026-11-11 | `docs/adr/README.md` |
| 6 | Verificar wiring de `SendNotification` (sin caller ni tests según docs/history.md) | ⚠️ Verificar | docs/history.md §1 #4 |
| 7 | Implementar ERP core 016 (compras/costos) + 018 (migración legacy) | ⬜ Pendiente | `specs/016`, `specs/018` |

### 4.3 Fase larga — 6+ meses

| # | Objetivo | Estado | Fuente |
|---|----------|--------|--------|
| 1 | Provider de email real (forgot-password: hoy `LoggerForgotPasswordEmailSender` + `MAILER_DSN=null://null`) | ⬜ Pendiente | docs/history.md §1 #1 |
| 2 | Rate limiting en login (anti fuerza bruta) | ⬜ Pendiente | `docs/architecture.md` §10 |
| 3 | Password expiration notification | ⬜ Pendiente | `docs/architecture.md` §10 |
| 4 | Refresh token cleanup automatizado (cron) | ⬜ Pendiente | `docs/architecture.md` §10 |
| 5 | App móvil (API-first ya habilitada con JWT) | ⬜ Pendiente | AGENTS.md (visión de producto) |
| 6 | Roadmap formal de producto (features, fechas, recursos) | ⬜ No existe | — |

> **TODO: requiere validación** — Los horizontes 4.2/4.3 son estimaciones de prioridad basadas en las fuentes citadas; no existe un plan de producto formal con fechas. Los ítems sin fuente citada explícita no se incluyeron.

---

## 5. Blockers Activos (CONTEXT.md §4)

| # | Issue | Estado |
|---|-------|--------|
| #75 | MFA backup code verification en API | ✅ Resuelto |
| #70 | Seed missing permissions | ✅ Resuelto |
| #42 | bcrypt vs argon2 decisión | ❓ Pendiente |
| B1 | Nombre incorrecto `ClientContractExpiringReportGenerator` en TODOS.md | ✅ Corregido 2026-08-05 |
| B2–B5 | 5 specs con discrepancia vs AGENTS.md | ✅ AGENTS.md corregido 2026-08-05 (queda el trabajo de cerrar specs en Fase 3) |
| S0 | Re-QA specs 014–019 | ⚠️ Correcciones aplicadas; aprobación/commit pendientes |
| 017-B | B-02..B-04: team scoping, seed `tracking.*`, captura real en 020 | ⚠️ Bloquea implementación 017 |
| 018-B | B-01..B-03: dump legacy, conditions, plantilla Excel | ⚠️ Bloquea implementación 018 |

---

## 6. Notas de Mantenimiento

- Este documento se actualiza cuando cambia el estado de una fase o se completa un objetivo (mover a la sección 3).
- Los % por BC **solo** se actualizan cuando el código real cambió y se verificó (conteo de tests, commands, queries). Nunca por estimación.
- Toda cifra conflictiva entre fuentes se marca con ⚠️ y `[TODO: validar]` — no se resuelve adivinando.
