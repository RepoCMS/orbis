# Spec: Parts Lifecycle & Traceability

**Spec path**: `specs/015-parts-lifecycle/spec.md`
**Status**: approved by QA (2026-11-12; implementación pendiente)
**Owner**: Jael Parrales
**Requirements**: `REQ-INV-015-01` a `REQ-INV-015-16`
**Created**: 2026-10-23
**Updated**: 2026-10-30

---

## 1. Descripción General

Inventory ya tiene stock serializado (`SerializedStock`) y flujos parciales de reparación y transformación (`Repair`, `Transformation`, `AssignRepairCommand`, `CompleteRepairCommand`, `RecordTransformationCommand`). Sin embargo:

- `SerializedStock` es un libro de stock, no una entidad de trazabilidad: no conserva historial de instalaciones, retornos, reparaciones ni transformaciones.
- El número de parte se sobrescribe en el producto; no existe revisión histórica ni supersesión.
- No se registra qué parte/serial está en cada ATM, módulo y posición, ni desde cuándo.
- La reparación y la transformación no conservan linaje ni un contador único de intervenciones.
- No existe límite configurable de reparaciones/transformaciones ni autorización auditada para superarlo.
- La condición interna (trazabilidad) y la comercial (venta) no están separadas.
- El censo completo de partes por ATM es inviable; se necesita registro progresivo y tolerante a datos faltantes.

Este spec define el ciclo de vida de partes serializadas y no serializadas, desde su registro hasta instalación, remoción, retorno, reparación, transformación, reingreso o baja. El entregable es **dominio + API + persistencia + wiring**; la UI nueva vive en el frontend separado de `specs/020-frontend-shell` (ADR-012).

**Convivencia con 021 y ADR-013:**

- `PartInstance` es el **target de trazabilidad**.
- `SerializedStock` sigue siendo el **libro de stock** hasta la migración definitiva (fase 2, ADR-015 aceptado).
- `PartInstance.sourceSerializedStockId` vincula 1:1 (nullable, único) una instancia con su registro de stock.
- Crear `PartInstance` desde registro/backfill **no crea stock ni duplica cantidades**; solo la transformación crea el stock target de su salida. 015 no modifica `ConfirmEntryHandler`; 016 podrá extenderlo para costos/recepción de compra.
- El aprovisionamiento es perezoso (`PartInstanceProvisioner`) y el backfill es un comando idempotente.
- `Entry` sigue siendo la recepción canónica (ADR-013); 015 no reintroduce `RegisterDirectStock`.

**No-alcance:**

- Nuevas pantallas, templates Twig, controllers Stimulus o rutas web nuevas (ADR-012).
- Contabilidad, facturación, valorización de inventario, FIFO, landed cost o capas de costo (016).
- Migración legacy masiva y conciliación contable (018).
- Analítica/BI y cockpit gerencial (019).
- Modificar `Entry`, `EntryItem`, `ConfirmEntryHandler` o el flujo de 021; 016 sí podrá extenderlos para costos/recepción de compra.
- Escritura de stock desde Support; Support solo consume IDs/eventos.
- Borrado físico de historial de partes.
- Reparación individual de productos no serializados.
- Sustituir `SerializedStock` en esta fase; la migración definitiva requiere ADR-015 (aceptado; fase 2).

---

## 2. Business Rules

| ID | Regla | Criterio de aceptación |
|---|---|---|
| BR-01 | **Identidad estable del producto (PL-01).** `Product.id` es la identidad; `productCode` es el código comercial/SKU y proyección de la revisión vigente. Cambiar el número de parte no cambia el `productId` ni crea otro producto. | Dos revisiones del mismo producto comparten `productId`; crear una revisión no crea un `Product` nuevo; el stock histórico sigue apuntando al mismo producto. |
| BR-02 | **Historial inmutable de part number (PL-02).** Cada número/revisión se registra en `PartNumberRevision` con `partNumber`, `revision`, `source`, `sourceVersion`, vigencia, `supersedesId` y `status`. Una revisión publicada no se edita; el cambio crea otra revisión y marca la anterior `superseded`. | Editar una revisión publicada devuelve error de dominio; `SupersedePartNumber` crea una nueva con `supersedesId` y deja la anterior `superseded`; el historial devuelve ambas. |
| BR-03 | **Referencia histórica (PL-03).** Stock, instalaciones, reparaciones y transformaciones referencian `partNumberRevisionId`; los registros legacy conservan snapshots (`partNumberSnapshot`, `partSerialSnapshot`) y no se reescriben al cambiar la revisión vigente. | Tras una supersesión, una instalación antigua sigue mostrando la revisión con la que se hizo; una instalación nueva usa la revisión vigente. |
| BR-04 | **Serial inmutable (PL-04).** El serial de una `PartInstance` no cambia. La reparación conserva serial; la transformación crea una nueva instancia/serial y deja linaje. `SerializedStock::transform()` queda congelado y no puede usarse para mutar producto/serial. | Completar una reparación no altera el serial; transformar deja intacto el serial de origen y crea uno nuevo para el target; no existe caller de `SerializedStock::transform()`. |
| BR-05 | **Instalación por ATM (PL-05).** `PartInstallation` registra `terminalAssignmentId`, `moduleNodeId`, `modulePath`, posición, fechas, técnico y ticket. Solo puede existir una instalación activa por `PartInstance` y una por `terminalAssignmentId + modulePath + positionCode`. | Instalar dos veces la misma parte devuelve conflicto; una posición ocupada no admite otra parte activa hasta cerrar la anterior; una parte removida puede reinstalarse. |
| BR-06 | **Historial append-only (PL-06).** `PartLifecycleEvent` es inmutable: no se actualiza ni se borra. Cada comando de ciclo de vida agrega al menos un evento con actor, fecha, estado origen/destino y referencias. | No existe endpoint de edición/borrado de eventos; el historial de una parte solo crece; cada comando de §5 deja evidencia en `PartLifecycleEvent`. |
| BR-07 | **Reparaciones (PL-07).** Se evoluciona `Repair` (tabla `repairs`) como registro de reparación: diagnóstico, acciones, consumibles, pruebas, evidencia, laboratorio, técnico, resultado y costo. `reconditionCount` incrementa al completar una reparación; una reparación no reparable no incrementa el contador. | Completar una reparación incrementa `reconditionCount` y actualiza `conditionInternal`; marcarla no reparable no incrementa y permite baja con motivo. |
| BR-08 | **Límite configurable (PL-08).** `RepairPolicy` define `maxRepairs` por producto, categoría o default 5. La precedencia es producto > categoría > default. El límite se copia a la parte en `maxReconditionSnapshot` al intervenir. Reparaciones **y** transformaciones cuentan. Al alcanzar el límite, se requiere `OverrideRepairLimit` con `inventory.manage`, motivo y actor auditado. | Con `reconditionCount = 5` y `max = 5`, una nueva reparación/transformación devuelve 422 `RepairLimitReached`; con override autorizado se permite y queda auditado; cambiar la política no altera snapshots históricos. |
| BR-09 | **Transformación con linaje (PL-09).** Se evoluciona `Transformation` (tabla `stock_transformations`) como registro de transformación. La parte origen no se elimina: queda `transformed`; la nueva `PartInstance` conserva `sourcePartInstanceId`, serial nuevo y `reconditionCount = sourceReconditionCount + 1`. Se emiten movimientos explícitos `EXIT` (origen) y `ENTRY` (target); nunca se deja stock huérfano. | Transformar crea un target con serial distinto y linaje; el origen sigue consultable; existen ambos movimientos; si el stock neto baja, hay motivo de merma/baja. |
| BR-10 | **Retorno a campo (PL-10).** `PartReturn` registra motivo, ticket, ATM, módulo, diagnóstico, evidencia y destino (`stock`, `lab`, `transformation`, `scrap`). No se registra retorno de una parte que sigue instalada. | Remover una parte y registrar retorno crea el registro con destino; intentar retornar una parte instalada devuelve error; el destino se refleja en el estado/ubicación. |
| BR-11 | **Vida en campo (PL-11).** `installedAt`, `removedAt`, `fieldDays`, `failureCount` y `reconditionCount` se calculan desde instalaciones, eventos e intervenciones; no se almacenan contadores mutables duplicados. | `GetPartLifecycle` y `GetTerminalPartHistory` devuelven días en campo y fallas coherentes con las instalaciones/remociones; no existe columna `fieldDays` editable. |
| BR-12 | **Condición interna vs comercial (PL-12).** `conditionInternal` (`new`, `repaired`, `transformed`, `refurbished`, `scrapped`) es para trazabilidad. `conditionCommercial` (`new`, `refurbished`, `remanufactured`, `used`) se muestra al cliente. Una parte con `reconditionCount > 0` o condición interna distinta de `new` no puede declararse comercialmente `new`. | Reparar/transformar y luego intentar `conditionCommercial = new` devuelve 422; una parte nueva sin intervenciones sí puede ser comercial `new`. |
| BR-13 | **Vista de cliente (PL-13).** El cliente ve SKU comercial, descripción, garantía y condición comercial; no ve diagnóstico, costos, evidencias internas ni historial de reparaciones. La API de cliente no expone campos internos. | `GetPartLifecycle` con `commercialOnly=true` devuelve solo campos comerciales; una respuesta de staff incluye historial; el portal de cliente se compone en Support/020 y no recibe campos internos. |
| BR-14 | **Fuentes de catálogo (PL-14).** Revisiones y BOM registran `source`, `sourceVersion` y vigencia. Precedencia de fuente para la revisión vigente: `e_partner` > `manual` > `legacy` > `import`. Un manual o import desactualizado no reemplaza una revisión vigente de e-partner. `manual_input` es un valor exclusivo de `BomSource`; no existe en `PartNumberSource`. | Importar una revisión `import` o `manual` con el mismo `partNumber` no supersede la revisión activa de e-partner; una revisión `import` no supersede una `manual` vigente; la respuesta muestra `source` y `sourceVersion`; una revisión manual puede superseder a otra manual. |
| BR-15 | **No eliminación (PL-15).** Una parte o revisión con historial no se elimina. Se retira con `ScrapPart` y `disposition=scrapped|lost|consumed`, con motivo y actor; las entidades de historial no tienen `DELETE`. | `DELETE` sobre partes/revisiones/instalaciones/retornos/reparaciones/transformaciones no está expuesto; `ScrapPart` exige motivo/disposición y deja el historial consultable. |
| BR-16 | **No serializados (PL-16).** Los lotes (`NonserializedStock`) conservan producto, `partNumberRevisionId`, cantidad, ubicación y origen. No tienen serial, instalación individual ni reparación individual; se ajustan por cantidad/movimiento. | Instalar o reparar un producto no serializado devuelve error; un lote conserva su revisión y cantidad; los reportes lo muestran como lote, no como parte serializada. |
| BR-17 | **Convivencia sin doble stock (021).** `PartInstance.sourceSerializedStockId` es nullable y único; máximo 1:1. Crear `PartInstance` no crea stock. `SerializedStock` sigue siendo el libro de stock; una parte instalada se marca `INSTALLED`, una removida `IN_TRANSIT`, y ambas se excluyen de disponibilidad. `ConfirmEntryHandler` de 021 no se modifica. | Confirmar una entrada de 021 sigue creando solo `SerializedStock`; el aprovisionamiento enlaza el stock existente; el conteo de stock no cambia; instalar marca `INSTALLED`; remover marca `IN_TRANSIT`; el retorno define disponibilidad o baja. |
| BR-18 | **Aprovisionamiento perezoso y backfill.** `PartInstanceProvisioner` resuelve/crea la instancia desde un `SerializedStock` existente o desde datos de baseline/import, sin tocar stock. `inventory:parts:backfill` enlaza stock existente de forma idempotente. | Ejecutar el backfill dos veces produce el mismo número de vínculos y ningún duplicado; cada `SerializedStock` tiene como máximo una `PartInstance`; el backfill no crea/elimina stock. |
| BR-19 | **Backfill de revisiones legacy.** Cada `Product` existente recibe una revisión `legacy` generada desde `productCode`, con `source=legacy`, vigente y sin sobrescribir el código del producto. El stock/reparaciones legacy se enlazan a esa revisión al aprovisionar. | Todos los productos existentes tienen al menos una revisión `legacy`; `productCode` no cambia; una revisión nueva puede superseder la legacy sin perder historial. |
| BR-20 | **Concurrencia e idempotencia.** Las restricciones únicas de serial, `sourceSerializedStockId`, revisión vigente e instalación activa se validan en aplicación y en base de datos. Las operaciones de ciclo de vida son transaccionales; un reintento no duplica eventos ni movimientos. | Dos instalaciones concurrentes de la misma parte: una gana y la otra devuelve conflicto; completar dos veces la misma reparación devuelve conflicto; el backfill repetido no duplica. |
| BR-21 | **Permisos.** Lecturas: `inventory.view`. Registro de instancias: `inventory.create`. Ciclo de vida (instalar, remover, retornar, reparar, transformar, dar de baja): `inventory.update`. Catálogo, políticas, override, BOM, compatibilidades y plantillas: `inventory.manage`. Importaciones: `inventory.import`. No se crean permisos nuevos. | La matriz de permisos devuelve 403 para cada operación no autorizada; `RegisterPartInstance` exige `inventory.create`; los roles actuales (`encargado_laboratorio` con `inventory.manage`) pueden administrar sin permisos nuevos. |
| BR-22 | **Frontera API-first (ADR-012).** 015 no exige ni crea pantallas, templates Twig ni controllers Stimulus. La UI nueva consume solo `/api/v1`. La web Twig existente se conserva como compatibilidad de lectura/redirect, sin features nuevas. | El spec no contiene tareas Twig; los endpoints nuevos viven bajo `/api/v1/inventory`; el frontend de 020 consume el contrato; `lint:boundary` no encuentra rutas web en el cliente. |
| BR-23 | **Frontera con Support.** Inventory es dueño del ciclo de vida; Support no muta stock ni partes. `TicketPartChanged` no existe y no se crea. `ticketId` es un dato opcional que el frontend envía a Inventory; Inventory publica `PartInstalled`/`PartRemoved` de forma asíncrona para la línea de tiempo del ticket (Target). | Support no tiene comandos de escritura de partes; los eventos solo llevan IDs; una instalación sin ticket se acepta; una con ticket conserva el `ticketId` en el evento/instalación. |
| BR-24 | **Evolución sin duplicados.** Se reutilizan `Repair` y `Transformation` (tablas `repairs`, `stock_transformations`); no se crean entidades/tablas `RepairRecord`/`TransformationRecord` paralelas. No se reintroduce `RegisterDirectStock`. `SerializedStock` conserva `repairCount` como espejo legacy de `PartInstance.reconditionCount`. | El esquema solo tiene `repairs` y `stock_transformations`; no existe `RegisterDirectStockCommand`; `repairCount` y `reconditionCount` se mantienen sincronizados al completar reparaciones. |

