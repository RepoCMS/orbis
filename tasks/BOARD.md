# tasks/BOARD.md — Tablero de Trabajo

> **Actualizado:** 2026-12-14
> Fuente única de tareas: **TODO** (backlog), **IN PROGRESS** (en curso), **DONE** (cerrado). Al avanzar o cerrar una tarea, mover su fila a la sección correspondiente.

---

## TODO

| # | Tarea | Prioridad | Fuente |
|---|-------|-----------|--------|
| 022-F3 | Fase 3: `EmploymentPeriod` + backfill y `userId NOT NULL` en `employees`/`client_contacts` | Alta | [`specs/022`](../specs/022-person-user-identity/spec.md) §15 |
| 016 | Procurement costing: cierre de tolerancia (default 0) y gaps del spec | Alta | [`specs/016`](../specs/016-procurement-costing/spec.md) |
| 015 | Parts lifecycle: implementación completa (working tree parcial) | Media | [`specs/015`](../specs/015-parts-lifecycle/spec.md) |
| 017 | Field tracking: B-02, B-03, B-04 | Media | [`specs/017`](../specs/017-field-tracking/spec.md) |
| 018 | Legacy migration: B-01, B-02, B-03 | Media | [`specs/018`](../specs/018-legacy-migration/spec.md) |
| 019 | Analytics BI: seed de permisos y pendientes del spec | Media | [`specs/019`](../specs/019-analytics-bi/spec.md) |
| 020 | Frontend shell (`frontend/` no iniciado) | Media | [`specs/020`](../specs/020-frontend-shell/spec.md) |
| 010b | SparePart scope: reserva de mochila y scope por zona | Media | [`specs/010b`](../specs/010b-sparepart-request-scope/spec.md) |
| 014 | Governance: DD-3 y T29 | Baja | [`specs/014`](../specs/014-governance/spec.md) |
| 022-F4 | Fase 4: migraciones finales y auditoría de hard delete | Baja | [`specs/022`](../specs/022-person-user-identity/spec.md) §15 |
| 022-F5 | Fase 5: consolidar rutas `Presentation/Http/Api|Web` | Baja | [`specs/022`](../specs/022-person-user-identity/spec.md) §15 |
| 022-F6 | Fase 6: ADRs, docs y gates de cierre | Baja | [`specs/022`](../specs/022-person-user-identity/spec.md) §15 |

---

## IN PROGRESS

| # | Tarea | Estado | Nota |
|---|-------|--------|------|
| — | Sin tareas en curso | — | 023 cerrada 2026-12-14 |

---

## DONE

| Fecha | Tarea | Fuente / Evidencia |
|-------|-------|-------------------|
| 2026-12-14 | 023 Fases 2-5: Application (commands/queries/job), migraciones `Version20261213100000` + `Version20261214100000`, UI/API, notificaciones y retiro de `EmployeeSpecialPeriod*` | [`specs/023`](../specs/023-organization-special-periods/spec.md) §13; `composer check` verde (2291 tests / 6501 assertions) |
| 2026-12-13 | Auditoría de restos 022 (APIs con 409/422, seed admin con `RawPasswordValueObject`, import con errores de validación, limpieza `user_new`, `010a` Superseded) | `composer check` verde (2301/6478) |
| 2026-12-12 | 022 Fase 2: alta atómica Persona↔User, retiro de link/unlink/provision/invite y migración `Version20261212130000` | [`specs/022`](../specs/022-person-user-identity/spec.md) §15; `composer check` verde |
| 2026-12-12 | 022 Fase 1: `PhoneNumberValueObject` compartido, timestamps y reparación de `Employee`/`Contact`/`User` | [`specs/022`](../specs/022-person-user-identity/spec.md) §15; migración `Version20261212120000` |
| 2026-12-12 | ADR-022 (alta atómica Persona↔User) y ADR-023 (separación de periodos especiales) | `docs/adr/` |
| 2026-12-10 | 010a Employee-User Invariant | Superseded por 022 (link/unlink eliminados) |

### 023 — cierre fases 1-5 (verificado 2026-12-14)

