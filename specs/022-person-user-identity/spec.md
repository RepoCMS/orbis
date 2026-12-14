# Spec: Identidad 1:1 Persona ↔ User

**Spec path**: `specs/022-person-user-identity/spec.md`
**Status**: en implementación — Fase 2 completada (2026-12-13), Fases 3-6 pendientes
**Owner**: negocio Orbis (aprobación pendiente)
**Requirements**: `REQ-IDENTITY-001`, `REQ-ORGANIZATION-001`, `REQ-CLIENT-001`
**Created**: 2026-12-12
**Updated**: 2026-12-13

---

## 1. Descripción General

Unificar la identidad del sistema para que **todo acceso (`User`) nazca y viva junto a una persona** (`Employee` o `Contact`) en una relación **1:1 obligatoria e inmutable**. Hoy existen caminos que crean Users huérfanos, vinculan/desvinculan manualmente y duplican fechas laborales entre `Employee` y `EmploymentPeriod`.

**Objetivo:** eliminar los estados intermedios (sin User, con User cambiado, con fechas duplicadas) y dejar una sola fuente de verdad:

- `Employee` y `Contact` **siempre** tienen `userId`.
- El `User` **nunca** se reasigna a otra persona.
- `EmploymentPeriod` es la única fuente de periodos laborales.
- No hay borrado físico; el archivado es soft delete y el hard delete queda auditado en DB.

**No-alcance:**
- No se rediseña autenticación JWT, MFA ni recuperación de contraseña.
- No se implementa portal móvil.
- No se cambia la matriz de roles/permisos; solo se define cómo se asigna el rol al crear el acceso.
- No se implementa UI nueva de administración de Users (se retira la existente).

---

## 2. Reglas de Negocio

| ID | Regla | Criterio de aceptación |
|---|---|---|
| BR-01 | **1:1 obligatorio**: todo `Employee`/`Contact` tiene exactamente un `User`; todo `User` pertenece a exactamente una persona. | No existen filas con `user_id NULL` ni Users sin persona; unicidad por `user_id` en cada tabla. |
| BR-02 | **Inmutabilidad**: un `User` no se vincula, desvincula ni reasigna. | No existen comandos/endpoints `link`/`unlink`; el `userId` no cambia tras el alta. |
| BR-03 | **Alta atómica**: el `User` se crea en la misma transacción que la persona. Si falla una parte, no queda ninguna. | Test de rollback: error al guardar `Employee` no deja `User`. |
| BR-04 | **Sin huérfanos**: no se puede crear un `User` por fuera del alta de persona. | Se eliminan `POST /identity/users`, import de Users y seeds que crean Users sueltos. |
| BR-05 | **Periodos laborales**: `EmploymentPeriod` es la única fuente; `Employee` no guarda `hiredAt/terminatedAt`. | El esquema no tiene esas columnas; los reportes usan `org_employment_periods`. |
| BR-06 | **Un periodo ACTIVE**: un empleado tiene como máximo un `EmploymentPeriod` ACTIVE. | Índice único en DB; reactivar crea un periodo nuevo. |
| BR-07 | **Cascada de estado**: desactivar/archivar un `Employee`/`Contact` desactiva/archiva su `User`; reactivar lo reactiva si el `User` no está archivado. | Eventos/handlers existentes ajustados; test de cascada. |
| BR-08 | **Solo soft delete**: no se borra físicamente; el hard delete se audita en `audit_hard_deletes`. | No hay `DELETE` de dominio; triggers registran cualquier borrado físico. |
| BR-09 | **Teléfono**: formato `09` + 8 dígitos (10 en total) en un VO compartido. | `PhoneNumberValueObject` valida y normaliza; type DBAL `phone_number`. |
| BR-10 | **Rol ≠ perfil**: el `Role` autoriza acciones; `EmployeeProfile` describe el perfil operativo y condiciona scoping, no permisos. | `#[IsGranted]` nunca consulta `profile`; ver `docs/roles-permissions.md`. |
| BR-11 | **Validación en VOs**: formato de campos vive en Value Objects; la entidad solo valida invariantes de negocio. | `Employee::register()` no valida nombres/teléfono/email con `assert*`; lo hacen los VOs. |
| BR-12 | **Backfill de legados**: antes de imponer `NOT NULL` se auto-provisionan Users faltantes con rol explícito. | Comando `identity:provision-missing-access` + guard en migración. |
| BR-13 | **Auditoría de borrado**: toda eliminación física queda registrada con tabla, id, fecha, actor y snapshot. | Tabla + triggers; script `bin/sql/audit-hard-deletes.sql`. |

