# Spec: Entrada de stock con OC y sin OC

**Spec path**: `specs/021-inventory-stock-entry/spec.md`
**Status**: implemented (API-first; enmienda multi-OC ADR-020)
**Owner**: Jael Parrales
**Requirements**: `REQ-INV-021-01` a `REQ-INV-021-16`
**Created**: 2026-10-28
**Updated**: 2026-12-09

---

## 1. Descripción General

Inventory ya modela `Entry`/`EntryItem` y `EntryItem.purchaseOrderItemId` es nullable, por lo que el dominio puede recibir stock con o sin OC. Sin embargo el flujo real está partido:

- La UI legacy de Entradas exige una OC para agregar líneas y no muestra `sourceType`, `originReference` ni costos.
- `RegisterDirectStock` es un circuito paralelo que crea stock sin `Entry`, ignora `registeredById` y no deja origen ni costo.
- No se puede distinguir una recepción de compra de un saldo inicial, hallazgo, donación, devolución u origen desconocido.
- La OC puede quedar en `OPEN` después de una recepción parcial, porque el estado solo cambia al recibir el 100%.
- Los seriales se pueden duplicar entre productos: el único índice actual es `(product_id, serial_number)`, no un serial global.
- `Entry.totalCost` existe en la entidad pero no está mapeado; `EntryResponse` no lo expone.

Este spec unifica el registro de stock en una sola **Entrada** con origen obligatorio y OC opcional. En el alcance de 021, el stock de altas manuales/API nace desde una `Entry` confirmada; la OC solo cambia las validaciones y la actualización de cantidades recibidas. Los importers legacy son una excepción temporal y se registran como deuda (BR-18); no se afirma que ya cumplan esta ruta.

**Decisión arquitectónica:** [`ADR-013`](../../docs/adr/ADR-013.md) establece que `Entry` es el agregado canónico de recepción física para altas manuales/API y saldo inicial. El `GoodsReceipt` del spec `016` no se implementa como agregado paralelo: 016 deberá agregar costos/capas sobre `Entry`/`EntryItem` o definir una extensión 1:1. El spec `018` usará `Entry` con `sourceType = opening` cuando se implemente.

> **Enmienda ADR-020 (2026-12-09):** una `Entry` representa la entrada de aduana y puede contener líneas de varias OC. `purchaseOrderId` de cabecera deja de ser obligatorio y no restringe las líneas; `EntryItem.purchaseOrderItemId` es la fuente de verdad. El stock sin OC/entrada se registra como entrada sin OC ("stock sin origen"). Ver [`ADR-020`](../../docs/adr/ADR-020.md).

**Alcance:**

- `Entry.sourceType` obligatorio y `Entry.originReference` para entradas sin OC.
- `Entry.purchaseOrderId` nullable e inmutable, **informativo/legacy**: no es obligatorio en modo OC y no restringe las líneas; la relación real vive en `EntryItem.purchaseOrderItemId`.
- Modo **Con OC (una o varias)**: cada línea referencia su propia OC; la entrada puede mezclar líneas de varias OC. Al confirmar se actualiza `quantityReceived` y el estado de todas las OC afectadas (`open` → `partial`/`completed`).
- Modo **Sin OC** ("stock sin origen"): múltiples líneas libres con origen declarado (`opening`, `found`, `donation`, `return`, `unknown`); no se inventa una OC y no se mezcla con líneas de OC.
- Persistencia y visualización de `totalCost` y `EntryItem.unitCost` (`null` = desconocido; `0` es válido).
- Alta de múltiples seriales en una sola operación (una `EntryItem` por serial).
- Vínculo de trazabilidad `Movement.sourceEntryItemId` → `EntryItem`.
- Reemplazo del formulario rápido `RegisterDirectStock`; el backend conserva un redirect legacy a la entrada prellenada y no se auto-confirma.
- API, migración, OpenAPI, tests y documentación. La UI web Twig queda fuera de alcance: el frontend separado (ADR-012/spec 020) consume `/api/v1`.

**No-alcance:**

- Costeo FIFO, landed cost, capas de costo y precios históricos del spec `016-procurement-costing`.
- Aplicación de ajustes de inventario al aprobar conteos físicos (`G-03` de Inventory).
- Trazabilidad completa de partes instaladas y ciclo de vida (`015-parts-lifecycle`).
- Migración legacy y carga masiva por Excel (`018-legacy-migration`).
- Refactor de los importers de stock existentes para crear `Entry`; se registran como deuda en `018`.
- Notificaciones nuevas o rediseño de `EntryConfirmed`.
- Aprobación adicional de stock hallado; se deja como pregunta abierta.
- Adjuntos/evidencias binarias; en este corte se usa `originReference` y `notes`.
- Paginación del listado de entradas; se mantiene el listado completo con filtros.