---

## 3. Criterios de Aceptación

| Escenario | Given | When | Then |
|---|---|---|---|
| CA-01 | Producto existente con `productCode` | Se registra una `PartNumberRevision` | Se crea la revisión con `source`, vigencia y `status=active`; `Product.productCode` no cambia de identidad. |
| CA-02 | Revisión publicada | Se intenta editar `partNumber`/`revision` | La operación se rechaza; no se sobrescribe el histórico. |
| CA-03 | Revisión vigente A | Se ejecuta `SupersedePartNumber` a B | B queda `active` con `supersedesId=A`; A queda `superseded`; el historial devuelve ambas. |
| CA-04 | Instalación histórica con revisión A | Se supersede a B | La instalación antigua sigue mostrando A; una instalación nueva usa B. |
| CA-05 | Parte reparable | Se completa una reparación | El serial no cambia; `reconditionCount` incrementa; `conditionInternal=repaired`; se agrega evento. |
| CA-06 | Parte con `reconditionCount=5`, política `max=5` | Se intenta reparar/transformar sin override | Responde 422 `RepairLimitReached`; no se modifica la parte. |
| CA-07 | Parte en límite con `inventory.manage` | Se ejecuta `OverrideRepairLimit` con motivo | Se permite la intervención; queda actor, motivo y timestamp auditados. |
| CA-08 | Producto con política propia y política de categoría | Se resuelve el límite | Gana la política de producto; si no existe, la de categoría; si no, default 5. |
| CA-09 | Transformación de parte origen | Se ejecuta `TransformPart` | Se crea target con serial nuevo y `sourcePartInstanceId`; origen queda `transformed`; target `reconditionCount = origen + 1`. |
| CA-10 | Transformación con cambio de producto/serial | Se consultan movimientos | Existe `EXIT` del origen y `ENTRY` del target; no queda stock huérfano; la merma se explica si aplica. |
| CA-11 | Parte en stock disponible | Se instala en un ATM/módulo/posición | Se abre `PartInstallation` activa; la parte queda `installed`; el stock se marca `INSTALLED`. |
| CA-12 | Parte ya instalada | Se intenta instalar de nuevo | Responde 409/422; no se crea segunda instalación activa. |
| CA-13 | Posición ocupada por otra parte | Se intenta instalar una segunda parte en la misma posición | Se rechaza hasta cerrar la instalación anterior. |
| CA-14 | Parte instalada | Se ejecuta `RemovePart` | Se cierra la instalación con motivo/ticket/evidencia; la parte queda `removed`; el stock pasa a `IN_TRANSIT` y deja de estar disponible. |
| CA-15 | Parte removida con saliente no registrada | Se registra la instalación/remoción | Se permite `partInstanceId=null` con snapshots de part number/serial; la parte entrante sí se registra; el historial se marca parcial. |
| CA-16 | Parte removida | Se ejecuta `RegisterPartReturn` con destino | Se crea `PartReturn` con motivo/diagnóstico/evidencia; el destino se refleja en estado/ubicación. |
| CA-17 | Parte instalada | Se intenta `RegisterPartReturn` | Se rechaza; primero debe removerse. |
| CA-18 | Reparación completada | Se consulta `GetPartLifecycle` | Devuelve reparaciones, evidencia, consumibles, fechas y `reconditionCount`; no hay campos mutados fuera del historial. |
| CA-19 | Reparación no reparable | Se ejecuta `MarkRepairUnrepairable` | No incrementa `reconditionCount`; la parte puede pasar a `scrapped` con motivo. |
| CA-20 | Parte con historial | Se intenta `DELETE` | La ruta no existe o devuelve 405; el historial permanece. |
| CA-21 | Parte reparada/transformada | Se intenta `conditionCommercial=new` | Responde 422; solo se acepta `refurbished`, `remanufactured` o `used`. |
| CA-22 | Cliente consulta una parte | Se usa la vista comercial | Solo recibe SKU, descripción, garantía y condición comercial; no recibe diagnóstico, costos ni historial interno. |
| CA-23 | Usuario sin `inventory.view` | Consulta lifecycle/BOM | Responde 403. |
| CA-24 | Usuario con `inventory.update` | Instala/remueve/retorna/repara/transforma | La operación se permite; un usuario con solo `inventory.view` recibe 403. |
| CA-25 | Usuario con `inventory.manage` | Configura política, override, BOM, compatibilidad o plantilla | La operación se permite; sin el permiso recibe 403. |
| CA-26 | Importador con `inventory.import` | Importa productos/stock/terminal-parts | La operación se permite; sin permiso recibe 403. |
| CA-27 | Entrada de 021 confirmada | Se confirma una `Entry` serializada | Se crea `SerializedStock` como hoy; no se crea stock desde `PartInstance`; el conteo no se duplica. |
| CA-28 | `SerializedStock` existente sin `PartInstance` | Se ejecuta el aprovisionamiento | Se crea/enlaza una `PartInstance` con `sourceSerializedStockId`; no se crea ni mueve stock. |
| CA-29 | Backfill ejecutado dos veces | Se repite `inventory:parts:backfill` | El número de vínculos no cambia; no hay duplicados ni errores de unicidad. |
| CA-30 | Producto legacy con `productCode` | Se ejecuta el backfill de revisiones | Se crea una revisión `legacy` vigente; `productCode` no se altera; el stock/reparación legacy puede enlazarse. |
| CA-31 | Dos requests concurrentes | Instalan la misma parte o completan la misma reparación | Solo una gana; la otra devuelve conflicto; no hay doble evento ni doble movimiento. |
| CA-32 | Consultas de BOM | Se pide BOM por modelo/módulo/tipo | La precedencia `model` > `module_type`/`modelFamily` > `generic` se respeta; una línea vencida no aparece como vigente. |
| CA-33 | Reparación con diagnóstico | Se piden partes sugeridas | Se combinan BOM, plantilla, histórico de consumo y compatibilidades; se muestra stock/seriales disponibles y alternativas; la selección no es obligatoria. |
| CA-34 | Parte con compatibilidades | Se consultan alternativas | Se devuelven `interchangeable`, `alternative` y `supersedes` vigentes, con la revisión vigente de cada parte. |
| CA-35 | Terminal con cambios | Se consulta `GetTerminalPartChanges` | Devuelve cambios por ATM/parte/módulo/rango; si no hay baseline, marca “historial parcial”. |
| CA-36 | Terminal con BOM | Se consulta `GetTerminalPartCoverage` | Devuelve posiciones registradas vs no registradas; no obliga a completar el censo. |
| CA-37 | Frontend/consumidor | Se revisa el spec/implementación | No hay tareas Twig/Stimulus nuevas; la UI se implementa en 020; los endpoints son `/api/v1`. |
| CA-38 | Support recibe un cambio de parte | Se publica `PartInstalled`/`PartRemoved` | Support consume solo IDs; no escribe stock; el `ticketId` se conserva si fue enviado. |
| CA-39 | Revisión vigente `e_partner` | Se importa una revisión `import` con el mismo `partNumber` | La revisión `e_partner` sigue vigente; la `import` se registra como histórica/no supersede; `source` y `sourceVersion` son visibles. |
| CA-40 | Revisión vigente `manual` | Se importa una revisión `import` con el mismo `partNumber` | La `manual` sigue vigente; la `import` no la supersede y queda registrada con su `sourceVersion`. |

---

## 4. Aggregates

