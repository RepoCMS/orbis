# Feature Specification: SparePart Request Scope

**Spec path**: `specs/010b-sparepart-request-scope/spec.md`
**Created**: 2026-06-17
**Updated**: 2026-10-27
**Status**: implemented (SP-01; reserva de mochila y scope por zona pendientes)

---

## 1. Descripción General

Controlar el alcance de las solicitudes de repuestos: un técnico solo puede solicitar repuestos para tickets que tiene asignados, y solo desde su mochila (ubicación de inventario).

---

## 2. Business Rules

| # | Regla | Estado |
|---|-------|--------|
| SP‑01 | Técnico solo solicita repuestos para tickets donde está asignado | ✅ |
| SP‑02 | Los repuestos solicitados se reservan de la mochila del técnico | ❌ El `locationId` se resuelve pero no se usa; no hay reserva de stock. |
| SP‑03 | Un supervisor puede solicitar para cualquier ticket de su zona | ❌ No hay filtro por zona: un no-técnico obtiene scope `null` (sin restricción). |

---

## 3. Implementación

### Application Layer
- `SparePartViewScopeResolver` — resuelve scope según perfil del empleado
- `SparePartScope` — DTO con `employeeId` y `locationId`
- Inyectado en `RequestPendingSparePartHandler`, `RegisterSparePartHandler`, `ListTicketPendingSparePartsHandler` y `ListTicketSparePartsHandler`
- Configurado en `services.yaml` (autowire binding)

### Comportamiento
- **Técnico**: scope resuelve su `locationId` (mochila). Solo ve/usa stock de su mochila.
- **No técnico** (supervisor/admin): scope = null (sin restricción).

### Tests
- `SparePartViewScopeResolverTest` (4 tests)
- `RequestPendingSparePartHandlerTest` — happy path; el repo de empleados devuelve `null`, no prueba scoping
- `RegisterSparePartHandlerTest` — happy path; no prueba scoping

---

## 4. Pendiente

- Reserva real de stock desde la mochila (SP-02)
- Scope por zona para supervisores (SP-03)
- Tests de scoping en los handlers de comando (hoy usan `null`)

> El scoping de las queries de listado ya está implementado y cableado.
