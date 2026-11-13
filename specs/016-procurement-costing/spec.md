# Spec: Compras, recepciones parciales y costeo histórico

**Feature Branch**: `016-procurement-costing`

**Status**: approved by QA (2026-11-12; target; implementación pendiente)

**Owner**: Jael Parrales

**Requirements**: `REQ-PC-016` (propuesto; `docs/requirements.md` no existe)

**Created**: 2026-10-23

**Updated**: 2026-10-30

**Input**: Compras de partes para inventario con entregas parciales y diferidas, costos de importación/aduanas, precios que cambian entre pedidos y necesidad de calcular el precio al cliente sin perder el histórico.

> **Alineación ADR-013 (2026-10-28):** `Entry` es la recepción física canónica. `GoodsReceipt`/`GoodsReceiptLine` **no se implementan como agregado ni tabla paralela**. Toda recepción de compra usa `Entry` (`sourceType = purchase_order`) + `EntryItem`; los metadatos de compra viven en una extensión 1:1 `EntryProcurement` y las capas de costo referencian `EntryItem`. El mapeo completo está en el Anexo A.

---

## 1. Descripción y problema

En CMS-control-suite el ingreso de pedidos se registra de forma diferida porque un pedido puede llegar incompleto: del pedido A llegan 3 partes hoy y el resto meses después. Además, el costo real incluye flete, seguro, aduanas y otros gastos; una parte que costó USD 500 en 2025 puede costar USD 850 en 2026. Sin capas de costo y precios históricos se pierde el costo real, el margen y la trazabilidad.

**Objetivo:** separar pedido, recepción, costo real (landed cost) y precio de venta, conservando histórico por lote/recepción y sin repreciar retroactivamente.

**Alcance v1:** proveedores, órdenes de compra con líneas, recepciones parciales sobre `Entry`, landed costs, capas FIFO, histórico de costo, políticas de precio y snapshots. **Fuera de v1:** costo estándar, variaciones de costo, multi-moneda de pago, contabilidad fiscal completa, UI Twig nueva.

---

## 2. Business Rules

| Regla | Descripción |
|---|---|
| **PC1** | Un `PurchaseOrder` tiene múltiples `PurchaseOrderItem`; cada línea puede recibirse total o parcialmente. |
| **PC2** | Un pedido puede tener múltiples `Entry` (`sourceType = purchase_order`) en fechas distintas; queda `partial` hasta completar o cerrar saldo. |
| **PC3** | Cada recepción confirmada genera stock y una `CostLayer` por `EntryItem`; no se recalcula el costo de recepciones anteriores. |
| **PC4** | El costo real es `landed cost`: precio factura + flete + seguro + aduanas + agente + transporte + otros, prorrateado por valor, peso o cantidad. |
| **PC5** | Moneda extranjera se convierte con el tipo de cambio de la fecha de recepción/factura; se guarda moneda original, TC y moneda base. |
| **PC6** | Impuestos recuperables no forman parte del costo; impuestos no recuperables sí se capitalizan. |
| **PC7** | El stock serializado se costea por `EntryItem` serializado; el no serializado por lote/recepción (`EntryItem` no serializado). |
| **PC8** | El consumo usa capas FIFO por defecto; el método es configurable por producto/categoría. |
| **PC9** | El precio al cliente se calcula con costo (FIFO, último landed o promedio) + margen, o precio fijo de lista/contrato. |
| **PC10** | Un cambio de costo aplica a nuevas cotizaciones/consumos; no reprecifica tickets, facturas ni cotizaciones ya emitidas. |
| **PC11** | Toda cotización/ticket/factura guarda `PriceSnapshot` (costo usado, margen, precio, moneda, fecha). |
| **PC12** | Recepciones, costos, ajustes y cambios de precio quedan auditados; no se borran. |
| **PC13** | Si una línea llega incompleta, el saldo queda `backorder` con fecha estimada; se puede cerrar saldo con motivo. |
| **PC14** | Sobrerrecepción requiere tolerancia configurada y permiso `inventory.purchase_order.receive_override`; sin ambos se rechaza. |
| **PC15** | No se puede recibir una parte sin revisión de part number vigente o documento que justifique la revisión recibida. |
| **PC16** | La recepción es atómica: `Entry` + `EntryItem` + stock + `CostLayer` + auditoría se confirman en una transacción; si falla una parte no se confirma nada. |
| **PC17** | `Entry` y `EntryItem` son la única fuente de la recepción física; `EntryProcurement` es extensión 1:1 sin ciclo de vida propio. |
| **PC18** | Un `EntryItem` de compra debe tener `purchaseOrderItemId` de la misma OC y producto; la suma de recepciones no puede superar lo pendiente salvo PC14. |
| **PC19** | El costo unitario de `EntryItem.unitCost` y `Entry.totalCost` está en moneda base (USD v1). `CostLayer.unitCost` es el costo unitario de la línea de factura/OC en moneda original y **no se copia** de `EntryItem.unitCost`; la moneda original y el TC viven en `EntryProcurement`. |
| **PC20** | `CostLayer.remainingQuantity` nunca es negativo; el consumo es FIFO y deja auditoría por capa. |
| **PC21** | Un `PriceSnapshot` es inmutable; corrige con uno nuevo, nunca con update. |
| **PC22** | Una OC `cancelled` o `closed` no admite nuevas recepciones. |
| **PC23** | Cadena única de costo: `CostLayer.unitCost` (moneda original) → `baseUnitCost = unitCost * exchangeRate` → `EntryItem.unitCost = baseUnitCost` (moneda base, antes de landed cost) → `landedUnitCost = (baseUnitCost * receivedQuantity + allocatedLandedCost) / receivedQuantity`. `Entry.totalCost` suma `EntryItem.unitCost * quantity` y no incluye landed cost; el costo real se consulta en `CostLayer.landedUnitCost`. |

---

## 3. Criterios de Aceptación

