# Spec: Frontend Shell Expo, Auth Segura y Tickets con Scoping

**Spec path**: `specs/020-frontend-shell/spec.md`
**Status**: approved by QA (2026-10-26) — implementación pendiente
**Owner**: Jael Parrales
**Requirements**: `REQ-FE-001` a `REQ-FE-012`
**Created**: 2026-10-26
**Updated**: 2026-10-26

---

## 1. Descripción General

Orbis ya tiene backend API-first, pero no existe el frontend separado definido en ADR-012. Hoy solo hay UI Twig legada y endpoints parcialmente documentados. Este spec crea el primer corte del frontend universal Expo y el soporte backend mínimo para consumirlo de forma segura:

- Monorepo `frontend/` con app Expo + paquetes compartidos.
- Login web con access token en memoria, refresh token en cookie `httpOnly` y CSRF double-submit.
- Login nativo con refresh token en SecureStore y un límite de confianza explícito.
- Logout con revocación server-side y limpieza de cookies.
- Shell con navegación derivada de `/auth/me`.
- Lista y detalle de tickets con paginación real, filtros y scoping por rol.
- CORS con credenciales, allowlist exacta y preflight.
- Usuarios demo positivos y negativos.
- Cliente TypeScript generado desde OpenAPI.
- Tests unitarios, de contrato y E2E web; build nativo sin E2E móvil en este corte.

**No-alcance:**

- Cockpit gerencial y spec 019.
- Crear/editar tickets desde el frontend.
- Portal de clientes como UI; el scoping API de `client_portal` queda implementado y probado, pero sin pantallas nuevas.
- Tracking móvil, cámara, ubicación, offline y push.
- MFA, forgot/reset password y perfil.
- Nuevas features Twig.
- Migración 018 y rediseños de BCs.
- E2E móvil con Maestro/Detox; solo build y pruebas unitarias de adaptadores.

---

## 2. Business Rules

| ID | Regla | Criterio de aceptación |
|---|---|---|
| BR-01 | El frontend consume solo `/api/v1` y nunca Twig. | No hay rutas ni templates Twig nuevas; el chequeo de frontera falla si el cliente API llama `/login`, `/dashboard` o rutas fuera de `/api/v1/`. |
| BR-02 | El access token vive en memoria; el refresh token en cookie `httpOnly` en web y SecureStore en nativo. | Web: el JSON de login no expone `refresh_token`; nativo: lo recibe solo desde un request sin `Origin`/`Sec-Fetch-Site` y lo guarda en SecureStore. |
| BR-03 | El refresh web exige CSRF double-submit. | La cookie `orbis_csrf` (`Path=/`, legible por JS en `app.*`) debe coincidir con `X-CSRF-Token`; si falta o no coincide, 403. `orbis_refresh` es `HttpOnly`, `SameSite=Lax` y `Path=/api/v1/auth/jwt`. |
| BR-04 | Ante `401`, el cliente intenta refresh una sola vez; si falla, cierra sesión. | Un test cubre 401 → refresh exitoso y 401 → logout; dos pestañas comparten un único refresh (single-flight). |
| BR-05 | La navegación se deriva de `/auth/me` (`role`, `permissions`). | Un usuario sin permiso no ve el módulo; la API igualmente devuelve 403. |
| BR-06 | Tickets se autorizan con `ticket.view_all`, `ticket.view` (staff) o `ticket.view_own` (portal), con scope resuelto sobre assignments **activas**. | `ticket.view_all` ve todo; `ticket.view` solo su alcance; `ticket.view_own` solo el `clientId` del Contact activo; sin scope recibe 403. Un técnico reasignado deja de ver el ticket; `ticket.view_all` deja de ser un permiso muerto. |
| BR-07 | El scope de tickets nunca se puede ampliar con parámetros del cliente. | Si un técnico pide `employeeId` ajeno o un cliente pide `clientId` ajeno, la API responde 403. El scope solo “gana” cuando no hay contradicción explícita. |
| BR-08 | CORS solo permite orígenes conocidos y credenciales. | `OPTIONS /api/v1/auth/jwt/login` responde con allow-origin exacto; un origen no permitido no recibe `Access-Control-Allow-Origin`; `allow_credentials` es `true`; en prod no se permiten subdominios comodín. |
| BR-09 | Las credenciales de prueba no viven en el código del frontend. | El formulario de login no contiene usuarios/passwords hardcodeados; solo `EXPO_PUBLIC_API_URL`. |
| BR-10 | Los errores de API se muestran con el envelope `{"error": ...}`. | Login inválido, 401, 403, 404, 422, 429 y 500 muestran mensaje entendible; no se muestra HTML de Symfony. |
| BR-11 | Las rutas privadas redirigen a login si no hay sesión válida. | Deep link a `/tickets` sin sesión termina en `/login`; ruta sin permiso muestra 403 amigable. |
| BR-12 | El primer corte es web-first, pero el mismo código debe compilar para nativo. | `expo export --platform web`, `expo export --platform ios` y `expo export --platform android` pasan; E2E móvil queda para fase 2. |
| BR-13 | Fechas y nulos del contrato son explícitos. | Fechas en ISO 8601 (`DateTimeInterface::ATOM`); campos opcionales marcados nullable; `role` de `/auth/me` nullable. |
| BR-14 | La lista de tickets es paginada y filtrable en servidor. | Envelope `{"data": [], "total": N, "page": P, "pages": M}`; `status` inválido devuelve 422; filtros de fecha usan `scheduledAt`. |
| BR-15 | El logout web revoca el refresh y limpia cookies; el nativo revoca el token enviado. | Tras logout, el refresh anterior devuelve 401 y las cookies `orbis_refresh`/`orbis_csrf` quedan expiradas. |
| BR-16 | MFA no se implementa en este corte, pero no debe confundirse con credenciales inválidas. | Si el backend responde `mfaRequired: true`, la UI muestra “Verificación en dos pasos no disponible en esta versión”. |
| BR-17 | El login nativo no es accesible desde un navegador. | Un request con `Origin` o `Sec-Fetch-Site` no recibe `refresh_token`; `X-Client-Platform` no se permite en CORS; el test web lo verifica. |
| BR-18 | El portal de cliente no expone datos internos. | `TicketApiResponse` incluye `createdBy` como ULID; `cancellationReason`, `TicketPendingSparePartResponse.notes`, `TicketModuleFindingResponse.notes` y `RmaRecordResponse.notes` solo se devuelven a `ticket.view_all`; para `ticket.view`/`ticket.view_own` se envían `null`. Los endpoints agregados (`dashboard`) y los de web legada quedan restringidos a `ticket.view_all`. |

---

## 3. Criterios de Aceptación