| Aggregate / Entity | Invariantes |
|---|---|
| `Product` (existente, ajustar) | `id` estable; `productCode` es proyección comercial, no identidad; `category` nullable; `defaultRepairPolicyId` nullable; no se duplica el producto al versionar el part number. |
| `PartNumberRevision` (nuevo) | `partNumber` único por `productId` y vigencia; revisión publicada inmutable; `supersedesId` apunta a la anterior; una sola `active` por producto; `source`/`sourceVersion` obligatorios para importaciones. |
| `PartInstance` (nuevo) | `serial` inmutable y único; `sourceSerializedStockId` nullable y único (máx. 1:1); `reconditionCount` no decrece; no se elimina; `conditionCommercial=new` prohibido si `reconditionCount > 0` o `conditionInternal != new`; `status` sigue la máquina de §A. |
| `PartLifecycleEvent` (nuevo) | Append-only; `partInstanceId`, `eventType`, `occurredAt` y `actorId` obligatorios; no se actualiza ni se borra; `fromStatus`/`toStatus` describen la transición. |
| `PartInstallation` (nuevo) | Una instalación activa por `PartInstance`; una activa por `terminalAssignmentId + modulePath + positionCode`; `partInstanceId` nullable solo para saliente desconocida con snapshots; `removedAt` cierra; no se reescribe la posición histórica. |
| `PartReturn` (nuevo) | Solo para partes no instaladas; `reason` y `destination` obligatorios; `receivedBy`/`receivedAt` obligatorios; no se elimina. |
| `Repair` (existente, evolucionar; tabla `repairs`) | `partInstanceId` o `serializedStockId` legacy; `repairNumber` secuencial por parte; `status` pending/in_progress/completed/unrepairable; `reconditionCount` incrementa solo al completar; `cost` nullable y ≥ 0; `approvedBy` requerido si hubo override. |
| `Transformation` (existente, evolucionar; tabla `stock_transformations`) | `sourcePartInstanceId`/`targetPartInstanceId` o `serializedStockId` legacy; target con serial nuevo; `targetReconditionCount = sourceReconditionCount + 1`; movimientos `EXIT`/`ENTRY` obligatorios; origen no se elimina. |
| `RepairPolicy` (nuevo) | `maxRepairs ≥ 0`; producto o categoría (no ambos vacíos); precedencia producto > categoría > default 5; `active`; una política activa por producto/categoría. |
| `ModelBomLine` (nuevo) | Vigencia `effectiveFrom`/`effectiveTo`; `quantity > 0`; `partProductId` existente; precedencia `model` > `module_type`/`modelFamily` > `generic`; no se edita una línea vencida, se crea otra. |
| `PartCompatibility` (nuevo) | No auto-compatibilidad; `relation` y `active`; la relación histórica no se borra; una parte sustituta debe mostrar su revisión vigente. |
| `RepairTemplate` / `RepairSuggestedPart` (nuevos) | `code` único; plantilla versionada; `RepairSuggestedPart.quantity > 0`; `role` required/optional/consumable; no altera reparaciones históricas. |
| `NonserializedStock` (existente, ajustar) | `partNumberRevisionId` nullable; `quantity > 0`; sin serial; no admite instalación/reparación individual. |
| `SerializedStock` (existente, ajustar) | Sigue siendo el libro de stock; `repairCount` es espejo legacy de `reconditionCount`; se agregan `INSTALLED` e `IN_TRANSIT`; `transform()` se congela; instalación/remoción no crean stock. |

### 4.1 `Product` — `inventory_products` (existente)

Se conserva `productCode` (`ProductCodeAssignedBySupplierValueObject`). Se agrega:

| Campo | Tipo | Nulo | Regla |
|---|---|---|---|
| `category` | string(80) | Sí | Categoría para resolver `RepairPolicy`; no reemplaza el código. |
| `defaultRepairPolicyId` | ULID | Sí | Atajo de política default; si existe, gana sobre la política de categoría. |

No se agrega `sku` ni se renombra `productCode` en 015. El "SKU comercial" de la vista de cliente se deriva de `productCode` + revisión vigente. Se agregan `changeProductCode()` (solo para la proyección de `PartNumberSuperseded`), `assignCategory()` y `assignDefaultRepairPolicy()`; `update()` no permite cambiar `productCode`.

### 4.2 `PartNumberRevision` — `inventory_part_number_revisions` (nuevo)

| Campo | Tipo | Regla |
|---|---|---|
| `id` | ULID | Identificador. |
| `productId` | ULID | Producto dueño; no cambia. |
| `partNumber` | string(100) | Número de parte; no vacío. |
| `revision` | string(40) | Revisión del fabricante; no vacía. |
| `source` | `PartNumberSource` | `e_partner`, `manual`, `legacy`, `import`. |
| `sourceVersion` | ?string(80) | Versión del catálogo/manual; obligatoria para `e_partner`/`manual`. |
| `effectiveFrom` | date | Inicio de vigencia. |
| `effectiveTo` | ?date | Fin; null = vigente. |
| `supersedesId` | ?ULID | Revisión anterior; null en la primera. |
| `status` | `PartNumberStatus` | `active`, `superseded`, `deprecated`. |
| `notes` | ?text | Observaciones. |

**Invariantes:** una sola revisión `active` por producto; `partNumber + revision` no se repite para el mismo producto; una revisión `superseded`/`deprecated` no se edita; `SupersedePartNumber` crea otra revisión y actualiza la anterior en una transacción.

### 4.3 `PartInstance` — `inventory_part_instances` (nuevo; target de trazabilidad)

| Campo | Tipo | Regla |
|---|---|---|
| `id` | ULID | Identificador. |
| `productId` | ULID | Producto; no cambia por reparación. |
| `serial` | string(100) | Inmutable; único global en `PartInstance`. |
| `currentRevisionId` | ULID | Revisión vigente al registrar/actualizar; histórica en eventos. |
| `conditionInternal` | `PartCondition` | `new`, `repaired`, `transformed`, `refurbished`, `scrapped`. |
| `conditionCommercial` | `CommercialCondition` | `new`, `refurbished`, `remanufactured`, `used`. |
| `reconditionCount` | int | Reparaciones completadas + transformaciones; no decrece. |
| `maxReconditionSnapshot` | int | Límite vigente al momento de la última intervención; default 5. |
| `failureCount` | int | Retornos por falla; no decrece. `fieldDays` se calcula desde instalaciones. |
| `status` | `PartInstanceStatus` | Ver §A. |
| `currentLocationId` | ?ULID | Ubicación actual si no está instalada. |
| `currentTerminalAssignmentId` | ?ULID | ATM actual si está instalada. |
| `sourcePartInstanceId` | ?ULID | Linaje si fue transformada. |
| `sourceSerializedStockId` | ?ULID | Vínculo 1:1 con el libro de stock; único. |
| `createdAt`, `updatedAt` | datetime | Auditoría. |

**Invariantes:** serial inmutable; `sourceSerializedStockId` único; si `status=installed`, `currentTerminalAssignmentId` obligatorio y no hay otra instalación activa; si `status=transformed`, `sourcePartInstanceId` del target debe apuntar a esta; no se elimina. Si la condición es desconocida, `conditionInternal=refurbished` y `conditionCommercial=used`; nunca se infiere `new` sin evidencia.

### 4.4 `PartLifecycleEvent` — `inventory_part_lifecycle_events` (nuevo)

| Campo | Tipo | Regla |
|---|---|---|
| `id` | ULID | Identificador. |
| `partInstanceId` | ULID | Parte. |
| `partNumberRevisionId` | ?ULID | Revisión vigente al ocurrir el evento; histórica. |
| `eventType` | `PartLifecycleEventType` | `registered`, `installed`, `removed`, `returned`, `repaired`, `transformed`, `scrapped`, `lost`, `consumed`, `limit_reached`, `override_granted`. |
| `fromStatus`, `toStatus` | ?`PartInstanceStatus` | Transición. |
| `terminalAssignmentId` | ?ULID | ATM. |
| `modulePath`, `positionCode` | ?string | Ubicación física. |
| `ticketId` | ?ULID | Ticket de campo. |
| `repairId` | ?ULID | Reparación. |
| `transformationId` | ?ULID | Transformación. |
| `actorId` | ULID | Usuario/técnico. |
| `reason` | ?string | Motivo. |
| `evidenceIds` | JSON | Evidencias existentes; no binarios. |
| `occurredAt` | datetime | Fecha del hecho. |

**Invariante:** append-only; no hay endpoint de actualización/borrado; cada comando de ciclo de vida agrega al menos un evento.

### 4.5 `PartInstallation` — `inventory_part_installations` (nuevo)

| Campo | Tipo | Regla |
|---|---|---|
| `id` | ULID | Identificador. |
| `partInstanceId` | ?ULID | Null solo para saliente desconocida; requiere snapshots. |
| `terminalAssignmentId` | ULID | ATM (Client). |
| `moduleNodeId` | ?ULID | Nodo del árbol ATM (Support); null si no se conoce. |
| `modulePath` | string(255) | Ej. `BRM > BMU > CST`; no vacío. |
| `positionCode` | ?string(60) | Ej. `CST1`, `CARD_READER`. |
| `partNumberRevisionId` | ?ULID | Revisión exacta instalada; histórica. |
| `partNumberSnapshot` | ?string(100) | Visible al instalar/registrar. |
| `partSerialSnapshot` | ?string(100) | Visible al instalar/registrar. |
| `source` | `PartInstallationSource` | `ticket`, `baseline`, `import`, `manual`. |
| `status` | `PartInstallationStatus` | `confirmed`, `estimated`, `unknown`. |
| `installedAt`, `installedBy` | datetime/ULID | Instalación. |
| `ticketId` | ?ULID | Ticket que la instaló. |
| `removedAt`, `removedBy` | ?datetime/?ULID | Remoción. |
| `removalReason` | ?string | Falla, mejora, transformación, baja. |
| `evidenceIds` | JSON | Evidencia. |
| `activeInstallationKey` | ?string generado | `NULL` al cerrar; único para instalación activa por ATM/módulo/posición. |
| `activePartKey` | ?string generado | `NULL` al cerrar; único para instalación activa por `partInstanceId`. |

**Invariante:** una parte no puede tener dos instalaciones activas; una posición no puede tener dos partes activas; una posición se reutiliza solo después de cerrar la anterior. MySQL no soporta índices parciales: se usan columnas generadas `active_installation_key` y `active_part_key` con unique (ver §C).

**Registro progresivo (no censo obligatorio):**

- No se exige cargar todas las partes de todos los ATM al inicio.
- `ModelBomLine` muestra posiciones esperadas y marca las no registradas.
- `baseline`/`import` cargan lo conocido; lo faltante queda `unknown`/`estimated`.
- Cada cambio/reemplazo desde ticket **sí** registra la parte entrante; la saliente puede ser `unknown` con snapshots/motivo.
- El historial se calcula con instalaciones abiertas/cerradas; si empezó incompleto, la UI lo marca "historial parcial".

### 4.6 `PartReturn` — `inventory_part_returns` (nuevo)

| Campo | Tipo | Regla |
|---|---|---|
| `id` | ULID | Identificador. |
| `partInstanceId` | ULID | Parte. |
| `ticketId` | ?ULID | Ticket de origen. |
| `terminalAssignmentId` | ?ULID | ATM de origen. |
| `reason` | `PartReturnReason` | `failure`, `upgrade`, `damage`, `end_of_life`, `other`. |
| `diagnosis` | ?text | Diagnóstico de recepción. |
| `receivedAt`, `receivedBy` | datetime/ULID | Recepción. |
| `destination` | `PartReturnDestination` | `stock`, `lab`, `transformation`, `scrap`. |
| `destinationLocationId` | ?ULID | Obligatorio si destino `stock`/`lab`; ubicación de Inventory. |
| `evidenceIds` | JSON | Fotos/documentos existentes. |

**Invariante:** solo se registra si la parte no está instalada; destino obligatorio; no se elimina.

### 4.7 `Repair` — `repairs` (existente, evolucionar)

Se conserva la tabla `repairs` y se agregan campos; no se crea `inventory_repair_records`.