| ID | Dado | Cuando | Entonces |
|---|---|---|---|
| CA-01 | Proveedor y OC en `draft` | Se envía la OC | Pasa a `open` y se registra `sentAt`; no se puede recibir en `draft`. |
| CA-02 | OC `open` con 10 unidades | Se reciben 4 en una `Entry` confirmada | OC queda `partial`; pendiente = 6; se crea 1 `CostLayer` por `EntryItem`; stock +4. |
| CA-03 | OC `partial` con 6 pendientes | Se reciben 6 en otra `Entry` confirmada | OC queda `completed`; pendiente = 0; no se reprecifica la primera recepción. |
| CA-04 | OC con 10 y tolerancia 0 | Se intenta recibir 11 | 422; no se crea stock ni capa; no se modifica la OC. |
| CA-05 | OC con tolerancia 1 y permiso de override | Se reciben 11 | Se acepta con auditoría `over_receipt`; stock +11; OC `completed`. |
| CA-06 | Recepción con flete USD 100 y 2 líneas | Se registra y asigna landed cost por valor | `landedUnitCost` de cada capa se actualiza según valor; el total asignado = 100. |
| CA-07 | Recepción en EUR con TC 1.10 | Se confirma | Se guardan EUR, TC 1.10 y costo base USD; `CostLayer.baseUnitCost` usa el TC. |
| CA-08 | Impuesto recuperable | Se registra landed cost | No se capitaliza; se guarda como recuperable y no altera `landedUnitCost`. |
| CA-09 | Costo cero en recepción de compra | Se intenta confirmar sin evidencia | 422; con evidencia y permiso `inventory.cost.approve` se acepta y audita. En 021 un `unitCost=0` sigue siendo válido; esta regla aplica solo a compras con landed cost. |
| CA-10 | OC con línea pendiente | Se cierra saldo con motivo | OC queda `closed`; el pendiente se marca `backorder_closed`; no se puede recibir más. |
| CA-11 | Ticket/cotización creado | Se consulta el precio | Devuelve `PriceSnapshot` con costo/margen usados; un cambio posterior no lo altera. |
| CA-12 | Consumo de 3 unidades con capas FIFO | Se consume stock | Se descuenta de la capa más antigua; `remainingQuantity` y `PartCostHistory` reflejan el consumo. |
| CA-13 | `Entry` de compra confirmada | Se intenta agregar/quitar ítems o cambiar OC | Error de dominio; la recepción es terminal. |
| CA-14 | Recepción sin OC (`sourceType != purchase_order`) | Se consulta costo de compra | No genera `CostLayer` de compra ni afecta OC; el costo es el de 021/018. |
| CA-15 | `EntryProcurement` | Se consulta la entrada | Devuelve factura, packing list, moneda, TC y evidencias; no existe `GoodsReceipt`. |
| CA-16 | Landed cost registrado después de consumir parte de la capa | Se asigna | Solo se ajusta la cantidad remanente; la parte consumida genera `CostLayerAdjustment` auditado y no reprecifica tickets. |
| CA-17 | OC `cancelled` | Se intenta recibir | 409; no se crea `Entry` ni stock. |
| CA-18 | Recepción de compra | Se confirma | Se crea `Movement ENTRY` con `sourceEntryItemId`; trazabilidad OC -> `EntryItem` -> `Movement` -> stock. |
| CA-19 | Recepción EUR 100 con TC 1.10 | Se confirma | `CostLayer.unitCost=100 EUR`; `baseUnitCost=110 USD`; `EntryItem.unitCost=110 USD`; no hay doble conversión; el landed cost se suma aparte en `landedUnitCost`. |
| CA-20 | Baja de 3 unidades no serializadas | Se ejecuta `WriteOffNonserializedStockHandler` | Se consume la capa FIFO más antigua; `remainingQuantity` baja 3; se publica `CostLayerConsumed`; el total de capas no cambia. |
| CA-21 | Transferencia interna de 3 unidades | Se confirma `ConfirmTransfer` | No se publica `CostLayerConsumed`; la capa sigue en el producto y solo cambia la ubicación del stock. |
| CA-22 | Transformación de parte | Se ejecuta `TransformPartHandler` (015) | Se consume la capa origen y se crea una capa target con el mismo costo base; no queda costo huérfano ni doble consumo. |
| CA-23 | Reparación completada | Se ejecuta `CompleteRepairHandler` | No consume FIFO; el release de stock (`DAMAGED` → `AVAILABLE`) y el incremento de `reconditionCount` (con `repairCount` legacy sincronizado) son responsabilidad de 015. El consumo de repuestos ocurre en `RegisterConsumableHandler` cuando 015 reduzca stock. |

---

## 4. Aggregates

### 4.1 `Supplier` - `inventory_suppliers` (nuevo)

`id`, `code` (único), `name`, `country`, `currency`, `paymentTerms`, `active`, `createdAt`, `updatedAt`. No es aggregate de recepción; solo catálogo.

### 4.2 `PurchaseOrder` - `inventory_purchase_orders` (extensión)

Aggregate root. Campos actuales + target:

| Campo | Tipo | Regla |
|---|---|---|
| `id` | ULID | PK |
| `reference` | string | Única; obligatoria |
| `supplierId` | ULID | FK Supplier; obligatorio en target |
| `externalReference` | ?string | Pedido/proforma del proveedor |
| `currency` | string | ISO 4217; default USD |
| `exchangeRate` | ?decimal(18,6) | TC de referencia; obligatorio si currency != USD |
| `incoterm` | ?string | FOB/CIF/etc. |
| `status` | `PurchaseOrderStatus` | `draft`, `open`, `partial`, `completed`, `closed`, `cancelled` |
| `orderedAt`, `expectedAt`, `sentAt`, `closedAt` | ?date | Fechas |
| `notes` | ?string | Observaciones |

**Invariantes:** `draft` no recibe; `open`/`partial` reciben; `completed`/`closed`/`cancelled` no reciben; `cancelled` solo si no hay recepciones confirmadas; `closed` exige motivo y no admite reapertura.

### 4.3 `PurchaseOrderItem` - `inventory_purchase_order_items` (extensión)

Aggregate child. Campos actuales (`id`, `purchaseOrderId`, `productId`, `quantityOrdered`, `quantityReceived`) + target:

`partNumberRevisionId?`, `description`, `unitPrice`, `discount`, `taxRate`, `expectedAt`, `status` (`pending`, `partial`, `received`, `backorder_closed`), `notes`, `backorderExpectedAt?`, `backorderClosedAt?`, `backorderCloseReason?`.

**Invariantes:** `quantityReceived <= quantityOrdered` salvo PC14; `quantityPending()` deriva; `receive(int)` solo acepta > 0 y <= pendiente (o tolerancia aprobada); `backorder_closed` no recibe.

### 4.4 `Entry` - `inventory_entries` (canónica, 021)

Aggregate root de recepción física. Para compras: `sourceType = purchase_order`, `purchaseOrderId` obligatorio, `originReference` opcional, `totalCost` en moneda base. `EntryStatus` (`draft`, `confirmed`, `cancelled`) es terminal al confirmar/cancelar. **No se crea `GoodsReceipt`.**

### 4.5 `EntryProcurement` - `inventory_entry_procurement` (extensión 1:1)

| Campo | Tipo | Regla |
|---|---|---|
| `entryId` | ULID | PK y FK `inventory_entries`; 1:1 |
| `supplierInvoice` | ?string | Factura/guía; índice por `supplierId + supplierInvoice` para detectar duplicados |
| `packingList` | ?string | Packing list |
| `currency` | string | Moneda original de la factura |
| `exchangeRate` | decimal(18,6) | TC aplicado; 1 si USD |
| `receivedAt` | date | Fecha real de recepción (puede ser backdated) |
| `receivedBy` | ULID | Usuario que recibió; default `Entry.createdBy` |
| `evidenceIds` | JSON | Fotos/documentos (IDs de evidencias existentes) |
| `notes` | ?string | Observaciones de compra |
| `createdAt`, `updatedAt` | datetime | Auditoría |

**Invariantes:** no existe sin `Entry`; `exchangeRate > 0`; `currency` ISO 4217; `receivedAt` no futura; no se edita después de confirmar la `Entry`.

### 4.6 `EntryItem` - `inventory_entry_items` (extensión)

Campos 021 + target: `condition` (`good`, `damaged`, `incomplete`; default `good`), `notes?`. `unitCost` sigue en moneda base y se calcula desde `CostLayer.baseUnitCost`; no se copia del `unitCost` original de factura/OC. `purchaseOrderItemId` obligatorio y de la misma OC para compras. **No se crea `GoodsReceiptLine`.**

### 4.7 `LandedCost` - `inventory_landed_costs` (nuevo)

| Campo | Tipo | Regla |
|---|---|---|
| `id` | ULID | PK |
| `entryId` | ULID | FK `inventory_entries`; obligatorio |
| `type` | `LandedCostType` | `freight`, `insurance`, `customs`, `broker`, `transport`, `other` |
| `amount` | decimal(12,2) | > 0 |
| `currency` | string | Moneda del gasto |
| `exchangeRate` | decimal(18,6) | TC a moneda base |
| `allocationMethod` | `CostAllocationMethod` | `by_value`, `by_weight`, `by_quantity` |
| `documentReference` | ?string | DUA/factura |
| `recoverableTax` | bool | Si es recuperable no capitaliza |
| `status` | `LandedCostStatus` | `draft`, `allocated`, `cancelled` |
| `allocatedAt` | ?datetime | Al asignar |
| `notes` | ?string | Observaciones |

**Invariantes:** solo sobre `Entry` confirmada o draft con ítems; una vez `allocated` no se edita (se cancela y crea otro); `amount` y TC se guardan en original y base.

### 4.8 `CostLayer` - `inventory_cost_layers` (nuevo)

| Campo | Tipo | Regla |
|---|---|---|
| `id` | ULID | PK |
| `entryId` | ?ULID | FK `inventory_entries`; obligatorio si `source=receipt` |
| `entryItemId` | ?ULID | FK `inventory_entry_items`; único cuando no es null; obligatorio si `source=receipt` |
| `productId` | ULID | FK producto |
| `partInstanceId` | ?ULID | Serializado; único |
| `receivedQuantity` | int | > 0 |
| `remainingQuantity` | int | >= 0; <= received |
| `unitCost` | decimal(12,2) | Costo factura en moneda original |
| `allocatedLandedCost` | decimal(12,2) | Total landed asignado |
| `landedUnitCost` | decimal(12,2) | Costo real unitario |
| `currency` | string | Moneda original |
| `exchangeRate` | decimal(18,6) | TC |
| `baseUnitCost` | decimal(12,2) | `unitCost * exchangeRate` (moneda base) |
| `receivedAt` | date | Fecha de recepción |
| `status` | `CostLayerStatus` | `open`, `consumed`, `closed` |
| `source` | `CostLayerSource` | `receipt`, `opening`, `adjustment`, `manual` |
| `createdAt` | datetime | Auditoría |

**Fórmula:** `baseUnitCost = unitCost * exchangeRate`; `landedUnitCost = (baseUnitCost * receivedQuantity + allocatedLandedCost) / receivedQuantity`, redondeado a 2 decimales; `allocatedLandedCost` está en moneda base y el residuo de redondeo se ajusta en la última capa de la asignación. `unitCost` es siempre el costo de la línea de factura/OC en moneda original; **nunca** se copia desde `EntryItem.unitCost` (que ya está en moneda base). Si `EntryItem.unitCost` se deriva de la capa, se usa `baseUnitCost`, no `unitCost`.

**Invariantes:** una capa por `EntryItem` cuando `source=receipt`; `opening`/`manual` exigen `entryId`/`entryItemId` nulos y evidencia; serializado exige `partInstanceId`; no serializado lo prohíbe; `remainingQuantity` se descuenta FIFO; `consumed` cuando llega a 0; no se borra.

**Punto canónico de consumo FIFO:** `CostLayerAllocationService` (Application/Service) es el único componente que descuenta `remainingQuantity` y publica `CostLayerConsumed`. Expone `consume(productId, quantity, reference, occurredAt)` y `transform(sourceLayerId, targetProductId, targetPartInstanceId, reference, occurredAt)`. Callers reales:

| Flujo | Handler | Operación |
|---|---|---|
| Baja de stock no serializado | `WriteOffNonserializedStockHandler` (`damage`/`decommission`) | `consume()` |
| Ajuste negativo de conteo físico | `ApprovePhysicalCountHandler` | `consume()` |
| Baja de parte (015) | `ScrapPartHandler` (Target 015) | `consume()` |
| Transformación de parte (015) | `TransformPartHandler` (Target 015) | `transform()`: consume capa origen y crea capa target con el mismo costo base |
| Consumible de reparación | `RegisterConsumableHandler` | **No consume stock en v1**; no es caller FIFO hasta que 015 lo haga reducir stock |

No consumen FIFO: `ConfirmTransferHandler`, `FulfillRequestItemHandler`, `CancelTransferHandler` y `RejectTransferHandler` (transferencias/reservas internas), `CompleteRepairHandler` (release de stock), `CreateCustodyAssignmentHandler`/`ApproveTechnicianLoanHandler` (reservas) ni los importadores (opening/018). Un ajuste positivo de conteo no consume FIFO: requiere `RegisterPartCostLayerHandler` con evidencia (`source=adjustment`).

### 4.9 `CostLayerAdjustment` - `inventory_cost_layer_adjustments` (nuevo)

`id`, `costLayerId`, `landedCostId`, `quantity`, `previousLandedUnitCost`, `newLandedUnitCost`, `amount`, `reason`, `createdAt`, `createdBy`. Append-only; corrige la parte ya consumida sin reprecificar tickets.

### 4.10 `PartCostHistory` - `inventory_part_cost_history` (nuevo)

`id`, `productId`, `partNumberRevisionId?`, `entryId?`, `entryItemId?`, `costLayerId`, `unitCost`, `landedUnitCost`, `currency`, `baseUnitCost`, `effectiveAt`, `source` (`receipt`, `landed_allocation`, `adjustment`, `manual`, `opening`), `createdAt`. Append-only; `entryId`/`entryItemId` nulos solo para `manual`/`opening`.

### 4.11 `PricePolicy` / `PriceListItem` / `PriceSnapshot` (nuevo)

- `PricePolicy`: `id`, `name`, `costBasis` (`fifo`, `last_landed`, `weighted_average`), `marginPercent`, `currency`, `validFrom`, `validTo`, `active`.
- `PriceListItem`: `id`, `pricePolicyId`, `productId`, `clientId?`, `contractId?`, `fixedPrice?`, `marginPercent?`, `validFrom`, `validTo`, `active`; prioridad contrato > cliente > producto > política.
- `PriceSnapshot`: `id`, `ticketId?`, `quoteId?`, `invoiceId?`, `productId`, `costLayerId?`, `costBasis`, `costUsed`, `marginPercent`, `price`, `currency`, `pricedAt`, `createdBy`; inmutable.

**Invariantes:** solo un `PricePolicy` activo por alcance/fecha; `fixedPrice` y `marginPercent` mutuamente excluyentes; `PriceSnapshot` exige exactamente un documento (`ticketId`/`quoteId`/`invoiceId`).

---

## 5. Commands

| Command | Handler | Reglas | Caller |
|---|---|---|---|
| `CreatePurchaseOrderCommand` | `CreatePurchaseOrderHandler` | PC1, PC5, PC22 | `ApiInventoryPurchaseOrderController::create()` |
| `SendPurchaseOrderCommand` | `SendPurchaseOrderHandler` | PC1, PC22 | `ApiInventoryPurchaseOrderController::send()` |
| `AddPurchaseOrderItemCommand` | `AddPurchaseOrderItemHandler` | PC1, PC15 | `ApiInventoryPurchaseOrderController::addItem()` |
| `CreateEntryCommand` | `CreateEntryHandler` (021) | PC17, PC18, PC22 | `ApiInventoryEntryController::createEntry()` |
| `AddEntryItemCommand` | `AddEntryItemHandler` (021) | PC18, PC19 | `ApiInventoryEntryController::addEntryItem()` |
| `ConfirmEntryCommand` | `ConfirmEntryHandler` (021) | PC3, PC16, PC18 | `ApiInventoryEntryController::confirmEntry()` |
| `CancelEntryCommand` | `CancelEntryHandler` (021) | PC17, PC22 | `ApiInventoryEntryController::cancelEntry()` |
| `RegisterEntryProcurementCommand` | `RegisterEntryProcurementHandler` | PC5, PC17, PC19 | `ApiInventoryEntryProcurementController::upsert()` |
| `RegisterLandedCostCommand` | `RegisterLandedCostHandler` | PC4, PC6, PC12 | `ApiInventoryLandedCostController::create()` |
| `AllocateLandedCostCommand` | `AllocateLandedCostHandler` | PC4, PC8, PC20 | `ApiInventoryLandedCostController::allocate()` |
| `ClosePurchaseOrderBalanceCommand` | `ClosePurchaseOrderBalanceHandler` | PC13, PC22 | `ApiInventoryPurchaseOrderController::closeBalance()` |
| `RegisterPartCostLayerCommand` | `RegisterPartCostLayerHandler` | PC3, PC7, PC9 | `ApiInventoryCostLayerController::create()` |
| `SetPricePolicyCommand` | `SetPricePolicyHandler` | PC9, PC10 | `ApiInventoryPriceController::setPolicy()` |
| `SetPriceListItemCommand` | `SetPriceListItemHandler` | PC9, PC10 | `ApiInventoryPriceController::setListItem()` |
| `SnapshotPriceCommand` | `SnapshotPriceHandler` | PC9, PC11, PC21 | `ApiInventoryPriceController::snapshot()` |

**Contratos:**