| Escenario | Given | When | Then |
|---|---|---|---|
| CA-01 | Backend local con admin sembrado | Se abre `http://localhost:8081` | Muestra login sin errores de consola. |
| CA-02 | Credenciales válidas en web | Se envía login | Guarda access token en memoria, setea `orbis_refresh` httpOnly y `orbis_csrf`, llama `/auth/me` y entra al shell; el body no incluye `refresh_token`. |
| CA-03 | Credenciales inválidas | Se envía login | Muestra error y no crea sesión. |
| CA-04 | Sesión web activa | Se recarga la app | Restaura sesión con refresh cookie + CSRF, sin pedir login. |
| CA-05 | Access token vencido | Se hace una petición | Refresca una vez y reintenta; si falla, logout. |
| CA-06 | Refresh web sin `X-CSRF-Token` | Se llama `/refresh` | Responde 403 con `{"error": ...}`. |
| CA-07 | Sesión web activa | Se pulsa logout | Revoca refresh, limpia cookies y vuelve a login. |
| CA-08 | Cliente nativo sin `Origin` ni `Sec-Fetch-Site` | Se envía login con `X-Client-Platform: native` | Recibe `refresh_token` en el body y lo guarda en SecureStore; no se setean cookies. |
| CA-09 | Usuario admin | Se abre el shell | Ve módulos permitidos por sus permisos, incluido tickets. |
| CA-10 | Usuario coordinador o supervisor | Se abre `/tickets` | Ve todos los tickets (`ticket.view_all`). |
| CA-11 | Usuario técnico con Employee vinculado | Se abre `/tickets` | Solo ve tickets con assignment activa; tras reasignación A→B, A deja de verlo y B lo ve; no puede ampliar el filtro. |
| CA-12 | Usuario `client_portal` con Contact vinculado | Se llama la API de tickets | Solo ve tickets de su `clientId`; no puede pedir otro cliente. |
| CA-13 | Usuario con `ticket.view` sin Employee/Contact | Se abre `/tickets` | Recibe 403 amigable y no ve datos. |
| CA-14 | Usuario con scope | Abre un ticket fuera de su scope | Recibe 404 (no se filtra existencia). |
| CA-15 | Usuario con scope | Envía un filtro que contradice su scope | Recibe 403. |
| CA-16 | Lista con más de 25 tickets | Se abre `/tickets` | La respuesta incluye `data`, `total`, `page`, `pages`; la UI pagina. |
| CA-17 | Lista cargada | Se filtra por estado y rango de fechas | La API filtra por `status` y `scheduledAt`; la lista se actualiza. |
| CA-18 | Filtro con `status=inventado` o fecha inválida | Se llama la API | Responde 422 con `{"error": ...}`. |
| CA-19 | Ticket existente | Se abre `/tickets/{id}` | Muestra número, estado, tipo, SLA y descripción; `TicketApiResponse` usa ISO 8601 y `TicketResponse` web conserva `Y-m-d H:i`. |
| CA-20 | Error 401/403/404/422/429/500 | Ocurre en `/api/` | La respuesta es JSON `{"error": ...}`; la UI muestra mensaje, no HTML. |
| CA-21 | Origen permitido y no permitido | Se hace preflight | El permitido recibe allow-origin; el no permitido no recibe `Access-Control-Allow-Origin`. |
| CA-22 | Código frontend con Twig o ruta web | Se ejecuta `npm run lint:boundary` | Falla con el archivo y la ruta ofensora. |
| CA-23 | Código frontend | Se ejecuta `npm run check:full` | Pasan typecheck, lint, boundary, unit tests, contrato, export web, export nativo y E2E web. |
| CA-24 | Usuarios demo | Se ejecuta el seed con `--with-scope` | `coordinador`, `tecnico`, `supervisor`, `bodega` y `cliente` existen; `tecnico` tiene Employee; `cliente` tiene Contact; `bodega` no tiene scope. |
| CA-25 | Login web | Se intenta obtener refresh token con header nativo y `Origin` | La respuesta no incluye `refresh_token`; el header nativo no está permitido por CORS. |
| CA-26 | Build nativo | Se ejecuta export iOS/Android | Compila sin errores de TypeScript; no se ejecuta E2E móvil en este corte. |
| CA-27 | Usuario `client_portal` | Abre el detalle de un ticket de su cliente | `createdBy` es ULID y `cancellationReason` es `null`; no se filtran notas internas. |
| CA-28 | Usuario coordinador/supervisor | Abre la web Twig legada | Puede ver list/detail porque tiene `ticket.view_all`; la web ya no depende de `ticket.view` y no se rompe el portal. |
| CA-29 | Técnico con repuestos pendientes en varios tickets | Llama `/tickets/{id}/spare-parts/pending` | Solo devuelve repuestos del ticket `{id}`; no los de todos sus tickets. |
| CA-30 | Ticket existente | Se consulta API y portal | `createdAt` existe y se muestra; API ATOM, web `Y-m-d H:i`; no se inventa el dato. |

---

## 4. Aggregates

No se crean aggregates nuevos. Se ajustan `Ticket` (createdAt) y `TicketAssignment` (vigencia) para que el scoping y las fechas sean reales; el resto es infraestructura de auth/CORS, scoping de lectura, paginación y contrato.

### Backend

