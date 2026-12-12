# Module: Inventory

## Overview

The **Inventory** Bounded Context manages product tracking, stock levels, purchase orders, requests, transfers, and repair workflows within the Orbis platform. It integrates deeply with Support (spare parts), Location (storage), and Organization (responsible personnel).

## Core Responsibilities

- Product catalog management
- Stock tracking (serialized and non-serialized)
- Purchase order lifecycle
- Stock request/approval workflow
- Internal transfers between locations
- Repair management for technician loans
- Physical inventory counts
- Stock minimum thresholds and alerts

## Status

- **Progress:** ~98% (015 Parts Lifecycle y primer bloque de 016 implementados; G-01/G-03/G-06 abiertos; UI web legacy)
- **Tests:** 582 tests de Inventory; 2.294 tests globales / 6.459 assertions (2026-12-03)
- **Reports:** ValuedInventory, Movement, ResignationReturn, PhysicalCount
- **Importers:** Productos, Stock serializado, Stock no serializado, Órdenes de Compra, Baseline de partes por terminal
- **Dashboard:** API-only

## Domain Model

### Aggregate: Product

| Field | Type | Description |
|-------|------|-------------|
| `id` | `ProductIdValueObject` (ULID) | Unique identifier |
| `name` | `ProductNameValueObject` | Product name |
| `type` | `ProductType` | `serialized` / `non_serialized` |
| `isConsumable` | `bool` | Is consumable item? |

### Aggregate: Stock

Tracks available quantity per location, with transaction logging for all movements.

### Aggregate: Supplier (016)

Proveedor de compras con `code` único, nombre, país, moneda ISO 4217 y términos de pago; estado activo/inactivo. Catálogo CRUD expuesto en `/api/v1/inventory/suppliers`.

### Aggregate: PurchaseOrder

Manages procurement from suppliers with line items, approval workflow, and receiving. Since 016 a PO is created as `DRAFT` via API, transitions to `OPEN` on send, and only `OPEN`/`PARTIAL` orders can receive stock. Tracks `supplierId`, `currency`, `exchangeRate`, `incoterm`, `orderedAt`, `expectedAt`, `sentAt` and `closedAt`. Lines (`PurchaseOrderItem`) track `partNumberRevisionId`, `description`, `unitPrice`, `discount`, `taxRate`, `expectedAt`, `status` (`pending`/`partial`/`received`/`backorder_closed`), `notes` and backorder metadata.

### Aggregate: Entry

Canonical stock receipt (ADR-013). Every manual/API stock increase creates an `Entry` with mandatory `sourceType` (`purchase_order`, `opening`, `found`, `donation`, `return`, `unknown`) and optional purchase order. Items carry product/location, serials or quantity, optional `purchaseOrderItemId`, unit cost, `condition` (`good`/`damaged`/`incomplete`) and `notes`. Confirmation is transactional and recalculates purchase order status.

### Aggregate: EntryProcurement (016)

Extensión 1:1 de una entrada de compra con `supplierInvoice`, `packingList`, `currency` ISO 4217, `exchangeRate`, `receivedAt`, `receivedBy`, `evidenceIds` y `notes`. Solo aplica a entradas `purchase_order` en estado borrador; se registra con `PUT /api/v1/inventory/entries/{id}/procurement` (`inventory.create`).

### Aggregate: CostLayer / LandedCost / CostLayerAdjustment (016)

`CostLayer` registra el costo por recepción o apertura (`receivedQuantity`, `remainingQuantity`, `unitCost`, `baseUnitCost`, `currency`, `exchangeRate`, `source`). `LandedCost` agrupa costos adicionales (flete, seguro, aduana, etc.) y se distribuye por valor, peso o cantidad según ADR-019. `CostLayerAdjustment` audita la porción asignada a capas ya consumidas. El consumo FIFO se centraliza en `CostLayerAllocationService` y se usa en write-off y transformación.

### Aggregate: Request

Internal stock requests with approval workflow.

### Aggregate: Transfer

Inter-location transfers with confirmation tracking.

### Aggregate: Repair

Manages technician equipment repair with loan/return lifecycle.

### Aggregate: PhysicalCount

Cycle count and full physical inventory management.

### Aggregate: PartInstance (015)