---

## 3. Criterios de Aceptación

| Escenario | Given | When | Then |
|---|---|---|---|
| CA-01 | Datos válidos de empleado | `CreateEmployee` | Se crea `User` + `Employee` + `EmploymentPeriod` ACTIVE en una transacción |
| CA-02 | Falla el guardado del empleado | `CreateEmployee` | No queda `User` ni periodo; se hace rollback |
| CA-03 | Datos válidos de contacto | `AddContact` | Se crea `User` con rol `client_portal` + `Contact` vinculado |
| CA-04 | Empleado ACTIVE | `DeactivateEmployee` | Empleado INACTIVE, periodo cerrado, User INACTIVE |
| CA-05 | Empleado INACTIVE con User INACTIVE | `ReactivateEmployee` | Empleado ACTIVE, nuevo periodo ACTIVE, User ACTIVE |
| CA-06 | Empleado INACTIVE sin blockers | `SoftDeleteEmployee` | `deletedAt` marcado, User soft-deleted, vínculo conservado |
| CA-07 | Contacto ACTIVE | `DeactivateContact` | Contacto INACTIVE y User INACTIVE |
| CA-08 | Contacto INACTIVE | `SoftDeleteContact` | `deletedAt` en Contact y en su User (misma transacción) |
| CA-09 | Empleado/Contacto existente | Intento de link/unlink/reasignar User | No existe endpoint/comando; el `userId` no cambia |
| CA-10 | Empleado legacy con `user_id NULL` | `identity:provision-missing-access --dry-run` | Lista candidatos y credenciales sin escribir |
| CA-11 | Empleado legacy sin User | `identity:provision-missing-access` | Crea User con rol indicado y lo vincula |
| CA-12 | Migración a `NOT NULL` con huérfanos | `doctrine:migrations:migrate` | Aborta con mensaje claro indicando el comando de backfill |
| CA-13 | Empleado ACTIVE | `SoftDeleteEmployee` | Error de dominio; no modifica nada |
| CA-14 | Empleado con tickets abiertos | `DeactivateEmployee`/`SoftDeleteEmployee` | `TerminationBlockedException`; no modifica nada |
| CA-15 | Usuario sin permiso `employee.hard_delete` | Purga física | 403; solo `super_admin` puede |
| CA-16 | Borrado físico accidental | Cualquier tabla con `deleted_at` | Trigger inserta fila en `audit_hard_deletes` |
| CA-17 | Empleado `technician` | Consulta de stock/movimientos | Scope resolvers siguen limitando a su mochila |
| CA-18 | Empleado `administrative` | Consulta de stock | Scope resolvers no lo tratan como técnico |

---

## 4. Aggregates

| Aggregate / Entity | Invariantes |
|---|---|
| `User` (Identity) | 1:1 con una persona; `roleId` obligatorio; estado ACTIVE/INACTIVE/UNVERIFIED; soft delete |
| `Employee` (Organization) | `userId` obligatorio; identificación/email únicos; profile solo descriptivo; no guarda fechas laborales |
| `Contact` (Client) | `clientId` y `userId` obligatorios; email/teléfono válidos; soft delete |
| `EmploymentPeriod` (Organization) | Un solo ACTIVE por empleado; `endedAt >= startedAt`; cierre irreversible salvo nuevo periodo |
| `Role` / `Permission` (Identity) | Rol agrupa permisos; el rol del User se asigna al crear el acceso |

**Value Objects:** `UserIdValueObject`, `EmployeeIdValueObject`, `ContactIdValueObject`, `PhoneNumberValueObject` (Shared), `EmployeeEmailValueObject`, `ContactEmailValueObject`, `EmployeeIdentificationNumberValueObject`, `EmploymentPeriodIdValueObject`, `RoleIdValueObject`.
**Enums:** `UserStatus`, `EmployeeStatus`, `EmployeeProfile`, `ContactStatus`, `EmploymentPeriodStatus`, `RoleStatus`.