- `CreatePurchaseOrderCommand`: `reference`, `supplierId`, `currency`, `exchangeRate?`, `incoterm?`, `expectedAt?`, `notes?`, `items[]` (`productId`, `partNumberRevisionId?`, `quantityOrdered`, `unitPrice`, `discount?`, `taxRate?`, `expectedAt?`). Crea `draft`; no recibe.
- `SendPurchaseOrderCommand`: `purchaseOrderId`, `sentAt`; `draft -> open`; no-op si ya `open`.
- `RegisterEntryProcurementCommand`: `entryId`, `supplierInvoice?`, `packingList?`, `currency`, `exchangeRate`, `receivedAt`, `receivedBy?`, `evidenceIds?`, `notes?`. Solo `Entry` draft de compra; upsert 1:1.
- `RegisterLandedCostCommand`: `entryId`, `type`, `amount`, `currency`, `exchangeRate`, `allocationMethod`, `documentReference?`, `recoverableTax`, `notes?`. Crea `draft`.
- `AllocateLandedCostCommand`: `landedCostId`, `method?`; prorratea sobre capas abiertas de la `Entry`; crea `CostLayerAdjustment` para consumidas; marca `allocated`; idempotente por `landedCostId`.
- `ClosePurchaseOrderBalanceCommand`: `purchaseOrderId`, `reason`, `closedAt`; solo `open`/`partial`; marca pendientes `backorder_closed`; OC `closed`.
- `RegisterPartCostLayerCommand`: `productId`, `entryId?`, `entryItemId?`, `partInstanceId?`, `quantity`, `unitCost`, `currency`, `exchangeRate`, `receivedAt`, `source` (`opening`, `adjustment`, `manual`); solo stock inicial/ajuste; `entryId`/`entryItemId` obligatorios para `adjustment`, nulos para `opening`/`manual`; exige evidencia.
- `SetPricePolicyCommand`: `name`, `costBasis`, `marginPercent`, `currency`, `validFrom`, `validTo?`.
- `SetPriceListItemCommand`: `pricePolicyId`, `productId?`, `clientId?`, `contractId?`, `fixedPrice?`, `marginPercent?`, `validFrom`, `validTo?`.
- `SnapshotPriceCommand`: `documentType` (`ticket`/`quote`/`invoice`), `documentId`, `productId`, `costBasis?`, `marginPercent?`, `price?`; congela costo/margen/precio.

**Errores de aplicación:** `PurchaseOrderNotFoundException`/`EntryNotFoundException`/`CostLayerNotFoundException` -> 404; `PurchaseOrderNotReceivableException`/`EntryAlreadyConfirmedException`/duplicado de factura -> 409; validaciones de dominio -> 422; permisos -> 403; envelope `{"error": "..."}`.

---

## 6. Queries

| Query | Handler | Response |
|---|---|---|
| `GetPurchaseOrderStatusQuery` | `GetPurchaseOrderStatusHandler` | Estado, recibido, pendiente, backorders |
| `GetPendingReceiptsQuery` | `GetPendingReceiptsHandler` | Líneas pendientes por pedido/proveedor |
| `GetLandedCostBreakdownQuery` | `GetLandedCostBreakdownHandler` | Costo factura + importación por recepción |
| `GetPartCostHistoryQuery` | `GetPartCostHistoryHandler` | Evolución de costo por parte/revisión |
| `GetInventoryValuationQuery` | `GetInventoryValuationHandler` | Valor por capa FIFO/promedio |
| `GetPriceForProductQuery` | `GetPriceForProductHandler` | Precio vigente según política/cliente/contrato |
| `GetPriceSnapshotQuery` | `GetPriceSnapshotHandler` | Precio aplicado a ticket/cotización/factura |
| `GetMarginReportQuery` | `GetMarginReportHandler` | Margen por parte/ticket/cliente |
| `GetCostLayerQuery` | `GetCostLayerHandler` | Detalle de capa, consumos y ajustes |

**Reglas de lectura:** queries de solo lectura con repositorios del Domain; no SQL directo en controllers; paginación en listados; scoping por permisos (`inventory.view`, `inventory.cost.view`, `inventory.price.view`); no se exponen costos a quien no tenga permiso.

---

## 7. Domain Events

| Evento | Publisher | Consumidor concreto |
|---|---|---|
| `PurchaseOrderCreated` | `CreatePurchaseOrderHandler` | `CrossBcDomainEventHandler::onPurchaseOrderCreated()` (Notification, async) |
| `PurchaseOrderSent` | `SendPurchaseOrderHandler` | `CrossBcDomainEventHandler::onPurchaseOrderSent()` (Notification, async) |
| `PurchaseOrderReceived` | `ConfirmEntryHandler` (solo `sourceType=purchase_order`) | `CrossBcDomainEventHandler::onPurchaseOrderReceived()` (Notification, async) |
| `PurchaseOrderBalanceClosed` | `ClosePurchaseOrderBalanceHandler` | `CrossBcDomainEventHandler::onPurchaseOrderBalanceClosed()` (Notification, async) |
| `LandedCostRegistered` | `RegisterLandedCostHandler` | `ProcurementAuditSubscriber::onLandedCostRegistered()` (auditoría, async) |
| `LandedCostAllocated` | `AllocateLandedCostHandler` | `CrossBcDomainEventHandler::onLandedCostAllocated()` (Notification, async) |
| `CostLayerCreated` | `ConfirmEntryHandler` / `RegisterPartCostLayerHandler` / `CostLayerAllocationService::transform()` | `ProcurementAuditSubscriber::onCostLayerCreated()` (auditoría, async) |
| `CostLayerConsumed` | `CostLayerAllocationService` (callers: write-off, conteo negativo, scrap, transformación) | `ProcurementAuditSubscriber::onCostLayerConsumed()` (auditoría, async) |
| `PartCostUpdated` | `AllocateLandedCostHandler` / `RegisterPartCostLayerHandler` | `ProcurementAuditSubscriber::onPartCostUpdated()` (auditoría, async) |
| `PricePolicyChanged` | `SetPricePolicyHandler` / `SetPriceListItemHandler` | `ProcurementAuditSubscriber::onPricePolicyChanged()` (auditoría, async) |
| `PriceSnapshotCreated` | `SnapshotPriceHandler` | `ProcurementAuditSubscriber::onPriceSnapshotCreated()` (auditoría, async) |
| `OverReceiptApproved` | `AddEntryItemHandler` (tolerancia/override) | `ProcurementAuditSubscriber::onOverReceiptApproved()` (auditoría, async) |