- [x] Dominio completo: enums, VOs ULID, excepciones, `VacationPeriod`/`StandbyPeriod`/`SpecialPermitRequest`, repositorios y tests (33)
- [x] Application: `CreateVacationRequest` con solape contra ambos repos, `ScheduleStandbyPeriod`, `Cancel/CompleteSpecialPeriod`, workflow de permisos, queries de listado y `ProcessSpecialPeriodsHandler`
- [x] Job `organization:process-special-periods` (inicia/completa periodos y sincroniza `Employee.status`)
- [x] Migración `Version20261213100000` (tablas + backfill) y `Version20261214100000` (drop `employee_special_periods`)
- [x] UI: `EmployeeController` (`scheduleVacation`/`scheduleStandby`/`cancelPeriod`) y `employee/show.html.twig` (badges por tipo, permiso y motivo)
- [x] API: endpoints de standby, separación de permisos (create/list/approve/reject/cancel) y cancel/complete de periodos con `type`
- [x] Notification: eventos `VacationPeriod*`, `Standby*`, `SpecialPermit*` mapeados + `EventType` y seeds de templates
- [x] Legado `EmployeeSpecialPeriod*` eliminado (commands, entidad, enums, eventos, tipos DBAL, repositorio, mapping, tests)
- [x] Gates verdes: 2291 tests / 6501 assertions, PHPStan 0, CS 0, wiring 394, spec 0 errores, OpenAPI actualizado

### 022 — Fase 2 checklist (verificado)

- [x] `CreateEmployeeCommand`/`Handler` crean `User` + `Employee` en una transacción (`username`, `rawPassword`, `roleId`)
- [x] `AddContactCommand`/`Handler` crean `User` con rol `client_portal` en una transacción
- [x] Cascada sync User en `Deactivate`/`SoftDelete`/`Reactivate` de Employee y Contact
- [x] Eliminados `LinkUserToEmployee`, `UnlinkUserFromEmployee`, `ProvisionEmployeeAccess`, `LinkUserToContact`, `UnlinkUserFromContact`, `ProvisionContactAccess`, `InviteContactToPortal`, `ImportUsers` + eventos y tests
- [x] `User` sin `linkedEmployeeId`; migración `Version20261212130000` elimina `identity_users.linked_employee_id`
- [x] UI/API: alta de empleado y contacto pide credenciales; retirada creación directa de Users (`/identity/users` POST, `templates/user/form.html.twig`)
- [x] `ImportEmployeesHandler` exige `usuario`, `rol` y `password` por fila (rol resuelto por slug)
- [x] Seeds (`SeedDemoData`, `SeedAdmin`, `SeedFullData`) alineados; contactos legacy sin User hasta Fase 3
- [x] Tests unitarios reescritos (`AddContact`, `CreateEmployee`, `ReactivateEmployee`, `Deactivate/SoftDelete/ReactivateContact`, `ImportEmployees`, `CrossBcDomainEventHandler`) y `composer check` verde: 2301 tests / 6478 assertions, PHPStan 0, CS 0, wiring 389
- [x] Auditoría de restos 022: APIs de alta capturan `UsernameAlreadyExists` (409) y rol inexistente (422); `SeedAdminCommand` valida password con `RawPasswordValueObject`; import de empleados distingue duplicado/validación; limpieza de bloques muertos (`user_new`); `specs/010a` marcado Superseded

### 022 — Fase 1 checklist (verificado)

- [x] `PhoneNumberValueObject` en `App\Shared\Domain\ValueObjects` (valida `09` + 8 dígitos) + `PhoneNumberException`
- [x] DBAL `phone_number` (`PhoneNumberType`) registrado en `config/packages/doctrine.yaml`
- [x] Test unitario del VO (7 tests verdes)
- [x] `Contact`: phone → VO compartido; `TimestampableInterface` + `createdAt/updatedAt`; mapping `phone_number` + timestamps
- [x] `Employee`: phone → VO compartido; `hire()` → `register()`; mapping `phone_number` y nullability corregida (`userId`, `deletedAt`, `updatedAt`)
- [x] Casts en `EmployeeResponse`, resolvers de Notification y tests
- [x] Tests de dominio verdes: PhoneNumber (7), Contact (15), Employee (16)
- [x] `User`: `TimestampableInterface` + `createdAt/updatedAt` + mapping `identity_users`; getter `createdAt()` usado por `DetectOrphanUsersCommand`
- [x] Migración `Version20261212120000` (timestamps `identity_users`/`client_contacts` + normalización `employees.phone_number`) aplicada en test
- [x] Suite `Shared` registrada en `phpunit.dist.xml` (CI) y `phpunit.xml` local; el test del VO ahora corre

**Decisiones §16 022 (2026-12-12):** restaurar Employee↔User atómico; mapeo de rol por perfil + `--role-map`; cascada soft delete sync + eventos async; sin purga física (ADR-021 enmendado).