---

## 5. Commands

| Command | Handler | Reglas que aplica |
|---|---|---|
| `CreateEmployeeCommand` | `CreateEmployeeHandler` | BR-01..04, BR-13 |
| `UpdateEmployeeCommand` | `UpdateEmployeeHandler` | BR-11 |
| `DeactivateEmployeeCommand` | `DeactivateEmployeeHandler` | BR-05, BR-07 |
| `ReactivateEmployeeCommand` | `ReactivateEmployeeHandler` | BR-05, BR-06, BR-07 |
| `SoftDeleteEmployeeCommand` | `SoftDeleteEmployeeHandler` | BR-07, BR-08 |
| `RestoreEmployeeCommand` (target) | `RestoreEmployeeHandler` | BR-08 |
| `AddContactCommand` | `AddContactHandler` | BR-01..04 |
| `DeactivateContactCommand` | `DeactivateContactHandler` | BR-07 |
| `ReactivateContactCommand` | `ReactivateContactHandler` | BR-07 |
| `SoftDeleteContactCommand` | `SoftDeleteContactHandler` | BR-07, BR-08 |
| `RegisterUserCommand` (interno) | `RegisterUserHandler` | BR-01..03; solo se invoca desde alta de persona |
| `RegisterUserWithPasswordCommand` (interno) | `RegisterUserWithPasswordHandler` | BR-01..03 |

**Se eliminan:** `LinkUserToEmployee`, `UnlinkUserFromEmployee`, `ProvisionEmployeeAccess`, `LinkUserToContact`, `UnlinkUserFromContact`, `ProvisionContactAccess`, `InviteContactToPortal`, `ImportUsers`.

---

## 6. Queries

| Query | Handler | Response DTO |
|---|---|---|
| `FindEmployeeByIdQuery` | `FindEmployeeByIdHandler` | `EmployeeResponse` |
| `ListEmployeesQuery` | `ListEmployeesHandler` | `ListEmployeesResult` |
| `ListEmployeesViewQuery` | `ListEmployeesViewHandler` | vista con usernames |
| `GetOrganizationDashboardQuery` | `GetOrganizationDashboardHandler` | KPIs (antigüedad desde periodos) |
| `FindContactByIdQuery` | `FindContactByIdHandler` | `ContactResponse` |
| `ListContactsByClientQuery` | `ListContactsByClientHandler` | `ContactResponse[]` |
| `ListUsersQuery` | `ListUsersHandler` | `UserResponse[]` (solo lectura/admin) |

---

## 7. Domain Events

| Event | Se publica cuando | Consumidor |
|---|---|---|
| `EmployeeCreated` | Alta de empleado + User | Inventory (mochila), Notification |
| `EmployeeDeactivated` | Baja operativa | Identity cascade, Expense, Notification |
| `EmployeeReactivated` | Reactivación | Identity cascade, Notification |
| `EmployeeDeleted` | Archivo lógico | Identity cascade, Notification |
| `EmployeeRestored` (target) | Restauración | Notification |
| `ContactCreated` | Alta de contacto + User | Notification |
| `ContactDeactivated` | Baja de contacto | Identity cascade, Notification |
| `ContactReactivated` | Reactivación | Identity cascade, Notification |
| `ContactDeleted` (target) | Archivo lógico | Identity cascade, Notification |

> La cascada persona→User puede ser async (Messenger) para eventos; el soft delete de Contact puede resolverse en la misma transacción si se requiere consistencia inmediata.

---

## 8. Cross-BC Interactions

| BC origen | BC destino | Contrato (solo IDs) | Tipo |
|---|---|---|---|
| Organization | Identity | `userId`, `roleId` | sync (alta) / async (cascada) |
| Client | Identity | `userId`, `roleId` | sync (alta) / async (cascada) |
| Organization | Inventory | `employeeId`, `profile` | async (evento) |
| Organization | Expense | `employeeId` | async (evento) |
| Organization | Support | `employeeId` | async (evento) |
| Organization/Client | Notification | `employeeId`/`contactId`, `userId` | async |
| Expense | Organization | `employeeId` (resolver) | sync (lectura) |