| Campo | Tipo | Regla |
|---|---|---|
| `id`, `createdAt`, `startedAt`, `completedAt` | existentes | Sin cambio. |
| `serializedStockId` | ?ULID | Legacy; nullable en reparaciones nuevas. |
| `partInstanceId` | ?ULID | Target; al menos uno de los dos debe existir. |
| `laboratoryId`, `assignedById`, `technicianId` | existentes | Sin cambio. |
| `status`, `priority`, `notes` | existentes | Sin cambio. |
| `repairNumber` | int | Secuencial por parte; no se reutiliza. |
| `diagnosis` | ?text | Diagnóstico. |
| `actions` | ?text | Acciones realizadas. |
| `tests` | ?text | Pruebas/resultados. |
| `result` | `RepairResult` | `repaired`, `not_repairable`, `pending`. |
| `cost` | ?decimal(12,2) | Nullable; ≥ 0; moneda base. |
| `approvedBy` | ?ULID | Obligatorio si se superó el límite. |

**Invariantes:** `repairNumber` único por `partInstanceId`; `complete()` solo desde pending/in_progress; `markUnrepairable()` no incrementa `reconditionCount`; `RepairEvidence`/`Consumable` existentes se asocian a `repairId`.

### 4.8 `Transformation` — `stock_transformations` (existente, evolucionar)

Se conserva la tabla `stock_transformations`; no se crea `inventory_transformation_records`.

| Campo | Tipo | Regla |
|---|---|---|
| `id`, `createdAt` | existentes | Sin cambio. |
| `serializedStockId` | ?ULID | Legacy; nullable en transformaciones nuevas. |
| `sourcePartInstanceId` | ?ULID | Origen. |
| `targetPartInstanceId` | ?ULID | Target. |
| `laboratoryId`, `performedById` | existentes | Sin cambio. |
| `originalProductId`, `newProductId` | existentes | Producto origen/target. |
| `originalSerialNumber`, `newSerialNumber` | existentes | Serial origen/target; el target no repite serial. |
| `sourceReconditionCount` | int | Contador del origen antes de transformar. |
| `targetReconditionCount` | int | `sourceReconditionCount + 1`; no se reinicia. |
| `stockOutMovementId`, `stockInMovementId` | ?ULID | Movimientos explícitos; obligatorios en flujo nuevo. |
| `reason` | string | Motivo. |
| `evidenceIds` | JSON | Evidencia. |

**Invariante:** el origen no se elimina; queda `transformed`; el target conserva `sourcePartInstanceId`; no se sobrescribe el serial original; no queda stock huérfano.

### 4.9 `RepairPolicy` — `inventory_repair_policies` (nuevo)

| Campo | Tipo | Regla |
|---|---|---|
| `id` | ULID | Identificador. |
| `productId` | ?ULID | Producto específico. |
| `category` | ?string(80) | Categoría. |
| `maxRepairs` | int | `0..N`; default 5. |
| `requiresApprovalAfter` | ?int | Aprobación antes de superar; default `maxRepairs`. |
| `active` | bool | Vigente. |

**Resolución:** `Product.defaultRepairPolicyId` > política de producto > política de categoría > default 5. El valor se copia a `PartInstance.maxReconditionSnapshot` al intervenir.

### 4.10 `ModelBomLine` — `inventory_model_bom_lines` (nuevo)

| Campo | Tipo | Regla |
|---|---|---|
| `id` | ULID | Identificador. |
| `scopeType` | `BomScopeType` | `model`, `module_type`, `generic`. |
| `atmModelId` | ?ULID | Modelo exacto (Client). |
| `modelFamily` | ?string | Familia de modelo. |
| `moduleType` | ?string | `dispenser`, `recycler`, `bv`, `bc`, `csm`, `coin`, `cabinet`, `pc`, `ups`. |
| `moduleNodeId` | ?ULID | Nodo del árbol ATM (Support); null en genéricos. |
| `modulePath` | ?string(255) | Ruta del árbol. |
| `positionCode` | ?string(60) | Posición visible. |
| `partProductId` | ULID | Producto/parte. |
| `partLabel` | ?string | Descripción para UI. |
| `quantity` | int | `> 0`. |
| `optional` | bool | Parte opcional. |
| `consumable` | bool | Consumible de reparación. |
| `effectiveFrom`, `effectiveTo` | date | Vigencia. |
| `source` | `BomSource` | `manual`, `e_partner`, `legacy`, `manual_input`. `manual_input` solo aplica a BOM; no a `PartNumberRevision`. |
| `sourceVersion`, `sourcePage` | ?string/?int | Trazabilidad de catálogo. |
| `active` | bool | Vigente. |

**Precedencia:** `model` > `module_type`/`modelFamily` > `generic`. Una línea de modelo exacto gana sobre una genérica; una línea vencida no participa.

### 4.11 `PartCompatibility` — `inventory_part_compatibilities` (nuevo)

| Campo | Tipo | Regla |
|---|---|---|
| `id` | ULID | Identificador. |
| `partProductId` | ULID | Parte base. |
| `compatibleProductId` | ULID | Parte compatible/sustituta; distinta de la base. |
| `relation` | `PartCompatibilityRelation` | `interchangeable`, `alternative`, `supersedes`. |
| `notes` | ?text | Condiciones. |
| `active` | bool | Vigente. |

**Invariante:** no auto-compatibilidad; la relación histórica no se borra; la alternativa muestra la revisión vigente de la parte compatible.

### 4.12 `RepairTemplate` / `RepairSuggestedPart` (nuevos)

**`RepairTemplate` — `inventory_repair_templates`**

| Campo | Tipo | Regla |
|---|---|---|
| `id` | ULID | Identificador. |
| `code` | string(60) | Único. |
| `name` | string(120) | Nombre. |
| `appliesToProductId` | ?ULID | Producto a reparar. |
| `appliesToModelId` | ?ULID | Modelo. |
| `moduleType` | ?string | Tipo de módulo. |
| `diagnosisCode` | ?string(60) | Código de error/diagnóstico. |
| `active` | bool | Vigente. |

**`RepairSuggestedPart` — `inventory_repair_suggested_parts`**

| Campo | Tipo | Regla |
|---|---|---|
| `id` | ULID | Identificador. |
| `repairTemplateId` | ULID | Plantilla. |
| `bomLineId` | ?ULID | Línea de BOM que origina la sugerencia. |
| `productId` | ULID | Parte sugerida. |
| `role` | `SuggestedPartRole` | `required`, `optional`, `consumable`. |
| `quantity` | int | `> 0`. |
| `notes` | ?text | Condición. |
| `order` | int | Orden de presentación. |

**Sugerencias:** se combinan BOM del modelo/módulo, plantilla de reparación, histórico de consumo y compatibilidades/supersesiones. La sugerencia no obliga la selección.

### 4.13 `NonserializedStock` y `SerializedStock` (existentes, ajustar)

**`NonserializedStock`:** se agrega `partNumberRevisionId` nullable. Conserva producto, cantidad, ubicación y origen; no tiene serial ni reparación individual.

**`SerializedStock`:** se agregan `SerializedStockStatus::INSTALLED = 'instalado'` y `SerializedStockStatus::IN_TRANSIT = 'en_transito'`, con métodos `markInstalled()`, `markInTransit()` y `markRemovedFromService()`. `transform()` queda congelado: no se permite mutar producto/serial; la transformación crea una nueva `PartInstance` y nuevos movimientos. `repairCount` se mantiene como espejo legacy de `PartInstance.reconditionCount`.

### 4.14 Value Objects y Enums

**Value Objects nuevos:** `PartNumberRevisionIdValueObject`, `PartInstanceIdValueObject`, `PartLifecycleEventIdValueObject`, `PartInstallationIdValueObject`, `PartReturnIdValueObject`, `RepairPolicyIdValueObject`, `ModelBomLineIdValueObject`, `PartCompatibilityIdValueObject`, `RepairTemplateIdValueObject`, `RepairSuggestedPartIdValueObject`.

**Enums nuevos:** `PartNumberSource`, `PartNumberStatus`, `PartCondition`, `CommercialCondition`, `PartInstanceStatus`, `PartLifecycleEventType`, `PartInstallationSource`, `PartInstallationStatus`, `PartReturnReason`, `PartReturnDestination`, `RepairResult`, `BomScopeType`, `BomSource`, `PartCompatibilityRelation`, `SuggestedPartRole`. Valores en inglés, lowercase/snake_case; custom DBAL types con prefijo `inventory_`.

**Enums existentes ajustados:** `SerializedStockStatus` agrega `INSTALLED = 'instalado'` e `IN_TRANSIT = 'en_transito'` (se conservan los valores legacy en español y se documenta como deuda de normalización).

---

## 5. Commands

| Command | Handler | Retorno | Reglas que aplica |
|---|---|---|---|
| `RegisterPartRevisionCommand` | `RegisterPartRevisionHandler` | `PartNumberRevisionIdValueObject` | BR-01, BR-02, BR-14, BR-21 |
| `SupersedePartNumberCommand` | `SupersedePartNumberHandler` | `PartNumberRevisionIdValueObject` | BR-02, BR-03, BR-14, BR-21 |
| `RegisterPartInstanceCommand` | `RegisterPartInstanceHandler` | `PartInstanceIdValueObject` | BR-01, BR-04, BR-18, BR-21 |
| `InstallPartCommand` | `InstallPartHandler` | `PartInstallationIdValueObject` | BR-05, BR-06, BR-17, BR-21, BR-23 |
| `RegisterTerminalPartBaselineCommand` | `RegisterTerminalPartBaselineHandler` | `PartInstallationIdValueObject[]` | BR-05, BR-18, BR-21, BR-23 |
| `ImportTerminalPartsCommand` | `ImportTerminalPartsHandler` | `ImportResult` | BR-05, BR-18, BR-21, BR-23 |
| `RemovePartCommand` | `RemovePartHandler` | `void` | BR-05, BR-06, BR-10, BR-21 |
| `RegisterPartReturnCommand` | `RegisterPartReturnHandler` | `PartReturnIdValueObject` | BR-06, BR-10, BR-17, BR-21 |
| `SendPartToLabCommand` | `SendPartToLabHandler` | `RepairIdValueObject` | BR-07, BR-08, BR-21 |
| `StartRepairCommand` (existente) | `StartRepairHandler` | `void` | BR-06, BR-07, BR-21 |
| `CompleteRepairCommand` (evolucionado) | `CompleteRepairHandler` | `void` | BR-07, BR-08, BR-12, BR-21, BR-24 |
| `MarkRepairUnrepairableCommand` (evolucionado) | `MarkRepairUnrepairableHandler` | `void` | BR-07, BR-15, BR-21 |
| `TransformPartCommand` | `TransformPartHandler` | `TransformationIdValueObject` | BR-04, BR-08, BR-09, BR-12, BR-21, BR-24 |
| `ScrapPartCommand` | `ScrapPartHandler` | `void` | BR-06, BR-15, BR-21 |
| `SetRepairPolicyCommand` | `SetRepairPolicyHandler` | `RepairPolicyIdValueObject` | BR-08, BR-21 |
| `OverrideRepairLimitCommand` | `OverrideRepairLimitHandler` | `void` | BR-08, BR-21 |
| `CreateModelBomLineCommand` | `CreateModelBomLineHandler` | `ModelBomLineIdValueObject` | BR-14, BR-21 |
| `UpdateModelBomLineCommand` | `UpdateModelBomLineHandler` | `ModelBomLineIdValueObject` | BR-14, BR-21 |
| `CreatePartCompatibilityCommand` | `CreatePartCompatibilityHandler` | `PartCompatibilityIdValueObject` | BR-14, BR-21 |
| `CreateRepairTemplateCommand` | `CreateRepairTemplateHandler` | `RepairTemplateIdValueObject` | BR-07, BR-21 |
| `UpdateRepairTemplateCommand` | `UpdateRepairTemplateHandler` | `RepairTemplateIdValueObject` | BR-07, BR-21 |
| `BackfillPartInstancesCommand` | `BackfillPartInstancesHandler` | `ImportResult` | BR-18, BR-19, BR-20 |
| `ImportProductsCommand` (existente, ajustar) | `ImportProductsHandler` | `ImportResult` | BR-14, BR-19, BR-21 |
| `ImportSerializedStockCommand` (existente, ajustar) | `ImportSerializedStockHandler` | `ImportResult` | BR-14, BR-18, BR-19, BR-21 |

