# Feature Specification: Employee-User Invariant

**Spec path**: `specs/010a-employee-user-invariant/spec.md`
**Created**: 2026-06-17
**Updated**: 2026-12-10
**Status**: Superseded por [`specs/022-person-user-identity/spec.md`](../022-person-user-identity/spec.md) (2026-12-12). La relación 1:1 se crea de forma atómica y ya no existen link/unlink/provision.

> **Aviso:** las secciones de `LinkUserToEmployee`, `UnlinkUserFromEmployee`, `ProvisionEmployeeAccess` y las reglas de desvinculación (EI‑03, EI‑06) quedan **obsoletas**. El modelo vigente es: `User` nace con la persona, `userId` inmutable y cascada de estado sincronizada.

---

## 1. Descripción General

Garantizar que la relación entre Employee (Organization BC) y User (Identity BC) se mantenga consistente: un empleado puede tener 0 o 1 usuario vinculado, y un usuario puede estar vinculado a 0 o 1 empleado. No pueden existir huérfanos ni duplicados.

---

## 2. Business Rules

| # | Regla | Estado |
|---|-------|--------|
| EI‑01 | Un Employee puede tener 0 o 1 User vinculado | ✅ |
| EI‑02 | Un User puede tener 0 o 1 Employee vinculado | ✅ |
| EI‑03 | ~~Al desvincular, el User queda huérfano~~ (obsoleto: no hay desvinculación) | ❌ Superseded 022 |
| EI‑04 | Al eliminar lógicamente Employee, soft-deletear el User en la misma transacción (sin desvincular) | ✅ |
| EI‑05 | Comando `identity:detect-orphan-users` con scheduler nocturno | ✅ |
| EI‑06 | Restaurar Employee restaura también su User en la misma transacción | ⬜ Target 022 Fase 3 |
| EI‑07 | La purga física de Employee exige que no exista User vinculado ni referencias cross-BC | ⬜ Target |

---

## 3. Implementación

### Domain Layer
- `Employee::linkUser()`, `unlinkUser()`, `hasUser()`, `userId()` — Organization BC
- `User::linkEmployee()`, `unlinkEmployee()`, `hasEmployeeLinked()` — Identity BC
- Eventos: `EmployeeUserLinked`, `EmployeeUserUnlinked`

### Application Layer
- `LinkUserToEmployeeCommand` + `LinkUserToEmployeeHandler`
- `UnlinkUserFromEmployeeCommand` + `UnlinkUserFromEmployeeHandler`
- `EmployeeUserInvariantService` — validación cross-BC (no double-link, no duplicados)
- **Target:** `RestoreEmployeeCommand` + `RestoreEmployeeHandler` — restaura el Employee a INACTIVE sin recrear el User
- **Target:** `HardDeleteEmployeeCommand` + `HardDeleteEmployeeHandler` — purga CLI admin solo con cero referencias y User desvinculado

### Scheduler / Console
- `DetectOrphanUsersCommand` (CLI: `identity:detect-orphan-users`)
- `DetectOrphanUsersMessage` + `DetectOrphanUsersMessageHandler` (scheduled; no está ruteado como async en Messenger)
- `OrphanUserChecker` — detecta **Users sin Employee/Contact**; no detecta empleados sin user
- Schedule: `0 3 * * *` via Symfony Scheduler

### Web/API
- `EmployeeController::linkUser()`, `unlinkUser()` — rutas web
- `ApiOrganizationController::provisionEmployeeAccess()`, `unlinkEmployeeUser()` — rutas API; no existe endpoint de link directo

### Tests
- `EmployeeUserInvariantTest` (8 tests)
- `LinkUserToEmployeeHandlerTest` (5 tests)
- `UnlinkUserFromEmployeeHandlerTest` (4 tests)

---

## 4. Pendiente (~5%)

- ~~Migrar el modal de linking/unlinking de `templates/employee/show.html.twig` a Stimulus~~ → diferido: UI Twig legacy fuera de alcance; el flujo se implementa en el frontend separado (ADR-012/spec 020)
- Notificación cross-BC cuando se detectan huérfanos (actualmente solo log)
- Detección bidireccional: hoy `OrphanUserChecker` solo encuentra Users sin Employee/Contact
- No hay endpoint API de link directo; el alta se hace vía `provision-access`
- **Target (ADR-021/spec 001 §2.1):** papelera + `RestoreEmployee`; restaurar no recrea el User; purga física solo CLI admin con cero referencias