---

## 2. Business Rules

| ID | Regla | Criterio de aceptación |
|---|---|---|
| BR-01 | **Ruta única para altas manuales/API**: todo ingreso manual o de API crea una `Entry`; no se crea stock directamente. El frontend abre la entrada prellenada desde la ficha del producto. | `RegisterDirectStock` no existe como circuito alterno; el backend conserva un redirect legacy y el frontend usa la entrada prellenada con `sourceType=found`/`productId`. |
| BR-02 | **Origen obligatorio**: `sourceType` es obligatorio al crear la entrada. Valores: `purchase_order`, `opening`, `found`, `donation`, `return`, `unknown`. | Crear sin `sourceType` devuelve 422; la entrada no se guarda. |
| BR-03 | **Origen y OC inmutables**: `sourceType` y `purchaseOrderId` no se pueden cambiar después de crear la entrada. | `UpdateEntry` solo acepta `reference`, `originReference`, `notes` y `totalCost`; cambiar origen/OC exige cancelar el borrador y crear otra entrada. |
| BR-04 | **Con OC (una o varias) coherente**: si `sourceType = purchase_order`, cada línea debe tener `purchaseOrderItemId` de una OC, coincidir con el producto y que la suma de las líneas del borrador no supere la cantidad pendiente de esa línea de OC. La entrada puede mezclar líneas de varias OC. No se exige `purchaseOrderId` de cabecera; si existe, es informativo y no restringe las líneas. Ninguna OC puede estar cancelada. | Agregar una línea sin OC, de otro producto, de una OC cancelada o cuya suma supere la pendiente se rechaza; agregar líneas de OC distintas se acepta. |
| BR-05 | **Sin OC coherente**: si `sourceType != purchase_order`, `purchaseOrderId` debe ser nulo y ninguna línea puede tener `purchaseOrderItemId`. Las entradas legacy `unknown` son la única excepción (BR-17). | Agregar una línea con `purchaseOrderItemId` a una entrada nueva sin OC se rechaza. |
| BR-06 | **Referencia de origen**: para entradas nuevas sin OC, `originReference` es obligatoria (por ejemplo “Hallazgo bodega 2026-10-28”, “Donación”, “Saldo inicial”), no vacía y máximo 255 caracteres. Para entradas con OC es opcional; si falta, se guarda `NULL`. La UI muestra las OC por línea, no una referencia de cabecera. Las entradas legacy se rigen por BR-17. | Entrada `found` nueva sin `originReference` se rechaza; entrada `purchase_order` sin `originReference` se acepta y las OC se muestran por ítem. |
| BR-07 | **Referencia única y válida**: `Entry.reference` sigue siendo única, no vacía y máximo 100 caracteres. `CreateEntryHandler` valida duplicados antes de persistir y devuelve conflicto (409). | Dos entradas con la misma referencia devuelven 409; no se persiste la segunda; referencia vacía devuelve 422. |
| BR-08 | **Validación de línea**: producto y ubicación deben existir; producto serializado exige seriales y cantidad 1 por serial; producto no serializado exige cantidad > 0 y serial nulo. `unitCost`, si existe, debe ser ≥ 0 con 2 decimales. | Línea inválida devuelve 422 y no se persiste. |
| BR-09 | **Serial único global**: un serial no puede repetirse dentro de la entrada ni existir en `serialized_stock` para ningún producto. Esto alinea el spec 004 IN-02; el índice actual por producto se reemplaza. | Alta con serial duplicado dentro del request → 422; serial ya existente en stock → 409. |
| BR-10 | **Alta múltiple de seriales**: una operación puede recibir varios seriales del mismo producto/ubicación y crea una `EntryItem` por serial. El contrato es `serialNumbers: string[]`; se hace trim, se ignoran vacíos y se rechazan duplicados dentro del request. Es todo-o-nada. | Enviar 8 seriales crea 8 ítems; si uno falla, no se guarda ninguno. |
| BR-11 | **Confirmación atómica**: confirmar exige al menos un ítem, carga los ítems antes de cambiar el estado y ejecuta en una transacción (`TransactionManagerInterface`): stock, movimientos, recepción de OC y estado de la entrada. Si una línea falla, no se persiste nada. | Un error en la última línea deja la entrada en `draft`, sin stock ni OC modificada. |
| BR-12 | **Stock y movimiento**: cada ítem confirmado crea/actualiza stock y un `Movement` tipo `ENTRY` con `sourceEntryItemId`; el actor se registra en `Entry.createdBy`, `Movement.createdByUserId` y en el stock cuando el modelo lo permita. | Se puede rastrear un movimiento hasta su `EntryItem`, su `Entry` y, si aplica, su línea de OC. |
| BR-13 | **Transición de OC**: al confirmar, después de aplicar todas las líneas de la entrada, se recalcula el estado sobre todas las líneas de la OC: si no hay ninguna recibida se conserva `OPEN` (no requiere transición); algunas recibidas y pendientes → `PARTIAL`; ninguna pendiente → `COMPLETED`; OC cancelada → rechazar. La OC se revalida al confirmar. Aplica a entradas `purchase_order` y a las líneas de OC de una entrada legacy (BR-21). | Recepción 3/10 deja la OC en `PARTIAL`; 10/10 en `COMPLETED`; una OC cancelada no se puede recibir. |
| BR-14 | **Estados terminales**: una entrada confirmada o cancelada no admite agregar/quitar ítems ni editarse. `DeleteEntryItem` recibe `entryId` y `itemId`, valida pertenencia y estado `draft`. | Intentar modificar una entrada confirmada devuelve error de dominio. |
| BR-15 | **Costo explícito**: `Entry.totalCost` y `EntryItem.unitCost` son opcionales, `DECIMAL(12,2)` en moneda base (USD en v1); `null` significa desconocido y `0` es un costo válido. No se infiere costo desde la OC ni se calcula automáticamente el total. La moneda y el costo por capas llegan en 016. | Entrada sin costo se muestra “—”; `0` se muestra “0.00”; no se valoriza como desconocido. |
| BR-16 | **Permisos**: crear/editar borrador y agregar ítems usa `inventory.create`/`inventory.update`; confirmar/cancelar usan los permisos actuales de la entrada. No se agregan permisos nuevos. | Un usuario sin permiso recibe 403 en la API. |
| BR-17 | **Datos existentes**: las entradas previas se migran con `sourceType = unknown`, `originReference = 'Migración legacy'`, `purchaseOrderId = NULL`; conservan sus `purchaseOrderItemId` históricos y sus costos quedan `NULL`. BR-05/BR-06 no aplican retroactivamente a estas filas. | La migración deja las entradas históricas como “Origen desconocido” y no falla por líneas de OC históricas. |
| BR-18 | **Importers fuera de alcance**: los importers de stock existentes siguen creando stock directo en 021; se registran como deuda para 018/016 y no se presentan como cumplimiento de BR-01. | El spec no promete refactor de importers; `docs/history.md` registra la deuda. |
| BR-19 | **Origen desconocido explícito**: `unknown` es un origen válido para altas nuevas, pero sigue exigiendo `originReference` y todas las validaciones de línea. No es un bypass. | Entrada `unknown` con referencia y líneas válidas se acepta; sin referencia se rechaza. |
| BR-20 | **Concurrencia de seriales**: además de la validación de aplicación, la base de datos impone unicidad global de serial; la confirmación revalida que el serial siga libre antes de crear stock. | Dos confirmaciones concurrentes del mismo serial: una gana y la otra revierte con conflicto. |
| BR-21 | **Confirmación legacy**: las entradas con marcador legacy (`sourceType=unknown`, `purchaseOrderId=null`, `originReference='Migración legacy'`) pueden confirmarse aunque sus ítems tengan `purchaseOrderItemId`. Si tienen líneas de OC, se agrupan por OC, se valida que cada `EntryItem.productId` coincida con su `PurchaseOrderItem.productId`, que la OC no esté cancelada y que las cantidades estén dentro de lo pendiente; se aplican y se recalcula el estado. Si una OC ya no existe o está cancelada, la confirmación se rechaza con un mensaje que exige cancelar/recrear la entrada; no se ignora silenciosamente el vínculo. | Un borrador legacy con líneas de OC válidas se confirma y actualiza la OC; si la OC está cancelada o el producto no coincide, se rechaza sin crear stock. |