**Contratos clave:**

- `RegisterPartRevisionCommand`: `productId`, `partNumber`, `revision`, `source`, `sourceVersion`, `effectiveFrom`, `effectiveTo`, `notes`, `actorId`. Valida producto y unicidad; no edita revisiones existentes.
- `SupersedePartNumberCommand`: `productId`, `newPartNumber`, `newRevision`, `source`, `sourceVersion`, `effectiveFrom`, `reason`, `actorId`. Cierra la revisión activa y crea la nueva en una transacción.
- `RegisterPartInstanceCommand`: `productId`, `serial`, `revisionId`, `conditionInternal`, `conditionCommercial`, `sourceSerializedStockId`, `currentLocationId`, `sourcePartInstanceId`, `actorId`. No crea stock; si recibe `sourceSerializedStockId`, valida 1:1. Sin stock solo se admite para baseline/import histórico; una parte instalable debe tener `SerializedStock` disponible.
- `InstallPartCommand`: `partInstanceId`, `terminalAssignmentId`, `moduleNodeId`, `modulePath`, `positionCode`, `source`, `ticketId`, `installedBy`, `installedAt`, `partNumberSnapshot`, `partSerialSnapshot`, `evidenceIds`. Carga la parte, valida disponibilidad/no instalada, cierra conflictos, marca stock `INSTALLED`, crea instalación y evento.
- `RemovePartCommand`: `partInstanceId` o `installationId`, `removedBy`, `removedAt`, `removalReason`, `ticketId`, `evidenceIds`. Cierra la instalación activa; la parte queda `removed`; el stock pasa a `IN_TRANSIT` y sigue no disponible hasta el retorno.
- `RegisterPartReturnCommand`: `partInstanceId`, `ticketId`, `terminalAssignmentId`, `reason`, `diagnosis`, `receivedBy`, `receivedAt`, `destination`, `destinationLocationId`, `evidenceIds`. Valida que no esté instalada; mapea destino: `stock` → parte `in_stock`, stock `AVAILABLE`; `lab` → parte `in_lab`, stock `DAMAGED`; `transformation` → parte `pending_transformation`, stock `DAMAGED`; `scrap` → parte `scrapped`, stock `DECOMMISSIONED`. `destinationLocationId` es obligatorio para `stock`/`lab`.
- `SendPartToLabCommand`: `partInstanceId` (o `serializedStockId` legacy), `laboratoryId`, `assignedById`, `priority`, `notes`. Valida laboratorio; abre `Repair` pending; marca stock `DAMAGED` y parte `in_lab`.
- `CompleteRepairCommand`: `repairId`, `completionNotes`, `diagnosis`, `actions`, `tests`, `result=repaired`, `cost`, `approvedBy`, `evidenceIds`, `actorId`. Verifica límite/snapshot; completa reparación; incrementa `reconditionCount`; actualiza condición; libera el stock serializado (`DAMAGED` → `AVAILABLE`); publica `PartRepaired`. Un resultado `not_repairable` se rechaza y se canaliza por `MarkRepairUnrepairableCommand`.
- `TransformPartCommand`: `sourcePartInstanceId` (o `serializedStockId` legacy), `laboratoryId`, `newProductId`, `newSerialNumber`, `reason`, `performedById`, `evidenceIds`, `approvedBy`. Crea `PartInstance` target, su `SerializedStock` target en laboratorio y movimientos `EXIT`/`ENTRY`; el origen queda `transformed` y su stock `DECOMMISSIONED`; publica `PartTransformed`.
- `ScrapPartCommand`: `partInstanceId`, `disposition` (`scrapped`/`lost`/`consumed`), `reason`, `actorId`, `evidenceIds`. Marca el estado terminal elegido; no elimina; stock `DECOMMISSIONED`.
- `SetRepairPolicyCommand`: `productId`, `category`, `maxRepairs`, `requiresApprovalAfter`, `active`, `actorId`. Valida exclusividad producto/categoría.
- `OverrideRepairLimitCommand`: `partInstanceId`, `reason`, `actorId`. Requiere `inventory.manage`; autoriza la siguiente intervención y deja evento `override_granted`.
- `BackfillPartInstancesCommand`: `dryRun`, `limit`, `fromSerializedStockId`. Idempotente; no crea stock; enlaza revisiones legacy.

**Commands retirados/reemplazados:** `AssignRepairCommand` se reemplaza por `SendPartToLabCommand`; `RecordTransformationCommand` se reemplaza por `TransformPartCommand`. Se eliminan sus handlers y llamadas cuando los controllers migren. `RegisterDirectStockCommand` no se reintroduce.

**Errores de aplicación:** `PartInstanceNotFound` → 404; `PartNumberRevisionNotFound` → 404; `PartInstallationConflict`/`DuplicateSerial`/`DuplicateSourceStock` → 409; `RepairLimitReached`/validaciones de dominio → 422; permisos → 403. El controller API mapea estas excepciones explícitamente.

---

## 6. Queries

| Query | Handler | Response DTO |
|---|---|---|
| `GetPartLifecycleQuery` | `GetPartLifecycleHandler` | `PartLifecycleResponse` |
| `GetPartNumberHistoryQuery` | `GetPartNumberHistoryHandler` | `PartNumberRevisionResponse[]` |
| `GetTerminalBomQuery` | `GetTerminalBomHandler` | `TerminalBomResponse` |
| `GetModelBomQuery` | `GetModelBomHandler` | `ModelBomResponse` |
| `GetSuggestedPartsForRepairQuery` | `GetSuggestedPartsForRepairHandler` | `SuggestedPartResponse[]` |
| `GetPartAlternativesQuery` | `GetPartAlternativesHandler` | `PartAlternativeResponse[]` |
| `GetPartInstallationHistoryQuery` | `GetPartInstallationHistoryHandler` | `PartInstallationResponse[]` |
| `GetTerminalPartHistoryQuery` | `GetTerminalPartHistoryHandler` | `TerminalPartResponse[]` |
| `GetTerminalPartChangesQuery` | `GetTerminalPartChangesHandler` | `TerminalPartChangeResponse[]` |
| `GetTerminalPartCoverageQuery` | `GetTerminalPartCoverageHandler` | `TerminalPartCoverageResponse` |
| `GetPartRepairHistoryQuery` | `GetPartRepairHistoryHandler` | `PartRepairResponse[]` |
| `GetRepairLimitStatusQuery` | `GetRepairLimitStatusHandler` | `RepairLimitStatusResponse` |
| `GetPartsDueForReplacementQuery` | `GetPartsDueForReplacementHandler` | `PartReplacementResponse[]` |
| `GetPartTraceabilityQuery` | `GetPartTraceabilityHandler` | `PartTraceabilityResponse` |
| `ListRepairPoliciesQuery` | `ListRepairPoliciesHandler` | `RepairPolicyResponse[]` |

**Contratos clave:**

- `GetPartLifecycleQuery`: `partInstanceId`, `commercialOnly=false`. Devuelve parte, revisión, estado, condición, ubicación, instalaciones, retornos, reparaciones, transformaciones, eventos, `fieldDays`, `failureCount`, `reconditionCount` y bloque comercial. Con `commercialOnly=true` solo devuelve SKU, descripción, garantía y condición comercial.
- `GetPartNumberHistoryQuery`: `productId`, `includeSuperseded=true`; orden cronológico inverso.
- `GetTerminalBomQuery`: `terminalAssignmentId`, `modulePath?`, `positionCode?`, `asOf?`; devuelve posiciones esperadas (BOM resuelto) y partes registradas; no obliga censo completo.
- `GetModelBomQuery`: `scopeType?`, `atmModelId?`, `modelFamily?`, `moduleType?`, `moduleNodeId?`, `positionCode?`, `asOf?`; aplica precedencia y vigencia.
- `GetSuggestedPartsForRepairQuery`: `repairId` o `partInstanceId` + `diagnosisCode?`, `moduleType?`; combina BOM, plantilla, histórico y compatibilidades; incluye stock/seriales disponibles y alternativas.
- `GetTerminalPartCoverageQuery`: `terminalAssignmentId`, `asOf?`; devuelve posiciones registradas, no registradas y estimadas.
- `GetPartsDueForReplacementQuery`: `limit?`, `minFieldDays?`, `asOf?`; partes cerca del límite o con vida en campo alta.
- `ListRepairPoliciesQuery`: `activeOnly=true`; devuelve políticas con producto/categoría y precedencia.

**Regla de lectura:** las queries usan repositorios del Domain; no ejecutan SQL/JPQL crudo en controllers. Los DTOs se construyen desde entidades/proyecciones y nunca exponen entidades Doctrine.

---

## 7. Domain Events

| Event | Se publica cuando | Consumidor |
|---|---|---|
| `PartNumberSuperseded` | Se activa una nueva revisión y la anterior pasa a `superseded`. | `PartCatalogProjectionSubscriber` (Target, sync: actualiza `Product.productCode` como proyección) + `CrossBcDomainEventHandler::onPartNumberSuperseded()` (Target, async: Notification). |
| `PartInstalled` | Se abre una `PartInstallation` activa. | `SupportPartLifecycleSubscriber::onPartInstalled()` (Target, async) + `CrossBcDomainEventHandler::onPartInstalled()` (Target, async: Notification). |
| `PartRemoved` | Se cierra una instalación activa. | `SupportPartLifecycleSubscriber::onPartRemoved()` (Target, async) + `CrossBcDomainEventHandler::onPartRemoved()` (Target, async: Notification). |
| `PartReturned` | Se registra un `PartReturn`. | `CrossBcDomainEventHandler::onPartReturned()` (Target, async: Notification). |
| `PartRepaired` | Se completa una reparación. | `CrossBcDomainEventHandler::onPartRepaired()` (existente, real) + `SupportPartLifecycleSubscriber` (Target, async). |
| `PartTransformed` | Se completa una transformación. | `CrossBcDomainEventHandler::onPartTransformed()` (Target, async: Notification) + `SupportPartLifecycleSubscriber` (Target, async). |
| `PartScrapped` | Se retira una parte con `disposition=scrapped/lost/consumed`. | `CrossBcDomainEventHandler::onPartScrapped()` (Target, async: Notification); payload incluye `disposition`. |
| `RepairLimitReached` | Se alcanza `maxReconditionSnapshot` sin override. | `CrossBcDomainEventHandler::onRepairLimitReached()` (Target, async: Notification). |

