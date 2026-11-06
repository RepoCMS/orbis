# Feature Specification: Notification

**Spec path**: `specs/006-notification/spec.md`
**Created**: 2026-06-17
**Last updated**: 2026-10-27 (auditoría de specs base: cobertura de plantillas, retry y migraciones)
**Status**: implemented (~85%)
**Previous status**: ~60% (spec esqueleto de 65 líneas, desactualizado — describía el BC como "sin ORM mappings ni integración real", lo cual es FALSO)

---

## 1. Descripción General

El Bounded Context **Notification** gestiona el envío de notificaciones a través de múltiples canales con arquitectura fire-and-forget. Está compuesto por 96 archivos PHP:

- **Dominio completo**: 3 entidades, 4 enums, 3 value objects, 3 interfaces de repositorio, 2 servicios de dominio, 8 excepciones.
- **Aplicación completa**: 8 Commands + Handlers, 1 Message, 5 Queries + Handlers, 4 Response DTOs, 2 servicios (TemplateVariableResolver, SecurityUserResolverInterface), 6 excepciones.
- **Infraestructura completa**: 3 repositorios Doctrine + 3 mappings XML + 7 DBAL types, 4 channel senders, 2 comandos de consola, 1 EventListener, 1 Messenger handler cross-BC (107 eventos), NotificationDispatcher, 5 contact resolvers, SecurityUserResolver, NotificationTemplateRenderer.
- **Presentación completa**: 8 controllers HTTP (4 API + 4 web), templates Twig (`templates/notification/`), Stimulus `notification_badge_controller.js`.

La estructura está completa. El gap principal es la **cadena funcional cross-BC**: 107 eventos mapeados, 103 con plantilla, pero 15 handlers usan `recipients: []` y 12 construyen la lista en runtime (puede quedar vacía). Cuatro eventos mapeados no tienen plantilla: `ClientSaleOrderCreated`, `RoleCreated`, `RoleDeleted` y `RolePermissionsUpdated`.

---

## 2. Business Rules

| # | Regla | Estado |
|---|-------|--------|
| NO‑01 | **Fire-and-forget**: las notificaciones se envían sin esperar confirmación (async) | ✅ Implementado |
| NO‑02 | **Retención 3 meses**: logs se purgan con `purgeOlderThan(-3 months)` | ✅ Implementado |
| NO‑03 | **Canales**: In-App, Email, SMS, WhatsApp. MVP: SMS y WhatsApp solo log | ✅ Implementado (Email real vía Symfony Mailer; SMS/WhatsApp stubs) |
| NO‑04 | **Contactos resueltos desde BC origen** vía tagged resolvers (User, Contact, Employee, Location) | ✅ Implementado |
| NO‑05 | **Seguridad**: eventos de seguridad (activación de cuenta, reset de password) se envían SOLO por email, sin pasar por preferencias | ✅ Implementado (`NotificationDispatcher::SECURITY_EVENTS`) |
| NO‑06 | **Preferencias**: por destinatario + canal + evento; in-app no desactivable | ✅ Implementado (`CannotDisableInAppException`) |
| NO‑07 | **Sin plantilla → sin envío**: si no existe `NotificationTemplate` para (eventType, channel), la notificación NO se despacha (`continue` en dispatcher) | ⚠️ Implementado; solo 4/107 eventos mapeados no tienen plantilla |
| NO‑08 | **Retry**: solo desde estado FAILED; resetea a PENDING y re-despacha `SendNotificationMessage` | ✅ Implementado |
| NO‑09 | **Intentos**: máx. 3 intentos por log (`attemptCount >= 3` → FAILED) | ✅ Implementado |

---

## 3. Entities

| Entidad | Descripción | Estado |
|---------|-------------|--------|
| `NotificationLog` | Log de envío. Máquina de estados PENDING → SENT / FAILED (3 intentos máx.), `markAsRead()` solo IN_APP, `readAt`, `referenceType`/`referenceId` para trazabilidad del recurso origen | ✅ Implementado (entity + `.orm.xml` tabla `notification_logs`) |
| `NotificationTemplate` | Plantilla por (eventType, channel): subject + bodyTemplate con variables `{{var}}`, `isActive` | ✅ Implementado (entity + `.orm.xml` tabla `notification_templates`) |
| `NotificationPreference` | Preferencia por (recipientType, recipientId, channel, eventType) con `isEnabled`; canal IN_APP no desactivable | ✅ Implementado (entity + `.orm.xml` tabla `notification_preferences`) |

