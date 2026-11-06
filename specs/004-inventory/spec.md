# Feature Specification: Inventory Management

**Spec path**: `specs/004-inventory/spec.md`
**Created**: 2026-06-17
**Updated**: 2026-10-27
**Status**: implemented (~95%; persistencia completa; quedan gaps G-01/G-03/G-06)

---

## 1. Descripción General

El Bounded Context **Inventory** gestiona todo el inventario de repuestos y equipos de ACMS. Es el BC más grande del sistema (60 commands, 29 queries, 98 test files: 96 Unit + 2 Integration).

Responsabilidades:
- Catálogo de productos (con tracking type: serializado / no serializado)
- Stock serializado (partes con número de serie individual)
- Stock no serializado (partes por cantidad, con lotes)
- Transferencias de stock entre ubicaciones (reserve+split/completeTransfer)
- Reparaciones de partes (mantiene serial original)
- Transformaciones (cambia código de producto y/o serial)
- Órdenes de compra y entradas de inventario
- Solicitudes de repuestos multi-item con fulfill parcial
- Préstamos a técnicos (TechnicianLoan)
- Custodia de equipos
- Conteos físicos (PhysicalCount)
- Alertas de stock mínimo
- Mochilas auto-creadas por técnico
- Reportes: Inventario Valorizado, Movimientos de Stock (XLSX/PDF)
- Importers: Productos, Stock Serializado, Stock No Serializado, Órdenes de Compra

**Extensión target (no implementada; no afecta el ~95% actual):** `SerializedStock` y `NonserializedStock` pueden tener `photoPath`/`evidenceId` para la **foto real** del serial/lote (recepción, estado, transferencia). `Product` puede referenciar la imagen de catálogo del modelo/parte; no se duplica la imagen de catálogo por cada fila de stock.

> La lógica completa de números de parte versionados, instalación por ATM, reparaciones, transformaciones y límite de reparaciones está en [`specs/015-parts-lifecycle/spec.md`](../015-parts-lifecycle/spec.md).

---

## 2. Business Rules

| # | Regla | Descripción |
|---|-------|-------------|
| IN‑01 | **Tracking type fijo** | Una vez que un producto tiene stock, no se puede cambiar su tracking type. |
| IN‑02 | **Serial único** | Cada serialized stock tiene un serial único en el sistema. |
| IN‑03 | **Mochila auto-creada** | Al crear un técnico, se auto-crea una ubicación tipo `backpack` para su stock. |
| IN‑04 | **Transfer reserve+split** | Non-serialized: al transferir, se reduce el origen y se crea batch RESERVED. Al confirmar, se elimina RESERVED y se agrega al destino. |
| IN‑05 | **Ownership de transfers** | CancelBy → solo creador. ConfirmBy/RejectBy → solo destinatario. |
| IN‑06 | **Reparación mantiene serial** | No se permite cambiar serial al reparar (los bancos identifican seriales no originales). |
| IN‑07 | **Transformación** | Solo productos marcados `isTransformable=true`. Puede cambiar código y/o serial. |
| IN‑08 | **Multi-item request** | Cada item tiene estado propio (PENDING/FULFILLED/CANCELLED). Fulfill parcial permitido. |
| IN‑09 | **PENDING_REVIEW** | Non-serialized sospechoso sale del cajero en estado PENDING_REVIEW. |
| IN‑10 | **Scoping** | Stock: `StockViewScopeResolver` aplica en API. Movimientos: `MovementViewScopeResolver` existe pero no está cableado; el listado no filtra por creador/destinatario. |

---

## 3. Aggregates Principales