---

## 3. Criterios de Aceptación

| Escenario | Given | When | Then |
|---|---|---|---|
| CA-01 | Usuario con `inventory.create` | Crea una entrada `purchase_order` sin `purchaseOrderId` de cabecera | La entrada queda en `draft` con origen “Orden de compra”; no se exige OC de cabecera |
| CA-02 | Entrada `purchase_order` | Agrega una línea con `purchaseOrderItemId` de la OC A y otra de la OC B | Ambas se aceptan; el borrador conserva líneas de varias OC |
| CA-03 | Línea de OC con 3 pendientes | Intenta agregar 4 unidades | La operación se rechaza; no se modifica la OC |
| CA-04 | Entrada `found` nueva | Agrega una línea con `purchaseOrderItemId` | La operación se rechaza con 422 |
| CA-05 | Entrada `found` nueva | Intenta crear sin `originReference` | La operación se rechaza con 422 |
| CA-06 | Producto serializado | Envía 8 seriales en una sola operación | Se crean 8 `EntryItem`; al confirmar se crean 8 `SerializedStock` |
| CA-07 | Serial ya existe en stock o se repite en el request | Agrega la línea | Stock existente → 409; duplicado en request → 422; no se crea nada |
| CA-08 | Entrada `purchase_order` con 3/10 recibidas | Confirma la entrada | La OC queda en `PARTIAL` |
| CA-09 | Entrada `purchase_order` con 10/10 recibidas | Confirma la entrada | La OC queda en `COMPLETED` |
| CA-10 | Entrada `found`/`unknown` | Confirma la entrada | Se crea stock y `Movement ENTRY`; ninguna OC cambia |
| CA-11 | Entrada con una línea inválida | Confirma la entrada | La transacción se revierte; no hay stock ni cambios de OC |
| CA-12 | Entrada `draft` con dos ítems | Ejecuta `DeleteEntryItem` con `entryId`/`itemId` | Elimina el ítem solo si pertenece a la entrada y está en `draft` |
| CA-13 | Entrada histórica sin `sourceType` | Se ejecuta la migración | Queda `unknown`, `originReference = 'Migración legacy'`, `purchaseOrderId = NULL`; conserva líneas de OC |
| CA-14 | Frontend separado (spec 020); backend legacy mantiene redirect | Usuario en la ficha del producto abre “Cargar stock” | El frontend navega a la entrada prellenada con `sourceType=found`/`productId` (`locationId` opcional); no se crea stock hasta confirmar la entrada |
| CA-15 | API recibe `sourceType` inválido, combinación OC/no OC inconsistente o referencia duplicada | Llama a crear/agregar ítem | 422 para validación; 409 para referencia/serial duplicado |
| CA-16 | Entrada `draft` con `totalCost=0` y `unitCost=0` | Se guarda y se consulta por API | Se conserva `0.00`, no `null` |
| CA-17 | Entrada confirmada | Intenta cambiar `sourceType`, `purchaseOrderId` o agregar ítems | Se rechaza con error de dominio |
| CA-18 | Cambio implementado | Se corre `composer check` | Tests, PHPStan, CS, wiring, spec, OpenAPI y validate pasan |
| CA-19 | Borrador legacy `unknown` con `purchaseOrderItemId` de una OC válida | Confirma la entrada | Se crea stock y se actualiza la OC; no se exige `purchaseOrderId` de cabecera |
| CA-20 | Borrador legacy con una OC cancelada/inexistente | Confirma la entrada | Se rechaza; no se crea stock ni se ignora el vínculo |
| CA-21 | Entrada creada desde la ficha del producto (frontend separado, spec 020) | El frontend abre el detalle de la entrada | Se conservan `productId`/`locationId` prellenados para agregar la línea; el backend legacy mantiene su redirect de compatibilidad |
| CA-22 | Entrada `purchase_order` sin OC de cabecera | Agrega líneas de la OC A y la OC B y confirma | Se crea stock; ambas OC actualizan su estado en la misma transacción |
| CA-23 | Entrada `purchase_order` | Intenta agregar una línea sin `purchaseOrderItemId` | La operación se rechaza con 422 |

