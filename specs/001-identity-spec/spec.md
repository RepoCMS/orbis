# Feature Specification: Identity & Access Management

**Feature Branch**: `001-identity-spec`

**Created**: 2026-06-17

**Status**: implemented (base ~85%; G-01,G-04,G-05,G-08,G-09,G-10,G-11 abiertos; revisado 2026-10-27)

---

## 1. Descripción General

El Bounded Context **Identity** gestiona todo lo relacionado con autenticación, autorización, y gestión de usuarios del sistema. Es el punto de entrada para cualquier interacción con Orbis.

Responsabilidades:
- Registro y ciclo de vida de usuarios
- Autenticación (JWT API + sesión web con form login)
- Autorización RBAC (Roles + Permisos)
- Autenticación Multifactor (MFA/TOTP)
- Gestión de tokens (JWT, refresh tokens, tokens de verificación)
- Bloqueo de cuentas por intentos fallidos
- Auditoría de eventos de seguridad
- Vinculación con empleados (Organization BC) y contactos (Client BC)
- Integración con autenticación Symfony Security

---

## 2. Business Rules

| # | Regla | Descripción |
|---|-------|-------------|
| ID‑01 | **Username único** | No pueden existir dos usuarios con el mismo username. Case-insensitive. |
| ID‑02 | **Password policy** | Mínimo 8 caracteres, al menos 1 mayúscula, 1 minúscula, 1 dígito, 1 carácter especial. |
| ID‑03 | **Hash seguro** | Passwords siempre hasheadas con bcrypt (cost por defecto de Symfony; no se configura cost explícito). Nunca almacenadas en texto plano. |
| ID‑04 | **Ciclo de vida de usuario** | UNVERIFIED → ACTIVE → INACTIVE (+ soft-delete opcional). Solo ACTIVE puede autenticarse. |
| ID‑05 | **Lock por intentos fallidos** | 5 intentos fallidos → locked por 15 minutos. Se desbloquea automáticamente o por admin. |
| ID‑06 | **Estado del rol** | Solo roles ACTIVE pueden asignarse a usuarios. Desactivar un rol afecta a todos sus usuarios. |
| ID‑07 | **Permisos granularizados** | Formato `recurso.accion` (ej. `user.create`, `role.delete`). Votado via `PermissionVoter`. |
| ID‑08 | **MFA opcional** | TOTP (RFC 6238) con códigos de respaldo. Configurable por usuario. |
| ID‑09 | **Refresh token rotation** | Cada refresh invalida el token anterior y emite uno nuevo. Expiración 30 días. |
| ID‑10 | **Vinculación cross-BC** | Un usuario puede estar vinculado a un Employee (Org BC) o un Contact (Client BC), pero no a ambos. |
| ID‑11 | **UserToken expiración** | Activation tokens expiran en 48h, password reset en 1h, unlock en 1h. |
| ID‑12 | **Auditoría** | Todos los eventos de autenticación se registran en AuthLog (append-only). |
| ID‑13 | **Forgot-password no enumerativo** | No revelar si el email existe. Capturar `EmailNotFoundException | DomainException` (no `\Throwable`). |
| ID‑14 | **Security version** | `security_version` incrementa en deactivate, changePassword, assignRole. Invalida sesiones activas vía `EquatableInterface`. |

---

## 3. Aggregates

### 3.1 User (Aggregate Root)

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | `UserIdValueObject` (ULID) | Identificador único |
| `username` | `UsernameValueObject` | 5-15 chars, `[a-z0-9._-]+` |
| `password` | `HashedPasswordValueObject` | Hash bcrypt |
| `roleId` | `RoleIdValueObject` | Rol asignado |
| `status` | `UserStatus` | UNVERIFIED / ACTIVE / INACTIVE |
| `failedLoginAttempts` | `int` | Contador de intentos fallidos |
| `lockedUntil` | `?DateTimeImmutable` | Bloqueo temporal |
| `securityVersion` | `int` | Versión de seguridad |
| `deletedAt` | `?DateTimeImmutable` | Soft delete |

