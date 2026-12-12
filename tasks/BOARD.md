# tasks/BOARD.md — Tablero de Trabajo

> **Actualizado:** 2026-12-12
> Fuente única de tareas: **TODO** (backlog), **IN PROGRESS** (en curso), **DONE** (cerrado). Al avanzar o cerrar una tarea, mover su fila a la sección correspondiente.

---

## TODO

| # | Tarea | Prioridad | Fuente |
|---|-------|-----------|--------|
| — | (sin tareas en backlog) | — | — |

---

## IN PROGRESS

> 016 sigue en curso (trabajo 015/016 en el working tree); 022 entra en diseño/implementación.

### 022 Identidad 1:1 Persona ↔ User (2026-12-12)

**Objetivo:** `User` nace y vive junto a `Employee`/`Contact` (1:1 obligatorio e inmutable), sin link/unlink, con `EmploymentPeriod` como única fuente de fechas y soft delete auditado.

**Spec:** [`specs/022-person-user-identity/spec.md`](../specs/022-person-user-identity/spec.md) (detalle de reglas, wiring, migraciones, impacto cruzado y cambios vs modelo anterior)

| # | Elemento | Estado | Evidencia |
|---|----------|--------|-----------|
| 1 | Diseño y decisiones | OK | Spec 022 §1-3 y §17 |
| 2 | Rol vs perfil documentado | OK | `docs/roles-permissions.md` § "Rol vs perfil de empleado" |
| 3 | Fase 1: Shared teléfono + reparar Employee/Contact/User | Pendiente | WIP roto de `Employee` apartado en `git stash` |
| 4 | Fase 2: alta atómica y retiro de link/unlink/invite | Pendiente | — |
| 5 | Fase 3: periodos, cascada y backfill | Pendiente | — |
| 6 | Fase 4: migraciones y auditoría hard delete | Pendiente | — |
| 7 | Fase 5: rutas `Presentation/Http/Api|Web` | Pendiente | — |
| 8 | Fase 6: ADRs, docs y gates | Pendiente | — |

**Próximo paso:** Fase 1 (VO teléfono + reparar `Employee`/`Contact`/`User` y mappings).

**Bloqueos:** definir restauración Employee↔User y rol por defecto de legados (ver spec 022 §16).

---

## DONE

| Fecha | Tarea | Fuente |
|-------|-------|--------|