**Mappings**: `NotificationLog.orm.xml`, `NotificationTemplate.orm.xml`, `NotificationPreference.orm.xml` — tablas **sin prefijo** `orbis_` (discrepancia con ADR-013, ver §9).

**Migraciones:** `Version20260807140000` crea `notification_logs`, `notification_templates` y `notification_preferences`; el proyecto tiene 34 migraciones.

---

## 4. Enums, Value Objects y Domain Services

| Tipo | Nombre | Detalle |
|------|--------|---------|
| Enum | `EventType` | **108 cases** (eventos de negocio de los BCs origen: Support tickets, Expense, Identity, Inventory stock/requests, Organization empleados/vacaciones/sobretiempo/zonas/períodos/ciudades, Client). 107 están mapeados en el handler cross-BC; `WARRANTY_EXPIRING_SOON` es un case **huérfano** (tiene plantilla en el seed pero ningún evento real lo dispara) |
| Enum | `NotificationChannel` | `in_app`, `email`, `whatsapp`, `sms` |
| Enum | `NotificationStatus` | `pending`, `sent`, `failed` |
| Enum | `RecipientType` | `employee`, `contact`, `user`, `location` |
| VO | `NotificationLogIdValueObject`, `NotificationPreferenceIdValueObject`, `NotificationTemplateIdValueObject` | ULID 26 chars, custom DBAL types registrados |
| Domain Service | `ChannelSenderInterface` | Puerto de envío por canal (4 implementaciones) |
| Domain Service | `ContactResolverInterface` | Puerto de resolución de contactos (tagged resolvers) |

---

## 5. Commands (8 + 1 Message)

| Comando | Descripción | Estado |
|---------|-------------|--------|
| `SendNotification` | Crea `NotificationLog` (PENDING) y despacha `SendNotificationMessage` a `async_notifications` | ✅ Implementado |
| `SendNotificationMessage` (Message async) | Ejecuta el sender del canal, `markSent()` / `markFailed()` | ✅ Implementado |
| `CreateNotificationTemplate` | Crea plantilla (valida duplicados eventType+channel, vars permitidas) | ✅ Implementado |
| `UpdateNotificationTemplate` | Actualiza plantilla | ✅ Implementado |
| `MarkNotificationRead` | Marca leída (solo IN_APP) | ✅ Implementado |
| `MarkAllNotificationsRead` | Marca todas las de un employeeId | ✅ Implementado |
| `RetryNotification` | Solo FAILED → `retry()` (PENDING, intentos 0) | ⚠️ **No re-despacha el mensaje de envío** (gap) |
| `UpdateNotificationPreference` | Actualiza preferencia | ✅ Implementado |
| `CleanupOldNotifications` | Purgar logs > 3 meses (`purgeOlderThan`) | ✅ Implementado |

---

## 6. Queries (5 + 4 Responses)

| Query | Descripción | Estado |
|-------|-------------|--------|
| `ListInboxNotifications` | Inbox por employeeId (scope), con paginación | ✅ Implementado |
| `CountUnreadNotifications` | Conteo no leídas (badge) | ✅ Implementado |
| `ListNotificationLogs` | Historial admin (scope por permisos) | ✅ Implementado |
| `ListNotificationTemplates` | Lista plantillas admin | ✅ Implementado |
| `ListNotificationPreferences` | Lista preferencias admin | ✅ Implementado |
| Responses | `InboxNotificationResponse`, `NotificationLogResponse`, `NotificationTemplateResponse`, `NotificationPreferenceResponse` | ✅ Implementado |

---

## 7. Cross-BC (el corazón del BC)

### 7.1 Flujo

```
Domain Entity (BC A) → domainEvent → SymfonyDomainEventPublisher (Shared)
  → DomainEventBridgeSubscriber (Shared) → DomainEventMessage → transporte async_events
  → CrossBcDomainEventHandler (Notification, 107 métodos on*)
  → NotificationDispatcher::dispatchForEvent(eventType, recipients, subject, bodyTemplate, vars, reference)
    → por cada canal: template en BD? (NO → continue) → preferencias (NO para security)
    → contact resolver (solo EMAIL/WHATSAPP/SMS) → TemplateVariableResolver.render
    → SendNotificationCommand (sync) → SendNotificationHandler → NotificationLog + SendNotificationMessage (async_notifications)
    → SendNotificationMessageHandler (EventListener) → ChannelSender → markSent/markFailed
```

### 7.2 Cobertura de eventos (verificado 2026-10-27)