Unidad física trazable de una parte: número de parte/revisión, condición, estado (`registered`, `in_stock`, `installed`, `removed`, `in_lab`, `repaired`, `transformed`, `scrapped`, `lost`, `consumed`), `reconditionCount`, override de límite de reparaciones y vínculo 1:1 opcional con `SerializedStock`.

### Aggregate: PartNumberRevision (015)

Historial de números de parte por producto y fuente (`e_partner`, `manual`, `legacy`, `import`); la revisión `active` es única por producto y alimenta la proyección `Product.productCode`.

### Aggregate: PartInstallation / PartReturn (015)

`PartInstallation` registra ubicación física en terminal (`terminalAssignmentId`, `modulePath`, `positionCode`), snapshots de estado y cierre por remoción. `PartReturn` registra retorno, diagnóstico, destino (`stock`, `lab`, `transformation`, `scrap`) y evidencias.

### Aggregate: RepairPolicy / RepairTemplate / RepairSuggestedPart (015)

`RepairPolicy` define máximo de reparaciones y aprobación por producto/categoría; `RepairTemplate` y `RepairSuggestedPart` componen el catálogo de reparación (acciones, tests, partes sugeridas, roles).

### Aggregate: ModelBomLine / PartCompatibility (015)

BOM por modelo/módulo/tipo genérico con vigencia y precedencia (`model` > `module_type` > `generic`); compatibilidad entre productos/partes con relación (`replaces`, `compatible_with`, `alternative`).

## Commands (Key Subset)

- `AddProduct` — Create new product
- `UpdateProduct` — Update product details
- `DeleteProduct` — Delete product
- `ImportProducts` — Import product catalog
- `CreateEntry` / `UpdateEntry` / `AddEntryItem` / `DeleteEntryItem` / `ConfirmEntry` / `CancelEntry` — Unified stock receipt
- `RegisterEntryProcurement` — Register supplier invoice/packing/currency/evidence for a purchase entry
- `RegisterLandedCost` / `AllocateLandedCost` — Register and distribute additional landed costs
- `RegisterPartCostLayer` — Register opening/manual/adjustment cost layer with evidence
- `RegisterConsumable` — Register consumable usage
- `ImportSerializedStock` — Import serialized stock
- `ImportNonserializedStock` — Import non-serialized stock
- `CreatePurchaseOrder` — Create PO
- `CreatePurchaseOrderFromSuggestion` — Auto-sourced PO
- `UpdatePurchaseOrder` — Update PO
- `SendPurchaseOrder` — Transition draft PO to open
- `CreateSupplier` / `UpdateSupplier` — Supplier catalog
- `ApprovePhysicalCount` — Approve count
- `SubmitRequest` — Submit stock request
- `ApproveRequest` — Approve request
- `CreateTransfer` — Initiate transfer
- `ConfirmTransfer` — Confirm transfer received
- `StartRepair` — Begin repair process
- `CompleteRepair` — Complete repair
- `SendPartToLab` — Send part/stock to laboratory (opens repair)
- `TransformPart` — Transform a part into a new product/serial
- `RegisterPartInstance` / `RegisterPartRevision` / `SupersedePartNumber` — Part traceability
- `InstallPart` / `RemovePart` / `RegisterPartReturn` / `ScrapPart` — Field lifecycle
- `OverrideRepairLimit` / `SetRepairPolicy` — Repair limits
- `RegisterTerminalPartBaseline` / `ImportTerminalParts` / `BackfillPartInstances` — Baseline and migration
- `CreateModelBomLine` / `UpdateModelBomLine` / `CreatePartCompatibility` — BOM/catalog
- `CreateRepairTemplate` / `UpdateRepairTemplate` — Repair catalog
- `RegisterEmergencyPartUsage` — Record emergency part usage

## Queries