| Elemento | Ubicación | Cambio |
|---|---|---|
| Cookie/CSRF manager | `src/app/Identity/Infrastructure/Security/AuthCookieManager.php` | Nuevo: set/clear/validate refresh y CSRF, con `Domain` configurable. |
| Login/refresh/logout | `src/app/Identity/Presentation/Http/JwtApiController.php` | Cookie web, body nativo, logout y revocación. |
| Firewall auth | `config/packages/security.yaml` | `logout` en `^/api/v1/auth/jwt/(login|refresh|logout)`; `entry_point: ApiAuthenticationEntryPoint`; `access_denied_handler: ApiAccessDeniedHandler`. |
| Entry point / access denied | `src/app/Identity/Infrastructure/Security/ApiAuthenticationEntryPoint.php` + `ApiAccessDeniedHandler.php` | Nuevo: 401/403 JSON cableados al firewall `api`. |
| Error envelope API | `src/app/Shared/Infrastructure/Symfony/EventListener/ApiExceptionListener.php` | Nuevo, prioridad 128; mapea status y normaliza `/api/` a `{"error": ...}`; `DomainExceptionListener` no responde si ya hay respuesta API. |
| Scope resolver | `src/app/Support/Application/Service/TicketViewScopeResolver.php` | Nuevo: recibe `userId` + `hasViewAll`; solo consulta repositorios; Contact debe `isActive()`; Employee con `status() !== INACTIVE` (ON_VACATION conserva acceso). |
| Client permission | `SeedPermissionsCommand` + `SeedRolesCommand` | Nuevo `ticket.view_own`; `client_portal` lo recibe y **pierde** `ticket.view`; `ClientPortalController` usa `ticket.view_own`. |
| Scope DTO | `src/app/Support/Application/Service/TicketViewScope.php` | Nuevo: `viewAll`, `employeeId`, `clientId`, `hasAccess()`. |
| Scope exception | `src/app/Support/Application/Exception/TicketScopeConflictException.php` | Nueva, extiende `ApplicationException`; filtro explícito contradice el scope; el controller responde 403. |
| Search criteria | `src/app/Support/Domain/Criteria/TicketSearchCriteria.php` | Nuevo, patrón `ClientSearchCriteria`; filtros, página, límite; `dateTo` inclusivo hasta 23:59:59. |
| Search query/handler | `src/app/Support/Application/Query/SearchTickets/SearchTicketsQuery.php` + `SearchTicketsHandler.php` | Nuevo, exclusivo de API; no reemplaza `ListTicketsHandler` web; recibe `page`/`limit` crudos y valida 422 (no `max(1)`/`min(100)` silencioso). |
| List DTO | `src/app/Support/Application/Query/Response/TicketListResponse.php` | Nuevo: `data` (`TicketApiResponse[]`), `total`, `page`, `pages`. |
| Ticket repository | `src/app/Support/Domain/Repositories/TicketRepositoryInterface.php` + `DoctrineTicketRepository.php` | `search(TicketSearchCriteria): Ticket[]` y `count(TicketSearchCriteria): int`; `EXISTS`/`DISTINCT` sobre assignments activas; no cambia `findById()`. |
| Ticket timestamp | `Ticket.php`, `Ticket.orm.xml`, `AbstractUlid`, migración | Agregar `createdAt` (`DateTimeImmutable`), mapping `created_at`, set en `create()`, helper `AbstractUlid::timestamp()` para backfill desde los 10 primeros chars del ULID; exponer `createdAt()` y test de UTC. |
| Assignment lifecycle | `TicketAssignment.php`, `TicketAssignment.orm.xml`, migración | Agregar `releasedAt` nullable, índice `(ticket_id, released_at)`, `isActive()`, `release()`; `Ticket::reassign($new, string $previousEmployeeId)` conserva firma; `ReassignTicketHandler` inyecta `EmployeeRepositoryInterface`, valida `newEmployeeId` no vacío y `Employee::isAvailableForAssignment()` (si falla, `ValidationException` 422), carga `findActiveByTicket()`; si no encuentra la assignment activa de `previousEmployeeId`, lanza `AssignmentNotFoundException`; si existe, llama `$previous->release()`, lo guarda, llama `Ticket::reassign($new, $previous->employeeId())` y guarda el nuevo. Backfill exacto (§15.2): `prev.is_in_charge=1`, `prev.employee_id = new.reassigned_from`, `prev.released_at IS NULL`, desempate `(new.assigned_at > prev.assigned_at OR (igual y new.id > prev.id))`, `prev.released_at = new.assigned_at`; acompañantes intactos. |
| Assignment repository | `TicketAssignmentRepositoryInterface` + `DoctrineTicketAssignmentRepository` | `findActiveByTicket()` únicamente (caller: detalle y reassign); los métodos históricos se conservan. El search usa join/EXISTS, no un finder adicional. |
| Ticket API detail | `src/app/Support/Application/Query/GetTicketApiDetail/GetTicketApiDetailQuery.php` + `Handler.php` | Nuevo, exclusivo de API: `ticketId` + scope; usa `findActiveByTicket()` para técnico; `TicketIdException` → `TicketNotFoundException`; 404 fuera de scope. |
| Web ticket detail | `GetTicketDetailQuery` + `GetTicketDetailHandler` | No cambian; `TicketController` restringe el acceso a `ticket.view_all` y conserva `TicketResponse` `Y-m-d H:i`. |
| API controller | `src/app/Support/Presentation/Http/ApiSupportTicketController.php` | Gate OR (`ticket.view` / `ticket.view_all` / `ticket.view_own`) en `list`, `show`, `listPendingSpareParts` y `requestReopenTicket`; scope en los cuatro; `list` pasa `page`/`limit` crudos al handler (422, no clamp); usa `SearchTicketsHandler` y `GetTicketApiDetailHandler`; elimina `catch (\InvalidArgumentException)`→404 y `catch (DomainException)`→422 de esos métodos; deja que `ApiExceptionListener` normalice. |
| Other Support reads | `ApiSupportTicketModuleFindingController`, `ApiSupportRmaController`, `ApiSupportDashboardController`, `SupportDashboardController`, `TicketController` | Cierran la fuga del blocker QA: findings/RMA validan scope y redactan `notes`; dashboards y list/detail web exigen `ticket.view_all`; los detalles web dejan de ser accesibles solo con `ticket.view`. |
| Pending spare parts | `ListTicketPendingSparePartsQuery` + `ListTicketPendingSparePartsHandler` + `TicketPendingSparePartResponse` | Si `ticketId` está presente, priorizarlo y usar `findByTicket($ticketId)`; la rama `employeeId` queda solo para el caso global legado; query recibe `redactInternal` y `fromEntity($entity, bool $redactInternal = false)` oculta `notes` si `true`; default `false` conserva callers. |
| Web controllers | `TicketController` + `ClientPortalController` + `TicketActionController::reassignTicket()` | `TicketController::list/show` pasan a `ticket.view_all`; `ClientPortalController::listTickets/showTicket` pasan a `ticket.view_own`; `TicketController::show()` inyecta `TicketAssignmentRepositoryInterface`, llama `findActiveByTicket()` y pasa `activeAssignments`; el formulario usa `employees` activos para `newEmployeeId` y `activeAssignments` para `previousEmployeeId`; reassign exige `ticket.reassign` y captura `App\Shared\Exceptions\ApplicationException`/`DomainException`/`\InvalidArgumentException` para flash, nunca deja 500. |
| Ticket responses | `TicketResponse` (web) + `TicketApiResponse` (API, `src/app/Support/Application/Query/Response/TicketApiResponse.php`) | Web conserva `Y-m-d H:i`; API usa ATOM/ISO 8601; `TicketApiResponse` incluye `createdAt` y aplica BR-18. `TicketResponse` recibe `createdAt` y label `reopened`. |
| Internal-note responses | `TicketModuleFindingResponse` + `RmaRecordResponse` | `fromEntity($entity, bool $redactInternal = false)` y `notes` → `null` si `true`; callers API pasan `!hasViewAll`; default `false` conserva callers existentes. |
| OpenAPI schemas | `src/app/Shared/Presentation/OpenApi/Schemas/*.php` | Reemplaza `TokenResponse` por `LoginResponse`/`RefreshResponse` con `refresh_token` nullable; `MeResponse.role` nullable; `TicketSchema.createdAt` requerido y fechas/cancelación nullable; `cookieAuth`, `MfaRequiredResponse`, enums, envelope paginado, 401/403/404/422; anotaciones de controllers actualizadas y `public/openapi.json` regenerado. |
| CORS | `config/packages/nelmio_cors.yaml` + `.env` + `.env.example` | `origin_regex: false`, `allow_origin: %env(csv:CORS_ALLOW_ORIGIN)%`, `allow_credentials: true`, `X-CSRF-Token`; sin `X-Client-Platform` ni comodines de subdominio. |
| Composer dependency | `composer.json` + `composer.lock` | Agregar `symfony/expression-language` para `new Expression('is_granted("ticket.view") or is_granted("ticket.view_all")')`. |
| Validation exception | `src/app/Support/Application/Exception/ValidationException.php` | Nueva, extiende `ApplicationException`; 422 para filtros/formatos; no mapear `InvalidArgumentException` genérica a 404. |
| Assignment exception | `src/app/Support/Domain/Exceptions/AssignmentNotFoundException.php` (existente) | Extiende `DomainException`; no se duplica. `ReassignTicketHandler` la lanza si no hay assignment activa del anterior; `ApiExceptionListener` la mapea explícitamente a 422; web la captura como flash error. |
| Seed roles | `src/app/Identity/Infrastructure/Console/SeedRolesCommand.php` | Todo rol con `ticket.view_all` recibe también `ticket.view` (coordinador, supervisor, laboratorio, financiero) para no romper la web legada. |
| Seed demo | `src/app/Identity/Infrastructure/Console/SeedDemoUsersCommand.php` | 5 usuarios, `--with-scope`, `--reset-password`, dev/test-only; técnico con `Employee.profile=tecnico` y Location de mochila. |

### Frontend

```text
frontend/
  package.json                    # npm workspaces + scripts
  package-lock.json
  .env.example                    # EXPO_PUBLIC_API_URL
  tsconfig.base.json
  apps/app/
    app/
      _layout.tsx                # SessionProvider
      login.tsx
      +not-found.tsx
      (app)/
        _layout.tsx              # guard de sesión
        index.tsx                # inicio + permisos
        tickets/
          index.tsx              # lista paginada
          [id].tsx               # detalle
    src/
      config.ts
      session.tsx
  packages/
    api-client/                  # openapi-fetch + tipos generados
    auth/                        # cookie web + SecureStore nativo + CSRF
    domain/                      # permisos, navegación y tipos de presentación
    ui/                          # tokens y primitivas mínimas
  e2e/                           # Playwright web
  scripts/check-api-boundary.mjs
```

### Versiones fijadas

| Herramienta | Versión |
|---|---|
| Node | 24.7.0 |
| npm | 11.6.2 |
| Expo SDK | 58.0.19 |
| Expo Router | 58.0.26 |
| React Native | 0.88.0 |
| React Native Web | 0.21.4 |
| React | 19.3.0 |
| TypeScript | 6.0.3 |
| Jest / jest-expo | 30 / 58.0.12 |
| React Native Testing Library | 14.1.0 |
| Playwright | 1.64.1 |
| openapi-typescript | 7.13.0 |
| openapi-fetch | 0.17.0 |

El `package-lock.json` fija las versiones exactas. `npx expo install` decide las versiones compatibles de módulos Expo nativos.

---

## 5. Commands

| Command | Handler | Reglas que aplica |
|---|---|---|
| `SeedDemoUsersCommand` | `RegisterUserHandler`, `RoleRepositoryInterface`, `UserRepositoryInterface` + Organization/Client para `--with-scope` | BR-09, CA-24 |
| `RevokeRefreshTokenCommand` (existente) | `RevokeRefreshTokenHandler` | BR-15; refresh/logout siempre; login solo si trae un refresh previo (cookie o body), sin revocar otros dispositivos |

No se crean Commands de negocio nuevos. El frontend no crea ni edita tickets en este corte.

---

## 6. Queries

