# Feature Specification: Cross-Boundary Context Integration

**Spec path**: `specs/009-cross-bc/spec.md`
**Created**: 2026-06-17
**Status**: implemented (~85%; cascada Client→Identity aún sync)

---

## 1. Descripción General

Las interacciones entre Bounded Contexts en Orbis siguen reglas estrictas de DDD. Este spec documenta los puntos de integración y garantiza que solo IDs crucen entre BCs.

---

## 2. Reglas Cross-BC

| # | Regla | Descripción |
|---|-------|-------------|
| X‑01 | **Solo IDs entre BCs** | Nunca instanciar entidades de otro BC. Solo referencias por ID. |
| X‑02 | **Async para eventos cross-BC** | Usar Messenger async. Sync solo para intra-BC. |
| X‑03 | **Guards padre inactivo** | Si un cliente es desactivado, sus contactos y terminales también. |
| X‑04 | **Cascada desactivación** | Client INACTIVE → Contacts INACTIVE → Users deactivated. Employee INACTIVE → User deactivated. |

---

## 3. Mapa de Interacciones

| BC Origen | BC Destino | Tipo | Mecanismo |
|-----------|-----------|------|-----------|
| Client | Identity | Escritura | `ContactStatusCascadeHandler` (Messenger async) para `ContactDeactivated/Reactivated`; `DeactivateClientHandler` desactiva contactos y users en **sync** (viola X‑02). |
| Organization | Identity | Escritura | `EmployeeStatusCascadeHandler` (Messenger async). No existe listener sync. |
| Identity | Organization | Lectura | `CrossBcUserEmailResolver` busca Employee por userId |
| Identity | Client | Lectura | `CrossBcContactFinder::findById()` busca Contact por `contactId` (no por userId). |
| Organization | Support | Lectura | `TerminationVerificationService` consulta tickets activos |
| Inventory | Organization | Lectura | `StockViewScopeResolver` consulta Employee.profile |
| Location | Client | Lectura | `cityId` en Site referencia Location |
| Location | Organization | Lectura | `cityIds` en ServiceZone referencia Location |

---

## 4. Domain Events Cross-BC

| Evento | BC Origen | Suscriptor | BC Destino | Sync/Async |
|--------|-----------|------------|-----------|------------|
| `ClientDeactivated` | Client | `CrossBcDomainEventHandler` | Notification | Async |
| `ClientReactivated` | Client | `CrossBcDomainEventHandler` | Notification | Async (evento sin publisher actual) |
| `ContactDeactivated` | Client | `ContactStatusCascadeHandler` | Identity | Async |
| `ContactReactivated` | Client | `ContactStatusCascadeHandler` | Identity | Async |
| `EmployeeDeactivated` | Organization | `EmployeeStatusCascadeHandler` | Identity | Async |
| `EmployeeReactivated` | Organization | `EmployeeStatusCascadeHandler` | Identity | Async |
| `EmployeeDeleted` | Organization | `EmployeeStatusCascadeHandler` | Identity | Async |
| `SlaAboutToExpire` | Support | `CrossBcDomainEventHandler` | Notification | Async |
| `SlaBreached` | Support | `CrossBcDomainEventHandler` | Notification | Async |

---

## 5. Known Gaps

| # | Gap | Prioridad |
|---|-----|-----------|
| G‑01 | **Cascada Client→Identity sync**: `DeactivateClientHandler` llama directamente a `DeactivateUserHandler`; no usa eventos async. `ContactStatusCascadeHandler` sí es async. | Alta |
| G‑02 | **SLA → Notification**: cerrado; `CrossBcDomainEventHandler` maneja `SlaAboutToExpire` y `SlaBreached`. | ✅ Cerrado |
| G‑03 | **Tests de integración cross-BC**: 6 archivos cross-BC, pero solo `tests/Integration/Client/ClientContactCascadeTest.php` es integración real; el resto usa mocks. | Alta |
| G‑04 | **Cascada de terminales**: X‑03 exige desactivar terminales al desactivar cliente; `DeactivateClientHandler` solo toca contactos/users. | Alta |
| G‑05 | **Reactivación de cliente**: no existe `ReactivateClient`; `ClientReactivated` no tiene publisher y la cascada de reactivación no está implementada. | Media |