---

## 4. Aggregates

| Aggregate / Entity | Invariantes |
|---|---|
| `Entry` (aggregate root) | `reference` única; `sourceType` obligatorio e inmutable; `purchaseOrderId` nullable, informativo/inmutable y sin restricción de líneas; `originReference` obligatoria para altas nuevas sin OC; `confirmed`/`cancelled` son terminales; `confirm(int $itemCount)` rechaza 0 ítems; `totalCost` nullable, ≥ 0 y 2 decimales; `isLegacyMigration()` = `sourceType=unknown` + `purchaseOrderId=null` + `originReference='Migración legacy'`. |
| `EntryItem` (entidad hija) | Pertenece a una entrada `draft`; producto/ubicación válidos; serializado → serial único global y cantidad 1; no serializado → serial nulo y cantidad > 0; `purchaseOrderItemId` obligatorio en modo OC (una o varias OC) y de cualquier OC, salvo entradas legacy BR-21; `unitCost` nullable, ≥ 0 y 2 decimales. No tiene ciclo de vida independiente: sus commands cargan la `Entry`. |
| `Movement` | Un `Movement ENTRY` referencia la `EntryItem` que lo originó (`sourceEntryItemId` nullable); para serializado `quantity = 1` y `serializedStockId`; para no serializado `quantity > 0` y `serializedStockId = null`; `createdByUserId` se persiste. |
| `PurchaseOrderItem` | `receive()` solo acepta cantidad > 0 y ≤ pendiente; el estado de la OC se actualiza después de aplicar todas las líneas de la entrada. |