- `ListProducts` — Paginated product list
- `FindProductById` — Find product
- `StockOverview` — Stock levels summary
- `StockByProduct` — Stock for specific product
- `ListPurchaseOrders` — PO list with filters
- `FindPurchaseOrderById` — Find PO
- `ListSuppliers` / `FindSupplierById` — Supplier catalog
- `FindProductsByPurchaseOrder` — Products in PO
- `ListEntries` — Entries list
- `FindEntryById` — Find entry
- `GetLandedCostBreakdown` / `GetCostLayer` — Landed cost and FIFO layer detail
- `GeneratePurchaseSuggestions` — Auto-suggestions
- `ListStockAlerts` — Low stock alerts
- `ListStockMinimums` — Minimum thresholds
- `ListRequests` — Requests with workflow status
- `ListTransfers` — Transfers with status
- `ListRepairs` — Repair workflow
- `GetTicketDetail` — Repair details (cross-BC)
- `GetPartLifecycle` / `GetPartTraceability` / `GetPartInstallationHistory` / `GetPartRepairHistory` — Part 360
- `GetPartNumberHistory` / `GetPartAlternatives` / `GetSuggestedPartsForRepair` — Part catalog
- `GetRepairLimitStatus` / `ListRepairPolicies` — Repair limits
- `GetTerminalBom` / `GetTerminalPartHistory` / `GetTerminalPartChanges` / `GetTerminalPartCoverage` — Terminal parts
- `GetModelBom` — BOM by model/scope
- `GetPartsDueForReplacement` — Replacement candidates
- `InventoryDashboardMetrics` — Dashboard KPIs

## Cross-BC Integrations

| BC | Direction | Interaction |
|----|-----------|-------------|
| Support | Read | Repair management needs ticket context |
| Support | Write | Emergency parts usage |
| Location | Read | Storage location hierarchies |
| Organization | Read | Responsible personnel |
| Shared Kernel | Both | Import/export, dashboard metrics |

## Importers

1. **Import Productos** — Product catalog CSV/Excel
2. **Import Stock serializado** — Serialized stock items
3. **Import Stock no serializado** — Non-serialized stock items
4. **Import Órdenes de Compra** — Purchase order CSV import

## Reports

1. **ValuedInventory** — Current inventory valuation
2. **Movement** — Transaction history
3. **ResignationReturn** — Items returned on employee termination
4. **PhysicalCount** — Count comparison report

## Pending Gaps

| Gap | Priority |
|-----|----------|
| G-01: movement view scoping not wired | High |
| G-03: physical count adjustments not applied to stock | High |
| Web dashboard (currently API-only) | Medium |
| Missing integration coverage | Low |

## API Endpoints

| Method | Route | Permission |
|--------|-------|------------|
| GET | `/api/v1/inventory/products` | `products.view` |
| POST | `/api/v1/inventory/products` | `products.create` |
| GET | `/api/v1/inventory/purchase-orders` | `inventory.view` |
| POST | `/api/v1/inventory/purchase-orders` | `inventory.purchase_order.create` |
| POST | `/api/v1/inventory/purchase-orders/{id}/send` | `inventory.purchase_order.update` |
| POST | `/api/v1/inventory/purchase-orders/{id}/items` | `inventory.create` |
| GET | `/api/v1/inventory/entries` | `entries.view` |
| PUT | `/api/v1/inventory/entries/{id}/procurement` | `inventory.create` |
| POST | `/api/v1/inventory/entries/{id}/landed-costs` | `inventory.cost.create` |
| GET | `/api/v1/inventory/entries/{id}/landed-costs` | `inventory.cost.view` |
| POST | `/api/v1/inventory/landed-costs/{id}/allocate` | `inventory.cost.allocate` |
| POST | `/api/v1/inventory/cost-layers` | `inventory.cost.create` |
| GET | `/api/v1/inventory/cost-layers/{id}` | `inventory.cost.view` |
| GET | `/api/v1/inventory/dashboard` | `inventory.view_dashboard` |
| POST | `/api/v1/inventory/parts` | `inventory.create` |
| GET | `/api/v1/inventory/parts/{id}` | `inventory.view` |
| GET | `/api/v1/inventory/parts/{id}/traceability` | `inventory.view` |
| GET | `/api/v1/inventory/products/{productId}/part-revisions` | `inventory.view` |
| GET | `/api/v1/inventory/repair-policies` | `inventory.view` |
| GET | `/api/v1/inventory/terminals/{assignmentId}/parts` | `inventory.view` |
| GET | `/api/v1/inventory/terminals/{assignmentId}/part-changes` | `inventory.view` |
| GET | `/api/v1/inventory/terminals/{assignmentId}/part-coverage` | `inventory.view` |
| POST | `/api/v1/inventory/terminals/{assignmentId}/part-baseline` | `inventory.update` |
| POST | `/api/v1/inventory/import/terminal-parts` | `inventory.import` |
| GET | `/api/v1/inventory/models/{model}/bom` | `inventory.view` |

*(Full API endpoint list in `specs/015-parts-lifecycle/spec.md` §10)*