| Query / endpoint | Implementación real | Response |
|---|---|---|
| `GET /api/v1/auth/me` | `ApiIdentityMeController` (existente, sin `MeQuery` ni DTO PHP) | `MeResponse` OpenAPI; `role` nullable |
| `SearchTicketsQuery` | `SearchTicketsHandler` + `TicketRepositoryInterface::search()`/`count()` | `TicketListResponse` |
| `GetTicketApiDetailQuery` | `GetTicketApiDetailHandler` + `TicketAssignmentRepositoryInterface` | `TicketApiResponse` |
| `GetTicketDetailQuery` (web) | `GetTicketDetailHandler` sin scope | `TicketResponse` |
| Scope de lectura | `TicketViewScopeResolver` (Application Service) | `TicketViewScope` |

`ApiIdentityMeController` compone la respuesta con `SymfonySecurityUser` y `RoleRepositoryInterface`; no se inventa un `MeQuery`.

### Contrato de `GetTicketApiDetailQuery`

| Campo | Tipo | Regla |
|---|---|---|
| `ticketId` | `string` | ULID; inválido o inexistente → 404. |
| `hasViewAll` | `bool` | Inyectado por el controller. |
| `scopeEmployeeId` | `?string` | Se valida contra `findActiveByTicket()` (`releasedAt === null`); sin assignment activa → 404. |
| `scopeClientId` | `?string` | Si existe, `ticket.clientId()` debe coincidir; si no → 404. |
| `redactInternal` | `bool` | `!$hasViewAll` (técnico y `client_portal`); oculta `cancellationReason` y `notes` de repuestos. |

El handler no inyecta seguridad de Symfony. El controller resuelve `TicketViewScope` y pasa los campos. El web sigue usando `GetTicketDetailHandler` sin scope y con `TicketResponse`; no se modifica su constructor.

### Contrato de `SearchTicketsQuery`

| Campo | Tipo | Regla |
|---|---|---|
| `statuses` | `TicketStatus[]?` | Validado con `TicketStatus::tryFrom`; inválido → 422. |
| `dateFrom` / `dateTo` | `?DateTimeImmutable` | Formato `Y-m-d`; filtrar por `scheduledAt`; inválido → 422. |
| `page` / `perPage` | `int` | `page >= 1`; `1 <= perPage <= 100`; fuera de rango → 422. |
| `clientId` / `employeeId` | `?string` | Filtros del usuario. |
| `scopeClientId` / `scopeEmployeeId` | `?string` | Inyectados por el resolver; nunca vienen del request. |
| `hasViewAll` | `bool` | Inyectado por el controller desde `ticket.view_all`; el handler mapea `TicketApiResponse` con `redactInternal = !hasViewAll`. |

Precedencia del resolver: `hasViewAll` → Employee → Contact → sin scope (403). `SearchTicketsHandler` aplica `employeeId` con `EXISTS` sobre `TicketAssignment` activa (`released_at IS NULL`) para evitar duplicados por acompañantes; `clientId` filtra por `ticket.clientId`.

Regla de conflicto: si el usuario envía un filtro que contradice su scope, el handler lanza `TicketScopeConflictException` y el controller responde 403. Si no hay contradicción, el scope se aplica junto con el filtro. El scope no se “ignora” nunca.

---

## 7. Domain Events

No aplica. No se publican eventos nuevos en este corte.

---

## 8. Cross-BC Interactions

| BC origen | BC destino | Contrato | Tipo |
|---|---|---|---|
| Support (Application) | Organization | `EmployeeRepositoryInterface::findByUserId()` + `findById()` (validar nuevo técnico del reassign) | sync, solo lectura |
| Support (Application) | Client | `ContactRepositoryInterface::findByUserId()` | sync, solo lectura |
| Frontend | Identity | `/auth/jwt/login`, `/auth/jwt/refresh`, `/auth/jwt/logout`, `/auth/me` | sync |
| Frontend | Support | `/support/tickets`, `/support/tickets/{id}` | sync |

Solo se usan IDs entre BCs. Support no instancia entidades de Organization ni Client.

---

## 9. Wiring

| Disparador | Tipo | Caller real |
|---|---|---|
| `frontend/apps/app/app/login.tsx` | Pantalla | `useSession().login()` → `api.login()` |
| `frontend/apps/app/src/session.tsx` | Provider | `api.refresh()` en reload/401; logout si falla |
| `frontend/apps/app/app/(app)/_layout.tsx` | Layout | `useSession()` → redirección si no hay sesión |
| `frontend/apps/app/app/(app)/index.tsx` | Pantalla | `useSession()` → `/auth/me` |
| `frontend/apps/app/app/(app)/tickets/index.tsx` | Pantalla | `api.listTickets()` → `SearchTicketsHandler` |
| `frontend/apps/app/app/(app)/tickets/[id].tsx` | Pantalla | `api.getTicket()` → `GetTicketApiDetailHandler` |
| `ApiSupportTicketController::list()` | Controller | `TicketViewScopeResolver` + `SearchTicketsHandler` |
| `ApiSupportTicketController::show()` | Controller | `TicketViewScopeResolver` + `GetTicketApiDetailQuery` |
| `ApiSupportTicketController::listPendingSpareParts()` | Controller | Gate OR + `GetTicketApiDetailQuery` para validar scope; luego `ListTicketPendingSparePartsHandler` con `ticketId` (nunca employee-wide) y `redactInternal = !hasViewAll` |
| `ApiSupportTicketController::requestReopenTicket()` | Controller | Gate OR + `GetTicketApiDetailQuery` para validar scope; no confía solo en `ticket.view` |
| `ApiSupportTicketController::reassignTicket()` | Controller | `ticket.reassign` + scope; `ReassignTicketHandler`; `TicketNotFoundException` → 404; sin catches genéricos |
| `GetTicketApiDetailHandler` | Application | `TicketRepositoryInterface::findById()` + `TicketAssignmentRepositoryInterface::findActiveByTicket()` |
| `ListTicketPendingSparePartsHandler` | Application | `TicketPendingSparePartRepositoryInterface::findByTicket()` para el endpoint con `{id}` |
| `Ticket::reassign()` + `ReassignTicketHandler` | Domain/Application | Callers: `ApiSupportTicketController::reassignTicket()` y `TicketActionController::reassignTicket()`. Handler valida `newEmployeeId` con `EmployeeRepositoryInterface::findById()` + `isAvailableForAssignment()` (vacío/inactivo → `ValidationException`), carga `findActiveByTicket()`, encuentra al anterior (si no, `AssignmentNotFoundException`), `$previous->release()`, guarda previous, llama `reassign($new, $previous->employeeId())` y guarda el nuevo; acompañantes intactos |
| `SearchTicketsHandler` | Application | `TicketRepositoryInterface::search()` con `EXISTS` de assignments activas |
| `TicketController` (Twig, existente) | Controller | sigue usando `ListTicketsHandler` y `GetTicketDetailHandler`; `list/show` exigen `ticket.view_all`; `show()` inyecta `TicketAssignmentRepositoryInterface` y pasa `activeAssignments` |
| `ClientPortalController` (Twig, existente) | Controller | sigue usando `ListTicketsHandler` y `GetTicketDetailHandler`; `listTickets/showTicket` exigen `ticket.view_own` |
| `ApiSupportTicketModuleFindingController::listModuleFindings()` | Controller | `ticket.view` + `GetTicketApiDetailHandler` para scope; `TicketModuleFindingResponse` con `redactInternal = !hasViewAll`; 404 si el ticket no existe/es ajeno |
| `ApiSupportRmaController::list()` | Controller | `ticket.view`; si `ticketId` viene, valida scope; sin `ticketId` exige `ticket.view_all`; `RmaRecordResponse` con `redactInternal = !hasViewAll` |
| `ApiSupportDashboardController::summary()` + `SupportDashboardController` | Controller | Exigen `ticket.view_all`; no hay dashboard agregado para técnicos/clientes |
| `TicketActionController::reassignTicket()` (Twig) | Controller | exige `ticket.reassign`; valida `previousEmployeeId` contra `findActiveByTicket()`; `newEmployeeId` se elige de employees activos; `AssignmentNotFoundException` → flash error |
| `JwtApiController::login()` | Controller | `AuthCookieManager::setWebCookies()` o `refresh_token` nativo; revoca refresh previo si existe |
| `JwtApiController::refresh()` | Controller | `AuthCookieManager` + `RevokeRefreshTokenCommand`; body vacío permitido |
| `JwtApiController::logout()` | Controller | `RevokeRefreshTokenCommand` + `AuthCookieManager::clear()` |
| `ApiExceptionListener` | Infraestructura | Kernel exception `^/api/`, prioridad 128 |
| `DomainExceptionListener` | Infraestructura | Se mantiene; `ApiExceptionListener` marca la respuesta y evita duplicado |
| `ApiAuthenticationEntryPoint` / `ApiAccessDeniedHandler` | Infraestructura | 401/403 JSON cableados en `security.yaml` firewall `api` |
| `NelmioCorsBundle` | Infraestructura | `OPTIONS /api/v1/*` con `allow_credentials` y allowlist exacta |
| `bin/console app:seed:demo-users --with-scope` | Command | Setup local / E2E |
| `frontend/scripts/check-api-boundary.mjs` | Script | `npm run lint:boundary` y CI |
| `composer openapi` | Script | `public/openapi.json` → `openapi-typescript` |

