# Feature Specification: Notifications for Stock Requests

**Spec path**: `specs/011-notifications-stock-requests/spec.md`
**Created**: 2026-06-17
**Updated**: 2026-10-27
**Status**: implemented (~80%; rejected/approved/cancelled no se publican)

---

## 1. Descripción General

Enviar notificaciones automáticas cuando se realizan solicitudes de repuestos: al bodeguero cuando un técnico solicita un repuesto, y al técnico cuando el repuesto está disponible.

---

## 2. Business Rules

| # | Regla | Estado |
|---|-------|--------|
| NS‑01 | Notificar al bodeguero cuando se crea una solicitud de repuesto | ✅ |
| NS‑02 | Notificar al técnico cuando su solicitud es despachada | ✅ |
| NS‑03 | Usar Notification BC con canal in-app + email | ✅ |

---

## 3. Implementación

### Domain Events (Inventory BC)
- `RequestSubmitted` — 8 propiedades (requestId, reference, requestedByUserId, sourceResponsibleUserId, productId, quantity, sourceLocationId, notes)
- `RequestRejected`, `RequestApproved`, `RequestCancelled`, `RequestFulfilled`

### Event Publishing
- `SubmitRequestHandler` → publica `RequestSubmitted`
- `ApproveRequestHandler` → publica `RequestAwaitingTechnicianAcceptance` (no `RequestApproved`)
- `FulfillRequestHandler` → publica `RequestFulfilled`
- `RejectRequestHandler` **no publica** `RequestRejected`
- `CancelRequestHandler` publica `RequestItemCancelled` (no `RequestCancelled`)

### Cross-BC Notification Wiring
- `CrossBcDomainEventHandler` mapea:
  - `RequestSubmitted` → notifica a `sourceResponsibleUserId` + `requestedByUserId` con `EventType::REQUEST_SUBMITTED`
  - `RequestAwaitingTechnicianAcceptance`/`RequestFulfilled` → flujos vivos
  - `RequestRejected`, `RequestApproved` y `RequestCancelled` están mapeados pero **no tienen publisher** (código muerto); `RequestApproved` además usa `recipients: []`

### Notification Templates
- Seedeadas via `SeedNotificationTemplatesCommand`:
  - `REQUEST_SUBMITTED` (IN_APP + EMAIL)
  - `REQUEST_AWAITING_TECHNICIAN_ACCEPTANCE`
  - `REQUEST_REJECTED`, `REQUEST_APPROVED`, `REQUEST_CANCELLED`, `REQUEST_FULFILLED`

### Tests
- `CrossBcDomainEventHandlerTest` — verifica el mapeo de eventos, no la publicación desde Inventory

## 5. Pendiente

- Publicar `RequestRejected` desde `RejectRequestHandler`
- Publicar `RequestApproved` (o eliminar el mapping muerto) y resolver destinatario
- Publicar `RequestCancelled` o mapear `RequestItemCancelled`
- Añadir test de publicación en Inventory, no solo del handler de notificación