| Entidad | Tipo | Descripción |
|---------|------|-------------|
| `Product` | AR | Catálogo de productos |
| `Location` | AR | Ubicaciones (bodegas, mochilas) |
| `SerializedStock` | Entity | Stock con serial individual |
| `NonserializedStock` | Entity | Stock por cantidad/lote |
| `Movement` | AR | Transferencias de stock |
| `Repair` | AR | Reparaciones |
| `Request` | AR | Solicitudes multi-item |
| `RequestItem` | Entity | Item individual de solicitud |
| `PurchaseOrder` | AR | Órdenes de compra |
| `Entry` | AR | Entradas de inventario |
| `EntryItem` | Entity | Item de entrada |
| `TechnicianLoan` | AR | Préstamos a técnicos |
| `PhysicalCount` | AR | Conteos físicos |
| `Transformation` | AR | Transformaciones |
| `CustodyAssignment` | Read model | Custodia vía `LocationType::CUSTODY` + `Movement` + `SerializedStock`; solo existe `CustodyAssignmentResponse` (DTO). |

---

## 4. Commands (60)

| Área | Comandos |
|------|----------|
| **Producto** | `AddProduct`, `UpdateProduct`, `DeleteProduct` |
| **Ubicaciones** | `CreateLocation`, `UpdateLocation`, `DeleteLocation`, `CreateSubLocation`, `UpdateSubLocation`, `DeleteSubLocation` |
| **Transferencias** | `CreateTransfer`, `ConfirmTransfer`, `CancelTransfer`, `RejectTransfer` |
| **Reparaciones** | `StartRepair`, `CompleteRepair`, `AssignRepair`, `MarkRepairUnrepairable`, `AttachEvidence`, `RemoveEvidence`, `RegisterConsumable`, `RemoveConsumable`, `RegisterEmergencyPartUsage` |
| **Transformaciones** | `RecordTransformation` |
| **Solicitudes** | `SubmitRequest`, `ApproveRequest`, `RejectRequest`, `CancelRequest`, `FulfillRequestItem`, `AcceptByTechnician`, `RejectByTechnician` |
| **Órdenes de Compra** | `CreatePurchaseOrder`, `CreatePurchaseOrderWithItems`, `CreatePurchaseOrderFromSuggestion`, `AddPurchaseOrderItem`, `UpdatePurchaseOrder`, `CancelPurchaseOrder` |
| **Entradas** | `CreateEntry`, `UpdateEntry`, `ConfirmEntry`, `CancelEntry`, `AddEntryItem`, `DeleteEntryItem` |
| **Stock Directo** | `RegisterDirectStock` |
| **Stock Mínimo** | `DefineStockMinimum`, `DeleteStockMinimum` |
| **Préstamos** | `CreateTechnicianLoan`, `ApproveTechnicianLoan`, `CancelTechnicianLoan`, `RejectTechnicianLoan` |
| **Conteos** | `StartPhysicalCount`, `SubmitPhysicalCount`, `ApprovePhysicalCount`, `RejectPhysicalCount` |
| **Custodia** | `CreateCustodyAssignment`, `ReturnFromCustody` |
| **Importers** | `ImportProducts`, `ImportSerializedStock`, `ImportNonserializedStock`, `ImportPurchaseOrders` |
| **Otros** | `WriteOffNonserializedStock` |

---

## 5. Queries (29)

| Área | Queries |
|------|---------|
| **Producto** | `ListProducts`, `FindProductById`, `StockByProduct`, `StockOverview` |
| **Ubicaciones** | `ListLocations`, `FindLocationById`, `ListSubLocationsByLocation` |
| **Movimientos** | `ListMovements`, `FindMovementById` |
| **Reparaciones** | `ListRepairs`, `FindRepairById`, `ListRepairConsumables`, `ListRepairEvidences` |
| **Solicitudes** | `ListRequests`, `FindRequestById` |
| **Órdenes de Compra** | `ListPurchaseOrders`, `FindPurchaseOrderById`, `FindProductsByPurchaseOrder`, `GeneratePurchaseSuggestions` |
| **Entradas** | `ListEntries`, `FindEntryById` |
| **Stock** | `ListStockAlerts`, `ListStockMinimums` |
| **Préstamos** | `ListTechnicianLoans` |
| **Conteos** | `ListPhysicalCounts` |
| **Transformaciones** | `ListTransformations`, `FindTransformationById` |
| **Custodia** | `ListCustodyAssignments` |
| **Dashboard** | `InventoryDashboardMetrics` |