---

## 9. Wiring

| Disparador | Tipo | Caller real |
|---|---|---|
| `POST /employees` (web/API) | Command | `EmployeeController::create`, `ApiOrganizationController::createEmployee` |
| `POST /contacts` (web/API) | Command | `ContactController::create`, `ApiClientContactController::create` |
| `POST /employees/{id}/deactivate` | Command | `EmployeeController::deactivate`, `ApiOrganizationController::deactivateEmployee` |
| `POST /employees/{id}/reactivate` | Command | `EmployeeController::reactivate`, `ApiOrganizationController::reactivateEmployee` |
| `DELETE /employees/{id}` | Command | `EmployeeController::delete`, `ApiOrganizationController::deleteEmployee` |
| `POST /contacts/{id}/deactivate` | Command | `ContactController`, `ApiClientContactController` |
| `DELETE /contacts/{id}` | Command | `ContactController`, `ApiClientContactController` |
| `identity:provision-missing-access` | Command | CLI (operador) — Fase 3 |
| `app:audit:install-triggers` | Command | CLI (deploy) |
| `EmployeeCreated` | Event | `AutoCreateBackpackHandler`, `CrossBcDomainEventHandler` |
| `EmployeeDeactivated` | Event | `EmployeeStatusCascadeHandler`, `EmployeeDeactivatedHandler`, `CrossBcDomainEventHandler` |
| `EmployeeDeleted` | Event | `EmployeeStatusCascadeHandler`, `CrossBcDomainEventHandler` |
| `EmployeeReactivated` | Event | `EmployeeStatusCascadeHandler`, `CrossBcDomainEventHandler` |
| `ContactDeactivated` | Event | `ContactStatusCascadeHandler`, `CrossBcDomainEventHandler` |
| `ContactReactivated` | Event | `ContactStatusCascadeHandler`, `CrossBcDomainEventHandler` |

> Fase 2 (2026-12-12): wiring de alta atómica y cascada de estado implementado; `identity:provision-missing-access` y los eventos de restauración quedan para Fase 3.

> Regla: todo Command/Query/Event debe tener al menos un caller real. Verificar con `composer wiring`.

---

## 10. API Endpoints

| Método | Ruta | Permiso | Request | Response |
|---|---|---|---|---|
| POST | `/api/v1/organization/employees` | `employee.create` | identificación, nombres, email, teléfono, profile, **username, password, roleId** | `EmployeeResponse` |
| PATCH | `/api/v1/organization/employees/{id}` | `employee.update` | datos editables | `EmployeeResponse` |
| POST | `/api/v1/organization/employees/{id}/terminate` | `employee.manage` | — | 204 |
| POST | `/api/v1/organization/employees/{id}/reactivate` | `employee.update` | — | 204 |
| DELETE | `/api/v1/organization/employees/{id}` | `employee.delete` | — | 204 (soft delete) |
| POST | `/api/v1/client/contacts` | `contact.create` | nombres, email, teléfono, role, **username, password** | `ContactResponse` |
| POST | `/api/v1/client/contacts/{id}/deactivate` | `contact.update` | — | 204 |
| POST | `/api/v1/client/contacts/{id}/reactivate` | `contact.update` | — | 204 |
| DELETE | `/api/v1/client/contacts/{id}` | `contact.delete` | — | 204 (soft delete) |
| ~~POST~~ | ~~`/api/v1/identity/users`~~ | — | **se elimina** | — |

---

## 11. Console Commands

| Comando | Propósito | Caller |
|---|---|---|
| `identity:provision-missing-access` | Crea Users faltantes para Employees/Contacts legacy; `--dry-run`, `--role-map` | operador en deploy |
| `app:audit:install-triggers` | Instala triggers de auditoría de hard delete | operador en deploy |
| `app:roles:seed` | Asegura roles base | deploy |
| `app:permissions:seed` | Asegura permisos base | deploy |

---

## 12. Migraciones y datos