**Factory methods:**
- `User::register(id, username, password, roleId): self`

**State transitions:**
- `activate()` → UNVERIFIED → ACTIVE
- `deactivate()` → ACTIVE → INACTIVE
- `reactivate()` → INACTIVE → ACTIVE
- `softDelete()` → setea `deletedAt`
- `recordFailedLogin()` → incrementa contador, lockea si = 5
- `unlock()` → resetea contador y `lockedUntil`

**Reglas:**
- Solo `ACTIVE` puede autenticarse
- `isLocked()` chequear `lockedUntil > now()`
- `changePassword()` requiere estado ACTIVE

### 3.2 Role (Aggregate Root)

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | `RoleIdValueObject` (ULID) | Identificador único |
| `name` | `RoleNameValueObject` | 2-50 chars |
| `slug` | `RoleSlugValueObject` | Slug único persistido |
| `status` | `RoleStatus` | ACTIVE / INACTIVE |
| `permissionIds` | `PermissionIdValueObject[]` | Permisos asignados |

**Factory methods:**
- `Role::create(id, name, slug, permissionIds): self`

**State transitions:**
- `activate()`, `deactivate()`
- `assignPermission()`, `revokePermission()`

### 3.3 Permission (Entity — catálogo)

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | `PermissionIdValueObject` (ULID) | Identificador único |
| `key` | `PermissionKeyValueObject` | `recurso.accion` |
| `description` | `string` | Descripción legible |

### 3.4 UserToken (Entity — temporales)

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | `UserTokenIdValueObject` (ULID) | Identificador único |
| `userId` | `UserIdValueObject` | Usuario asociado |
| `type` | `UserTokenType` | ACTIVATION / PASSWORD_RESET / ACCOUNT_UNLOCK |
| `tokenHash` | `TokenHashValueObject` | SHA-256 del token plano |
| `expiresAt` | `DateTimeImmutable` | Fecha de expiración |

### 3.5 RefreshToken (Entity)

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | `RefreshTokenIdValueObject` (ULID) | Identificador único |
| `userId` | `UserIdValueObject` | Usuario asociado |
| `tokenHash` | `string` | SHA-256 hash |
| `expiresAt` | `DateTimeImmutable` | 30 días |
| `revokedAt` | `?DateTimeImmutable` | Revocación |

### 3.6 UserMfaConfig (Entity)

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | `UserMfaConfigIdValueObject` (ULID) | Identificador único |
| `userId` | `UserIdValueObject` | Usuario asociado |
| `secret` | `string` | Secreto TOTP |
| `isEnabled` | `bool` | Habilitado/deshabilitado |
| `confirmedAt` | `?DateTimeImmutable` | Confirmación |

### 3.7 UserMfaBackupCode (Entity)

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | `UserMfaBackupCodeIdValueObject` (ULID) | Identificador único |
| `userId` | `UserIdValueObject` | Usuario asociado |
| `code` | `string` | Código one-time |
| `usedAt` | `?DateTimeImmutable` | Consumo |
| `createdAt` | `DateTimeImmutable` | Alta |

### 3.8 AuthLog (Entity — append-only)

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | `AuthLogIdValueObject` (ULID) | Identificador único |
| `userId` | `UserIdValueObject` | Usuario asociado |
| `event` | `AuthEvent` | Tipo de evento |
| `ipAddress` | `string` | Dirección IP |
| `userAgent` | `string` | User agent |
| `occurredAt` | `DateTimeImmutable` | Timestamp |

---

## 4. Commands