Los eventos se publican desde los handlers con `DomainEventPublisher`; `DomainEventBridgeSubscriber` los envía a `async_events`. `CrossBcDomainEventHandler` ya existe en Notification; `ProcurementAuditSubscriber` se crea en `Inventory/Infrastructure/EventListener/` y persiste en el log de auditoría de Inventory. No hay consumidor Analytics: 019 es solo lectura y no consume eventos. Sin datos personales innecesarios; solo IDs y montos.

---

## 8. Cross-BC

| BC | Tipo | Contrato |
|---|---|---|
| **Inventory** | Dueño | Stock, `Entry`, capas, costos, partes, precios |
| **Support** | Lectura/snapshot | Precio de parte usada en ticket; `PriceSnapshot`; Support no calcula costos ni muta inventario |
| **Client** | Lectura | Cliente/contrato para lista de precios |
| **Expense** | Lectura | Costo real de compras/reparaciones, si aplica |
| **Notification** | Evento | Recepciones pendientes, backorders, cambios de costo |
| **Identity** | Lectura | Actor, permisos `inventory.cost.*`/`inventory.price.*` |

Regla: solo IDs entre BCs; nunca instanciar entidades de otro BC.

---

## 9. Wiring

| Disparador | Tipo | Caller real |
|---|---|---|
| `POST /api/v1/inventory/purchase-orders` | Command | `ApiInventoryPurchaseOrderController::create()` -> `CreatePurchaseOrderHandler` |
| `POST /api/v1/inventory/purchase-orders/{id}/send` | Command | `ApiInventoryPurchaseOrderController::send()` -> `SendPurchaseOrderHandler` |
| `POST /api/v1/inventory/purchase-orders/{id}/items` | Command | `ApiInventoryPurchaseOrderController::addItem()` -> `AddPurchaseOrderItemHandler` |
| `POST /api/v1/inventory/entries` (`sourceType=purchase_order`) | Command | `ApiInventoryEntryController::createEntry()` -> `CreateEntryHandler` |
| `POST /api/v1/inventory/entries/{id}/items` | Command | `ApiInventoryEntryController::addEntryItem()` -> `AddEntryItemHandler` |
| `POST /api/v1/inventory/entries/{id}/confirm` | Command | `ApiInventoryEntryController::confirmEntry()` -> `ConfirmEntryHandler` |
| `POST /api/v1/inventory/entries/{id}/cancel` | Command | `ApiInventoryEntryController::cancelEntry()` -> `CancelEntryHandler` |
| `PUT /api/v1/inventory/entries/{id}/procurement` | Command | `ApiInventoryEntryProcurementController::upsert()` -> `RegisterEntryProcurementHandler` |
| `POST /api/v1/inventory/entries/{id}/landed-costs` | Command | `ApiInventoryLandedCostController::create()` -> `RegisterLandedCostHandler` |
| `POST /api/v1/inventory/landed-costs/{id}/allocate` | Command | `ApiInventoryLandedCostController::allocate()` -> `AllocateLandedCostHandler` |
| `POST /api/v1/inventory/purchase-orders/{id}/close-balance` | Command | `ApiInventoryPurchaseOrderController::closeBalance()` -> `ClosePurchaseOrderBalanceHandler` |
| `POST /api/v1/inventory/cost-layers` | Command | `ApiInventoryCostLayerController::create()` -> `RegisterPartCostLayerHandler` |
| `POST /api/v1/inventory/price-policies` | Command | `ApiInventoryPriceController::setPolicy()` -> `SetPricePolicyHandler` |
| `POST /api/v1/inventory/price-list-items` | Command | `ApiInventoryPriceController::setListItem()` -> `SetPriceListItemHandler` |
| `POST /api/v1/inventory/price-snapshots` | Command | `ApiInventoryPriceController::snapshot()` -> `SnapshotPriceHandler` |
| `GET /api/v1/inventory/purchase-orders/{id}/status` | Query | `ApiInventoryPurchaseOrderController::status()` -> `GetPurchaseOrderStatusHandler` |
| `GET /api/v1/inventory/purchase-orders/pending-receipts` | Query | `ApiInventoryPurchaseOrderController::pendingReceipts()` -> `GetPendingReceiptsHandler` |
| `GET /api/v1/inventory/entries/{id}/landed-costs` | Query | `ApiInventoryLandedCostController::breakdown()` -> `GetLandedCostBreakdownHandler` |
| `GET /api/v1/inventory/parts/{id}/cost-history` | Query | `ApiInventoryCostController::history()` -> `GetPartCostHistoryHandler` |
| `GET /api/v1/inventory/valuation` | Query | `ApiInventoryCostController::valuation()` -> `GetInventoryValuationHandler` |
| `GET /api/v1/inventory/products/{id}/price` | Query | `ApiInventoryPriceController::price()` -> `GetPriceForProductHandler` |
| `GET /api/v1/inventory/price-snapshots/{id}` | Query | `ApiInventoryPriceController::snapshotById()` -> `GetPriceSnapshotHandler` |
| `GET /api/v1/inventory/margin-report` | Query | `ApiInventoryCostController::marginReport()` -> `GetMarginReportHandler` |
| `GET /api/v1/inventory/cost-layers/{id}` | Query | `ApiInventoryCostLayerController::show()` -> `GetCostLayerHandler` |
| `WriteOffNonserializedStockHandler` | Service | `CostLayerAllocationService::consume()` (FIFO) |
| `ApprovePhysicalCountHandler` (ajuste negativo) | Service | `CostLayerAllocationService::consume()` (FIFO) |
| `ScrapPartHandler` (Target 015) | Service | `CostLayerAllocationService::consume()` (FIFO) |
| `TransformPartHandler` (Target 015) | Service | `CostLayerAllocationService::transform()` (consume origen + crea target) |