| Métrica | Conteo | % |
|---------|--------|---|
| Eventos mapeados en `CrossBcDomainEventHandler` | **107** | 100% |
| Con plantilla seedeada (204 entradas, 104 event types) | **103** | 96% |
| Sin plantilla → dispatcher hace `continue` | **4** | 4% |
| Handlers con `recipients: []` literal | **15** | 14% |
| Handlers que construyen `$recipients` en runtime | **12** | 11% |
| Eventos con test en `CrossBcDomainEventHandlerTest` | **29** | 27% |

**Eventos sin plantilla (4):** `ClientSaleOrderCreated`, `RoleCreated`, `RoleDeleted`, `RolePermissionsUpdated`.

**Eventos solo IN_APP (4):** `TicketFindingRegistered`, `TicketReopened`, `TicketJourneyStarted`, `TicketWaitingStarted`.

> La entrega efectiva depende además de que el resolver produzca destinatarios: 15 handlers usan lista vacía y 12 la construyen condicionalmente. El catálogo tiene 204 filas para 104 event types; `WARRANTY_EXPIRING_SOON` está seedeado pero no mapeado.

### 7.3 Contact Resolvers (tagged `app.notification_contact_resolver`)

| Resolver | RecipientType | BC origen | Estado |
|----------|---------------|-----------|--------|
| `UserContactResolver` | `user` | Identity (User) + Organization (Employee.userId) + Client (Contact.userId) — fallback username | ✅ |
| `ClientContactResolver` | `contact` | Client (Contact) | ✅ |
| `OrganizationContactResolver` | `employee` | Organization (Employee) | ✅ |
| `LocationContactResolver` | `location` | Inventory (Location.employeeId) → Organization (Employee) | ✅ |
| `ChainContactResolver` | — | Orquesta los 4 con `!tagged_iterator` | ✅ |

**⚠️ TODO obsoleto en código**: `onStockBelowThreshold()` contiene un comentario "Se necesita un LocationContactResolver" pero el resolver YA existe y está wired desde 2026-07. Limpiar el TODO.

### 7.4 BCs origen consumidos

| BC | Eventos mapeados | Contactos vía |
|----|------------------|---------------|
| **Client** | 29 (clientes, contactos, terminales, asignaciones, contratos, garantías, SLA policy) | ClientContactResolver / UserContactResolver |
| **Organization** | 24 (empleados, vacaciones, sobretiempo, zonas, períodos especiales, ciudades) | OrganizationContactResolver |
| **Support** | 18 (tickets + SLA) | UserContactResolver / OrganizationContactResolver |
| **Identity** | 14 (seguridad, roles, MFA, registros) | UserContactResolver |
| **Inventory** | 13 (stock, solicitudes de repuesto, productos, entradas) | LocationContactResolver / OrganizationContactResolver |
| **Expense** | 9 (liquidaciones, adelantos) | OrganizationContactResolver |

---

## 8. Channels (4)

| Canal | Clase | Estado |
|-------|-------|--------|
| **Email** | `EmailChannelSender` | ✅ **Real** — Symfony Mailer + `MAILER_FROM_EMAIL`, resuelve contacto y lanza si no hay email |
| **In-App** | `InAppChannelSender` | ✅ Implementado (el log en BD es el "delivery"; inbox lo consume) |
| **SMS** | `SmsChannelSender` | ⚠️ Stub — solo `LoggerInterface::info`, sin provider |
| **WhatsApp** | `WhatsAppChannelSender` | ⚠️ Stub — solo log (decisión MVP vigente; Twilio/WATI para producción) |

`SendNotificationMessageHandler` inyecta los 4 senders, ejecuta en `try/catch` y actualiza el log (`markSent`/`markFailed`); reintentos del transporte `async_notifications`: 5 con backoff 10s ×3 (máx. 1h).

---

## 9. Presentation & UI

| Controller | Ruta | Permiso |
|------------|------|---------|
| `ApiNotificationInboxController` | `/api/v1/notifications/inbox` (+ unread-count, read, read-all) | IS_AUTHENTICATED |
| `ApiNotificationLogController` | `/api/v1/notifications/logs` (+ retry) | notification.admin |
| `ApiNotificationTemplateController` | `/api/v1/notifications/templates` (list, create, update) | notification.admin |
| `ApiNotificationPreferenceController` | `/api/v1/notifications/preferences` (list, update) | notification.admin |
| `WebNotificationController` | `/notifications/inbox`, `/badge`, `/admin`, `/admin/templates/{id}/update`, `/admin/logs/{id}/retry` | IS_AUTHENTICATED / notification.admin |
| `NotificationLogController` | `/notifications/logs` (list, show, retry) | notification.admin |
| `NotificationTemplateController` | `/notifications/templates` (list, new, create, show, edit, update) | notification.admin |
| `NotificationPreferenceController` | `/notifications/preferences` (list, toggle) | notification.admin |

