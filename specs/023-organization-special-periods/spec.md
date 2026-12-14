# Spec: Periodos especiales de empleados (vacaciones, standby y permisos)

**Spec path**: `specs/023-organization-special-periods/spec.md`
**Status**: implemented — fases 1-5 completadas (2026-12-14)
**Owner**: Jael Parrales
**Requirements**: `REQ-ORG-023` (ver `docs/requirements.md`)
**Created**: 2026-12-13
**Updated**: 2026-12-14

---

## 1. Descripción General

Separar en el BC Organization los tres conceptos que hoy comparten `VacationRequest` + `EmployeeSpecialPeriod`:

- **Vacaciones**: periodo planificado de ausencia, con solicitud y aprobación. Afecta `Employee.status` (`ON_VACATION`) mientras está vigente.
- **Standby**: trabajo planificado en feriado/fin de semana. No es una solicitud y **no** cambia `Employee.status`.
- **Permisos especiales**: ausencias puntuales solicitadas por el empleado (médicas, personales, etc.), con workflow de aprobación y sin cambio de `status`.

El modelo actual mezcla vacaciones y standby en `EmployeeSpecialPeriod` (tabla `employee_special_periods`), lo que impide reglas distintas por tipo y deja los permisos sin representación. Este spec separa el modelo en tres aggregates y mantiene `VacationRequest` como workflow de solicitud de vacaciones.

**No-alcance:** no se implementa cálculo de saldo/días acumulados de vacaciones, nómina ni pago de standby, integración con calendario externo, ni adjuntos de evidencia para permisos. Tampoco se toca el ciclo `DeactivateEmployee`/`SoftDeleteEmployee` más allá de los guards de periodos activos.

---

## 2. Business Rules

| ID | Regla | Criterio de aceptación |
|---|---|---|
| BR-01 | Toda persona debe tener `User` (spec 022) antes de registrar periodos; el empleado debe existir y no estar soft-deleted. | Alta con empleado inexistente/eliminado → error de dominio; no se persiste nada |
| BR-02 | **Día completo**: vacaciones, standby y permisos usan `startDate`/`endDate` (fechas, sin horas); `endDate >= startDate`. | Rango inválido → excepción; día único permitido |
| BR-03 | Vacaciones requieren solicitud (`VacationRequest`) y aprobación; al aprobar se crea `VacationPeriod`. | Sin `VacationRequest` aprobada no existe `VacationPeriod` |
| BR-04 | El solicitante no puede aprobar ni rechazar su propia solicitud. | `reviewedBy == requestedBy` → error; aprobación por otro empleado con permiso |
| BR-05 | Standby se agenda directamente por supervisor/RRHH; no genera solicitud ni aprobación. | Action `scheduleStandby` sin estado PENDING |
| BR-06 | Solo perfiles `TECHNICIAN` y `COORDINATOR` pueden tener standby (regla vigente de `ScheduleEmployeeStandby`). | Otro perfil → excepción de dominio |
| BR-07 | `Employee.status = ON_VACATION` solo durante `VacationPeriod` vigente; al terminar/cancelar vuelve a `ACTIVE` si no hay otro periodo vigente. Standby y permisos **no** cambian `status`. | Job diario aplica/revierte; ausencia de vacaciones no altera status |
| BR-08 | No se permiten solapamientos entre periodos del mismo tipo ni entre vacaciones y standby del mismo empleado. Permisos pueden solaparse con vacaciones. | Intento de solapamiento → error de dominio |
| BR-09 | `VacationPeriod`/`StandbyPeriod`: `SCHEDULED → IN_PROGRESS → COMPLETED`; cancelable en `SCHEDULED`/`IN_PROGRESS`. `SpecialPermitRequest`: `PENDING → APPROVED / REJECTED / CANCELLED`. | Transiciones inválidas → excepción |
| BR-10 | Cancelar un periodo vigente que afecte `status` recalcula el estado del empleado. | Cancelación de vacaciones vigentes → `ACTIVE` (o siguiente periodo vigente) |
| BR-11 | Un permiso aprobado no puede editarse: cambios exigen cancelar y crear uno nuevo. | `edit` sobre aprobado → error |
| BR-12 | Todo cambio de estado de periodo publica evento de dominio para Notification; la cascada de `Employee.status` es sync en el handler. | Eventos mapeados en `CrossBcDomainEventHandler` |