**Payload mínimo:** `partInstanceId`, `partNumberRevisionId`, `serializedStockId` (legacy, nullable), `terminalAssignmentId` (nullable), `ticketId` (nullable), `actorId`, `occurredAt`, `reason`. `PartRepaired` agrega además `technicianId` (responsable de la reparación) para que `CrossBcDomainEventHandler::onPartRepaired()` resuelva destinatario; hoy el consumidor existe pero despacha `recipients: []` porque el evento solo trae `serializedStockId`. `PartRepaired` y `PartTransformed` se extienden de forma aditiva; no se rompe el contrato previo.

**Eventos fuera de 015:** `EntryConfirmed` y `SerializedStockCreated` pertenecen al flujo de 021 y siguen sin publisher; su cableado queda como deuda de 021, no se usa para justificar wiring de 015. `TicketPartChanged` no existe y no se crea.

---

## 8. Cross-BC Interactions

| BC origen | BC destino | Contrato (solo IDs) | Tipo |
|---|---|---|---|
| Inventory | Client | `terminalAssignmentId`, `terminalId`, `siteId`, `atmModelId` para instalaciones/BOM; lectura de catálogo de terminales. | sync, solo lectura |
| Inventory | Support | `moduleNodeId`, `modulePath`, `ticketId` para instalación/BOM; `PartInstalled`/`PartRemoved` para línea de tiempo. | sync lectura + async eventos |
| Inventory | Identity | `actorId`, `installedBy`, `removedBy`, `receivedBy`, `assignedById`, `technicianId`; permisos `inventory.*`. | sync, solo lectura |
| Inventory | Notification | Eventos de ciclo de vida (`PartInstalled`, `PartRemoved`, `PartReturned`, `PartRepaired`, `PartTransformed`, `PartScrapped`, `RepairLimitReached`). | async |
| Inventory | Expense | Costo de reparación/partes consumidas, cuando 016 lo consuma; 015 solo lo persiste. | async futuro |
| Support | Inventory | Lectura de `GetPartLifecycleQuery(commercialOnly=true)` para el portal de cliente; no escribe stock ni partes. | sync, solo lectura |
| Support | Inventory | No escribe stock ni partes; solo envía `ticketId`/IDs en el request y consume eventos. | solo IDs |

**Reglas:** solo IDs entre BCs; Inventory es dueño del ciclo de vida; Support no muta stock; no se instancian entidades de otro BC; los eventos cross-BC son asíncronos (Messenger).

---

## 9. Wiring

| Disparador | Tipo | Caller real |
|---|---|---|
| `POST /api/v1/inventory/products/{productId}/part-revisions` | Command | `ApiInventoryPartRevisionController::create()` → `RegisterPartRevisionHandler` (Target). |
| `POST /api/v1/inventory/products/{productId}/part-revisions/supersede` | Command | `ApiInventoryPartRevisionController::supersede()` → `SupersedePartNumberHandler` (Target). |
| `POST /api/v1/inventory/parts` | Command | `ApiInventoryPartController::create()` → `RegisterPartInstanceHandler` (Target). |
| `POST /api/v1/inventory/parts/{id}/install` | Command | `ApiInventoryPartController::install()` → `InstallPartHandler` (Target). |
| `POST /api/v1/inventory/terminals/{assignmentId}/part-baseline` | Command | `ApiInventoryTerminalPartController::baseline()` → `RegisterTerminalPartBaselineHandler` (Target). |
| `POST /api/v1/inventory/import/terminal-parts` | Command | `ApiInventoryPartImportController::importTerminalParts()` → `ImportTerminalPartsHandler` (Target). |
| `POST /api/v1/inventory/parts/{id}/remove` | Command | `ApiInventoryPartController::remove()` → `RemovePartHandler` (Target). |
| `POST /api/v1/inventory/parts/{id}/return` | Command | `ApiInventoryPartController::returnPart()` → `RegisterPartReturnHandler` (Target). |
| `POST /api/v1/inventory/parts/{id}/send-to-lab` | Command | `ApiInventoryPartController::sendToLab()` → `SendPartToLabHandler` (Target). |
| `POST /api/v1/inventory/repairs` (legacy) | Command | `ApiInventoryRepairController::assign()` migrado a `SendPartToLabHandler` (compatibilidad; resuelve `PartInstance` desde `serializedStockId`). |
| `POST /api/v1/inventory/repairs/{id}/start` | Command | `ApiInventoryRepairController::start()` y `RepairController::start()` (legacy web) → `StartRepairHandler` (existente). |
| `POST /api/v1/inventory/repairs/{id}/complete` | Command | `ApiInventoryRepairController::complete()` y `RepairController::complete()` → `CompleteRepairHandler` (evolucionado). |
| `POST /api/v1/inventory/repairs/{id}/mark-unrepairable` | Command | `ApiInventoryRepairController::markUnrepairable()` y `RepairController::markUnrepairable()` → `MarkRepairUnrepairableHandler` (evolucionado). |
| `POST /api/v1/inventory/parts/{id}/transform` | Command | `ApiInventoryPartController::transform()` → `TransformPartHandler` (Target). |
| `POST /api/v1/inventory/transformations` (legacy) | Command | `ApiInventoryTransformationController::create()` migrado a `TransformPartHandler` (compatibilidad). |
| `POST /api/v1/inventory/parts/{id}/scrap` | Command | `ApiInventoryPartController::scrap()` → `ScrapPartHandler` (Target). |
| `PUT /api/v1/inventory/repair-policies` | Command | `ApiInventoryRepairPolicyController::set()` → `SetRepairPolicyHandler` (Target). |
| `POST /api/v1/inventory/parts/{id}/override-repair-limit` | Command | `ApiInventoryPartController::overrideLimit()` → `OverrideRepairLimitHandler` (Target). |
| `POST /api/v1/inventory/model-bom-lines` | Command | `ApiInventoryModelBomController::create()` → `CreateModelBomLineHandler` (Target). |
| `PATCH /api/v1/inventory/model-bom-lines/{id}` | Command | `ApiInventoryModelBomController::update()` → `UpdateModelBomLineHandler` (Target). |
| `POST /api/v1/inventory/part-compatibilities` | Command | `ApiInventoryPartCompatibilityController::create()` → `CreatePartCompatibilityHandler` (Target). |
| `POST /api/v1/inventory/repair-templates` | Command | `ApiInventoryRepairTemplateController::create()` → `CreateRepairTemplateHandler` (Target). |
| `PATCH /api/v1/inventory/repair-templates/{id}` | Command | `ApiInventoryRepairTemplateController::update()` → `UpdateRepairTemplateHandler` (Target). |
| `bin/console inventory:parts:backfill` | Command | `BackfillPartInstancesCliCommand::execute()` → `BackfillPartInstancesHandler` (Target). |
| `bin/console inventory:import:products` + `POST /inventory/import/products` (legacy) | Command | `InventoryImportProductsCliCommand::execute()` + `InventoryImportController::importProducts()` → `ImportProductsHandler` (existente, ajustar). |
| `bin/console inventory:import:serialized-stock` + `POST /inventory/import/serialized-stock` (legacy) | Command | `InventoryImportSerializedStockCliCommand::execute()` + `InventoryImportController::importSerializedStock()` → `ImportSerializedStockHandler` (existente, ajustar). |
| `GET /api/v1/inventory/products/{productId}/part-revisions` | Query | `ApiInventoryPartRevisionController::list()` → `GetPartNumberHistoryHandler` (Target). |
| `GET /api/v1/inventory/parts/{id}` | Query | `ApiInventoryPartController::show()` → `GetPartLifecycleHandler` (Target). |
| `GET /api/v1/inventory/parts/{id}/installations` | Query | `ApiInventoryPartController::installations()` → `GetPartInstallationHistoryHandler` (Target). |
| `GET /api/v1/inventory/parts/{id}/traceability` | Query | `ApiInventoryPartController::traceability()` → `GetPartTraceabilityHandler` (Target). |
| `GET /api/v1/inventory/parts/{id}/alternatives` | Query | `ApiInventoryPartController::alternatives()` → `GetPartAlternativesHandler` (Target). |
| `GET /api/v1/inventory/parts/{id}/repairs` | Query | `ApiInventoryPartController::repairs()` → `GetPartRepairHistoryHandler` (Target). |
| `GET /api/v1/inventory/parts/{id}/repair-limit` | Query | `ApiInventoryPartController::repairLimit()` → `GetRepairLimitStatusHandler` (Target). |
| `GET /api/v1/inventory/parts/due-for-replacement` | Query | `ApiInventoryPartController::dueForReplacement()` → `GetPartsDueForReplacementHandler` (Target). |
| `GET /api/v1/inventory/terminals/{assignmentId}/parts` | Query | `ApiInventoryTerminalPartController::list()` → `GetTerminalPartHistoryHandler` (Target). |
| `GET /api/v1/inventory/terminals/{assignmentId}/parts/bom` | Query | `ApiInventoryTerminalPartController::bom()` → `GetTerminalBomHandler` (Target). |
| `GET /api/v1/inventory/terminals/{assignmentId}/part-changes` | Query | `ApiInventoryTerminalPartController::changes()` → `GetTerminalPartChangesHandler` (Target). |
| `GET /api/v1/inventory/terminals/{assignmentId}/part-coverage` | Query | `ApiInventoryTerminalPartController::coverage()` → `GetTerminalPartCoverageHandler` (Target). |
| `GET /api/v1/inventory/models/{model}/bom` | Query | `ApiInventoryModelBomController::show()` → `GetModelBomHandler` (Target). |
| `GET /api/v1/inventory/repairs/{repairId}/suggested-parts` | Query | `ApiInventoryRepairController::suggestedParts()` → `GetSuggestedPartsForRepairHandler` (Target). |
| `GET /api/v1/inventory/repair-policies` | Query | `ApiInventoryRepairPolicyController::list()` → `ListRepairPoliciesHandler` (Target). |
| `PartNumberSuperseded` | Event | `PartCatalogProjectionSubscriber::onPartNumberSuperseded()` + `CrossBcDomainEventHandler::onPartNumberSuperseded()` (Target). |
| `PartInstalled` | Event | `SupportPartLifecycleSubscriber::onPartInstalled()` + `CrossBcDomainEventHandler::onPartInstalled()` (Target). |
| `PartRemoved` | Event | `SupportPartLifecycleSubscriber::onPartRemoved()` + `CrossBcDomainEventHandler::onPartRemoved()` (Target). |
| `PartReturned` | Event | `CrossBcDomainEventHandler::onPartReturned()` (Target). |
| `PartRepaired` | Event | `CrossBcDomainEventHandler::onPartRepaired()` (existente) + `SupportPartLifecycleSubscriber` (Target). |
| `PartTransformed` | Event | `CrossBcDomainEventHandler::onPartTransformed()` + `SupportPartLifecycleSubscriber` (Target). |
| `PartScrapped` | Event | `CrossBcDomainEventHandler::onPartScrapped()` (Target). |
| `RepairLimitReached` | Event | `CrossBcDomainEventHandler::onRepairLimitReached()` (Target). |

**Wiring transversal:** `PartInstanceProvisioner` es un Application Service llamado por `InstallPartHandler`, `RegisterPartReturnHandler`, `SendPartToLabHandler` y `BackfillPartInstancesHandler`; no es un Command. `PartLifecycleEvent` se persiste desde los handlers de comando en la misma transacción. `SerializedStockRepositoryInterface` conserva sus métodos; se agrega búsqueda por serial global ya existente en 021.

**Sin huérfanos:** `AssignRepairCommand` y `RecordTransformationCommand` se eliminan al migrar sus controllers; `RegisterDirectStockCommand` no se reintroduce; `SerializedStockCreated` y `EntryConfirmed` quedan fuera de 015. Todo Command/Query/Event nuevo tiene caller o Target declarado en esta tabla.