**No callers FIFO:** `ConfirmTransferHandler`, `FulfillRequestItemHandler`, `CancelTransferHandler`, `RejectTransferHandler`, `CompleteRepairHandler`, `CreateCustodyAssignmentHandler`, `ApproveTechnicianLoanHandler` e importadores. Las transferencias/reservas no consumen costo; el release de reparación no consume; los importadores crean capas de opening (018). `RegisterConsumableHandler` no reduce stock en v1 y no es caller hasta que 015 lo cambie.

**Wiring de eventos:** `PurchaseOrderReceived` se publica en `ConfirmEntryHandler` solo si `Entry.sourceType = purchase_order`; `LandedCostAllocated` en `AllocateLandedCostHandler`; `PriceSnapshotCreated` en `SnapshotPriceHandler`; `CostLayerConsumed` y `CostLayerCreated` (target de transformación) en `CostLayerAllocationService`; los eventos de auditoría los consume `ProcurementAuditSubscriber`; los de notificación, `CrossBcDomainEventHandler`. Todos vía `DomainEventBridgeSubscriber` -> `async_events`.

**Compatibilidad legacy:** las rutas web existentes de OC/entradas pueden redirigir a la API o quedar como legacy de solo lectura. No se agregan templates Twig ni controllers Stimulus; la UI nueva vive en 020.

---

## 10. API Endpoints

| Método | Ruta | Permiso | Request | Response |
|---|---|---|---|---|
| POST | `/api/v1/inventory/purchase-orders` | `inventory.purchase_order.create` | `{reference, supplierId, currency, exchangeRate?, incoterm?, expectedAt?, notes?, items[]}` | `201 {data: PurchaseOrderResponse}` |
| POST | `/api/v1/inventory/purchase-orders/{id}/send` | `inventory.purchase_order.update` | `{sentAt}` | `200 {data: PurchaseOrderResponse}` |
| POST | `/api/v1/inventory/purchase-orders/{id}/items` | `inventory.purchase_order.update` | `{productId, quantityOrdered, unitPrice, ...}` | `201 {data: PurchaseOrderItemResponse}` |
| POST | `/api/v1/inventory/purchase-orders/{id}/close-balance` | `inventory.purchase_order.close` | `{reason, closedAt}` | `200 {data: PurchaseOrderResponse}` |
| GET | `/api/v1/inventory/purchase-orders/{id}/status` | `inventory.view` | - | `{data: PurchaseOrderStatusResponse}` |
| GET | `/api/v1/inventory/purchase-orders/pending-receipts` | `inventory.view` | `?supplierId=&page=&limit=` | `{data: PendingReceiptResponse[], total, page, pages}` |
| POST | `/api/v1/inventory/entries` | `inventory.create` | `{reference, sourceType: "purchase_order", purchaseOrderId, originReference?, notes?, totalCost?}` | `201 {data: {id}}` |
| POST | `/api/v1/inventory/entries/{id}/items` | `inventory.create` | `{productId, locationId, quantity, purchaseOrderItemId? (obligatorio si sourceType=purchase_order), serialNumber?, serialNumbers?, unitCost?, condition?, notes?}` | `201 {data: {itemIds}}` |
| POST | `/api/v1/inventory/entries/{id}/confirm` | `inventory.create` | `{}` | `200 {data: EntryResponse}` |
| POST | `/api/v1/inventory/entries/{id}/cancel` | `inventory.create` | `{}` | `200 {data: EntryResponse}` |
| PUT | `/api/v1/inventory/entries/{id}/procurement` | `inventory.create` | `{supplierInvoice?, packingList?, currency, exchangeRate, receivedAt, receivedBy?, evidenceIds?, notes?}` | `200 {data: EntryProcurementResponse}` |
| POST | `/api/v1/inventory/entries/{id}/landed-costs` | `inventory.cost.create` | `{type, amount, currency, exchangeRate, allocationMethod, documentReference?, recoverableTax, notes?}` | `201 {data: LandedCostResponse}` |
| POST | `/api/v1/inventory/landed-costs/{id}/allocate` | `inventory.cost.allocate` | `{method?}` | `200 {data: LandedCostResponse}` |
| GET | `/api/v1/inventory/entries/{id}/landed-costs` | `inventory.cost.view` | - | `{data: LandedCostBreakdownResponse}` |
| POST | `/api/v1/inventory/cost-layers` | `inventory.cost.create` | `{productId, entryId?, entryItemId?, partInstanceId?, quantity, unitCost, currency, exchangeRate, receivedAt, source}` | `201 {data: CostLayerResponse}` |
| GET | `/api/v1/inventory/cost-layers/{id}` | `inventory.cost.view` | - | `{data: CostLayerResponse}` |
| GET | `/api/v1/inventory/parts/{id}/cost-history` | `inventory.cost.view` | `?from=&to=&page=&limit=` | `{data: PartCostHistoryResponse[], total, page, pages}` |
| GET | `/api/v1/inventory/valuation` | `inventory.cost.view` | `?productId=&asOf=` | `{data: InventoryValuationResponse[]}` |
| POST | `/api/v1/inventory/price-policies` | `inventory.price.manage` | `{name, costBasis, marginPercent, currency, validFrom, validTo?}` | `201 {data: PricePolicyResponse}` |
| POST | `/api/v1/inventory/price-list-items` | `inventory.price.manage` | `{pricePolicyId, productId?, clientId?, contractId?, fixedPrice?, marginPercent?, validFrom, validTo?}` | `201 {data: PriceListItemResponse}` |
| GET | `/api/v1/inventory/products/{id}/price` | `inventory.price.view` | `?clientId=&contractId=&at=` | `{data: PriceResponse}` |
| POST | `/api/v1/inventory/price-snapshots` | `inventory.price.snapshot` | `{documentType, documentId, productId, costBasis?, marginPercent?, price?}` | `201 {data: PriceSnapshotResponse}` |
| GET | `/api/v1/inventory/price-snapshots/{id}` | `inventory.price.view` | - | `{data: PriceSnapshotResponse}` |
| GET | `/api/v1/inventory/margin-report` | `inventory.cost.view` | `?from=&to=&clientId=&productId=` | `{data: MarginReportResponse[]}` |