---

## 10. API Endpoints

| Método | Ruta | Permiso | Uso frontend |
|---|---|---|---|
| POST | `/api/v1/auth/jwt/login` | público | Login web/nativo |
| POST | `/api/v1/auth/jwt/refresh` | público + cookie/CSRF o body nativo | Renovar sesión |
| POST | `/api/v1/auth/jwt/logout` | público + cookie/CSRF o body nativo | Revocar y limpiar |
| GET | `/api/v1/auth/me` | autenticado | Usuario, rol y permisos |
| GET | `/api/v1/support/tickets` | `ticket.view`, `ticket.view_all` o `ticket.view_own` + scope | Lista paginada |
| GET | `/api/v1/support/tickets/{id}` | `ticket.view`, `ticket.view_all` o `ticket.view_own` + scope | Detalle |
| GET | `/api/v1/support/tickets/{id}/spare-parts/pending` | `ticket.view`, `ticket.view_all` o `ticket.view_own` + scope | Repuestos pendientes; valida scope del ticket |
| POST | `/api/v1/support/tickets/{id}/request-reopen` | `ticket.view`, `ticket.view_all` o `ticket.view_own` + scope | Solicitud de reapertura; valida scope del ticket |
| PATCH | `/api/v1/support/tickets/{id}/reassign` | `ticket.reassign` + scope | Reasigna; 404 fuera de scope; `TicketNotFoundException` |
| GET | `/api/v1/support/tickets/{ticketId}/module-findings` | `ticket.view` + scope | Hallazgos; `notes` solo con `ticket.view_all`; 404 si el ticket no existe/es ajeno |
| GET | `/api/v1/support/rma?ticketId=` | `ticket.view` + scope | RMA por ticket; `notes` solo con `ticket.view_all`; sin `ticketId` exige `ticket.view_all` |
| GET | `/api/v1/support/dashboard/summary` | `ticket.view_all` | Agregado; no se expone a técnicos ni portal |

### 10.1 Login

```http
POST /api/v1/auth/jwt/login
Content-Type: application/json

{"username":"admin","password":"..."}
```

- Web: responde `{"data":{"access_token","token_type":"Bearer","expires_in":3600}}` y setea:
  - `orbis_refresh`: `HttpOnly`, `SameSite=Lax`, `Path=/api/v1/auth/jwt`, `Domain=%env(AUTH_COOKIE_DOMAIN)%`, `Secure=%env(AUTH_COOKIE_SECURE)%`.
  - `orbis_csrf`: legible por JS, `SameSite=Lax`, `Path=/`, `Domain=%env(AUTH_COOKIE_DOMAIN)%`, `Secure=%env(AUTH_COOKIE_SECURE)%`.
  - En local `AUTH_COOKIE_DOMAIN=` (vacío = host-only) y `AUTH_COOKIE_SECURE=0`; en prod `.orbis.cms.com.ec` y `1`.
- Nativo: solo si no hay `Origin`/`Sec-Fetch-Site` y llega `X-Client-Platform: native`; devuelve `refresh_token` en `data` y no setea cookies. `X-Client-Platform` no se permite en CORS.
- Login revoca el refresh previo presentado (cookie o body), no todos los dispositivos.
- MFA: `401` con `{"error":"...","mfaRequired":true}`; la UI muestra BR-16.

### 10.2 Refresh

- Web: `POST` sin body, cookies + `X-CSRF-Token`; rota refresh y CSRF. El body request es opcional en OpenAPI.
- Nativo: `POST` con `{"refresh_token":"..."}`; devuelve `refresh_token` rotado en `data`.
- Implementación: leer `getContent()`; si está vacío, usar cookies. No usar `toArray()` directamente (lanza con body vacío).
- Respuesta: access token nuevo, `token_type`, `expires_in`; web setea cookies nuevas; nativo recibe refresh rotado.
- OpenAPI: security scheme `cookieAuth` (`apiKey`, `in: cookie`, `name: orbis_refresh`) y header `X-CSRF-Token`; body request opcional; `refresh_token` de respuesta nullable.

### 10.3 Logout

- Web: cookies + `X-CSRF-Token`; revoca refresh y expira cookies. `204 No Content`.
- Nativo: body `{"refresh_token":"..."}`; revoca y `204`.
- `logout` debe estar en el firewall público `api_jwt`, no en `api` con JWT.

### 10.4 Lista

```http
GET /api/v1/support/tickets?page=1&limit=25&status=created&dateFrom=2026-10-01&dateTo=2026-10-31
Authorization: Bearer <token>
```

```json
{"data": [], "total": 0, "page": 1, "pages": 0}
```

- `status` inválido o fecha inválida: `422`.
- `page < 1` o `limit > 100`: `422`.
- Scope sin permiso: `403`.
- Conflicto de filtro con scope: `403`.
- Token ausente/vencido: `401`.
- Envelope de error: `{"error": "..."}`.
- `dateFrom` desde `00:00:00`; `dateTo` inclusivo hasta `23:59:59` sobre `scheduledAt`.
- `data` contiene `TicketApiResponse[]`; nunca entidades Doctrine.

### 10.5 Detalle

- `200` con `{"data": {...}}`; fechas ATOM/ISO 8601; `status`/`serviceType` enums; `reopened` label incluido.
- Fuera de scope: `404` (tanto cliente como técnico).
- No existe: `404`.
- `TicketApiResponse` incluye `createdAt`; `createdBy` es ULID.
- `cancellationReason`, `TicketPendingSparePartResponse.notes`, `TicketModuleFindingResponse.notes` y `RmaRecordResponse.notes` se devuelven solo con `ticket.view_all`; para técnicos y `client_portal` son `null` (BR-18).

### 10.6 Firewall y seguridad

```yaml
api:
    pattern: ^/api
    stateless: true
    provider: app_user_provider
    jwt: ~
    entry_point: App\Identity\Infrastructure\Security\ApiAuthenticationEntryPoint
    access_denied_handler: App\Identity\Infrastructure\Security\ApiAccessDeniedHandler
```

- `api_jwt` (público) incluye `login|refresh|logout`.
- `ApiAuthenticationEntryPoint` responde 401 `{"error":"No autenticado."}`.
- `ApiAccessDeniedHandler` responde 403 `{"error":"No autorizado."}`.
- Tests funcionales cubren `/api/v1/auth/me` y `/api/v1/support/tickets` sin token, token inválido y sin permiso.

### 10.7 Mapeo de errores