---

## 10. API Endpoints

| Método | Ruta | Permiso | Request | Response |
|---|---|---|---|---|
| POST | `/api/v1/inventory/products/{productId}/part-revisions` | `inventory.manage` | `{partNumber, revision, source, sourceVersion?, effectiveFrom, effectiveTo?, notes?}` | `201 {data:{id}}` |
| POST | `/api/v1/inventory/products/{productId}/part-revisions/supersede` | `inventory.manage` | `{newPartNumber, newRevision, source, sourceVersion?, effectiveFrom, reason}` | `201 {data:{id}}` |
| GET | `/api/v1/inventory/products/{productId}/part-revisions` | `inventory.view` | `?includeSuperseded=true` | `{data: PartNumberRevisionResponse[]}` |
| POST | `/api/v1/inventory/parts` | `inventory.create` | `{productId, serial, revisionId, conditionInternal, conditionCommercial, sourceSerializedStockId?, currentLocationId?}` | `201 {data:{id}}` |
| GET | `/api/v1/inventory/parts/{id}` | `inventory.view` | `?commercialOnly=false` | `{data: PartLifecycleResponse}` |
| GET | `/api/v1/inventory/parts/{id}/installations` | `inventory.view` | — | `{data: PartInstallationResponse[]}` |
| GET | `/api/v1/inventory/parts/{id}/traceability` | `inventory.view` | — | `{data: PartTraceabilityResponse}` |
| GET | `/api/v1/inventory/parts/{id}/alternatives` | `inventory.view` | — | `{data: PartAlternativeResponse[]}` |
| GET | `/api/v1/inventory/parts/{id}/repairs` | `inventory.view` | — | `{data: PartRepairResponse[]}` |
| GET | `/api/v1/inventory/parts/{id}/repair-limit` | `inventory.view` | — | `{data: RepairLimitStatusResponse}` |
| GET | `/api/v1/inventory/parts/due-for-replacement` | `inventory.view` | `?limit=&minFieldDays=` | `{data: PartReplacementResponse[]}` |
| POST | `/api/v1/inventory/parts/{id}/install` | `inventory.update` | `{terminalAssignmentId, moduleNodeId?, modulePath, positionCode?, source, ticketId?, installedAt?, evidenceIds?}` | `201 {data:{installationId}}` |
| POST | `/api/v1/inventory/parts/{id}/remove` | `inventory.update` | `{installationId?, removedAt?, reason, ticketId?, evidenceIds?}` | `{data:{status}}` |
| POST | `/api/v1/inventory/parts/{id}/return` | `inventory.update` | `{ticketId?, terminalAssignmentId?, reason, diagnosis?, receivedAt?, destination, destinationLocationId?, evidenceIds?}` (destinationLocationId obligatorio si destination=stock\|lab) | `201 {data:{returnId}}` |
| POST | `/api/v1/inventory/parts/{id}/send-to-lab` | `inventory.update` | `{laboratoryId, priority?, notes?}` | `201 {data:{repairId}}` |
| POST | `/api/v1/inventory/parts/{id}/transform` | `inventory.update` | `{laboratoryId, newProductId?, newSerialNumber, reason, evidenceIds?, approvedBy?}` | `201 {data:{transformationId, targetPartInstanceId}}` |
| POST | `/api/v1/inventory/parts/{id}/scrap` | `inventory.update` | `{disposition, reason, evidenceIds?}` (disposition=scrapped\|lost\|consumed) | `{data:{status}}` |
| POST | `/api/v1/inventory/parts/{id}/override-repair-limit` | `inventory.manage` | `{reason}` | `{data:{authorized:true}}` |
| GET | `/api/v1/inventory/terminals/{assignmentId}/parts` | `inventory.view` | `?modulePath=&positionCode=&includeHistory=true` | `{data: TerminalPartResponse[]}` |
| GET | `/api/v1/inventory/terminals/{assignmentId}/parts/bom` | `inventory.view` | `?modulePath=&positionCode=&asOf=` | `{data: TerminalBomResponse}` |
| GET | `/api/v1/inventory/terminals/{assignmentId}/part-changes` | `inventory.view` | `?from=&to=&partInstanceId=&modulePath=` | `{data: TerminalPartChangeResponse[]}` |
| GET | `/api/v1/inventory/terminals/{assignmentId}/part-coverage` | `inventory.view` | `?asOf=` | `{data: TerminalPartCoverageResponse}` |
| POST | `/api/v1/inventory/terminals/{assignmentId}/part-baseline` | `inventory.update` | `{items:[{partInstanceId?, partNumberSnapshot?, partSerialSnapshot?, modulePath, positionCode?, source, status?}]}` | `201 {data:{installationIds}}` |
| POST | `/api/v1/inventory/import/terminal-parts` | `inventory.import` | `multipart/form-data` o `{filePath, dryRun?}` | `{data: ImportResult}` |
| GET | `/api/v1/inventory/models/{model}/bom` | `inventory.view` | `?moduleType=&moduleNodeId=&positionCode=&asOf=` | `{data: ModelBomResponse}` |
| POST | `/api/v1/inventory/model-bom-lines` | `inventory.manage` | `{scopeType, atmModelId?, modelFamily?, moduleType?, moduleNodeId?, modulePath?, positionCode?, partProductId, quantity, optional?, consumable?, effectiveFrom, effectiveTo?, source, sourceVersion?, sourcePage?}` | `201 {data:{id}}` |
| PATCH | `/api/v1/inventory/model-bom-lines/{id}` | `inventory.manage` | `{effectiveTo, reason}` (cierra vigencia y crea nueva) | `201 {data:{id}}` |
| GET | `/api/v1/inventory/repairs/{repairId}/suggested-parts` | `inventory.view` | `?diagnosisCode=&moduleType=` | `{data: SuggestedPartResponse[]}` |
| POST | `/api/v1/inventory/part-compatibilities` | `inventory.manage` | `{partProductId, compatibleProductId, relation, notes?}` | `201 {data:{id}}` |
| POST | `/api/v1/inventory/repair-templates` | `inventory.manage` | `{code, name, appliesToProductId?, appliesToModelId?, moduleType?, diagnosisCode?, suggestedParts:[]}` | `201 {data:{id}}` |
| PATCH | `/api/v1/inventory/repair-templates/{id}` | `inventory.manage` | `{name?, active?, suggestedParts?}` | `201 {data:{id}}` |
| GET | `/api/v1/inventory/repair-policies` | `inventory.view` | `?activeOnly=true` | `{data: RepairPolicyResponse[]}` |
| PUT | `/api/v1/inventory/repair-policies` | `inventory.manage` | `{productId?, category?, maxRepairs, requiresApprovalAfter?, active}` | `{data:{id}}` |
| GET | `/api/v1/inventory/repairs` | `inventory.view` | `?status=&partInstanceId=&laboratoryId=` | `{data: RepairResponse[]}` |
| POST | `/api/v1/inventory/repairs` | `inventory.update` | `{serializedStockId, locationId, assignedById, notes?}` (legacy) | `201 {data:{repairId}}` |
| GET | `/api/v1/inventory/repairs/{id}` | `inventory.view` | — | `{data: RepairResponse}` |
| POST | `/api/v1/inventory/repairs/{id}/start` | `inventory.update` | `{technicianId}` | `{data:{id,status}}` |
| POST | `/api/v1/inventory/repairs/{id}/complete` | `inventory.update` | `{completionNotes?, diagnosis?, actions?, tests?, result, cost?, approvedBy?, evidenceIds?}` | `{data:{id,status}}` |
| POST | `/api/v1/inventory/repairs/{id}/mark-unrepairable` | `inventory.update` | `{notes?, evidenceIds?}` | `{data:{id,status}}` |
| GET | `/api/v1/inventory/transformations` | `inventory.view` | `?partInstanceId=` | `{data: TransformationResponse[]}` |
| POST | `/api/v1/inventory/transformations` | `inventory.update` | `{outgoingSerializedStockId, locationId, performedById, incomingProductId?, incomingSerialNumber?, notes?}` (legacy) | `201 {data:{transformationId}}` |
| GET | `/api/v1/inventory/transformations/{id}` | `inventory.view` | — | `{data: TransformationResponse}` |

**Compatibilidad:** `POST /api/v1/inventory/repairs` y `POST /api/v1/inventory/transformations` se conservan como rutas legacy y delegan en los handlers nuevos; no se crean rutas web nuevas. Las respuestas de reparación/transformación agregan `partInstanceId` de forma aditiva. Envelope: `{"data": ...}` / `{"error": "..."}`.

**Orden de rutas:** las rutas literales (`/parts/due-for-replacement`) se declaran antes de `/parts/{id}` o usan requisito de ULID; lo mismo aplica a `/parts/{id}/...` frente a `/parts`. No se permite que `{id}` capture una ruta literal.

**Errores:**

| Código | Caso |
|---|---|
| 404 | Parte, revisión, instalación, reparación, transformación, política, BOM o terminal no encontrado. |
| 409 | Serial duplicado, `sourceSerializedStockId` duplicado, instalación activa duplicada, conflicto de posición o de estado. |
| 422 | Validación de dominio, límite de reparaciones, transición inválida, condición comercial inválida, revisión vencida, payload incompleto. |
| 403 | Permiso insuficiente. |

---

## 11. Console Commands

| Comando | Propósito | Caller |
|---|---|---|
| `inventory:parts:backfill` | Enlazar `SerializedStock` existente con `PartInstance` y crear revisiones `legacy`; idempotente; `--dry-run` y `--limit`. | Operador una vez tras el deploy; re-ejecutable. |
| `inventory:import:products` | Importar productos y revisiones; ajustar para `source`/`sourceVersion`. | Operador. |
| `inventory:import:serialized-stock` | Importar stock serializado; ajustar para enlazar revisión/instancia. | Operador. |
| `doctrine:migrations:migrate` | Aplicar tablas/columnas/índices de 015. | Deploy/CI. |

No se agregan comandos de UI ni tareas Twig. Los importadores web legacy existentes se conservan; no se crean endpoints API de importación nuevos en 015 salvo `terminal-parts`.

---

## 12. Preguntas abiertas / pendientes

| # | Pregunta | Decisión | Estado |
|---|---|---|---|
| Q-PL01 | ¿Máximo de reparaciones por producto o categoría? | Producto > categoría > default 5; snapshot por parte. | resuelta |
| Q-PL02 | ¿Quién autoriza superar el límite? | `inventory.manage` + motivo + actor; evento `override_granted`. | resuelta |
| Q-PL03 | ¿La transformación conserva el serial origen? | No; serial nuevo y linaje; el origen no se elimina. | resuelta |
| Q-PL04 | ¿Se puede vender una reparada como nueva? | No; `conditionCommercial` no puede ser `new` si hubo intervención. | resuelta |
| Q-PL05 | ¿Qué ve el cliente? | SKU comercial, descripción, garantía y condición comercial; sin historial interno. | resuelta |
| Q-PL06 | ¿Dónde vive `PartInstallation`? | Inventory, con `terminalAssignmentId` de Client y `moduleNodeId` de Support. | resuelta |
| Q-PL07 | ¿Cuántos años se conserva el historial? | Mínimo vida del activo + garantía; retención legal exacta queda como O-02. | resuelta para diseño |
| Q-PL08 | ¿Se permite reutilizar un part number? | No; nueva revisión con `supersedesId`; la anterior queda `superseded`. | resuelta |
| Q-PL09 | ¿El BOM es por modelo, tipo o genérico? | Híbrido: modelo > tipo/familia > genérico. | resuelta |
| Q-PL10 | ¿Dónde se guarda el BOM? | Tabla DB versionada `inventory_model_bom_lines`; no objetos estáticos. | resuelta |
| Q-PL11 | ¿Quién mantiene el BOM/plantillas? | Lab manager dueño del dato; Inventory admin mantiene; Support coordinator valida uso; cambios versionados. | resuelta |
| Q-PL12 | ¿El contador incluye transformaciones? | Sí; `reconditionCount` no se reinicia al transformar. | resuelta |
| Q-PL13 | ¿El censo por ATM es obligatorio? | No; baseline opcional y registro obligatorio por evento de cambio. | resuelta |
| Q-PL14 | ¿Qué pasa si la parte saliente no está registrada? | Se permite `partInstanceId=null` con snapshots/motivo; la entrante sí se registra; historial parcial. | resuelta |
| Q-PL15 | ¿Cómo se cuenta "cuántos cambios tuvo"? | `GetTerminalPartChanges` por posición/parte; historial parcial si no hay baseline. | resuelta |