**Decisión de límite:** `Entry` es la raíz de consistencia; `EntryItem` se persiste con repositorio propio por compatibilidad, pero **no es un aggregate independiente**. `AddEntryItemHandler`, `DeleteEntryItemHandler` y `ConfirmEntryHandler` cargan la `Entry`, validan estado/pertinencia y coordinan los ítems. `Entry::confirm(int $itemCount)` recibe el conteo cargado por el handler.

**Value Objects:** `EntryIdValueObject`, `EntryItemIdValueObject`, `PurchaseOrderIdValueObject`, `PurchaseOrderItemIdValueObject`, `ProductIdValueObject`, `LocationIdValueObject`, `StockSerialNumberValueObject` (existentes). No se crean VOs nuevos.

**Enums:** `EntrySourceType` (nuevo): `purchase_order`, `opening`, `found`, `donation`, `return`, `unknown`. Custom DBAL type: `inventory_entry_source_type` (patrón `EntryStatusEnumType`). `EntryStatus` y `PurchaseOrderStatus` existentes.

**Etiquetas de `EntrySourceType`:** Orden de compra, Saldo inicial, Hallazgo, Donación, Devolución, Origen desconocido.

---

## 5. Commands

| Command | Handler | Retorno | Reglas que aplica |
|---|---|---|---|
| `CreateEntryCommand` | `CreateEntryHandler` | `EntryIdValueObject` | BR-02, BR-03, BR-04, BR-06, BR-07 |
| `UpdateEntryCommand` | `UpdateEntryHandler` | `void` | BR-03, BR-06, BR-14, BR-15 |
| `AddEntryItemCommand` | `AddEntryItemHandler` | `EntryItemIdValueObject[]` | BR-04, BR-05, BR-08, BR-09, BR-10, BR-14 |
| `DeleteEntryItemCommand` | `DeleteEntryItemHandler` | `void` | BR-14 |
| `ConfirmEntryCommand` | `ConfirmEntryHandler` | `void` | BR-04, BR-05, BR-11, BR-12, BR-13, BR-14 |
| `CancelEntryCommand` | `CancelEntryHandler` | `void` | BR-14 |

**Contratos:**

- `CreateEntryCommand`: `reference`, `sourceType`, `purchaseOrderId`, `originReference`, `notes`, `totalCost`, `createdBy`. Para `purchase_order`, `purchaseOrderId` es opcional; si viene, se valida que exista y sea recibible. Para los demás orígenes debe ser nulo. Valida `originReference` para no-OC; valida referencia duplicada. Persiste y devuelve el ID.
- `UpdateEntryCommand`: `entryId`, `reference`, `originReference`, `notes`, `totalCost`. No acepta `sourceType` ni `purchaseOrderId`.
- `AddEntryItemCommand`: `entryId`, `productId`, `locationId`, `serialNumber`, `serialNumbers`, `quantity`, `purchaseOrderItemId`, `unitCost`. Si `serialNumbers` no está vacío, ignora `serialNumber` y crea un ítem por serial; devuelve todos los IDs. Para múltiples seriales usa `TransactionManagerInterface` y es todo-o-nada. En modo OC, `purchaseOrderItemId` es obligatorio y puede ser de cualquier OC recibible; no se compara contra `Entry.purchaseOrderId`.
- `DeleteEntryItemCommand`: agrega `entryId`; el handler carga `Entry` e `EntryItem`, valida pertenencia y `draft`, y elimina.
- `ConfirmEntryCommand`: sin cambios de firma. El handler inyecta `TransactionManagerInterface`, carga `Entry` + ítems, revalida modo OC/no OC, cantidades, seriales y cada OC por línea, llama `entry->confirm(count($items))`, crea stock/movimientos (incluyendo `Movement.sourceEntryItemId` y `createdByUserId`) y actualiza **todas** las OC afectadas; commit/rollback. Si `Entry::isLegacyMigration()` es verdadero, aplica BR-21: agrupa las líneas de OC, valida cada OC y actualiza su estado; no exige `purchaseOrderId` de cabecera.
- `CancelEntryCommand`: sin cambios.

**Actor:** `ApiInventoryEntryController::createEntry()` obtiene el ULID desde `SymfonySecurityUser::getDomainUser()->id()`, no desde `getUserIdentifier()` (que puede ser email). `AddEntryItemCommand` no lleva actor propio: la entrada ya lo conserva.

**`RegisterDirectStockCommand`/`Handler` se eliminan** junto con su ruta POST y su test. El frontend abre la entrada prellenada; el backend legacy conserva un redirect de compatibilidad. No hay auto-confirmación ni fachada transaccional.

**Errores de aplicación:** `EntryNotFoundException` → 404; `EntryReferenceAlreadyExistsException`/duplicados de serial → 409; validaciones de dominio → 422; permisos → 403. El controller API debe mapear estas excepciones explícitamente, no solo `DomainException`.