| # | Migración | Contenido | Riesgo |
|---|---|---|---|
| M1 | Backfill periodos | Copia `hired_at/terminated_at` a `org_employment_periods`; luego `DROP COLUMN` | Destructivo: backup previo |
| M2 | `user_id NOT NULL` | Guard si hay huérfanos; `NOT NULL` + unique en `employees`/`client_contacts` | Requiere backfill previo |
| M3 | Timestamps y `linked_employee_id` | `identity_users`/`client_contacts` + `created_at/updated_at`; drop `linked_employee_id` | Bajo |
| M4 | Auditoría | `audit_hard_deletes` + triggers | Requiere privilegio `TRIGGER` |

**Orden de despliegue:** roles → código M1 → `provision-missing-access` → M2/M3 → triggers → caché.

> **Adelanto Fase 1 (2026-12-12):** `migrations/Version20261212120000.php` agrega `created_at/updated_at` a `identity_users` y `client_contacts` (guardas de esquema) y normaliza `employees.phone_number` a `VARCHAR(10)`. La parte de `linked_employee_id` queda para Fase 2.

---

## 13. Validación: VOs vs entidad

| Nivel | Dónde | Qué valida |
|---|---|---|
| Campo | Value Object | formato, longitud, normalización (email, teléfono, nombres, identificación) |
| Entidad | Constructor/factory | invariantes de negocio (estado, relación, unicidad conceptual) |
| Aplicación | Handler | existencia de referencias cross-BC, transacción, guards |
| Infraestructura | Repositorio/DB | constraints, unique, foreign keys |

`Employee::register()` no usa `assertValidName/assertPhoneNumber`: recibe VOs ya validados. Las reglas de estado (por ejemplo, no archivar un empleado ACTIVE) viven en la entidad/handler.

---

## 14. Rol vs perfil

- `Role` + `Permission` (Identity): autorizan acciones (`#[IsGranted]`).
- `EmployeeProfile` (Organization): describe el perfil operativo y condiciona scoping (mochila, transferencias, repuestos), **no** concede permisos.
- Al crear el acceso se elige el rol por separado; no se deriva del profile.

Ver `docs/roles-permissions.md` § "Rol vs perfil de empleado".

---

## 15. Fases de implementación

| Fase | Alcance | Estado |
|---|---|---|
| 1 | Shared VO teléfono + timestamps; reparar `Employee`/`Contact`/`User` | Completado (2026-12-12) |
| 2 | Alta atómica Persona+User; retirar link/unlink/provision/invite/creación directa | Completado (2026-12-12) |
| 3 | Periodos + cascada + backfill | Pendiente |
| 4 | Migraciones y auditoría | Pendiente |
| 5 | Rutas `Presentation/Http/Api|Web` | Pendiente |
| 6 | ADRs, docs, tests y gates | Pendiente |

---

## 16. Decisiones (antes preguntas abiertas)

| # | Pregunta | Decisión (2026-12-12) |
|---|---|---|
| 1 | ¿Restaurar un `Employee` soft-deleted restaura también su `User`? | Sí, en la misma transacción (atómico). |
| 2 | ¿Rol por defecto para legados o mapeo obligatorio por perfil? | Mapeo por perfil: `technician→tecnico`, `coordinator→supervisor_tecnico`, `administrative→coordinador`, `Contact→client_portal`; override con `--role-map`. |
| 3 | ¿La cascada persona→User es async o sync para soft delete? | Sync en la misma transacción; eventos y notificaciones async por Messenger. |
| 4 | ¿Se permite purga física por API o solo CLI? | No hay purga física de dominio: solo soft delete + triggers de auditoría de hard delete. ADR-021 se enmienda. |

---

## 17. Cambios respecto al modelo anterior (a analizar)

| Tema | Antes | Después |
|---|---|---|
| Alta | `Employee` sin User + link posterior | Persona + User en una transacción |
| Relación | `link/unlink`, `linked_employee_id` | 1:1 inmutable, sin link inverso |
| Fechas | `hiredAt/terminatedAt` en Employee | `EmploymentPeriod` |
| Contacto | User opcional | User obligatorio |
| Invitación | `InviteContactToPortal` | Alta directa con credenciales |
| Borrado | Soft delete + purga física sin auditoría | Soft delete + auditoría de hard delete |
| Teléfono | VO de Client | VO compartido en Shared |
| Rutas | controladores mixtos | `Presentation/Http/Api|Web` |