| ID | Command | Handler | Disparado desde |
|----|---------|---------|-----------------|
| C‑01 | `RegisterUser` | Crea usuario, hashea password, asigna rol, publica `UserRegistered` | API `ApiIdentityUserController::POST` |
| C‑02 | `VerifyUserByToken` | Consume token de activación, activa usuario | Web `VerificationController::verify` |
| C‑03 | `GenerateActivationToken` | Genera token + envía email activación | Web `UserController::resendVerification()` |
| C‑04 | `ChangePassword` | Valida estado, hashea, actualiza, incrementa security_version | Web `UserController::edit()`, API `ApiIdentityUserController::changePassword()` |
| C‑05 | `AssignRoleToUser` | Valida rol existe, asigna, incrementa security_version | Web `UserController::edit()`, API `ApiIdentityUserController::update()` |
| C‑06 | `DeactivateUser` | Desactiva, incrementa security_version | Web `UserController::deactivate()`, API `ApiIdentityUserController::deactivate()` |
| C‑07 | `ActivateUser` | Activa UNVERIFIED → ACTIVE (sin token) | Web `UserController::activate()`, API `ApiIdentityUserController::activateUser()` |
| C‑08 | `ReactivateUser` | Reactiva INACTIVE → ACTIVE | Web `UserController::reactivate()` |
| C‑09 | `SoftDeleteUser` | Soft delete (set deletedAt) | Web `UserController::delete()`, API `ApiIdentityUserController::delete()` |
| C‑10 | `UnlockUser` | Resetea lockedUntil + failed attempts | Web `UserController::unlock()`, API `ApiIdentityUserController::unlock()` |
| C‑11 | `RecordFailedLogin` | Incrementa contador, lockea si aplica | `JwtApiController` + `LoginFailureSubscriber` |
| C‑12 | `CreateRole` | Crea rol con permisos | API + Web controllers |
| C‑13 | `RenameRole` | Renombra rol | API + Web controllers |
| C‑14 | `ActivateRole` | Activa rol | API + Web controllers |
| C‑15 | `DeactivateRole` | Desactiva rol | API + Web controllers |
| C‑16 | `DeleteRole` | Elimina rol (solo si no tiene usuarios) | API + Web controllers |
| C‑17 | `SyncRolePermissions` | Sincroniza todos los permisos de un rol | Web `RoleController::syncPermissions()`, API `ApiIdentityRoleController::syncPermissions()` |
| C‑18 | `DefinePermission` | Define nuevo permiso (único) | Console `SeedPermissionsCommand` |
| C‑19 | `RequestPasswordReset` | Resuelve email → genera token → envía email | API `POST /auth/forgot-password` |
| C‑20 | `ResetPassword` | Consume token → cambia password → publica evento | API `POST /auth/reset-password` |
| C‑21 | `StoreRefreshToken` | Persiste refresh token | `JwtApiController::login/refresh` |
| C‑22 | `RevokeRefreshToken` | Revoca refresh token | `JwtApiController::refresh()` |
| C‑23 | `DisableUserMfa` | Deshabilita MFA (admin) | API `ApiIdentityUserController::disableMfa()` |
| C‑24 | `RevokeMfa` | Revoca MFA + backup codes | API `ApiIdentityUserController::revokeMfa()` |
| C‑25 | `InviteContactToPortal` | Crea usuario para contacto, envía activación | API `ApiIdentityUserController::inviteContact()` |
| C‑26 | `AssignPermissionToRole` | Asigna un permiso existente a un rol | Console `app:inventory:assign-permissions` |
| C‑27 | `ChangePermissionDescription` | Actualiza la descripción de un permiso | API `PATCH /identity/permissions/{id}` |
| C‑28 | `ChangeUsername` | Cambia el username validando unicidad | Web `UserController::edit`, API `PATCH /identity/users/{id}` |
| C‑29 | `GenerateBackupCodes` | Genera códigos de respaldo MFA | Web `MfaController::setupConfirm()` |
| C‑30 | `ImportUsers` | Importa usuarios desde CSV | Console `identity:import:users` |
| C‑31 | `RevokePermissionFromRole` | Revoca un permiso de un rol | Web `RoleController::revokePermission`, API `DELETE /identity/roles/{roleId}/permissions/{permissionId}` |
| C‑32 | `VerifyUser` | Activa un usuario UNVERIFIED desde admin | Web `UserController::verify()`, API `ApiIdentityUserController::activate()` |