---

## 6. Queries

| Handler | Firma | Response DTO |
|---|---|---|
| `ListEntriesHandler` | `__invoke(?string $status = null, ?string $sourceType = null, ?string $reference = null): array` | `EntryResponse[]` |
| `FindEntryByIdHandler` | `__invoke(string $id): array{entry: EntryResponse, items: EntryItemResponse[]}` | `EntryResponse` + `EntryItemResponse[]` |
| `FindPurchaseOrderByIdHandler` | sin cambios | `PurchaseOrderResponse` + `PurchaseOrderItemResponse[]` |

No se crean Query DTOs nuevos en 021; los filtros se agregan a la firma del handler y se pasan desde la API.

**Response DTOs:**

- `EntryResponse`: agrega `sourceType`, `sourceTypeLabel`, `originReference`, `purchaseOrderId`, `totalCost`.
- `EntryItemResponse`: agrega `unitCost`; `purchaseOrderItemId` ya está expuesto.
- `MovementResponse` (si se usa en este flujo): agrega `sourceEntryItemId`; no se crea un DTO nuevo solo para este campo.

---

## 7. Domain Events

No se agregan eventos nuevos. `EntryConfirmed` existe y tiene consumidor en Notification, pero no tiene publisher; su cableado queda fuera de 021 y se registra como deuda en `docs/history.md` y `tasks/BOARD.md`. No se publica con un `employeeId` incorrecto para “resolver” el wiring.

---

## 8. Cross-BC Interactions

| BC origen | BC destino | Contrato (solo IDs) | Tipo |
|---|---|---|---|
| Inventory | Identity | `createdBy` (UserId) de la entrada y `Movement.createdByUserId` | sync, ya existente |
| Inventory | Client | Ninguno nuevo | — |

No se introducen dependencias nuevas entre BCs. `PurchaseOrder`, `Product`, `Location`, `SerializedStock` y `NonserializedStock` pertenecen a Inventory.

---

## 9. Wiring

**API y wiring legacy:** el entregable de 021 es la API. Las filas con `EntryController`/templates describen compatibilidad existente; 021 no crea ni modifica pantallas, templates Twig ni controllers Stimulus. La UI nueva vive en el frontend separado (ADR-012/spec 020).

| Disparador | Tipo | Caller real |
|---|---|---|
| `GET /inventory/entries` | Query | `EntryController::list()` → `ListEntriesHandler` |
| `GET /inventory/entries/new` | Legacy | `EntryController::newForm()` (compatibilidad; sin cambios de UI en 021) |
| `GET /inventory/entries/{id}` | Query | `EntryController::show()` → `FindEntryByIdHandler` |
| `POST /inventory/entries` | Command | `EntryController::create()` → `CreateEntryHandler` |
| `POST /inventory/entries/{id}/items` | Command | `EntryController::addItem()` → `AddEntryItemHandler` |
| `POST /inventory/entries/{id}/confirm` | Command | `EntryController::confirm()` → `ConfirmEntryHandler` |
| `POST /inventory/entries/{id}/cancel` | Command | `EntryController::cancel()` → `CancelEntryHandler` |
| `POST /inventory/entries/{id}/update` | Command | `EntryController::update()` → `UpdateEntryHandler` |
| `POST /inventory/entries/{id}/remove-item/{itemId}` | Command | `EntryController::removeItem()` → `DeleteEntryItemHandler` (con `entryId`) |
| `GET /inventory/purchase-orders/{id}/receive` | Redirect | `PurchaseOrderController::receive()` → `/inventory/entries/new?purchase_order_id={id}&source_type=purchase_order` |
| `GET /inventory/products/{id}` → “Cargar stock” | Legacy | `ProductController::registerStock()` redirige a la entrada prellenada (sin cambios de template en 021) |
| `GET /api/v1/inventory/entries` | Query | `ApiInventoryEntryController::listEntries()` → `ListEntriesHandler` |
| `GET /api/v1/inventory/entries/{id}` | Query | `ApiInventoryEntryController::showEntry()` → `FindEntryByIdHandler` |
| `POST /api/v1/inventory/entries` | Command | `ApiInventoryEntryController::createEntry()` → `CreateEntryHandler` |
| `POST /api/v1/inventory/entries/{id}/items` | Command | `ApiInventoryEntryController::addEntryItem()` → `AddEntryItemHandler` |
| `POST /api/v1/inventory/entries/{id}/confirm` | Command | `ApiInventoryEntryController::confirmEntry()` → `ConfirmEntryHandler` |
| `POST /api/v1/inventory/entries/{id}/cancel` | Command | `ApiInventoryEntryController::cancelEntry()` → `CancelEntryHandler` |