| Excepción / caso | Status | Body |
|---|---|---|
| `AuthenticationException` / token ausente o inválido | 401 | `{"error":"No autenticado."}` |
| `AccessDeniedException` / `TicketScopeConflictException` | 403 | `{"error":"No autorizado."}` / mensaje de scope |
| `TicketNotFoundException` / `TicketIdException` capturada en detalle/reassign | 404 | `{"error":"Ticket no encontrado."}` |
| `ValidationException` / `UnprocessableEntityHttpException` / filtros inválidos / `AssignmentNotFoundException` en reassign | 422 | `{"error":"..."}` |
| `DomainException` / `ApplicationException` / `InvalidArgumentException` no mapeada | 400 | `{"error":"..."}` |
| `TooManyRequestsHttpException` | 429 | `{"error":"..."}` |
| `Throwable` no controlado | 500 | `{"error":"Error interno."}` (sin traza) |

`ApiExceptionListener` corre con prioridad 128, solo actúa en `^/api/`, setea la respuesta y detiene la propagación (o `DomainExceptionListener` comprueba `hasResponse()`); `DomainExceptionListener` conserva el comportamiento web y no sobrescribe una respuesta API ya emitida.

`GetTicketApiDetailHandler` captura `TicketIdException` de `TicketIdValueObject::fromString()` y lanza `TicketNotFoundException` (404). `SearchTicketsHandler` usa `ValidationException` para `status`/fechas/página inválidos (422). No se mapea `InvalidArgumentException` genérica a 404 porque también la usan filtros y comandos.

`ApiSupportTicketController::listPendingSpareParts()`, `reassignTicket()` y `requestReopenTicket()` eliminan los `catch` genéricos actuales (`InvalidArgumentException`→404, `DomainException`→422). Solo capturan `TicketNotFoundException` (404) o `ValidationException` (422) cuando el caso lo requiera; el resto lo normaliza `ApiExceptionListener`.

### 10.8 CORS

```yaml
nelmio_cors:
    defaults:
        origin_regex: false
        allow_origin: '%env(csv:CORS_ALLOW_ORIGIN)%'
        allow_methods: ['GET', 'OPTIONS', 'POST', 'PUT', 'PATCH', 'DELETE']
        allow_headers: ['Content-Type', 'Authorization', 'X-CSRF-Token']
        expose_headers: ['Link']
        allow_credentials: true
        max_age: 3600
    paths:
        '^/api/': null
```

```dotenv
# .env (dev)
CORS_ALLOW_ORIGIN='http://localhost:8081'
AUTH_COOKIE_DOMAIN=
AUTH_COOKIE_SECURE=0

# frontend/.env.example
EXPO_PUBLIC_API_URL=http://localhost:8000

# .env.prod (ejemplo; sin comodines)
CORS_ALLOW_ORIGIN='https://app.orbis.cms.com.ec'
AUTH_COOKIE_DOMAIN=.orbis.cms.com.ec
AUTH_COOKIE_SECURE=1
```

Local usa el mismo host (`localhost`) para frontend y API; no mezclar `localhost` con `127.0.0.1`, porque la cookie CSRF y el refresh no se comparten. `X-Client-Platform` no está permitido en CORS. El test `ApiCorsTest` cubre origen permitido, origen denegado (sin `Access-Control-Allow-Origin`), `allow_credentials` y preflight.

### 10.9 Gate OR de tickets

`PermissionVoter` compara strings literales; `#[IsGranted('ticket.view or ticket.view_all')]` no funciona. Se agrega `symfony/expression-language` y se usa:

```php
use Symfony\Component\ExpressionLanguage\Expression;

#[IsGranted(new Expression('is_granted("ticket.view") or is_granted("ticket.view_all") or is_granted("ticket.view_own")'))]
```

Se aplica en `list`, `show`, `listPendingSpareParts` y `requestReopenTicket`. Tests: usuario con `ticket.view`, con `ticket.view_all`, con `ticket.view_own` y sin ninguno (403).

---

## 11. Console Commands

| Comando | Propósito | Caller |
|---|---|---|
| `app:permissions:seed` | Sembrar catálogo de permisos | Setup local / CI |
| `app:roles:seed` | Sembrar 11 roles base | Setup local / CI |
| `app:seed:admin` | Crear admin inicial + empleado | Setup local |
| `app:seed:demo-users` | Crear `coordinador`, `tecnico`, `supervisor`, `bodega` y `cliente` | Setup local / smoke |
| `app:seed:demo-users --with-scope` | Crear Employee para `tecnico` y Client/Contact para `cliente` | Setup local / E2E |
| `app:seed:demo-users --reset-password` | Resetear contraseña de usuarios demo existentes | Setup local |

Reglas del seed:

- Orden obligatorio: `app:permissions:seed` → `app:roles:seed` → `app:seed:admin` → `app:seed:demo-users --with-scope`.
- Sin `--reset-password` no cambia contraseñas existentes.
- `--force` solo se acepta en `APP_ENV=dev` o `test`; nunca en prod.
- No imprime la contraseña en CI; en local usa `--quiet` o la deja en `var/local-access.md`.
- Todo rol con `ticket.view_all` (`coordinador`, `supervisor_tecnico`, `encargado_laboratorio`, `financiero`) recibe también `ticket.view`; los dashboards y la web legada siguen usando `ticket.view_all`.
- `bodega` (rol `encargado_bodega`) es el usuario negativo: tiene `ticket.view` pero no Employee/Contact, por lo que recibe 403.
- `cliente` (rol `client_portal`) recibe `ticket.view_own` (no `ticket.view`) y es positivo de scoping por Contact; su UI de portal queda fuera de alcance.

---

## 12. Decisiones y Preguntas Abiertas

| # | Decisión / pregunta | Estado |
|---|---|---|
| 1 | B1: scoping de tickets ahora (técnico por Employee, cliente por Contact) | ✅ Aprobado por humano |
| 2 | B3: refresh web en cookie `httpOnly` + CSRF; nativo en SecureStore | ✅ Aprobado por humano |
| 3 | B8: Jest + RNTL + Playwright + contrato OpenAPI | ✅ Aprobado por humano |
| 4 | B2/B6: incluir paginación, filtros, 422 y envelope de errores en este spec | ✅ Aprobado por humano |
| 5 | `MeQuery`/`MeResponse` PHP | ✅ Se corrige: no existen; el endpoint es directo |
| 6 | `packages/domain` | ✅ Se incluye para permisos/navegación; sin reglas de negocio |
| 7 | API usa `SearchTicketsHandler`; Twig conserva `ListTicketsHandler` | ✅ Evita romper web |
| 8 | Colores/marca base del frontend | ⏳ Abierta; se usan tokens neutros provisionales |
| 9 | Primer módulo después de tickets | ⏳ Abierta; tickets primero |
| 10 | Create ticket | ⏳ Fuera de este corte |
| 11 | E2E móvil | ⏳ Fase 2; este corte solo build + unit tests |
| 12 | `createdAt` de ticket | ✅ Se agrega al dominio/mapping/migración con backfill desde ULID; no se deriva en DTO |
| 13 | Vigencia de assignments | ✅ `releasedAt`/`release()`; reassign libera solo al anterior y conserva acompañantes |
| 14 | Gate OR | ✅ `symfony/expression-language` + `Expression`; alternativa voter descartada |
| 15 | Host local | ✅ Frontend y API en `localhost`; no mezclar con `127.0.0.1` |

### 12.1 Cierre verificable B1–B10 y 2ª revisión