---

## 5. Queries

| ID | Query | Handler | Response |
|----|-------|---------|----------|
| Q‑01 | `ListUsers` | Paginación vía repositorio | `ListUsersResult{items[], total, page, limit}` |
| Q‑02 | `FindUserById` | Busca por ULID | `UserResponse` |
| Q‑03 | `FindUserByUsername` | Busca por username | `UserResponse` |
| Q‑04 | `ListRoles` | Lista todos los roles activos | `RoleResponse[]` |
| Q‑05 | `FindRoleById` | Busca por ULID | `RoleResponse` |
| Q‑06 | `FindRoleByName` | Busca por nombre | `RoleResponse` |
| Q‑07 | `ListPermissions` | Lista todos los permisos | `PermissionResponse[]` |
| Q‑08 | `FindPermissionById` | Busca por ULID | `PermissionResponse` |
| Q‑09 | `FindPermissionByKey` | Busca por key | `PermissionResponse` |
| Q‑10 | `ListAuthLog` | Paginación con filtros (userId, fechas) | `ListAuthLogResult{items[], total, page, limit}` |
| Q‑11 | `IdentityDashboardMetrics` | KPIs de seguridad (DBAL) | `IdentityDashboardMetrics` DTO |
| Q‑12 | `FindPermissionsByIds` | Busca permisos por lista de ULIDs | `PermissionResponse[]` (sin caller de producción; baseline de wiring) |
| Q‑13 | `FindRoleBySlug` | Busca rol por slug estable | `RoleResponse` (sin caller de producción; baseline de wiring) |

---

## 6. Domain Events

| Evento | Disparado por | Suscriptores |
|--------|---------------|-------------|
| `UserRegistered` | C‑01 RegisterUser | — |
| `UserAccountActivated` | C‑02 VerifyUserByToken / C‑07 ActivateUser | — |
| `UserLoggedIn` | Login exitoso | — |
| `UserUnlocked` | C‑10 UnlockUser | — |
| `PasswordChanged` | C‑04 ChangePassword | — |
| `PasswordResetRequested` | C‑19 RequestPasswordReset | — |
| `PasswordResetCompleted` | C‑20 ResetPassword | — |
| `RoleCreated` | C‑12 CreateRole | — |
| `RoleDeleted` | C‑16 DeleteRole | — |
| `RolePermissionsUpdated` | C‑17 SyncRolePermissions | — |
| `MfaSetupCompleted` | Confirmación MFA exitosa | — |
| `MfaDisabledByAdmin` | C‑23 DisableUserMfa | — |
| `EmployeeRegistered` | ProvisionEmployeeAccess (Org BC) | — |
| `ContactLinked` | InviteContactToPortal | — |
| `AdminSeeded` | SeedAdminCommand | — |

---

## 7. Cross-BC Interactions

| BC | Tipo | Interacción |
|----|------|-------------|
| **Organization** | Lectura | `CrossBcUserEmailResolver` busca `Employee.userId` para resolver email |
| **Organization** | Lectura | `OrphanUserChecker` consulta EmployeeRepository para detectar huérfanos |
| **Organization** | Escritura | `ProvisionEmployeeAccessHandler` (Org BC) llama a `RegisterUser` |
| **Client** | Lectura | `CrossBcContactFinder` busca `Contact.userId` en Client BC |
| **Client** | Escritura | `InviteContactToPortal` crea User para Contact de Client BC |

---

## 8. Wiring