> Verificar con `composer wiring` y CodeGraph que no queden comandos/queries huérfanos. `RegisterDirectStockCommand` debe desaparecer del wiring y de los tests.

**Compatibilidad legacy (sin cambios Twig):** `PurchaseOrderController::receive()` y `ProductController::registerStock()` solo redirigen a la entrada prellenada. No se agregan templates, pantallas ni controllers Stimulus; la UI nueva vive en el frontend separado (ADR-012/spec 020).

---

## 10. API Endpoints

| Método | Ruta | Permiso | Request | Response |
|---|---|---|---|---|
| GET | `/api/v1/inventory/entries` | `inventory.view` | `?status=&sourceType=&reference=` | `{data: EntryResponse[]}` |
| POST | `/api/v1/inventory/entries` | `inventory.create` | `{reference, sourceType, purchaseOrderId?, originReference?, notes?, totalCost?}` | `201 {data: {id}}` |
| GET | `/api/v1/inventory/entries/{id}` | `inventory.view` | — | `{data: {entry, items}}` |
| POST | `/api/v1/inventory/entries/{id}/items` | `inventory.create` | `{productId, locationId, serialNumber?, serialNumbers?, quantity, purchaseOrderItemId?, unitCost?}` | `201 {data: {itemIds}}` |
| POST | `/api/v1/inventory/entries/{id}/confirm` | `inventory.create` | — | `{data: {id, status}}` |
| POST | `/api/v1/inventory/entries/{id}/cancel` | `inventory.update` | — | `{data: {id, status}}` |

**Errores:**

| Código | Caso |
|---|---|
| 404 | Entrada, producto, ubicación, OC o ítem no encontrado |
| 409 | Referencia duplicada, serial ya existente en stock o conflicto de estado/OC |
| 422 | `sourceType` inválido, combinación OC/no OC inconsistente, `originReference` faltante, cantidad/serial/costo inválido, entrada sin ítems |
| 403 | Permiso insuficiente |

Envelope: `{"data": ...}` / `{"error": "..."}`. El `create` deja de devolver solo `{"status":"created"}` y devuelve el ID real. El listado no se pagina en 021. `status`/`sourceType` fuera del enum devuelven 422; `reference` se filtra como texto.

---

## 11. Console Commands

No se agregan comandos de consola. La migración se ejecuta con `php bin/console doctrine:migrations:migrate`.

---

## 12. Persistencia y Migración

**Migración nueva:** `Version20261028120000`.

### 12.1 `inventory_entries`

| Columna | Tipo | Nulable | Backfill |
|---|---|---|---|
| `source_type` | `VARCHAR(20)` con DBAL `inventory_entry_source_type` | No | `unknown` para filas existentes |
| `origin_reference` | `VARCHAR(255)` | Sí | `'Migración legacy'` para filas existentes |
| `total_cost` | `DECIMAL(12,2)` | Sí | `NULL` |
| `purchase_order_id` | `VARCHAR(26)` | Sí | `NULL` para filas existentes |

- Secuencia: agregar `source_type` nullable, backfill `unknown`, luego `ALTER ... NOT NULL`.
- Índice `idx_inventory_entries_source_type`.
- **No se agrega FK** de `purchase_order_id`; se valida en aplicación, siguiendo el patrón actual de Inventory (sin FKs entre tablas del BC).
- `Entry.totalCost` se mapea con `type="decimal"`/`precision=12`/`scale=2`; la entidad conserva `?string`.

### 12.2 `inventory_entry_items`

| Columna | Tipo | Nulable | Backfill |
|---|---|---|---|
| `unit_cost` | `DECIMAL(12,2)` | Sí | `NULL` |

- Unique `uq_inventory_entry_items_entry_serial` en `(entry_id, serial_number)`; MySQL permite múltiples `NULL` para ítems no serializados.
- `EntryItem.unitCost` se mapea con `type="decimal"`/`precision=12`/`scale=2`.

### 12.3 `stock_movements`

| Columna | Tipo | Nulable | Backfill |
|---|---|---|---|
| `source_entry_item_id` | `VARCHAR(26)` | Sí | `NULL` |
| `created_by_user_id` | `VARCHAR(26)` | Sí | `NULL` para filas existentes |

- Índice `idx_stock_movements_source_entry_item_id`.
- `Movement.createdByUserId` ya existe en la entidad pero no estaba mapeado; se mapea en esta migración.

### 12.4 `serialized_stock` (unicidad global)

- Antes de migrar, ejecutar una consulta de duplicados globales por `serial_number`. Si hay duplicados, la migración **aborta** con un mensaje que liste los seriales; no se resuelven automáticamente.
- Eliminar `uq_serialized_stock_product_serial` y crear `uq_serialized_stock_serial` en `serial_number`.
- Actualizar `SerializedStockAlreadyExistsException` y el repositorio para reflejar el alcance global. `SerializedStockRepositoryInterface` debe exponer una búsqueda por serial global para la validación de 021.