Frontend: templates Twig `templates/notification/` (admin.html.twig con tabs Plantillas/Historial + KPIs, inbox, etc.) y Stimulus `notification_badge_controller.js` (polling del badge).

---

## 10. Wiring (verificado 2026-10-27: `php bin/wiring-check.php` → 349 targets, **0 huérfanos**)

### Commands

| Command | Caller real |
|---------|-------------|
| `SendNotificationCommand` | `NotificationDispatcher::dispatchForRecipient()` (`src/app/Notification/Infrastructure/Service/NotificationDispatcher.php:113` — vía MessageBus desde `CrossBcDomainEventHandler`) |
| `CreateNotificationTemplateCommand` | `ApiNotificationTemplateController:65` (POST `/api/v1/notifications/templates`), `NotificationTemplateController:95` (POST `/notifications/templates/new`) |
| `UpdateNotificationTemplateCommand` | `ApiNotificationTemplateController:100` (PUT), `NotificationTemplateController:207` (POST/PUT), `WebNotificationController:211` (POST `/admin/templates/{id}/update`) |
| `MarkNotificationReadCommand` | `ApiNotificationInboxController:74` (POST `/inbox/{id}/read`), `WebNotificationController:88` (POST `/inbox/{id}/read`) |
| `MarkAllNotificationsReadCommand` | `ApiNotificationInboxController:92` (POST `/inbox/read-all`), `WebNotificationController:117` (POST `/inbox/read-all`) |
| `RetryNotificationCommand` | `ApiNotificationLogController:49` (POST `/logs/{id}/retry`), `NotificationLogController:97`, `WebNotificationController:238` (POST `/admin/logs/{id}/retry`) |
| `UpdateNotificationPreferenceCommand` | `ApiNotificationPreferenceController:59` (PATCH `/preferences/{id}`), `NotificationPreferenceController:71` (POST `/preferences/{id}/toggle`) |
| `CleanupOldNotificationsCommand` | `CleanupNotificationsCommand` (console `orbis:notifications:cleanup`, `CleanupNotificationsCommand.php:31`) — requiere cron |

### Messages

| Message | Caller | Transporte |
|---------|--------|-----------|
| `SendNotificationMessage` | `SendNotificationHandler:43` (tras crear el log) | `async_notifications` (5 retries) |
| `DomainEventMessage` (cross-BC) | `DomainEventBridgeSubscriber` (Shared Kernel) publica todos los domain events | `async_events` (3 retries) |

### Queries

| Query | Caller real |
|-------|-------------|
| `ListInboxNotificationsQuery` | `ApiNotificationInboxController:37`, `WebNotificationController:54` |
| `CountUnreadNotificationsQuery` | `ApiNotificationInboxController:57`, `WebNotificationController:61`, `WebNotificationController:141` (badge) |
| `ListNotificationLogsQuery` | `ApiNotificationLogController:28`, `NotificationLogController:34`, `NotificationLogController:67`, `WebNotificationController:169` (admin) |
| `ListNotificationTemplatesQuery` | `ApiNotificationTemplateController:31`, `NotificationTemplateController:31,127,155,189`, `WebNotificationController:163` (admin) |
| `ListNotificationPreferencesQuery` | `ApiNotificationPreferenceController:34`, `NotificationPreferenceController:44` |

### Handlers / Subscribers

| Handler | Disparado por |
|---------|---------------|
| `CrossBcDomainEventHandler` | 107 eventos de negocio vía `DomainEventMessage` (async_events) — `#[AsMessageHandler]` |
| `SendNotificationMessageHandler` | `SendNotificationMessage` (async_notifications) — `#[AsMessageHandler]` |
| `ContactResolverInterface` → `ChainContactResolver` | `NotificationDispatcher`, `TemplateVariableResolver`, `EmailChannelSender` (DI) |

### Servicios de aplicación registrados en `services.yaml`