| Command/Query | Caller real |
|---------------|-------------|
| `RegisterUser` | `ApiIdentityUserController::create()` |
| `VerifyUserByToken` | `VerificationController::verify()` |
| `ChangePassword` | `ApiIdentityUserController::changePassword()` |
| `DeactivateUser` | `UserController`, `ApiIdentityUserController` |
| `UnlockUser` | `ApiIdentityUserController::unlock()` |
| `RecordFailedLogin` | `JwtApiController::login()`, `LoginFailureSubscriber` |
| `RequestPasswordReset` | `ApiIdentityAuthController::forgotPassword()` |
| `ResetPassword` | `ApiIdentityAuthController::resetPassword()` |
| `CreateRole` | `RoleController`, `ApiIdentityRoleController` |
| `SyncRolePermissions` | `RoleController::permissions()`, `ApiIdentityRoleController` |
| `DefinePermission` | `SeedPermissionsCommand` |
| `ListUsers` | `UserController::list()`, `ApiIdentityUserController::list()` |
| `ListRoles` | `RoleController`, `ApiIdentityRoleController` |
| `ListAuthLog` | `AuthLogController`, `ApiIdentityAuthLogController` |
| `IdentityDashboardMetrics` | `IdentityDashboardController` |
| `StoreRefreshToken` | `JwtApiController::login()`, `JwtApiController::refresh()` |
| `InviteContactToPortal` | `ApiIdentityUserController::inviteContact()` |
| `AssignPermissionToRole` | `AssignInventoryPermissionsCommand` |
| `ChangePermissionDescription` | `ApiIdentityRoleController::updatePermission()` |
| `ChangeUsername` | `UserController::edit()`, `ApiIdentityUserController::update()` |
| `GenerateBackupCodes` | `MfaController::setupConfirm()` |
| `ImportUsers` | `IdentityImportUsersCliCommand` |
| `RevokePermissionFromRole` | `RoleController::revokePermission()`, `ApiIdentityRoleController::revokePermission()` |
| `VerifyUser` | `UserController::verify()`, `ApiIdentityUserController::activate()` |
| `FindPermissionsByIds` | Sin caller de producción (baseline de wiring) |
| `FindRoleBySlug` | Sin caller de producción (baseline de wiring) |

---

## 9. API Endpoints (verificados con `debug:router`, 2026-10-27)

### API REST (`/api/v1/`)