### 12.5 Backfill y compatibilidad

- Entradas existentes: `sourceType=unknown`, `originReference='Migración legacy'`, `purchaseOrderId=NULL`, costos `NULL`.
- Se conservan `purchase_order_item_id` históricos; BR-05/BR-06 no aplican a filas legacy.
- `EntrySourceTypeEnumType` se registra en `config/packages/doctrine.yaml` como `inventory_entry_source_type`.
- `doctrine:schema:validate` no debe introducir drift nuevo; el drift preexistente de `identity_roles.slug` y `support_scheduled_maintenances.is_active` se mantiene fuera de alcance.
- Rollback: eliminar columnas/índices nuevos y restaurar el unique por producto; la migración no borra filas, pero el rollback no resuelve duplicados globales que hayan aparecido después de crear el unique global.

---

## 13. Preguntas abiertas / pendientes

| # | Pregunta / pendiente | Propuesta | Dueño | Estado |
|---|---|---|---|---|
| 1 | ¿Costo total, por línea o ambos? | Ambos: `Entry.totalCost` + `EntryItem.unitCost`, nullable; capas/valoración en 016 | Negocio | resuelta para 021 |
| 2 | ¿Stock hallado requiere aprobación adicional? | V1: permiso `inventory.create` + actor/origen; aprobación formal en hardening | Negocio | abierta (no bloquea) |
| 3 | ¿Se permite mezclar líneas de varias OC? | No: una entrada `purchase_order` = una OC (`purchaseOrderId` de cabecera) | Negocio | resuelta |
| 4 | ¿Se adjuntan evidencias (foto/PDF)? | Fuera de alcance; usar `originReference`/`notes` | Negocio | abierta (no bloquea) |
| 5 | ¿La carga rápida desde producto confirma automáticamente? | No: crea un borrador prellenado y redirige a la entrada para confirmar | Negocio | resuelta |
| 6 | ¿Qué moneda usan `totalCost`/`unitCost`? | Moneda base USD en v1; `currency` y TC en 016 | Negocio | resuelta para 021 |
| 7 | ¿Serial único global o por producto? | Global, alineado con `004` IN-02; migración aborta si hay duplicados | Arquitectura | resuelta |
| 8 | ¿Los importers de stock deben crear `Entry`? | Fuera de 021; deuda para 018/016 | Arquitectura | abierta (no bloquea) |

---

## 14. Definition of Done

> **Nota 2026-10-30 (implementación API-first):** la UI web Twig quedó fuera de alcance por la decisión de separar frontend/backend (ADR-012 y spec 020). CA-14/CA-21 se verifican en el frontend nuevo; el backend mantiene un redirect legacy desde la ficha de producto hacia la entrada prellenada. El resto de CA se cubre con tests funcionales/API y de integración.

- ADR-013 creado y enlazado en `docs/adr/README.md`, `docs/architecture.md` y `CONTEXT.md`; notas de alineación en `specs/016` y `specs/018`.
- Migración aplicada en dev y test; backfill de `unknown`/`'Migración legacy'`; unicidad global de serial verificada; `doctrine:schema:validate` sin drift nuevo.
- Tests Unit de `Entry`, `EntryItem`, `CreateEntryHandler`, `AddEntryItemHandler`, `DeleteEntryItemHandler`, `ConfirmEntryHandler` y transiciones de OC.
- Test de integración de creación/confirmación con OC y sin OC; rollback ante fallo; serial duplicado.
- Tests funcionales/API de CA-01 a CA-21 y de los códigos 404/409/422.
- Test de confirmación legacy (BR-21) con OC válida y con OC cancelada/inexistente.
- `composer check` verde (test, stan, cs, wiring, spec, openapi, validate).
- OpenAPI regenerado con `sourceType`, `purchaseOrderId`, `originReference`, `totalCost`, `unitCost`, `serialNumbers` y errores.
- `RegisterDirectStockCommand`/`Handler` eliminados; producto conserva redirect legacy a la entrada; wiring sin huérfanos y sin nuevas tareas Twig.
- Archivos tocados: constructores de `Entry`/`EntryItem` privados con factory; `PurchaseOrderItem::receive()` usa excepción de dominio de Inventory, no `\InvalidArgumentException`; `RegisterDirectStockHandler` deja de lanzar `\DomainException` nativo porque se elimina.
- `EntryConfirmed` sin publisher registrado como deuda en `docs/history.md` y `tasks/BOARD.md`.
- `CONTEXT.md`, `tasks/BOARD.md`, `docs/history.md` y `docs/modules/inventory.md` actualizados al cerrar.