| Interface | Implementación |
|-----------|----------------|
| `NotificationLogRepositoryInterface` | `DoctrineNotificationLogRepository` |
| `NotificationTemplateRepositoryInterface` | `DoctrineNotificationTemplateRepository` |
| `NotificationPreferenceRepositoryInterface` | `DoctrineNotificationPreferenceRepository` |
| `ContactResolverInterface` | `ChainContactResolver` + `!tagged_iterator app.notification_contact_resolver` (4 resolvers) |
| `SecurityUserResolverInterface` | `SecurityUserResolver` |

---

## 11. Known Gaps (priorizados)

| # | Gap | Evidencia | Prioridad |
|---|-----|-----------|-----------|
| G‑01 | **Destinatarios incompletos**: 15 handlers usan `recipients: []` y 12 construyen la lista en runtime; la entrega depende de datos/resolvers. | `CrossBcDomainEventHandler.php` | 🔴 Alta |
| G‑02 | **4/107 eventos sin plantilla**: `ClientSaleOrderCreated`, `RoleCreated`, `RoleDeleted`, `RolePermissionsUpdated`. | `SeedNotificationTemplatesCommand` | 🔴 Alta |
| G‑03 | **Retry manual**: cerrado — `RetryNotificationHandler` resetea y despacha `SendNotificationMessage`. | `RetryNotificationHandler.php:44` | ✅ Cerrado |
| G‑04 | **Migraciones**: cerrado — `Version20260807140000` crea las 3 tablas; el proyecto tiene 34 migraciones. | `migrations/` | ✅ Cerrado |
| G‑05 | **Tests**: 12 archivos / 123 tests; faltan dispatcher, channels, cleanup y seed. | `tests/Unit/Notification/` | 🟠 Media |
| G‑06 | **SMS stub** (log-only) — sin provider real | `SmsChannelSender` | 🟡 Media |
| G‑07 | **Inbox por employeeId**: las notificaciones `RecipientType::USER` (Identity: seguridad, roles) no aparecen en el inbox web del usuario (filtra por employeeId) | `ListInboxNotifications` / `MarkAllNotificationsRead` | 🟡 Media |
| G‑08 | **WhatsApp stub** (decisión MVP vigente — Twilio/WATI producción) | `WhatsAppChannelSender` | 🟡 Baja |
| G‑09 | **TODO obsoleto** en `onStockBelowThreshold` (dice que falta LocationContactResolver, ya existe) | `CrossBcDomainEventHandler.php` | ⚪ Limpieza |

---

## 12. Tests (12 archivos / 123 tests)

| Archivo | Tests |
|---------|-------|
| `CrossBcDomainEventHandlerTest` | 29 |
| `NotificationLogTest` | 17 |
| `NotificationTemplateTest` | 10 |
| `TemplateVariableResolverTest` | 9 |
| `NotificationPreferenceTest` | 9 |
| `SendNotificationMessageHandlerTest` | 9 |
| `ApiNotificationInboxControllerTest` | 9 |
| `ApiNotificationPreferenceControllerTest` | 8 |
| `ApiNotificationTemplateControllerTest` | 7 |
| `UserContactResolverTest` | 6 |
| `CreateNotificationTemplateHandlerTest` | 5 |
| `ApiNotificationLogControllerTest` | 5 |

Sin tests: `NotificationDispatcher`, channels, contact resolvers restantes, `SeedNotificationTemplatesCommand` y `CleanupNotificationsCommand`.

---

## 13. Resumen de estado por componente

| Componente | Estado | Detalle |
|------------|--------|---------|
| Domain (entities, enums, VOs, interfaces, exceptions) | ✅ 100% | completo |
| Application (8 commands, 5 queries, handlers, responses) | ✅ 100% | completo |
| Persistence (3 repos Doctrine, 3 mappings, 7 DBAL types) | ✅ 100% | completo; migración `Version20260807140000` |
| Channels | ⚠️ 50% | Email real + In-App; SMS y WhatsApp stubs |
| Presentation (8 controllers + Twig + Stimulus) | ✅ 100% | completo |
| Cross-BC wiring (handler + dispatcher + resolvers) | ⚠️ ~90% | 107 mapeados; 103 con plantilla; 15 listas vacías + 12 condicionales |
| Retención 3 meses | ✅ 100% | `orbis:notifications:cleanup` (requiere cron) |
| Tests | ⚠️ ~70% | 123 tests; faltan dispatcher, channels y seed |
| Migraciones | ✅ 100% | 3 tablas versionadas |

**Evaluación global: ~85%** (estructura 100%, cadena cross-BC ~90%, tests de dispatcher/channels pendientes).