---

## 6. Transfer Lifecycle

```
PENDING ──startTransit()──► IN_TRANSIT ──confirmBy()──► COMPLETED
                                │                           │
                                ├──cancelBy()──► CANCELLED   │
                                └──rejectBy()──► REJECTED    │
                                                             │
                                  (old code) ────────────────┘
```

---

## 7. Cross-BC

| BC | Interacción |
|----|-------------|
| **Organization** | `StockViewScopeResolver` busca Employee.profile para scoping |
| **Organization** | `MovementViewScopeResolver` existe pero **no está cableado** (sin caller); el listado de movimientos no filtra. |
| **Client** | Solo IDs en `SerializedStock.originClientId`/`originTerminalId`; no hay dependencia directa a Client. |
| **Support** | Repuestos usados en tickets |
| **Notification** | Eventos de solicitudes → notificaciones vía CrossBcDomainEventHandler |

---

## 8. Reportes & Importers

| Tipo | Recurso | Formato | Estado |
|------|---------|---------|--------|
| Reporte | Inventario Valorizado | XLSX/PDF | ✅ |
| Reporte | Movimientos de Stock | XLSX/PDF | ✅ |
| Importer | Productos | CSV | ✅ |
| Importer | Stock Serializado | CSV | ✅ |
| Importer | Stock No Serializado | CSV | ✅ |
| Importer | Órdenes de Compra | CSV | ✅ |

> `InventoryImportController` acepta extensión `.xlsx`, pero `CsvFileParser` solo decodifica CSV; no hay parser XLSX real.

---

## 9. Known Gaps

| # | Gap | Prioridad |
|---|-----|-----------|
| G‑01 | **Movement scoping sin cablear**: `MovementViewScopeResolver` no tiene caller; los listados de movimientos no filtran por creador/destinatario. | Alta |
| G‑02 | **Préstamos (TechnicianLoan)**: ORM mapping, tabla, API, web y handlers implementados; persistencia verificada por test de integración. | Cerrado |
| G‑03 | **Conteos físicos (PhysicalCount/PhysicalCountItem)**: persistencia y movimientos `ADJUSTMENT` implementados, pero los ajustes aún no aplican cantidad al stock. | Alta |
| G‑04 | **Custodia**: flujos assign/return implementados; no hay agregado dedicado, se modela con `LocationType::CUSTODY` + `Movement`. | Cerrado |
| G‑05 | **Dashboard KPIs**: `stockByLocation()`, `totalInventoryValue()` y `valueByCategory()` implementados. | Cerrado |
| G‑06 | **Tests**: 96 Unit + 2 Integration; todos los handlers tienen test, pero la cobertura de integración es mínima. | Media |
| G‑07 | **Persistencia completa**: las 6 entidades (`Consumable`, `PhysicalCount`, `PhysicalCountItem`, `RepairEvidence`, `SubLocation`, `TechnicianLoan`) tienen ORM mapping, tabla, migración y test de integración. | Cerrado |
| G‑08 | **Entrada unificada con/sin OC**: `EntryItem` ya admite `purchaseOrderItemId = null`, pero la UI de Entradas exige OC y `RegisterDirectStock` es un flujo paralelo que no crea `Entry`, ignora `registeredById` y no registra origen ni costo. No existe `sourceType` (`purchase_order`, `opening`, `found`, `donation`, `return`, `unknown`), `purchaseOrderId` de cabecera ni costos persistidos. Propuesta: una sola pantalla "Registrar stock" con modo **Con OC** (una OC por entrada, selecciona líneas y actualiza recibido/estado) y **Sin OC** (múltiples líneas: producto, ubicación, cantidad/serial, origen/referencia); ambos crean `Entry` + stock + `Movement ENTRY` con trazabilidad a `EntryItem`; costo total/unitario nullable (`null` = desconocido) y nunca se inventa una compra; capas/valoración en 016. Serial único global (IN-02). → [Spec 021](../021-inventory-stock-entry/spec.md). | Cerrado (API-first, spec 021) |