---

## 3. Criterios de Aceptación

| Escenario | Given | When | Then |
|---|---|---|---|
| CA-01 | Empleado ACTIVE con `User` | Se aprueba `VacationRequest` válida | Se crea `VacationPeriod` SCHEDULED, se publica `VacationScheduled`; sin cambio de status aún |
| CA-02 | `VacationPeriod` inicia hoy | Corre el job diario | Periodo → IN_PROGRESS y `Employee.status = ON_VACATION` |
| CA-03 | `VacationPeriod` vigente termina | Corre el job diario | Periodo → COMPLETED y empleado vuelve a ACTIVE |
| CA-04 | Empleado con vacaciones vigentes | Se cancela el periodo | Periodo → CANCELLED y empleado vuelve a ACTIVE |
| CA-05 | Empleado TECHNICIAN | Se agenda standby | Se crea `StandbyPeriod`; `Employee.status` no cambia |
| CA-06 | Empleado COORDINATOR | Se agenda standby solapado con vacaciones | Error de solapamiento; no se persiste |
| CA-07 | Empleado solicita permiso | Supervisor con permiso aprueba | `SpecialPermitRequest` → APPROVED; no cambia `status` |
| CA-08 | Supervisor es el mismo empleado solicitante | Intenta aprobar | Error BR-04; solicitud sigue PENDING |
| CA-09 | Solicitud de permiso aprobada | Se intenta editar | Error BR-11 |
| CA-10 | Empleado INACTIVE o soft-deleted | Se registra cualquier periodo | Error BR-01 |

---

## 4. Aggregates

| Aggregate / Entity | Invariantes |
|---|---|
| `VacationRequest` (existente, se mantiene) | Solo PENDING puede aprobarse/rechazarse/cancelarse; `endDate > startDate`; `reviewedBy != requestedBy` |
| `VacationPeriod` | Rango de fechas válido; sin solape con vacaciones/standby; transiciones BR-09; cancelar vigente recalcula status |
| `StandbyPeriod` | Rango válido; perfil TECHNICIAN/COORDINATOR; sin solape; sin cambio de status |
| `SpecialPermitRequest` | Rango válido; workflow PENDING→APPROVED/REJECTED/CANCELLED; inmutable tras aprobación |

**Value Objects:** `VacationPeriodIdValueObject`, `StandbyPeriodIdValueObject`, `SpecialPermitRequestIdValueObject` (todos ULID), `SpecialPermitTypeValueObject` (`medical`, `personal`, `other`), `EmployeeIdValueObject` (existente).
**Enums:** `VacationPeriodStatus`, `StandbyPeriodStatus`, `SpecialPermitRequestStatus`, `SpecialPermitType` (lowercase).

---

## 5. Commands

| Command | Handler | Reglas que aplica |
|---|---|---|
| `CreateVacationRequestCommand` | `CreateVacationRequestHandler` | BR-01, BR-02, BR-03 |
| `ApproveVacationRequestCommand` | `ApproveVacationRequestHandler` | BR-03, BR-04; crea `VacationPeriod` |
| `RejectVacationRequestCommand` | `RejectVacationRequestHandler` | BR-04 |
| `CancelVacationRequestCommand` | `CancelVacationRequestHandler` | BR-09 |
| `ScheduleStandbyPeriodCommand` | `ScheduleStandbyPeriodHandler` | BR-02, BR-05, BR-06, BR-08 |
| `CancelSpecialPeriodCommand` | `CancelSpecialPeriodHandler` | BR-09, BR-10 |
| `CompleteSpecialPeriodCommand` | `CompleteSpecialPeriodHandler` | BR-09, BR-10 |
| `CreateSpecialPermitRequestCommand` | `CreateSpecialPermitRequestHandler` | BR-01, BR-02 |
| `ApproveSpecialPermitRequestCommand` | `ApproveSpecialPermitRequestHandler` | BR-04, BR-09 |
| `RejectSpecialPermitRequestCommand` | `RejectSpecialPermitRequestHandler` | BR-04, BR-09 |
| `CancelSpecialPermitRequestCommand` | `CancelSpecialPermitRequestHandler` | BR-09 |
| `ProcessSpecialPeriodsCommand` (job diario) | `ProcessSpecialPeriodsHandler` | BR-07, BR-09 |