| Blocker | Resolución | Sección | Test |
|---|---|---|---|
| B1 scoping tickets | Gate OR + `TicketViewScopeResolver` + scope en lista/detalle; 403 sin scope; 404 fuera de scope; assignments activas | §2 BR-06/07, §4, §6, §9 | `TicketViewScopeResolverTest`, `TicketAssignmentTest`, `ApiSupportTicketControllerTest` |
| B2 paginación/filtros | `SearchTicketsQuery` + `TicketListResponse`; `dateTo` inclusivo; 422 | §6, §10.4 | `SearchTicketsHandlerTest` |
| B3 refresh storage | Cookie httpOnly + CSRF web; SecureStore nativo; single-flight | §2 BR-02/03, §10.1/10.2 | `JwtApiControllerTest`, tests de sesión frontend |
| B4 `MeQuery` inexistente | Se elimina; `/auth/me` se compone en controller | §6 | `ApiIdentityMeControllerTest` |
| B5 OpenAPI | `LoginResponse`/`RefreshResponse` nullable, `cookieAuth`, MFA, enums/fechas, 401/403/404/422 | §4, §10, §13 | `OpenApiContractTest` |
| B6 error envelope | `ApiExceptionListener` + entry point/access denied; mapeo de status | §4, §9, §10.6/10.7 | `ApiExceptionListenerTest`, `ApiSecurityTest` |
| B7 boundary | `lint:boundary` solo `/api/v1`, sin Twig | §2 BR-01, §13 | `check-api-boundary.mjs` |
| B8 tests/CI/mobile | `check`/`check:full`, jobs CI, export nativo sin E2E móvil | §13, §15 | CI `frontend`, `frontend-e2e`, `frontend-native` |
| B9 seeds | 5 usuarios, negativos, orden, dev/test-only, `--with-scope` | §11, CA-24 | `SeedDemoUsersCommandTest` |
| B10 versiones/docs | Versiones fijadas, tabla §4, DoD docs, `specs/README` y `.gitignore` | §4, §15 | revisión docs |
| 2R-1 gate/scope | Gate OR (`ticket.view`/`ticket.view_all`/`ticket.view_own`) en 4 métodos; `ticket.view` en roles web; scope en reapertura y repuestos | §4, §9, §10 | `ApiSupportTicketControllerTest` |
| 2R-2 resolver sin seguridad | Controller pasa `userId` + `hasViewAll`; Application no inyecta `SymfonySecurityUser`/`AuthorizationChecker` | §4, §6 | `TicketViewScopeResolverTest` |
| 2R-3 detalle con scope | `GetTicketApiDetailHandler` + assignments activas; 404 fuera de scope; web intacta | §4, §6, §9 | `GetTicketApiDetailHandlerTest` |
| 2R-4 compatibilidad web | API usa handlers nuevos; `TicketResponse` web conserva formato; `createdAt` y label `reopened` aditivos | §4, §6, §9 | `TicketControllerTest`, `ClientPortalControllerTest` |
| 2R-5 contrato auth | Login/refresh schemas separados; body vacío; refresh nativo rotado | §10.1/10.2 | `JwtApiControllerTest`, `OpenApiContractTest` |
| 2R-6 CORS | Allowlist exacta, credentials, test positivo/negativo | §4, §10.8 | `ApiCorsTest` |
| 2R-7 logout/login revoke | Login revoca refresh presentado; logout siempre; firewall público | §5, §9, §10.3 | `JwtApiControllerTest` |
| 2R-8 `createdAt` | Campo real en Ticket + mapping + migración/backfill; no derivado en DTO | §4, §10.5 | `TicketTimestampTest`, `TicketApiResponseTest` |
| 2R-9 assignment activa | `releasedAt`, `release()`, reassign A→B, `EXISTS`/`DISTINCT`; A deja de ver | §4, §6, §9, CA-11 | `TicketAssignmentTest`, `SearchTicketsHandlerTest`, `GetTicketApiDetailHandlerTest` |
| 2R-10 repuestos por ticket | `findByTicket({id})`, no employee-wide; test A/B/out-of-scope | §4, §9, CA-29 | `ListTicketPendingSparePartsHandlerTest`, `ApiSupportTicketControllerTest` |
| 2R-11 errores 400/404/422 | `TicketIdException`→404; `ValidationException`/422; `InvalidArgumentException`→400; sin catches genéricos | §4, §10.7 | `ApiExceptionListenerTest`, `GetTicketApiDetailHandlerTest` |
| 2R-12 gate OR viable | `symfony/expression-language` + `Expression`; test view, view_all, ninguno | §4, §10.9 | `ApiSupportTicketControllerTest`, `ApiSupportTicketAuthorizationTest` |
| 2R-13 backfill exacto | `released_at = new.assigned_at` con `prev.employee_id = new.reassigned_from`, `prev.released_at IS NULL` y tie-break por `new.id`; acompañante intacto; test de cadena/same-second | §4, §15.2 | `TicketMigrationBackfillTest` |
| 2R-14 scope activo | Contact `isActive`, Employee `!INACTIVE`; ON_VACATION conserva | §4, §6 | `TicketViewScopeResolverTest` |
| 2R-15 OpenAPI real | `MeResponse.role` nullable; `TicketSchema.createdAt` requerido; fechas/cancelación nullable; schemas de reassign/findings/RMA/dashboard y 404/422 | §4, §10.5 | `OpenApiContractTest` |
| 2R-16 endpoints `ticket.view` | Findings/RMA validan scope y redactan `notes`; dashboards y web list/detail exigen `ticket.view_all`; portal usa `ticket.view_own` y pierde `ticket.view` | §4, §9, BR-06/18 | `ApiSupportTicketModuleFindingControllerTest`, `ApiSupportRmaControllerTest`, `ApiSupportDashboardControllerTest`, `TicketControllerTest`, `ClientPortalControllerTest` |
| 2R-17 reassign web/API seguro | Web exige `ticket.reassign` y `previousEmployeeId` de `activeAssignments`; `newEmployeeId` no vacío y activo validado en handler; API 404/422; `AssignmentNotFoundException` existente mapeada a 422; web captura `ApplicationException`/`DomainException` | §4, §9, §10.7 | `TicketActionControllerTest`, `ApiSupportTicketControllerTest`, `ReassignTicketHandlerTest` |
| 2R-18 backfill robusto | `prev.released_at IS NULL`, tie-break por ULID y tests de cadena/misma fecha | §4, §15.2 | `TicketMigrationBackfillTest` |
| 2R-19 CI seeds/suite | CI usa `seed:admin --password` y `seed:demo-users --with-scope --force`; suite `Functional` registrada | §13 | revisión CI + `phpunit --testsuite Functional` |
| 2R-20 notificaciones reassign | Handler publica `TicketReassigned`; subscriber existente notifica al nuevo técnico; test unitario | §4, §9 | `ReassignTicketHandlerTest`, `TicketReassignedSubscriberTest` |

---

## 13. Tests y CI

### Backend

| Test | Cubre |
|---|---|
| `TicketViewScopeResolverTest` | view_all, técnico, cliente, sin scope; Contact inactivo y Employee INACTIVE sin scope; ON_VACATION conserva |
| `SearchTicketsHandlerTest` | paginación, filtros, `dateTo` inclusivo, conflicto de scope |
| `GetTicketApiDetailHandlerTest` | view_all, cliente, técnico con assignment, fuera de scope, inexistente |
| `GetTicketDetailHandlerTest` | web sin scope sigue devolviendo `TicketResponse` |
| `ApiSupportTicketControllerTest` | envelope, 401/403/404/422, status inválido, gate OR, reapertura y repuestos con scope |
| `ListTicketPendingSparePartsHandlerTest` | `{id}` devuelve solo ese ticket; A/B/out-of-scope; no employee-wide |
| `JwtApiControllerTest` | cookie web, CSRF, native trust boundary, logout, login con revoke previo, body vacío |
| `ApiExceptionListenerTest` | mapeo 400/401/403/404/422/429/500 y no duplicado con `DomainExceptionListener` |
| `ApiSecurityTest` | 401/403 JSON en `/auth/me` y `/support/tickets`; entry point/access denied cableados |
| `ApiCorsTest` | preflight permitido, origen denegado, credentials, rechazo de `X-Client-Platform` |
| `TicketResponseTest` / `TicketApiResponseTest` | web `Y-m-d H:i`; API ATOM; `createdAt`; `reopened`; BR-18; técnico sin view_all y client_portal con `cancellationReason`/`notes` null |
| `TicketTimestampTest` | `createdAt` persistido/backfill desde ULID; no derivado en DTO |
| `TicketAssignmentTest` / `ReassignTicketHandlerTest` | `release()`, reassign A→B, A deja de ver, B ve; acompañantes activos; dos `save()`; `Ticket::reassign` conserva su firma; `newEmployeeId` vacío/inactivo → `ValidationException`; anterior sin assignment activa → `AssignmentNotFoundException` |
| `DoctrineTicketSearchTest` | integración MySQL: `EXISTS`/`DISTINCT` con A liberado y B activo; sin duplicados por acompañantes |
| `TicketMigrationBackfillTest` | integración: backfill exacto A→B con acompañante; `created_at` desde ULID |
| `ApiSupportTicketAuthorizationTest` | funcional con JWT/BD: `ticket.view`, `ticket.view_all`, sin permiso (403), técnico A/B |
| `TicketControllerTest` / `ClientPortalControllerTest` | web list/detail con `ticket.view_all`; `show()` recibe `activeAssignments`; formulario usa employees activos para nuevo y assignments activas para anterior; portal con `ticket.view_own`; reassign web con permiso `ticket.reassign`, ticket inexistente y assignment anterior inexistente (flash, sin 500) |
| `ApiSupportTicketModuleFindingControllerTest` / `ApiSupportRmaControllerTest` | `notes` redactadas sin `ticket.view_all`; 404 fuera de scope; dashboard 403 sin `ticket.view_all` |
| `ApiSupportTicketControllerTest::testReassignOutOfScopeReturns404` / `testReassignWithoutActiveAssignmentReturns422` | API reassign no filtra existencia, no acepta previous vacío y no captura genéricos |
| `ApiIdentityMeControllerTest` | `/auth/me` real, sin `MeQuery`; role nullable |
| `SeedRolesCommandTest` | roles con `ticket.view_all` también tienen `ticket.view` |
| `SeedDemoUsersCommandTest` | 5 usuarios, `--with-scope`, `Employee.profile=tecnico`, Location de mochila, idempotencia, dev-only |
| `OpenApiContractTest` / `composer openapi:check` | contrato sincronizado; `MeResponse.role` nullable; `TicketSchema.createdAt` requerido; controllers anotados |