| Método | Ruta | Controller | Permiso |
|--------|------|------------|---------|
| `POST` | `/auth/jwt/login` | `JwtApiController` | Público |
| `POST` | `/auth/jwt/refresh` | `JwtApiController` | Público |
| `POST` | `/auth/login` | `ApiIdentityAuthController` | Público |
| `POST` | `/auth/logout` | `ApiIdentityAuthController` | `IS_AUTHENTICATED_FULLY` |
| `POST` | `/auth/mfa/setup` | `ApiIdentityAuthController` | `IS_AUTHENTICATED_FULLY` |
| `POST` | `/auth/mfa/confirm` | `ApiIdentityAuthController` | `IS_AUTHENTICATED_FULLY` |
| `POST` | `/auth/forgot-password` | `ApiIdentityAuthController` | Público |
| `POST` | `/auth/reset-password` | `ApiIdentityAuthController` | Público |
| `GET` | `/auth/me` | `ApiIdentityMeController` | `IS_AUTHENTICATED_FULLY` |
| `GET` | `/identity/users` | `ApiIdentityUserController` | `user.view` |
| `POST` | `/identity/users` | `ApiIdentityUserController` | `user.create` |
| `GET` | `/identity/users/{id}` | `ApiIdentityUserController` | `user.view` |
| `PATCH` | `/identity/users/{id}` | `ApiIdentityUserController` | `user.update` |
| `POST` | `/identity/users/{id}/change-password` | `ApiIdentityUserController` | `user.update` |
| `POST` | `/identity/users/{id}/activate` | `ApiIdentityUserController` | `user.update` |
| `POST` | `/identity/users/{id}/activate-user` | `ApiIdentityUserController` | `user.update` |
| `POST` | `/identity/users/{id}/deactivate` | `ApiIdentityUserController` | `user.update` |
| `POST` | `/identity/users/{id}/unlock` | `ApiIdentityUserController` | `user.update` |
| `POST` | `/identity/users/invite-contact` | `ApiIdentityUserController` | `user.create` |
| `POST` | `/identity/users/{id}/mfa/disable` | `ApiIdentityUserController` | `user.update` |
| `POST` | `/identity/users/{id}/revoke-mfa` | `ApiIdentityUserController` | `user.update` |
| `DELETE` | `/identity/users/{id}` | `ApiIdentityUserController` | `user.delete` |
| `GET` | `/identity/roles` | `ApiIdentityRoleController` | `role.view` |
| `POST` | `/identity/roles` | `ApiIdentityRoleController` | `role.create` |
| `GET` | `/identity/roles/{id}` | `ApiIdentityRoleController` | `role.view` |
| `PATCH` | `/identity/roles/{id}` | `ApiIdentityRoleController` | `role.update` |
| `POST` | `/identity/roles/{id}/permissions` | `ApiIdentityRoleController` | `role.assign_permission` |
| `DELETE` | `/identity/roles/{id}` | `ApiIdentityRoleController` | `role.delete` |
| `DELETE` | `/identity/roles/{roleId}/permissions/{permissionId}` | `ApiIdentityRoleController` | `role.assign_permission` |
| `PATCH` | `/identity/permissions/{id}` | `ApiIdentityRoleController` | `permission.update` |
| `GET` | `/identity/permissions` | `ApiIdentityRoleController` | `permission.view` |
| `GET` | `/identity/auth-log` | `ApiIdentityAuthLogController` | `auth_log.view` |
| `GET` | `/identity/report/security-events.{xlsx|pdf}` | `IdentityReportController` | `identity.report` |
| `POST` | `/identity/mfa/setup` | `ApiIdentityMfaController` | `IS_AUTHENTICATED_FULLY` |
| `POST` | `/identity/mfa/confirm` | `ApiIdentityMfaController` | `IS_AUTHENTICATED_FULLY` |

### Web Routes

| Método | Ruta | Controller | Permiso |
|--------|------|------------|---------|
| `GET/POST` | `/login` | `LoginController` | `PUBLIC_ACCESS` |
| `GET` | `/forgot-password` | `ForgotPasswordController` | `PUBLIC_ACCESS` |
| `GET` | `/forgot-password/reset-password` | `ForgotPasswordController` | `PUBLIC_ACCESS` |
| `GET` | `/verify/{token}` | `VerificationController` | `PUBLIC_ACCESS` |
| `GET/POST` | `/2fa/setup` | `MfaController` | `IS_AUTHENTICATED_FULLY` |
| `GET/POST` | `/2fa/check` | `MfaController` | `IS_AUTHENTICATED_FULLY` |
| `GET/POST` | `/2fa/recovery` | `MfaController` | `IS_AUTHENTICATED_FULLY` |
| `ANY` | `/logout` | Symfony Security | `IS_AUTHENTICATED_FULLY` |
| `GET` | `/2fa/backup-codes` | `MfaController` | `IS_AUTHENTICATED_FULLY` |
| `POST` | `/2fa/backup-codes/confirm` | `MfaController` | `IS_AUTHENTICATED_FULLY` |
| `GET` | `/users` | `UserController` | `user.view` |
| `GET` | `/users/{id}` | `UserController` | `user.view` |
| `POST` | `/users/{id}/edit` | `UserController` | `user.update` |
| `POST` | `/users/{id}/verify` | `UserController` | `user.update` |
| `POST` | `/users/{id}/deactivate` | `UserController` | `user.update` |
| `POST` | `/users/{id}/reactivate` | `UserController` | `user.update` |
| `POST` | `/users/{id}/delete` | `UserController` | `user.delete` |
| `GET` | `/users/new` | `UserController` | `user.create` |
| `POST` | `/users` | `UserController` | `user.create` |
| `POST` | `/users/{id}/activate` | `UserController` | `user.update` |
| `POST` | `/users/{id}/unlock` | `UserController` | `user.update` |
| `POST` | `/users/{id}/resend-verification` | `UserController` | `user.update` |
| `POST` | `/roles/{roleId}/permissions/{permissionId}/revoke` | `RoleController` | `role.update` |
| `GET` | `/roles` | `RoleController` | `role.view` |
| `GET` | `/roles/new` | `RoleController` | `role.create` |
| `POST` | `/roles` | `RoleController` | `role.create` |
| `GET` | `/roles/{id}` | `RoleController` | `role.view` |
| `POST` | `/roles/{id}/permissions` | `RoleController` | `role.update` |
| `POST` | `/roles/{id}/deactivate` | `RoleController` | `role.update` |
| `POST` | `/roles/{id}/activate` | `RoleController` | `role.update` |
| `GET` | `/security/auth-logs` | `AuthLogController` | `auth_log.view` |
| `GET` | `/security/auth-logs/{id}` | `AuthLogController` | `auth_log.view` |
| `GET` | `/identity/dashboard` | `IdentityDashboardController` | `identity.view_dashboard` |