> Los commands actuales `ScheduleEmployeeVacation`, `ScheduleEmployeeStandby`, `EditEmployeeSpecialPeriod` y `CompleteEmployeeSpecialPeriod` se reemplazan por los anteriores; `EditEmployeeSpecialPeriod` desaparece.

---

## 6. Queries

| Query | Handler | Response DTO |
|---|---|---|
| `ListVacationRequestsQuery` / `ListVacationRequestsByEmployeeQuery` | existentes, adaptados | `VacationRequestResponse` |
| `ListEmployeeSpecialPeriodsQuery` | `ListEmployeeSpecialPeriodsHandler` | `SpecialPeriodResponse` (type: `vacation`/`standby`/`permit`) |
| `ListStandbyPeriodsByEmployeeQuery` | `ListStandbyPeriodsByEmployeeHandler` | `StandbyPeriodResponse` |
| `ListSpecialPermitRequestsQuery` | `ListSpecialPermitRequestsHandler` | `SpecialPermitRequestResponse` |

---

## 7. Domain Events

| Event | Se publica cuando | Consumidor |
|---|---|---|
| `VacationRequested` (existente) | Se crea solicitud | Notification |
| `VacationApproved` / `VacationRejected` / `VacationCancelled` (existentes) | Workflow de solicitud | Notification |
| `VacationPeriodStarted` / `VacationPeriodCompleted` / `VacationPeriodCancelled` | Job o cancelación | Notification, Organization status sync |
| `StandbyScheduled` / `StandbyCancelled` | Alta/cancelación de standby | Notification |
| `SpecialPermitRequested` / `SpecialPermitApproved` / `SpecialPermitRejected` / `SpecialPermitCancelled` | Workflow de permiso | Notification |

---

## 8. Cross-BC Interactions

| BC origen | BC destino | Contrato (solo IDs) | Tipo |
|---|---|---|---|
| Organization | Notification | `employeeId`, `periodId`, fechas, estado | async (Messenger) |
| Organization | (interno) | `Employee.status` ON_VACATION | sync en handler/job |

---

## 9. Wiring

| Disparador | Tipo | Caller real |
|---|---|---|
| `POST /organization/employees/{id}/vacation-requests` | Command | `ApiOrganizationController::createVacationRequest` |
| `POST /organization/vacation-requests/{id}/approve` | Command | `ApiOrganizationController::approveVacationRequest` |
| `POST /organization/vacation-requests/{id}/reject` | Command | `ApiOrganizationController::rejectVacationRequest` |
| `POST /organization/vacation-requests/{id}/cancel` | Command | `ApiOrganizationController::cancelVacationRequest` |
| `POST /organization/employees/{id}/standby` | Command | `ApiOrganizationController`, `EmployeeController::scheduleStandby` |
| `POST /organization/employees/{id}/special-permits` | Command | `ApiOrganizationController`, `EmployeeController` |
| `POST /organization/special-permits/{id}/approve|reject|cancel` | Command | `ApiOrganizationController` |
| `POST /organization/employees/{id}/special-periods/{periodId}/cancel` | Command | `ApiOrganizationController`, `EmployeeController::cancelPeriod` |
| `organization:process-special-periods` (cron diario) | Command | `ProcessSpecialPeriodsCommand` |
| `GET /organization/employees/{id}/special-periods` | Query | `ApiOrganizationController::listSpecialPeriods`, `EmployeeController::show` |
| `GET /organization/vacation-requests` | Query | `ApiOrganizationController::listAllVacationRequests` |

> Regla: todo Command/Query/Event debe tener al menos un caller real. Verificar con `composer wiring` y CodeGraph.

---

## 10. API Endpoints