### Frontend

| Comando | Cubre |
|---|---|
| `npm run typecheck` | TypeScript estricto |
| `npm run lint` | ESLint/Expo |
| `npm run lint:boundary` | no Twig, no rutas web, solo `/api/v1/` |
| `npm run test` | Jest + RNTL: session, refresh single-flight, nav, tickets |
| `npm run contract:check` | OpenAPI regenerado sin diff |
| `npm run e2e` | Playwright: login → shell → tickets → logout |
| `npm run export:web` | build web |
| `npm run export:native` | build iOS/Android sin E2E |
| `npm run check` | typecheck + lint + boundary + test + contract + export:web |
| `npm run check:full` | `check` + e2e + export:native |

### CI

- Job `frontend` obligatorio en `.github/workflows/ci.yml`: Node 24, `npm ci`, `npm run check`.
- Job `frontend-e2e` obligatorio: MySQL + migraciones + `app:permissions:seed` + `app:roles:seed` + `app:seed:admin --password=...` + `app:seed:demo-users --with-scope --force --password=...` + PHP server + build web + Playwright. La contraseña viene de `secrets.E2E_ADMIN_PASSWORD`/`secrets.E2E_DEMO_PASSWORD` y nunca se imprime.
- Job `frontend-native` obligatorio: `npm run export:native` en Node 24; no ejecuta E2E móvil.
- `phpunit.dist.xml` registra la suite `Functional` (hoy `composer test:integration` la invoca pero no existe); CI corre `phpunit` completo y `--testsuite Functional` para los tests de autorización/backfill.
- `composer check` sigue siendo backend-only; los jobs frontend son gates separados.
- `check:full` local equivale a `frontend` + `frontend-e2e` + `frontend-native` en CI.
- Hito 1 del checklist se ajusta: AUTH-01..07, 09, 10 + NAV-01..04; AUTH-08 móvil queda como validación manual/fase 2.

---

## 14. Trazabilidad de Requisitos

| Requisito | Descripción | BR | CA |
|---|---|---|---|
| `REQ-FE-001` | Login y sesión web/nativa | BR-02, BR-03, BR-15, BR-17 | CA-02..CA-08, CA-25 |
| `REQ-FE-002` | Shell y navegación por permisos | BR-05, BR-11 | CA-09, CA-13, CA-28 |
| `REQ-FE-003` | Tickets con scoping | BR-06, BR-07, BR-18 | CA-10..CA-15, CA-27, CA-29 |
| `REQ-FE-004` | Lista paginada y filtros | BR-14 | CA-16..CA-18 |
| `REQ-FE-005` | Detalle de ticket | BR-13 | CA-19 |
| `REQ-FE-006` | Errores JSON consistentes | BR-10 | CA-20 |
| `REQ-FE-007` | CORS seguro | BR-08 | CA-21 |
| `REQ-FE-008` | Frontera API/Twig | BR-01 | CA-22 |
| `REQ-FE-009` | Contrato TypeScript | BR-13, BR-14 | CA-23 |
| `REQ-FE-010` | Seeds y datos de prueba | BR-09 | CA-24 |
| `REQ-FE-011` | Build web/nativo | BR-12 | CA-26 |
| `REQ-FE-012` | Tests y CI | BR-04, BR-12 | CA-23, CA-26 |

---

## 15. Definition of Done

1. Spec aprobado por QA y humano; blockers B1–B10 y 2R-1..2R-20 cerrados.
2. Backend: tests verdes, `composer stan`, `cs`, `wiring`, `spec`, `openapi:check` verdes; `symfony/expression-language` instalado; migraciones `created_at`/`released_at` con backfill probado.
3. Frontend: `npm run check:full` verde y `public/openapi.json` sincronizado.
4. CORS probado positivo y negativo; cookies/CSRF y native trust boundary probados.
5. Seeds dev-only idempotentes y sin secretos en CI; orden de seeds documentado.
6. Crear `docs/requirements.md` con `REQ-FE-*`; actualizar `docs/dependencies.md`, `docs/folder-structure.md`, `docs/architecture.md`, `docs/roles-permissions.md`, `specs/README.md` (índice con 020) y `tasks/TODO.md`.
7. `.gitignore` cubre `frontend/node_modules`, `.expo`, `dist`, `coverage`, `playwright-report`, `test-results` y `.env.local`; `.env.example` y `frontend/.env.example` documentan CORS, cookies y `EXPO_PUBLIC_API_URL`.
8. `docs/testing/frontend-test-checklist.md` actualizado con resultados PASS/FAIL/BLOCKED.
9. `CONTEXT.md` y `tasks/IN_PROGRESS.md` reflejan el avance y el handoff.
10. No hay credenciales, tokens ni secretos en el repo.

### 15.2 Backfill exacto de `ticket_assignments.released_at`

Migración MySQL 8 idempotente, después de agregar la columna nullable:

```sql
UPDATE ticket_assignments prev
JOIN ticket_assignments next
  ON next.ticket_id = prev.ticket_id
 AND next.reassigned_from = prev.employee_id
 AND next.is_in_charge = 1
 AND (next.assigned_at > prev.assigned_at
      OR (next.assigned_at = prev.assigned_at AND next.id > prev.id))
SET prev.released_at = next.assigned_at
WHERE prev.is_in_charge = 1
  AND prev.released_at IS NULL;
```

Reglas: solo libera al anterior (`prev.employee_id = next.reassigned_from`), no toca acompañantes (`is_in_charge=0`), no pisa valores existentes (`IS NULL`) y usa `next.id` (ULID) como tie-break para reassign en el mismo segundo. Tests: A→B, B→C, A→B→A→B y dos assignments en el mismo segundo.

### 15.3 Backfill de `tickets.created_at`

```sql
SET time_zone = '+00:00';
UPDATE tickets
SET created_at = FROM_UNIXTIME(CONV(SUBSTR(id, 1, 10), 16, 10) / 1000)
WHERE created_at IS NULL;
```

Los 10 primeros chars del ULID son 48 bits en milisegundos; `FROM_UNIXTIME` recibe segundos, por eso se divide entre 1000. La sesión se fija a UTC y la migración solo actualiza `created_at IS NULL`; `TicketTimestampTest` compara el valor esperado en UTC.