| # | Pendiente | Dueño | Estado / blocker |
|---|---|---|---|
| O-01 | Migración definitiva de `SerializedStock` a `PartInstance` y retiro del libro legacy. | Arquitectura | Planificada; ADR-015 aceptado fija la fase 2. **No bloquea 015**; 015 convive 1:1. |
| O-02 | Retención legal exacta del historial de partes y evidencias. | Negocio/Legal | Abierta; blocker de producción, no de implementación. Se conserva todo el historial hasta definición. |
| O-03 | UI de partes/BOM/lifecycle. | Frontend (020) | Fuera de 015; se implementa en el frontend Expo contra `/api/v1`. |
| O-04 | Costeo/valorización de reparaciones y transformaciones. | 016 | Fuera de 015; 015 solo persiste `cost` nullable. |

---

## 13. Definition of Done

- `php bin/spec-check.php` y `composer check` verdes (test, stan, cs, wiring, spec, openapi, validate).
- Spec aprobado por QA-Reviewer sin contradicciones código-vs-docs.
- Tablas/migración creadas: `inventory_part_number_revisions`, `inventory_part_instances`, `inventory_part_lifecycle_events`, `inventory_part_installations`, `inventory_part_returns`, `inventory_repair_policies`, `inventory_model_bom_lines`, `inventory_part_compatibilities`, `inventory_repair_templates`, `inventory_repair_suggested_parts`; columnas nuevas en `inventory_products`, `repairs`, `stock_transformations`, `nonserialized_stock`, `serialized_stock` si aplica.
- `SerializedStockStatus::INSTALLED`/`IN_TRANSIT` y `markInstalled()`/`markInTransit()`/`markRemovedFromService()` implementados; `SerializedStock::transform()` sin callers y marcado deprecated.
- `PartInstanceProvisioner` y `inventory:parts:backfill` idempotentes; backfill de revisiones legacy probado.
- Handlers nuevos con tests Unit; integración de instalación/remoción/retorno/reparación/transformación/límite; tests de concurrencia/unique; tests API de permisos y errores 404/409/422.
- `AssignRepairCommand` y `RecordTransformationCommand` retirados; controllers legacy migrados a `SendPartToLabHandler`/`TransformPartHandler`; wiring sin huérfanos.
- OpenAPI regenerado con schemas de partes, instalaciones, retornos, reparaciones, transformaciones, BOM, políticas, compatibilidades y plantillas.
- Sin templates Twig/Stimulus nuevos; UI remitida a 020; `docs/architecture.md`, `docs/modules/inventory.md`, `CONTEXT.md` y `tasks/` actualizados al cerrar.
- `Entry`/`EntryItem`/`ConfirmEntryHandler` de 021 intactos; deuda de `EntryConfirmed`/`SerializedStockCreated` registrada en `docs/history.md`.

---

## Anexo A — Máquina de estados de `PartInstance`

```text
registered -> in_stock -> installed -> removed
     |            |                                   |
     |            +--> in_lab -> repaired -> in_stock  |
     |                         |                      |
     |                         +--> transformed -----+
     |                                                |
     +--> scrapped / lost / consumed <-----------------+
```

- `installed`: existe una `PartInstallation` activa.
- `removed`: salió del ATM y está pendiente de retorno/destino; su `SerializedStock` queda `IN_TRANSIT`.
- `in_lab`: en diagnóstico/reparación.
- `repaired`: reparada, con `reconditionCount` incrementado; puede volver a stock.
- `transformed`: la instancia origen fue consumida por una transformación; el target tiene su propio ciclo.
- `scrapped`/`lost`/`consumed`: baja definitiva; no se reutiliza.
- `overdue`/`aging` son consultas, no estados.

---

## Anexo B — Convivencia `PartInstance` / `SerializedStock` (021)

```text
Entry (021) --confirm--> SerializedStock (libro de stock)
                              |
                              | 1:1 opcional (sourceSerializedStockId)
                              v
                         PartInstance (trazabilidad)
                              |
                              +--> PartInstallation / PartReturn / Repair / Transformation
```

Reglas de convivencia:

1. `ConfirmEntryHandler` (021) sigue creando `SerializedStock`; no se modifica.
2. `PartInstanceProvisioner` crea/enlaza `PartInstance` desde `SerializedStock` sin tocar cantidades.
3. `PartInstance` puede existir sin `SerializedStock` solo para baseline/import histórico; en ese caso no se contabiliza stock.
4. `SerializedStock` sigue siendo la fuente de disponibilidad; `PartInstance.status=installed` implica `SerializedStockStatus=INSTALLED`, y `removed` implica `IN_TRANSIT`; ambos se excluyen del stock disponible.
5. `RegisterPartReturn` decide el destino y actualiza el stock (`AVAILABLE`, laboratorio, transformación o `DECOMMISSIONED`) sin crear stock nuevo, salvo que el destino sea transformación: `TransformPartHandler` crea el `SerializedStock` target como salida de la transformación.
6. El backfill enlaza lo existente; no crea stock ni duplica seriales. La migración definitiva es fase 2 (ADR-015, aceptado).

---

## Anexo C — Persistencia y migración

| Tabla | Cambio | Notas |
|---|---|---|
| `inventory_products` | `category`, `default_repair_policy_id` | Nullable; sin cambio de `product_code`. |
| `inventory_part_number_revisions` | Nueva | Unique `(product_id, part_number, revision)`; índice `(product_id, status)`; columna generada `active_revision_key` + unique para una sola `active` por producto. |
| `inventory_part_instances` | Nueva | Unique `serial`; unique `source_serialized_stock_id`; índice `(product_id, status)`. |
| `inventory_part_lifecycle_events` | Nueva | Índice `(part_instance_id, occurred_at)`. |
| `inventory_part_installations` | Nueva | Columnas generadas `active_installation_key` (ATM/módulo/posición) y `active_part_key` (`partInstanceId`) + unique; índice `(terminal_assignment_id, module_path, position_code)`. |
| `inventory_part_returns` | Nueva | Índice `(part_instance_id, received_at)`. |
| `repairs` | `part_instance_id`, `repair_number`, `diagnosis`, `actions`, `tests`, `result`, `cost`, `approved_by` | `part_instance_id` nullable; legacy `serialized_stock_id` se conserva. |
| `stock_transformations` | `source_part_instance_id`, `target_part_instance_id`, `source_recondition_count`, `target_recondition_count`, `stock_out_movement_id`, `stock_in_movement_id`, `reason` | Legacy `serialized_stock_id` se conserva. |
| `inventory_repair_policies` | Nueva | Columna generada `active_policy_key` + unique por producto/categoría activa. |
| `inventory_model_bom_lines` | Nueva | Índices por `atm_model_id`, `model_family`, `module_type`, `module_node_id`, `position_code`, vigencia. |
| `inventory_part_compatibilities` | Nueva | Unique `(part_product_id, compatible_product_id, relation)`. |
| `inventory_repair_templates` | Nueva | Unique `code`. |
| `inventory_repair_suggested_parts` | Nueva | FK lógica a plantilla/BOM/producto. |
| `nonserialized_stock` | `part_number_revision_id` | Nullable; sin serial. |
| `serialized_stock` | `INSTALLED`/`IN_TRANSIT` en enum | Sin cambio de esquema si el tipo es string; agregar `markInstalled()`/`markInTransit()`/`markRemovedFromService()`. |

**Migración:** `Version20261030120000` (nombre exacto a definir al implementar). Backfill de revisiones legacy: por cada `Product`, crear `PartNumberRevision` con `partNumber=productCode`, `revision='0'`, `source=legacy`, `status=active`, `effectiveFrom=created_at`. Backfill de instancias: enlazar `SerializedStock` por serial global; no crear stock. Rollback: eliminar tablas/columnas nuevas y restaurar; no borrar datos de stock. `doctrine:schema:validate` sin drift nuevo.

---

## Anexo D — Contradicciones código-vs-docs y resoluciones

| # | Contradicción | Resolución |
|---|---|---|
| C-01 | `SerializedStock::transform()` muta producto/serial y `RecordTransformationHandler` lo usa; 015 prohíbe mutar serial. | Se congela `transform()`; `TransformPartHandler` crea nueva `PartInstance`/serial y movimientos; el handler legacy se retira. |
| C-02 | Ya existen `Repair`/`Transformation`, `CompleteRepairCommand`, `RecordTransformationCommand`, `AssignRepairCommand`. | Se evolucionan `Repair`/`Transformation` y sus tablas; no se crean `RepairRecord`/`TransformationRecord`; `AssignRepair`/`RecordTransformation` se reemplazan, no se duplican. |
| C-03 | 021 eliminó `RegisterDirectStock`; 015 no debe reintroducirlo. | No se crea; el alta sigue por `Entry` (021). |
| C-04 | `TicketPartChanged` no existe en Support. | No se crea; se usan `PartInstalled`/`PartRemoved` async y `ticketId` opcional. |
| C-05 | `Product` usa `productCode`, no `sku`; no tiene `category`. | Se conserva `productCode`; se agrega `category` nullable; el "SKU comercial" se deriva. |
| C-06 | `PartRepaired`/`PartTransformed` existen sin publisher; `PartRepaired` tiene consumidor. | Se publican desde los handlers nuevos y se extienden de forma aditiva; no se crean eventos duplicados. |
| C-07 | Tablas reales `repairs` y `stock_transformations`, no `inventory_*_records`. | Se mantienen los nombres reales; los nombres conceptuales del spec son alias, no tablas nuevas. |
| C-08 | `SerializedStockStatus` usa valores en español (`disponible`, `reservado`, ...). | Se conserva el legacy y se agregan `INSTALLED='instalado'` e `IN_TRANSIT='en_transito'`; la normalización queda como deuda. |
| C-09 | `Product` no tiene `active`; el borrado es soft delete. | No se agrega `active`; se usa `isDeleted()` existente; las partes no se borran. |
| C-10 | La UI de reparaciones/transformaciones actual es Twig. | Se conserva como compatibilidad; la UI nueva vive en 020 y consume `/api/v1`. No se agregan pantallas Twig. |
| C-11 | `MarkRepairUnrepairableHandler` incrementa `repairCount`; 015 solo incrementa al completar una reparación reparable. | Se elimina el incremento en no reparable; `repairCount` queda como espejo de `reconditionCount`; la baja descuenta stock y deja evento. |