---

## 10. Console Commands

| Comando | Nombre | Propósito |
|---------|--------|-----------|
| `app:seed:admin` | SeedAdmin | Crea admin inicial |
| `app:permissions:seed` | SeedPermissions | Sembrar permisos del sistema |
| `app:roles:seed` | SeedRoles | Sembrar roles predefinidos |
| `identity:detect-orphan-users` | DetectOrphanUsers | Identificar usuarios sin vinculación |
| `identity:cleanup-refresh-tokens` | CleanupExpiredRefreshTokens | Limpiar tokens expirados |
| `app:inventory:assign-permissions` | AssignInventoryPermissions | Asignar permisos de inventario a un rol |
| `identity:import:users` | IdentityImportUsersCliCommand | Importa usuarios desde CSV |
| `app:seed:demo-users` | SeedDemoUsersCommand | Crea usuarios demo con scope opcional |

---

## 11. Known Gaps / Próximos Pasos

| # | Gap | Prioridad |
|---|-----|-----------|
| G‑01 | **MFA recovery codes**: Backup codes implementados pero sin UI de regeneración | Media |
| G‑02 | **Refresh token cleanup automático por cron**: cerrado — `src/Schedule.php` programa `CleanupExpiredRefreshTokensMessage` diario a las 03:00 | ✅ Cerrado |
| G-03 | **Forgot-password email**: `EmailForgotPasswordEmailSender` cableado a Symfony Mailer; `.env` usa `null://null` y `.env.dev` SMTP. `LoggerForgotPasswordEmailSender` existe solo como alternativa de desarrollo. | Cerrado |
| G‑04 | **Notificación de expiración de contraseña**: No implementado | Baja |
| G‑05 | **Rate limiting en login**: No implementado | Media |
| G‑06 | **PHP 8.4 enum types**: `UserToken.orm.xml` y `AuthLog.orm.xml` corregidos a custom DBAL types ✅ | Cerrado |
| G‑07 | **Test coverage**: 77 archivos (32 command, 13 query, 16 VO, 8 entity, resto infra/presentation) | ✅ Cerrado |
| G‑08 | **WebAuthn / Passkeys**: No implementado | Baja (futuro) |
| G‑09 | **OAuth2 / SSO**: No implementado | Baja (futuro) |
| G‑10 | **Queries sin caller de producción**: `FindPermissionsByIds` y `FindRoleBySlug` existen pero solo se usan en tests/baseline; decidir si se cablean o se eliminan | Baja |
| G‑11 | **Permiso `ticket.view_own` no seedeado**: Support/020 lo usan en el gate API, pero no está en `SeedPermissionsCommand` | Alta |