**Errores:** 401 sin token; 403 sin permiso; 404 recurso fuera de scope; 409 OC no recibible, duplicado de factura o `Entry` confirmada; 422 validación/tolerancia/costo; 500 envelope JSON. No hay endpoints de borrado de costos, capas, snapshots ni historial.

---

## 11. Console Commands

| Comando | Propósito | Caller |
|---|---|---|
| `inventory:close-stale-purchase-orders --days=90 [--dry-run]` | Cierra OC abiertas sin movimiento > N días con motivo `stale` | `src/Schedule.php`, diario |
| `inventory:recalculate-cost-history --from=YYYY-MM-DD [--dry-run]` | Recalcula `PartCostHistory` desde capas/ajustes; no reprecifica snapshots | Manual/operaciones |
| `inventory:report-pending-receipts` | Reporte de backorders y OC pendientes | Manual/operaciones |

Los comandos son idempotentes, aceptan `--dry-run` cuando aplique y no crean UI.

---

## 12. Preguntas abiertas / pendientes

| # | Pregunta | Decisión v1 | Estado |
|---|---|---|---|
| Q-PC01 | ¿Método de costeo default? | FIFO por capas; promedio configurable por producto/categoría | resuelta |
| Q-PC02 | ¿Prorrateo default de importación? | Por valor; peso/cantidad configurable por landed cost | resuelta |
| Q-PC03 | ¿Impuestos? | Recuperables fuera del costo; no recuperables capitalizados | resuelta |
| Q-PC04 | ¿Precio default? | Último landed + margen; lista/contrato puede fijar precio | resuelta |
| Q-PC05 | ¿Se reprecian tickets abiertos? | No; snapshot al crear cotización/ticket/factura | resuelta |
| Q-PC06 | ¿Quién autoriza sobrerrecepción? | Permiso `inventory.purchase_order.receive_override` + tolerancia configurada; default 0 | resuelta; requiere seed |
| Q-PC07 | ¿Se permite costo cero? | Solo con evidencia y permiso `inventory.cost.approve`; nunca silencioso | resuelta; requiere seed |
| Q-PC08 | ¿Multi-moneda? | Moneda original + TC + base USD v1; no pagos multi-moneda | resuelta |
| Q-PC09 | ¿Landed cost después de consumir? | Ajusta remanente; consumido genera `CostLayerAdjustment`; no reprecifica tickets | resuelta |
| Q-PC10 | ¿Factura duplicada? | `supplierId + supplierInvoice` duplicada -> 409 salvo override auditado `inventory.cost.approve` | resuelta |
| Q-PC11 | ¿Backorder como agregado? | No; pendiente + `backorderExpectedAt` en `PurchaseOrderItem` | resuelta |
| Q-PC12 | ¿UI de compras? | Frontend separado 020/Expo; este spec solo API | resuelta |
| Q-PC13 | ¿Migración de OC existentes? | `open` se mantiene; `draft`/`closed` nuevos; datos históricos no se recalculan | resuelta |
| Q-PC14 | ¿`GoodsReceipt` legacy? | No existe; mapeo Anexo A; cualquier tabla previa se migra a `Entry`/`EntryProcurement` | resuelta |

**Pendientes de implementación:** seeds de permisos (`inventory.purchase_order.*`, `inventory.cost.*`, `inventory.price.*`), ADR de política de redondeo (2 decimales, residuo última capa) y aprobación de negocio para tolerancia default 0. No son blockers de contrato.

---

## 13. Definition of Done

- `Supplier`, `PurchaseOrder`, `PurchaseOrderItem`, `EntryProcurement`, `LandedCost`, `CostLayer`, `CostLayerAdjustment`, `PartCostHistory`, `PricePolicy`, `PriceListItem`, `PriceSnapshot` implementados con migraciones y mappings XML.
- `Entry`/`EntryItem` extendidos sin crear `GoodsReceipt`; `EntryProcurement` 1:1 y `CostLayer.entryItemId` único.
- Commands/queries/handlers con tests Unit/Integration; recepción parcial, sobrerrecepción, FIFO, landed cost, redondeo y snapshots cubiertos.
- Endpoints `/api/v1/inventory/*` con permisos y envelope; OpenAPI regenerado.
- Eventos publicados y consumidos; `PurchaseOrderReceived` solo para `Entry` de compra.
- Console commands programados y con `--dry-run`.
- Sin templates Twig ni Stimulus nuevos; UI en 020.
- `composer check` verde y `php bin/spec-check.php` sin errores.
- Seeds de permisos y ADR de redondeo aprobados antes de implementar.

---

## Anexo A: Mapeo `GoodsReceipt` -> `Entry` (ADR-013)

| Target anterior | Implementación canónica |
|---|---|
| `GoodsReceipt` | `Entry` con `sourceType = purchase_order` |
| `GoodsReceiptLine` | `EntryItem` con `purchaseOrderItemId` |
| `goodsReceiptId` | `entryId` |
| `receivedAt` | `EntryProcurement.receivedAt` (fecha real; `Entry.confirmedAt` es la confirmación) |
| `receivedBy` | `Entry.createdBy` / `EntryProcurement.receivedBy` |
| `supplierInvoice`, `packingList`, `currency`, `exchangeRate`, `evidenceIds` | `EntryProcurement` (1:1) |
| `condition` | `EntryItem.condition` |
| `costLayerId` | `CostLayer.entryItemId` (FK única) |
| `status draft/confirmed/cancelled` | `EntryStatus` |
| `GoodsReceiptStatus` | No se crea; se usa `EntryStatus` |

**Regla de migración:** si existiera una tabla `inventory_goods_receipts` de una implementación previa, se migra a `Entry` + `EntryProcurement` y se elimina; no se mantiene en paralelo. No hay `RegisterGoodsReceipt`/`ConfirmGoodsReceipt`/`CancelGoodsReceipt`; se usan `CreateEntry`/`AddEntryItem`/`ConfirmEntry`/`CancelEntry` de 021.