| Método | Ruta | Permiso | Request | Response |
|---|---|---|---|---|
| POST | `/api/v1/organization/employees/{id}/vacation-requests` | `employee.create` | `{startDate,endDate}` | `{data:{id}}` |
| POST | `/api/v1/organization/vacation-requests/{id}/approve` | `employee.update` | `{reviewedBy}` | `{data:{id}}` |
| POST | `/api/v1/organization/vacation-requests/{id}/reject` | `employee.update` | `{reviewedBy,reason}` | `{data:{id}}` |
| POST | `/api/v1/organization/vacation-requests/{id}/cancel` | `employee.update` | `{employeeId}` | `{data:{id}}` |
| POST | `/api/v1/organization/employees/{id}/standby` | `employee.update` | `{startDate,endDate,notes?}` | `{data:{employeeId,type}}` |
| GET | `/api/v1/organization/employees/{id}/standby` | `employee.view` | — | `{data:[...]}` |
| POST | `/api/v1/organization/employees/{id}/special-permits` | `employee.create` | `{type,startDate,endDate,reason,requestedBy?}` | `{data:{id}}` |
| GET | `/api/v1/organization/employees/{id}/special-permits` | `employee.view` | — | `{data:[...]}` |
| POST | `/api/v1/organization/special-permits/{id}/approve` | `employee.update` | `{reviewedBy}` | `{data:{id}}` |
| POST | `/api/v1/organization/special-permits/{id}/reject` | `employee.update` | `{reviewedBy,reason}` | `{data:{id}}` |
| POST | `/api/v1/organization/special-permits/{id}/cancel` | `employee.update` | `{}` | `{data:{id}}` |
| GET | `/api/v1/organization/employees/{id}/special-periods` | `employee.view` | — | `{data:[...]}` |
| POST | `/api/v1/organization/employees/{id}/special-periods/{periodId}/cancel` | `employee.update` | `{type,cancelledBy?}` | `{data:{id,status}}` |
| POST | `/api/v1/organization/employees/{id}/special-periods/{periodId}/complete` | `employee.update` | `{type,completedBy?}` | `{data:{id,status}}` |

> **Permisos:** se reutilizan los gates existentes `employee.create` / `employee.view` / `employee.update` (no se crearon permisos `organization.*` nuevos; requiere decisión de Identity si se desean granularizar).

---

## 11. Console Commands

| Comando | Propósito | Caller |
|---|---|---|
| `organization:process-special-periods` | Iniciar/completar periodos vencidos y sincronizar `Employee.status` | cron diario |

---

## 12. Migraciones y datos

- Nuevas tablas: `vacation_periods`, `standby_periods`, `special_permit_requests` con prefijo nada (Organization no usa prefijo).
- Backfill: convertir filas de `employee_special_periods` (`type=vacation|standby`) a las nuevas tablas preservando `id`, fechas, estado y notas; los IDs existentes se reutilizan para no romper referencias. Lo hace `Version20261213100000`.
- Eliminar `employee_special_periods` (y el código `EmployeeSpecialPeriod*`) con guardas. El drop vive en la migración separada `Version20261214100000` para no tocar la migración de backfill ya aplicada.
- Índices: `(employee_id, start_date, end_date)` en las tres tablas; unicidad lógica de solapamiento se valida en Domain (no constraint de DB).

---

## 13. Estado de implementación

| Fase | Alcance | Estado |
|---|---|---|
| 1 | Dominio: `VacationPeriod`, `StandbyPeriod`, `SpecialPermitRequest`, enums, VOs, excepciones y repositorios | Completado (2026-12-13) |
| 2 | Application: commands/handlers/queries y job diario (`organization:process-special-periods`) | Completado (2026-12-14) |
| 3 | Migraciones `Version20261213100000` (tablas + backfill) y `Version20261214100000` (drop legacy) | Completado (2026-12-14) |
| 4 | UI/API: `EmployeeController`, `employee/show.html.twig`, `ApiOrganizationController`, notificaciones de eventos | Completado (2026-12-14) |
| 5 | Tests, limpieza de legado `EmployeeSpecialPeriod*` y gates (2291 tests / 6501 assertions verdes) | Completado (2026-12-14) |

---

## 14. Preguntas abiertas / pendientes

| # | Pregunta / pendiente | Dueño | Estado |
|---|---|---|---|
| 1 | ¿Se permite editar un `VacationPeriod` ya aprobado/programado? | Jael Parrales | abierta (propuesta: no; cancelar y recrear) |
| 2 | ¿Los permisos descuentan de algún saldo o son independientes? | Jael Parrales | abierta (propuesta: independientes en 023) |
| 3 | ¿El job diario debe correr por zona horaria del empleado o una sola hora global? | Jael Parrales | abierta (propuesta: una hora global, `America/Guayaquil`) |
