# Spec: Migración de datos legacy a Orbis

**Spec path**: `specs/018-legacy-migration/spec.md`
**Status**: approved by QA (2026-11-12; implementación pendiente; B-01..B-03 abiertos)
**Owner**: Jael Parrales (Operaciones + TI firman la conciliación)
**Requirements**: `REQ-MIG-018-01` a `REQ-MIG-018-21` (propuestos; `docs/requirements.md` no existe — ver §12.4)
**Created**: 2026-10-23
**Updated**: 2026-10-30

---

## 1. Descripción General

### 1.1 Problema

Orbis debe arrancar con la operación real, no con datos vacíos. Migrar todo el legacy arrastra basura y dependencias innecesarias; migrar nada obliga a recargar manualmente datos que ya existen. Se necesita un alcance explícito, staging, validación, conciliación, cutover y rollback antes de operar.

**Decisión:** migración selectiva. Tickets, hallazgos históricos, evidencias de soporte y movimientos históricos de stock **no** se migran; el historial de soporte inicia en Orbis. El stock se carga como saldo inicial desde Excel y se registra exclusivamente como una `Entry` con `sourceType = opening`, confirmada por el flujo 021, nunca como stock directo.

**Ubicación del código:** tooling transversal en `src/app/Shared/Migration/` (Application, Domain, Infrastructure). No se crea un Bounded Context nuevo ni se agregan reglas de negocio en el módulo de migración. Los adapters de escritura viven en `src/app/{BC}/Infrastructure/Migration/` y usan los command handlers o repositorios existentes del BC destino.

### 1.2 Alcance

**Entra:**

- Geografía: regiones, provincias y ciudades (`Location`).
- Zonas de servicio y asignación de técnicos (`Organization`).
- Empleados (`Organization`) y usuarios (`Identity`), sin password legacy.
- Clientes, contactos, sitios, modelos de terminal, terminales, assignments vigentes y contratos (`Client`).
- Catálogo de productos/partes y códigos legacy (`Inventory`).
- Ubicaciones de inventario: bodegas y laboratorios; mochilas de técnicos por backfill.
- Saldo inicial de stock desde Excel, como `Entry` `opening` confirmada.
- Trazabilidad legacy por `MigrationIdMap`, staging, issues, conciliación y reporte final.
- Comandos de staging, perfilado, dry-run, carga por dominio, validación, stock opening, cutover, rollback y reporte.

**No entra:**

- Tickets, hallazgos, evidencias y auditoría de soporte.
- Movimientos históricos de stock, transferencias, conteos y reparaciones legacy.
- Gastos, anticipos, liquidaciones, notificaciones y logs.
- Passwords legacy y cualquier hash de password legacy.
- Partes instaladas actualmente; el censo es progresivo desde tickets (spec 015).
- Imágenes de catálogo; el modelo actual no tiene campo de imagen.
- `PartNumberRevision`, categorías de producto y capas de costo; dependen de 015/016.
- `address`/`siteType`/`custodyType` en `Client.Site`; el modelo actual no los representa (ver §1.6).
- Refactor de los importers legacy a `Entry`; queda registrado como deuda explícita (§12.3).
- API HTTP, pantallas, templates Twig o controllers Stimulus. La migración no expone ruta/UI propia (ADR-012); el import center de 019 puede invocar `ImportStockOpeningCommand` como caller de Application (ver BR-LM18).

### 1.3 Perfil real del legacy (2026-10-23)

| Dato | Conteo |
|---|---:|
| Clientes | 3 |
| Service locations | 7 |
| Ciudades | 943 |
| Terminales | 559 |
| Terminal histories / assignments | 646 (190 vigentes, 456 retiradas) |
| Modelos de terminal | 10 |
| Spare parts | 1,126 |
| Item spare parts | 4,008 |
| Movimientos de partes | 12,255 |
| Reparaciones | 2,930 |
| Solicitudes de partes | 1,980 |
| Usuarios | 39 |
| Bodegas | 8 |
| Laboratorios | 2 |
| Tickets | 6,918 (no se migran) |

**Distribución por tipo de ubicación:** isla 322, agencia 209, centro virtual 89, laboratorio 18, bodega 1, sin dato 7. No hay campo de custodia ni tipo `shopping_center` en el legacy; se completan manualmente después del cutover.

> Los conteos son referencia de perfilado, no criterio de aceptación por sí mismos. `migration:profile` debe recalcularlos y fallar si el staging no coincide con la fuente.

### 1.4 Pipeline y orden de carga

```text
0. Preflight: backup verificado, actor, checksum de fuente, run activo, ventana
1. Stage: legacy read-only -> migration_staging_rows (upsert idempotente)
2. Profile: conteos, nulos, duplicados, huérfanos, solapamientos -> MigrationIssue
3. Map/normalize: resolver FKs por MigrationIdMap, normalizar enums y textos
4. Dry-run: mismo pipeline sin escribir target ni IdMap; conciliación preview
5. Load por dominio: transaccional; escribe target + MigrationIdMap
6. Inventory locations: bodegas/laboratorios; backfill de mochilas
7. Stock opening: Excel -> Entry opening -> EntryItems -> ConfirmEntry
8. Validate: conciliación fuente vs target; issues; cero errores
9. Cutover: gates, legacy read-only, firma Operaciones + TI
10. Report: reporte final y evidencia archivada
```

**Orden de carga obligatorio:**

1. `Location` (regiones, provincias, ciudades).
2. `Organization` (zonas, empleados, asignación técnico-zona).
3. `Identity` (usuarios; roles ya sembrados).
4. `Client` (clientes, contactos, modelos, terminales, sitios, assignments vigentes, contratos).
5. `Inventory` catálogo (productos y códigos legacy).
6. `Inventory` ubicaciones (bodegas, laboratorios) y backfill de mochilas.
7. Stock opening (`Entry` `opening`).
8. Validación y conciliación.

**Razón del orden:** el stock opening requiere productos, ubicaciones y un `actor` usuario ya migrado. Los assignments requieren terminales y sitios. Los contactos requieren clientes. Ningún hijo se carga si su padre no está mapeado.

### 1.5 Mapping legacy → Orbis

| Legacy | Destino | Transformación | Límite / deuda |
|---|---|---|---|
| `cities` | `location_cities` | Normalizar país/provincia/ciudad; IdMap por ciudad legacy | `Location` no tiene command de escritura; el adapter usa `RegionRepositoryInterface`, `ProvinceRepositoryInterface`, `CityRepositoryInterface` |
| `zones` | `org_service_zones` | Nombre de zona; técnicos si el legacy los tiene | Asignación técnico-zona vía `AssignTechnicianToZoneCommand` |
| `employees` | `org_employees` | Documento, nombres, email, teléfono, `hiredAt`, perfil | Fuente no visible en el dump actual (B-01) |
| `users` | `identity_users` | Username normalizado; rol por tabla de equivalencias; password aleatorio; usuario `UNVERIFIED` + token de activación | Sin hash legacy; sin password en claro; B-01 si faltan empleados |
| `clients` | `client_clients` | Nombre, RUC, dirección, estado; RUC único | Cliente sin contacto activo genera warning y tarea post-migración |
| `contacts` | `client_contacts` | Nombres, email, teléfono, rol | Mapeo de roles legacy a roles válidos; al menos uno activo por cliente |
| `terminal_models` | `client_terminal_models` | Nombre y descripción; código de modelo | No hay command de modelo; el adapter usa `TerminalModelRepositoryInterface` |
| `terminals` | `client_terminals` | Serial, vendor, functionality, type, código de modelo | Enums no mapeados se rechazan; no se inventa vendor/type |
| `terminal_histories` (sitio) | `client_sites` | Un sitio por terminal vigente: cliente, ciudad, terminal, nombre, zona | `Site` exige `terminalId`; no hay dedupe por dirección; `address`/`siteType` quedan solo en staging |
| `terminal_histories` (assignment) | `client_terminal_assignments` | Solo filas vigentes; estado `OPERATIVE`; `siteId` | `TerminalAssignment` no modela fechas; las 456 filas retiradas no se cargan, se reportan |
| `contracts` | `client_contracts` | `startDate`, `endDate`, `terms`, `scope` | Fuente no visible en el dump actual (B-01) |
| `products/parts` | `inventory_products` | Código de proveedor, nombre, descripción, `trackingType` | `Product` no tiene categoría; categoría queda en staging; 015 agrega `PartNumberRevision` |
| `part_numbers` | `inventory_products.product_code` (v1) | El part number se guarda como código de producto cuando no hay revisión | Revisiones y supersesiones son deuda de 015 |
| `warehouses`/`labs` | `inventory_locations` | Nombre, ciudad, dirección; `type` `warehouse`/`laboratory` | Mochilas se crean con `app:inventory:backfill-backpacks` |
| Stock opening Excel | `inventory_entries` + `inventory_entry_items` | `Entry` `opening` + `AddEntryItem` + `ConfirmEntry` | Solo `condition = new` y moneda base USD (v1); ver §12.2 |
| `custody` | — | No se migra | `Client.Site`/`Terminal` no tienen `custodyType`; queda en staging |
| Imágenes | — | No se migran | Sin campo en el modelo actual y sin licencia/fuente |

### 1.6 Contradicciones y límites de modelo

| # | Contradicción detectada | Resolución en este spec |
|---|---|---|
| C-01 | `docs/requirements.md` es referenciado por `specs/README.md` pero no existe en el repo | Los IDs `REQ-MIG-018-*` son propuestos; se registran al crear el catálogo. No bloquea la implementación del spec |
| C-02 | El spec anterior mapeaba `address`/`siteType` a `Client.Site`, pero `Site` solo tiene `clientId`, `cityId`, `terminalId`, `name`, `status`, `serviceZoneId` | v1 migra solo los campos soportados; `address`/`siteType` quedan en staging y se reportan como `FIELD_NOT_MAPPED` (warning) |
| C-03 | El spec anterior pedía conservar fechas de `TerminalAssignment`, pero la entidad no tiene `assignedAt`/`retiredAt` | v1 carga solo assignments vigentes; los retirados quedan en staging y reporte. No se inventan fechas |
| C-04 | El spec anterior deduplicaba sitios por `customer_id + city_id + address + siteType`, pero `Site` exige un `terminalId` | v1 crea un `Site` por terminal vigente. La deduplicación requiere separar `Site` de `Terminal` (deuda futura) |
| C-05 | El spec anterior mapeaba `category` y `part_numbers`, pero `Product` no tiene categoría y `PartNumberRevision` (015) no está implementado | Categoría queda en staging; el part number se guarda como `product_code`; revisiones son deuda de 015 |
| C-06 | El Excel de stock exige `condition`, pero `EntryItem`/`SerializedStock`/`NonserializedStock` no modelan condición interna | v1 acepta solo `new`; `repaired`/`refurbished` se rechazan con `CONDITION_NOT_SUPPORTED` (Q-LM08, B-02) |
| C-07 | `inventory:import:serialized-stock` y `inventory:import:nonserialized-stock` crean stock directo, contra ADR-013 | No se usan en 018; quedan como deuda explícita (§12.3) |
| C-08 | `employees` y `contracts` no son visibles en el dump legacy actual (`CONTEXT.md` 2026-10-30) | B-01: sin fuente no se cargan; no se inventan datos; el cutover queda bloqueado |
| C-09 | 021 registra `EntryConfirmed` sin publisher como deuda | 018 no agrega publisher ni eventos propios; usa `ConfirmEntryHandler` tal como está |
| C-10 | La plantilla Excel de stock está pendiente (`CONTEXT.md`) | B-03: `migration:stock-opening` no se ejecuta hasta publicar y validar la plantilla |

---

## 2. Business Rules

| ID | Regla | Criterio de aceptación |
|---|---|---|
| **BR-LM01** | **Staging como única fuente de carga**: `migration:stage` lee el legacy una vez y escribe `migration_staging_rows`. Los loaders leen solo staging; ningún loader consulta la conexión legacy. | Revisión de código y test: `Load*Handler`/adapters no inyectan la conexión `legacy`; dry-run y load usan las mismas filas de staging. |
| **BR-LM02** | **Trazabilidad obligatoria**: cada fila migrada tiene un `MigrationIdMap` con `source`, `entityType`, `legacyId`, `newId`, `checksum`, `runId`, `status` (`active`/`rolled_back`) y `rolledBackAt?`. | `migration:validate` reporta 0 filas target sin map activo; el unique sobre `active_id_map_key` (columna generada; NULL si no es `active`) está aplicado; `newId` existe en la tabla destino. |
| **BR-LM03** | **IDs nuevos ULID**: los IDs destino se generan con `IdGeneratorInterface`; ningún ID legacy se usa como PK. | Todos los `newId` cumplen el patrón ULID de 26 caracteres; no hay PK destino igual a un ID numérico legacy. |
| **BR-LM04** | **Idempotencia**: reejecutar la misma fuente/checksum no duplica. Si existe un map `active` con el mismo checksum, la fila se omite; si el map está `rolled_back`, se crea uno nuevo `active`; si el checksum difiere en un map `active`, se registra `LEGACY_ID_CHECKSUM_MISMATCH` y no se sobrescribe. | Dos ejecuciones idénticas: la segunda inserta 0 filas, los conteos target no cambian y `skipped` es igual al `inserted` de la primera. Tras un rollback, un re-load inserta filas y crea nuevos maps `active` sin violar el unique de `active_id_map_key`. Una segunda ejecución concurrente falla con `MIGRATION_RUN_ALREADY_RUNNING`. |
| **BR-LM05** | **Todo rechazo es explícito**: cada fila rechazada o entidad omitida genera `MigrationIssue` con severidad, código, tabla/fila de origen y mensaje. Prohibido el rechazo silencioso. | `rejected` por entidad es igual al número de issues de severidad `error`; el reporte lista todas; cada issue tiene `resolvedAt`/`resolution` cuando se cierra. |
| **BR-LM06** | **Sin huérfanos**: un hijo no se carga si su padre no existe o no está mapeado; se registra `ORPHAN_PARENT` y no se crea la fila hija. | Consulta de validación: 0 hijos target con FK inexistente; los huérfanos de origen aparecen como issues. |
| **BR-LM07** | **Calidad de datos**: se rechazan seriales duplicados (en archivo o target), múltiples assignments vigentes por terminal, enums/modelos inválidos, campos obligatorios vacíos y tracking incompatible. | Códigos `SERIAL_DUPLICATE`, `SERIAL_ALREADY_EXISTS`, `ASSIGNMENT_MULTIPLE_ACTIVE`, `ENUM_NOT_MAPPED`, `REQUIRED_FIELD_MISSING`, `TRACKING_MISMATCH`; el target no gana filas inválidas. |
| **BR-LM08** | **Dry-run obligatorio**: antes de cargar o hacer cutover se ejecuta dry-run. El dry-run valida y mapea sin escribir target ni `MigrationIdMap`; registra `MigrationRun` con `dryRun = true` y preview de conciliación. | Tras el dry-run, los conteos target y `migration_id_maps` no cambian; `migration:load` sin dry-run completado para el mismo checksum falla con `DRY_RUN_REQUIRED` y exit 1. |
| **BR-LM09** | **Cutover con gates**: solo con ventana de mantenimiento, backup verificado, legacy read-only, dominios cargados y validados, 0 issues `error` abiertas, stock opening cargado y firma Operaciones + TI. | `migration:cutover` rechaza cada gate faltante con código específico; al aprobar deja el run en `cutover` y el reporte firmado; después, load/stock opening se rechazan. |
| **BR-LM10** | **Sin passwords legacy**: los usuarios se crean `UNVERIFIED`, con password aleatorio y token de activación/reset; no se copia hash ni password legacy; no se registra en claro. | Ningún usuario importado conserva hash legacy; login antes de activación falla; el reporte muestra 0 passwords legacy almacenados. |
| **BR-LM11** | **Minimización de PII**: solo se migran campos laborales/comerciales necesarios; issues y logs usan `legacyId`/fila, no email/teléfono completos; acceso restringido a operadores de migración. | Revisión de muestra: `MigrationIssue.message` y logs no contienen email/teléfono/RUC completos; el reporte final redacta PII. |
| **BR-LM12** | **Orden de stock opening**: el saldo inicial se carga después de productos, ubicaciones, usuarios y backfill de mochilas. | `migration:stock-opening` sobre catálogo/ubicaciones/actor faltante falla con `DEPENDENCY_MISSING` y no crea `Entry`. |
| **BR-LM13** | **No inventar datos**: si un dato no está confiable o el modelo no lo soporta, se deja fuera y se reporta. Solo se permiten defaults documentados: moneda base USD, condición `new`, estado activo. | Cada default está documentado y testeado; cada dato no soportado tiene issue `FIELD_NOT_MAPPED` o `CONDITION_NOT_SUPPORTED` y no produce fila target inventada. |
| **BR-LM14** | **Stock opening vía Entry**: el saldo inicial crea una `Entry` con `sourceType = opening`, `originReference` obligatoria, `purchaseOrderId = null`; agrega `EntryItem` con `AddEntryItemCommand` y confirma con `ConfirmEntryCommand`. Prohibido crear stock directo. | Cada fila aceptada tiene `EntryItem`; el stock resultante tiene `Movement ENTRY` con `sourceEntryItemId`; no existe `SerializedStock`/`NonserializedStock` sin `EntryItem`; `sourceType` no es `unknown`. |
| **BR-LM15** | **Atomicidad e idempotencia del opening**: un archivo es un lote; dry-run primero; carga todo-o-nada; `Entry.reference` determinística; el mismo archivo reejecutado es no-op; un archivo distinto después de cargar solo se acepta si no colisiona producto/ubicación/serial. Correcciones posteriores son ajustes, no recargas. | Cualquier fila con error aborta el lote sin `Entry` ni stock; el mismo archivo dos veces crea una sola `Entry`; duplicado `(producto, ubicación)` no serializado se rechaza; serial duplicado se rechaza. |
| **BR-LM16** | **Costo y moneda del opening**: `EntryItem.unitCost` viene del Excel, nullable, `0` válido y 2 decimales; `Entry.totalCost` queda `null`; solo se acepta moneda base USD. | `0.00` se conserva como `0.00`; costo ausente queda `null`; fila en EUR se rechaza con `CURRENCY_NOT_SUPPORTED`; `Entry.totalCost` es `null`. |
| **BR-LM17** | **Rollback controlado**: antes del cutover se puede deshacer una carga borrando solo filas target mapeadas por `MigrationIdMap`, en orden inverso de dependencias, y marcando esos maps como `rolled_back`; los maps no se eliminan. Staging/issues/auditoría se conservan. El stock opening solo se revierte restaurando el backup verificado. Después del cutover no hay rollback por comando. | Rollback de maestros deja 0 filas target del run, los maps del run en `rolled_back` y el run en `rolled_back`; un re-load posterior crea nuevos maps `active`. Rollback de stock falla con `STOCK_OPENING_ROLLBACK_REQUIRES_RESTORE`; rollback post-cutover falla con `CUTOVER_ALREADY_DONE`. |
| **BR-LM18** | **CLI seguro**: los comandos de migración son CLI, sin ruta HTTP ni Twig propios. Las escrituras exigen `--actor`; cutover/rollback exigen `--confirm`; cada ejecución registra `executedBy`. Excepción de reutilización: el import center de 019 invoca `ImportStockOpeningCommand` (Application) con actor autenticado y permiso `analytics.import`; no es una ruta de migración. | No existe controller/ruta de migración; comando sin `--actor` falla; cutover/rollback sin `--confirm` falla; `MigrationRun.executedBy` siempre está poblado; 019 solo reutiliza el command, no crea endpoints 018. |
| **BR-LM19** | **Assignments vigentes**: solo se cargan filas vigentes; las retiradas quedan en staging y se reportan. Si hay más de una fila vigente para el mismo terminal, se rechazan todas las de ese terminal. | Conteo cargado igual a vigentes re-verificados; retiradas generan `ASSIGNMENT_RETIRED_NOT_MIGRATED`; múltiples vigentes generan `ASSIGNMENT_MULTIPLE_ACTIVE` y 0 assignments para ese terminal. |
| **BR-LM20** | **Sin historial de soporte/stock**: no se migran tickets, hallazgos, evidencias ni movimientos históricos de stock/transferencias/conteos. | Conteos target de esas tablas permanecen en 0 o sin cambios; el reporte declara 0 migrados y lo justifica. |
| **BR-LM21** | **Sitios soportados**: se crea un `Site` por terminal vigente con los campos que el modelo soporta; `address`/`siteType`/`custodyType` no se inventan. | `Site` creado con `clientId`, `cityId`, `terminalId`, `name`, `serviceZoneId`; `address`/`siteType`/`custodyType` solo en staging con warning `FIELD_NOT_MAPPED`. |

### 2.1 Claves de idempotencia

| Operación | Clave única | Comportamiento en reejecución |
|---|---|---|
| Staging | `(source, entity_type, legacy_id)` | Upsert; actualiza `payload`/`row_hash` si cambió el checksum y registra diff |
| IdMap | `active_id_map_key` generada: `source:entity_type:legacy_id` si `status='active'`, NULL si `rolled_back` | Si existe `active` con mismo checksum: skip; si está `rolled_back`: crea map nuevo; si difiere en `active`: issue error y no update |
| Run activo | `active_run_key` generada: `source:mode:domain` (`domain` vacío si NULL) cuando `status='running'`; `NULL` en estados terminales | Rechaza inicio concurrente con `MIGRATION_RUN_ALREADY_RUNNING`; el unique permite múltiples `NULL` |
| Stock batch | `(source, file_sha256)` | Reutiliza el batch; si `loaded`, no-op |
| Stock row | `(batch_id, source_row)` y `(batch_id, row_fingerprint)` | No duplica fila; fingerprint repetido es error |
| Entry opening | `reference = OPEN-{file_sha256[:16]}-{batch_short_id}` | Si existe y está confirmada, no-op; si existe draft, se reintenta el confirm solo si el lote es el mismo |
| Stock no serializado | `(product_id, location_id)` en filas `opening` cargadas | Una sola fila de apertura por producto/ubicación; una segunda se rechaza |
| Serial global | `serialized_stock.serial_number` | Serial duplicado en archivo o target se rechaza; nunca se reutiliza |

### 2.2 Reglas de stock opening por columna

| Columna Excel | Campo destino | Regla |
|---|---|---|
| `sku` o `part_number` | `Product.productCode` | Obligatorio; match exacto normalizado; si no existe, `PRODUCT_NOT_FOUND` |
| `serial` | `EntryItem.serialNumber` + `serialNumbers` | Obligatorio si el producto es serializado; único global; cantidad debe ser 1 |
| `quantity` | `EntryItem.quantity` | Obligatorio para no serializado, entero > 0; para serializado debe ser 1 o vacío |
| `location` | `EntryItem.locationId` | Obligatorio; match por nombre exacto normalizado o `location_id` ULID; si es ambiguo, `LOCATION_AMBIGUOUS` |
| `condition` | `StockOpeningRow.condition` + `Entry.notes` | Solo `new` en v1; `repaired`/`refurbished` se rechazan con `CONDITION_NOT_SUPPORTED` (Q-LM08) |
| `unit_cost` | `EntryItem.unitCost` | Opcional; `DECIMAL(12,2)`; `0` válido; ausente = `null` |
| `currency` | — | Solo vacío o USD; otra moneda `CURRENCY_NOT_SUPPORTED` |
| `notes` | `Entry.notes` | Se agrega al notas del lote con número de fila; no se crea campo nuevo |
| — | `Entry.sourceType` | `opening` (fijo) |
| — | `Entry.originReference` | `Saldo inicial {fileName} ({fileSha256[:12]})`; truncar a 255 preservando el hash |
| — | `Entry.purchaseOrderId` | `null` (flujo sin OC, 021 BR-05) |
| — | `Entry.totalCost` | `null`; la valorización por capas es 016 |
| — | `Entry.createdBy` / `Movement.createdByUserId` | `--actor` (UserId existente y activo) |

---

## 3. Criterios de Aceptación

| Escenario | Given | When | Then |
|---|---|---|---|
| CA-LM01 | Staging cargado desde el dump legacy | Se ejecuta `migration:profile` | Reporta conteos, nulos, duplicados, huérfanos y solapamientos; cada anomalía tiene `MigrationIssue`; exit 0 si solo hay warnings |
| CA-LM02 | Staging ya cargado | Se ejecuta `migration:stage` dos veces con la misma fuente | La segunda ejecución no duplica filas; los conteos de staging no cambian; se registra un run por ejecución |
| CA-LM03 | Target con conteos conocidos | Se ejecuta `migration:dry-run` | Conteos target y `migration_id_maps` no cambian; el run queda `dryRun=true`; se genera preview de conciliación |
| CA-LM04 | No existe dry-run completado para el checksum | Se ejecuta `migration:load --domain=client` | Falla con `DRY_RUN_REQUIRED`, exit 1, sin escrituras target |
| CA-LM05 | Dry-run completado y load ejecutado | Se repite el mismo `migration:load` | La segunda ejecución inserta 0 filas; los conteos target no cambian; `skipped` coincide con lo ya mapeado |
| CA-LM06 | Fila legacy con campo obligatorio vacío | Se ejecuta el load del dominio | La fila se rechaza, se crea `MigrationIssue` con tabla/fila/código, y no se crea fila target |
| CA-LM07 | Contacto legacy cuyo cliente no existe en staging | Se carga `Client` | Se registra `ORPHAN_PARENT`; no se crea el contacto; el load del dominio termina con error si la regla es bloqueante |
| CA-LM08 | Dos filas del Excel con el mismo serial | Se ejecuta `migration:stock-opening --dry-run` | Ambas filas se rechazan con `SERIAL_DUPLICATE`; no se crea `Entry` ni stock |
| CA-LM09 | Serial ya existe en `serialized_stock` | Se ejecuta `migration:stock-opening` | La fila se rechaza con `SERIAL_ALREADY_EXISTS`; no se crea `Entry` ni stock para esa fila |
| CA-LM10 | Dos filas `terminal_histories` vigentes para el mismo terminal | Se carga `Client` | Se rechazan ambas con `ASSIGNMENT_MULTIPLE_ACTIVE`; no se crea assignment para ese terminal; el reporte exige resolución manual |
| CA-LM11 | 646 filas de `terminal_histories` con 190 vigentes y 456 retiradas | Se carga `Client` | Se intentan cargar solo las 190 vigentes; las 456 generan `ASSIGNMENT_RETIRED_NOT_MIGRATED`; el reporte muestra ambos conteos |
| CA-LM12 | Excel de stock válido, catálogo/ubicaciones/actor existentes | Se ejecuta `migration:stock-opening --actor=<ulid>` | Se crea una `Entry` `opening` confirmada, sus `EntryItem` y el stock; cada `Movement ENTRY` referencia su `sourceEntryItemId`; `createdBy` es el actor |
| CA-LM13 | Stock opening cargado | Se consultan stock y movimientos | No hay `SerializedStock`/`NonserializedStock` sin `EntryItem`; el número de ítems de stock coincide con las filas aceptadas; `Entry.originReference` contiene archivo/hash |
| CA-LM14 | Excel válido | Se ejecuta `migration:stock-opening --dry-run` | No se crea `Entry`, stock ni `MigrationIdMap`; se muestra preview con aceptadas, rechazadas y valor estimado |
| CA-LM15 | Mismo archivo ya cargado | Se repite `migration:stock-opening` con el mismo archivo | No se crea una segunda `Entry`; no se duplica stock; el batch queda `loaded` y el resultado es no-op |
| CA-LM16 | Excel con una fila inválida entre muchas válidas | Se ejecuta `migration:stock-opening` sin dry-run | El lote completo aborta; no se crea `Entry` ni stock; el batch queda `failed` y la fila inválida tiene issue |
| CA-LM17 | Producto serializado con `quantity=2` o sin serial | Se ejecuta `migration:stock-opening` | La fila se rechaza con `SERIAL_QUANTITY_INVALID` o `SERIAL_REQUIRED`; no se crea `Entry` |
| CA-LM18 | Dos filas no serializadas del mismo producto/ubicación | Se ejecuta `migration:stock-opening` | Se rechaza la segunda con `DUPLICATE_STOCK_ROW`; no se duplica stock |
| CA-LM19 | Fila con `currency=EUR` | Se ejecuta `migration:stock-opening` | Se rechaza con `CURRENCY_NOT_SUPPORTED`; no se crea `Entry` |
| CA-LM20 | Fila con `condition=repaired` o `refurbished` | Se ejecuta `migration:stock-opening` | Se rechaza con `CONDITION_NOT_SUPPORTED`; no se crea stock; el blocker Q-LM08 queda visible en el reporte |
| CA-LM21 | Usuarios legacy migrados | Se inspeccionan usuarios y login | Usuarios `UNVERIFIED`, password aleatorio, sin hash legacy; login antes de activación falla; activación/reset requerido |
| CA-LM22 | Base con tickets y movimientos históricos | Se ejecuta la migración completa | Tickets, hallazgos, evidencias y movimientos históricos permanecen en 0 o sin cambios; el reporte declara 0 migrados |
| CA-LM23 | Load de todos los dominios y stock opening cargados | Se ejecuta `migration:validate` | Conteos de maestros coinciden; seriales y cantidades por producto/ubicación coinciden; exit 0; cualquier diferencia produce `MIGRATION_RECONCILIATION_MISMATCH` y exit 1 |
| CA-LM24 | Gates incompletos (sin backup, sin legacy read-only o con errores) | Se ejecuta `migration:cutover` | Falla con el código del gate faltante; no marca cutover; no se permite operar |
| CA-LM25 | Cutover completado | Se intenta `migration:load` o `migration:stock-opening` | Ambos fallan con `CUTOVER_ALREADY_DONE`; `migration:report` sigue funcionando |
| CA-LM26 | Load de maestros pre-cutover | Se ejecuta `migration:rollback --run-id=<id> --confirm=ROLLBACK` | Se borran solo filas target mapeadas por el run, en orden inverso; los maps del run quedan `rolled_back`; el run queda `rolled_back`; staging, issues e IdMap histórico se conservan |
| CA-LM27 | Stock opening cargado pre-cutover | Se intenta `migration:rollback` sobre ese run | Falla con `STOCK_OPENING_ROLLBACK_REQUIRES_RESTORE`; no se borra stock ni `Entry`; se exige restore del backup verificado |
| CA-LM28 | Cutover completado | Se intenta rollback | Falla con `CUTOVER_ALREADY_DONE`; el procedimiento es restore/DR, no comando |
| CA-LM29 | Sitio legacy con `address`/`siteType`/`custodyType` | Se carga `Client` | El `Site` se crea con los campos soportados; los no soportados generan `FIELD_NOT_MAPPED` warning y quedan en staging |
| CA-LM30 | Cambio implementado | Se ejecuta `composer check` | Pasan test, PHPStan, CS, wiring, spec, OpenAPI y validate; no hay rutas/controllers/Twig nuevos de migración 018; el controller de import de 019 es de Analytics |
| CA-LM31 | Importers legacy de stock | Se revisa el pipeline 018 | `inventory:import:serialized-stock` y `inventory:import:nonserialized-stock` no se usan; la deuda queda registrada en `docs/history.md` y §12.3 |
| CA-LM32 | Rollback de maestros y re-load | Se ejecuta rollback y luego `migration:load` del mismo dominio | El re-load no omite filas por maps `rolled_back`; crea nuevos maps `active` y filas target nuevas; el unique de `active_id_map_key` no colisiona; el historial de maps anterior permanece |

---

## 4. Aggregates

> Estos aggregates son de **tooling de migración**, no de negocio. No contienen reglas de los BCs destino; solo controlan staging, trazabilidad, issues, lotes de apertura y conciliación.

| Aggregate / Entity | Invariantes |
|---|---|
| `MigrationRun` (aggregate root) | `id` ULID; `source`, `mode`, `domain` inmutables; `dryRun` inmutable; `activeRunKey` único (columna generada; `NULL` fuera de `running`) para un solo run `running` por `(source, mode, domain)`; `finishedAt` solo en `completed`, `failed`, `cutover`, `rolled_back`; `counts` no se edita después de finalizar; no se puede cutover sin un run `validate` completado y 0 issues `error`; `cutover` es terminal; `rolled_back` solo antes de cutover y nunca para stock opening. |
| `MigrationIdMap` (entity) | `activeIdMapKey` único (columna generada; NULL si el map no está `active`); `newId` ULID y `checksum` inmutables; `runId` identifica la carga; rollback marca `status = rolled_back` y `rolledBackAt`, nunca borra el map; un re-load crea un map `active` nuevo. |
| `MigrationIssue` (entity) | Append-only; `severity` `error`/`warning`; `code` de catálogo; `sourceTable`/`sourceRow`/`legacyId` presentes cuando aplique; `message` sin PII completa; `resolvedAt`/`resolution` solo manual; los `error` bloquean load y cutover. |
| `StockOpeningBatch` (aggregate root) | `(source, fileSha256)` único; `status` `staged`/`validated`/`loaded`/`failed`; `totalRows = acceptedRows + rejectedRows`; `entryId` solo se setea en `loaded`; `loaded` es terminal para ese archivo; un batch `failed` se puede revalidar, pero no cargar parcialmente. |
| `StockOpeningRow` (entity hija) | Pertenece a un batch; `sourceRow` y `rowFingerprint` inmutables; `status` `pending`/`accepted`/`rejected`/`loaded`; una fila `accepted` produce exactamente un `EntryItem` al cargar; una fila `rejected` tiene `issueCode`; una fila `loaded` tiene `entryItemId`. |
| `MigrationReconciliationResult` (read model) | Se genera por run/entidad; `difference = sourceCount - targetCount`; `status` `ok`/`mismatch`/`blocked`; no se edita manualmente; se conserva para auditoría. |

### 4.1 Staging y read models

| Tabla | Propósito | Clave única |
|---|---|---|
| `migration_staging_rows` | Copia normalizada de la fuente legacy; `payload` JSON, `row_hash`, tabla/fila de origen | `(source, entity_type, legacy_id)` |
| `migration_stock_opening_batches` | Lote de Excel de saldo inicial; archivo, hash, totales, estado y `entryId` | `(source, file_sha256)` |
| `migration_stock_opening_rows` | Filas parseadas del Excel; datos crudos, fingerprint, estado, issue y `entryItemId` | `(batch_id, source_row)` y `(batch_id, row_fingerprint)` |
| `migration_reconciliation_results` | Resultado de conciliación por run/entidad | `(run_id, entity_type)` |

### 4.2 Persistencia de tooling

- `migration_runs`: `id`, `source`, `mode`, `domain`, `status`, `dry_run`, `source_checksum`, `started_at`, `finished_at`, `executed_by`, `counts` JSON, `report_path`, `cutover_at`, `rolled_back_at`, `notes`; `active_run_key` `VARCHAR(512) GENERATED ALWAYS AS (CASE WHEN status = 'running' THEN CONCAT(source, ':', mode, ':', COALESCE(domain, '')) ELSE NULL END) STORED`, unique `(active_run_key)`.
- `migration_id_maps`: `id`, `source`, `entity_type`, `legacy_id`, `new_id`, `checksum`, `run_id`, `status`, `migrated_at`, `rolled_back_at`; `active_id_map_key` `VARCHAR(512) GENERATED ALWAYS AS (CASE WHEN status = 'active' THEN CONCAT(source, ':', entity_type, ':', legacy_id) ELSE NULL END) STORED`, unique `(active_id_map_key)`; índice por `run_id` y `status`. MySQL 8 no soporta índices parciales: la columna generada deja `NULL` en maps `rolled_back` y el unique permite múltiples `NULL`.
- `migration_issues`: `id`, `run_id`, `entity_type`, `legacy_id`, `severity`, `code`, `message`, `source_table`, `source_row`, `payload_hash`, `resolved_at`, `resolution`, `resolved_by`; índices por `run_id`, `severity`, `code`.
- `migration_stock_opening_batches`: `id`, `run_id`, `source`, `file_name`, `file_sha256`, `uploaded_at`, `uploaded_by`, `total_rows`, `accepted_rows`, `rejected_rows`, `status`, `entry_id`, `notes`; unique `(source, file_sha256)`.
- `migration_stock_opening_rows`: `id`, `batch_id`, `source_row`, `raw_payload` JSON, `sku`, `serial`, `quantity`, `location_name`, `condition`, `unit_cost`, `currency`, `notes`, `row_fingerprint`, `status`, `issue_code`, `entry_item_id`; unique `(batch_id, source_row)` y `(batch_id, row_fingerprint)`.
- `migration_reconciliation_results`: `id`, `run_id`, `entity_type`, `source_count`, `target_count`, `difference`, `status`, `details` JSON, `generated_at`; unique `(run_id, entity_type)`.
- Todas las tablas usan prefijo `migration_`, ULID como PK y no tienen FK hacia tablas de negocio; la relación es solo por ID. Se conservan después del cutover para auditoría.

### 4.3 Value Objects y Enums

**Value Objects:** `MigrationRunIdValueObject`, `MigrationSourceValueObject`, `LegacyIdValueObject`, `ChecksumValueObject`, `StockOpeningBatchIdValueObject`, `StockOpeningRowIdValueObject`.

**Enums:** `MigrationMode` (`stage`, `profile`, `dry_run`, `load`, `validate`, `stock_opening`, `cutover`, `rollback`), `MigrationRunStatus` (`running`, `completed`, `failed`, `cutover`, `rolled_back`), `MigrationDomain` (`location`, `organization`, `identity`, `client`, `inventory`, `inventory_locations`, `stock_opening`), `MigrationEntityType`, `MigrationIssueSeverity` (`error`, `warning`), `MigrationIssueCode`, `MigrationIdMapStatus` (`active`, `rolled_back`), `StockOpeningBatchStatus` (`staged`, `validated`, `loaded`, `failed`), `StockOpeningRowStatus` (`pending`, `accepted`, `rejected`, `loaded`).

---

## 5. Commands

| Command | Handler | Retorno | Reglas que aplica |
|---|---|---|---|
| `StageLegacyDataCommand` | `StageLegacyDataHandler` | `MigrationRunIdValueObject` | BR-LM01, BR-LM02, BR-LM04, BR-LM18 |
| `ProfileLegacyDataCommand` | `ProfileLegacyDataHandler` | `LegacyProfileResponse` | BR-LM05, BR-LM06, BR-LM07, BR-LM08 |
| `RunMigrationDryRunCommand` | `RunMigrationDryRunHandler` | `MigrationDryRunResponse` | BR-LM04, BR-LM07, BR-LM08, BR-LM13 |
| `LoadMigrationDomainCommand` | `LoadMigrationDomainHandler` | `MigrationLoadResponse` | BR-LM01 a BR-LM07, BR-LM12, BR-LM21 |
| `ImportStockOpeningCommand` | `ImportStockOpeningHandler` | `StockOpeningResult` | BR-LM02, BR-LM03, BR-LM07, BR-LM08, BR-LM12 a BR-LM16 |
| `ValidateMigrationCommand` | `ValidateMigrationHandler` | `MigrationValidationResponse` | BR-LM02, BR-LM05, BR-LM06, BR-LM08, BR-LM23 |
| `CutoverMigrationCommand` | `CutoverMigrationHandler` | `void` | BR-LM09, BR-LM17, BR-LM18 |
| `RollbackMigrationCommand` | `RollbackMigrationHandler` | `RollbackResult` | BR-LM17, BR-LM18 |
| `ResolveMigrationIssueCommand` | `ResolveMigrationIssueHandler` | `void` | BR-LM05, BR-LM09 |

**Contratos:**

- `StageLegacyDataCommand`: `source`, `entities[]`, `runId?`. Lee la fuente legacy read-only y hace upsert en `migration_staging_rows`; no escribe target. Devuelve el run.
- `ProfileLegacyDataCommand`: `source`, `runId?`. Calcula conteos, nulos, duplicados, huérfanos y solapamientos; persiste `MigrationIssue`; no escribe target.
- `RunMigrationDryRunCommand`: `source`, `domain?`, `actor`. Ejecuta el mismo pipeline de load con `dryRun=true`; no escribe target ni `MigrationIdMap`; registra counts y preview de conciliación.
- `LoadMigrationDomainCommand`: `source`, `domain`, `actor`, `runId?`. Exige dry-run completado para el mismo checksum; carga un dominio en una transacción; escribe target e `MigrationIdMap`; si una fila falla, rollback del dominio.
- `ImportStockOpeningCommand`: `filePath`, `actor`, `dryRun`, `batchId?`. Parsea y valida el Excel; en dry-run solo escribe staging/issues; en load real crea `Entry` `opening`, agrega `EntryItem` con `AddEntryItemCommand` y confirma con `ConfirmEntryCommand`; todo-o-nada.
- `ValidateMigrationCommand`: `source`, `runId?`. Compara conteos/checksums fuente vs target; escribe `MigrationReconciliationResult`; exit 1 si hay diferencias o issues `error`.
- `CutoverMigrationCommand`: `source`, `runId`, `confirm`, `backupVerified`, `legacyReadOnly`, `signedBy`. Valida gates; marca cutover; escribe reporte final; después bloquea load/stock.
- `RollbackMigrationCommand`: `runId`, `confirm`, `reason`. Borra filas target mapeadas en orden inverso y marca los maps del run como `rolled_back`; rechaza stock opening y post-cutover; conserva auditoría e historial de maps.
- `ResolveMigrationIssueCommand`: `issueId`, `resolution`, `actor`. Solo permite aceptar `warning`; los `error` exigen corregir y reejecutar.

**Regla de capa:** los handlers de migración solo orquestan y persisten tooling. Las reglas de negocio de cada BC se aplican en sus command handlers (por ejemplo `ConfirmEntryHandler`), no se reimplementan en el módulo de migración.

---

## 6. Queries

| Query | Handler | Response DTO |
|---|---|---|
| `FindMigrationRunQuery` | `FindMigrationRunHandler` | `MigrationRunResponse` |
| `ListMigrationRunsQuery` | `ListMigrationRunsHandler` | `MigrationRunResponse[]` |
| `ListMigrationIssuesQuery` | `ListMigrationIssuesHandler` | `MigrationIssueResponse[]` |
| `GetMigrationReconciliationQuery` | `GetMigrationReconciliationHandler` | `MigrationReconciliationResponse` |
| `GetMigrationReportQuery` | `GetMigrationReportHandler` | `MigrationReportResponse` |
| `GetStockOpeningPreviewQuery` | `GetStockOpeningPreviewHandler` | `StockOpeningPreviewResponse` |

**Response DTOs (Application, sin exposición HTTP):**

- `MigrationRunResponse`: `id`, `source`, `mode`, `domain`, `status`, `dryRun`, `startedAt`, `finishedAt`, `executedBy`, `counts`, `reportPath`, `cutoverAt`, `rolledBackAt`.
- `MigrationIssueResponse`: `id`, `runId`, `entityType`, `legacyId`, `severity`, `code`, `message`, `sourceTable`, `sourceRow`, `resolvedAt`, `resolution`.
- `MigrationReconciliationResponse`: `runId`, `generatedAt`, `items[]` con `entityType`, `sourceCount`, `targetCount`, `difference`, `status`, `details`, y `errors`/`warnings`.
- `MigrationReportResponse`: `runs[]`, `issues[]`, `reconciliations[]`, `totals`, `cutover`, `signOff`.
- `StockOpeningPreviewResponse`: `batchId`, `fileName`, `totalRows`, `acceptedRows`, `rejectedRows`, `serialsCount`, `estimatedValue`, `issues[]`, `rows[]`.

---

## 7. Domain Events

**N/A.** La migración no define eventos de dominio ni subscribers propios. Los command handlers de negocio reutilizados publican sus eventos existentes (`ClientCreated`, `ProductCreated`, `UserRegistered`, `EmployeeCreated`, `EntryConfirmed` cuando tenga publisher, etc.), que ya tienen consumidores o deuda registrada. No se agregan eventos para no crear wiring ficticio ni consumidores huérfanos.

> `EntryConfirmed` sigue sin publisher en 021; 018 no lo agrega. La deuda se mantiene en `docs/history.md` y `tasks/IN_PROGRESS.md`.

---

## 8. Cross-BC Interactions

| BC origen | BC destino | Contrato (solo IDs) | Tipo |
|---|---|---|---|
| Shared/Migration | Location | `RegionId`, `ProvinceId`, `CityId` | sync, adapter de escritura |
| Shared/Migration | Organization | `ServiceZoneId`, `EmployeeId`, `UserId` | sync, adapters sobre commands |
| Shared/Migration | Identity | `UserId`, `RoleId` | sync, adapter sobre `RegisterUserCommand` |
| Shared/Migration | Client | `ClientId`, `SiteId`, `TerminalId`, `TerminalAssignmentId`, `ContractId` | sync, adapters sobre commands |
| Shared/Migration | Inventory | `ProductId`, `LocationId`, `EntryId`, `EntryItemId`, `SerializedStockId`, `NonserializedStockId` | sync, adapter sobre commands de 021 |

**Reglas:**

- El módulo de migración solo maneja IDs y DTOs de aplicación; no importa entidades de otros BCs.
- Los adapters viven en `{BC}/Infrastructure/Migration/` y son el único punto que instancia entidades del BC destino, usando sus command handlers o repositorios.
- Excepción documentada: `Location` no tiene commands de escritura; su adapter usa repositorios del BC, sin lógica de negocio.
- No hay eventos cross-BC nuevos ni async. La migración es una operación offline, síncrona y controlada por consola.
- `MigrationIdMap` nunca cruza entidades; solo guarda IDs y checksums.

---

## 9. Wiring

> Regla: cada Command/Query/Event debe tener caller real. Los comandos nuevos son `Target` hasta implementarse; los existentes se marcan `Existente`. No hay Twig ni rutas HTTP nuevas de migración; 019 reutiliza `ImportStockOpeningCommand` desde su import center.

### 9.1 Comandos CLI de migración

| Disparador | Tipo | Caller real |
|---|---|---|
| `migration:stage --source=<legacy>` | Command (Target) | `StageLegacyDataCliCommand::execute()` → `StageLegacyDataHandler`; operador de migración |
| `migration:profile --source=<legacy>` | Command (Target) | `ProfileLegacyDataCliCommand::execute()` → `ProfileLegacyDataHandler`; operador de migración |
| `migration:dry-run --source=<legacy> [--domain=<domain>]` | Command (Target) | `RunMigrationDryRunCliCommand::execute()` → `RunMigrationDryRunHandler`; operador de migración |
| `migration:load --source=<legacy> --domain=<domain> --actor=<ulid>` | Command (Target) | `LoadMigrationDomainCliCommand::execute()` → `LoadMigrationDomainHandler`; operador de migración |
| `migration:validate --source=<legacy> [--run-id=<id>]` | Command (Target) | `ValidateMigrationCliCommand::execute()` → `ValidateMigrationHandler`; operador de migración |
| `migration:stock-opening --file=<xlsx> --actor=<ulid> [--dry-run]` | Command (Target) | `ImportStockOpeningCliCommand::execute()` → `ImportStockOpeningHandler`; operador de migración |
| `migration:stock-opening:preview --batch-id=<id>` | Query (Target) | `StockOpeningPreviewCliCommand::execute()` → `GetStockOpeningPreviewHandler`; operador de migración |
| `migration:cutover --run-id=<id> --confirm=CUTOVER --backup-verified --legacy-read-only --signed-by=<name>` | Command (Target) | `CutoverMigrationCliCommand::execute()` → `CutoverMigrationHandler`; operador + firma Operaciones/TI |
| `migration:rollback --run-id=<id> --confirm=ROLLBACK --reason=<texto>` | Command (Target) | `RollbackMigrationCliCommand::execute()` → `RollbackMigrationHandler`; operador de migración en incidente |
| `migration:report --run-id=<id> [--issues]` | Query (Target) | `MigrationReportCliCommand::execute()` → `GetMigrationReportHandler` + `ListMigrationIssuesHandler` + `FindMigrationRunHandler`; operador |
| `migration:issue:resolve --issue-id=<id> --resolution=<texto>` | Command (Target) | `ResolveMigrationIssueCliCommand::execute()` → `ResolveMigrationIssueHandler`; operador |
| `app:inventory:backfill-backpacks [--dry-run]` | Command (Existente) | `BackfillTechnicianBackpacksCommand::execute()`; operador post-load |

### 9.2 Commands de dominio reutilizados

| Command | Tipo | Caller real |
|---|---|---|
| `CreateEntryCommand` | Existente | `ImportStockOpeningHandler` vía `InventoryOpeningAdapter` |
| `AddEntryItemCommand` | Existente | `ImportStockOpeningHandler` vía `InventoryOpeningAdapter` |
| `ConfirmEntryCommand` | Existente | `ImportStockOpeningHandler` vía `InventoryOpeningAdapter` |
| `CreateLocationCommand` | Existente | `LoadInventoryDomainHandler` vía `InventoryCatalogAdapter` |
| `CreateServiceZoneCommand` | Existente | `LoadOrganizationDomainHandler` vía `OrganizationMigrationAdapter` |
| `CreateEmployeeCommand` | Existente | `LoadOrganizationDomainHandler` vía `OrganizationMigrationAdapter` |
| `AssignTechnicianToZoneCommand` | Existente | `LoadOrganizationDomainHandler` vía `OrganizationMigrationAdapter` |
| `RegisterUserCommand` | Existente | `LoadIdentityDomainHandler` vía `IdentityMigrationAdapter` |
| `RegisterClientCommand` | Existente | `LoadClientDomainHandler` vía `ClientMigrationAdapter` |
| `AddContactCommand` | Existente | `LoadClientDomainHandler` vía `ClientMigrationAdapter` |
| `RegisterTerminalCommand` | Existente | `LoadClientDomainHandler` vía `ClientMigrationAdapter` |
| `UpdateTerminalCommand` | Existente | `LoadClientDomainHandler` vía `ClientMigrationAdapter` |
| `AddSiteCommand` | Existente | `LoadClientDomainHandler` vía `ClientMigrationAdapter` |
| `RegisterTerminalAssignmentCommand` | Existente | `LoadClientDomainHandler` vía `ClientMigrationAdapter` |
| `CreateContractCommand` | Existente | `LoadClientDomainHandler` vía `ClientMigrationAdapter` |
| Escritura de `TerminalModel` | Target (repo, sin command) | `LoadClientDomainHandler` vía `ClientMigrationAdapter` usando `TerminalModelRepositoryInterface` |
| Escritura de geografía (`Region`/`Province`/`City`) | Target (repo, sin command) | `LoadLocationDomainHandler` vía `LocationMigrationAdapter` usando los repositorios de Location |

### 9.3 Queries

| Query | Tipo | Caller real |
|---|---|---|
| `FindMigrationRunQuery` | Target | `CutoverMigrationHandler` (precondición) y `MigrationReportCliCommand` |
| `ListMigrationRunsQuery` | Target | `MigrationReportCliCommand` |
| `ListMigrationIssuesQuery` | Target | `MigrationReportCliCommand` (`--issues`) y `ResolveMigrationIssueCliCommand` |
| `GetMigrationReconciliationQuery` | Target | `ValidateMigrationHandler` (post-validación) y `MigrationReportCliCommand` |
| `GetMigrationReportQuery` | Target | `MigrationReportCliCommand` |
| `GetStockOpeningPreviewQuery` | Target | `StockOpeningPreviewCliCommand` |

### 9.4 Events

**N/A.** No hay eventos de migración. Los eventos de los BCs destino se publican desde sus handlers existentes; no se agregan subscribers ni mensajes.

### 9.5 Importers legacy existentes (no canónicos, deuda)

| Comando | Handler | Estado | Deuda |
|---|---|---|---|
| `client:import:clients` | `ImportClientsHandler` | Existente | No escribe staging/IdMap; no cumple BR-LM01/02/04 |
| `client:import:terminal-models` | `ImportTerminalModelsHandler` | Existente | No escribe staging/IdMap |
| `client:import:terminals` | `ImportTerminalsHandler` | Existente | No escribe staging/IdMap |
| `client:import:model-parts` | `ImportModelPartsHandler` | Existente | Fuera del alcance 018; no usar para el cutover |
| `identity:import:users` | `ImportUsersHandler` | Existente | No escribe staging/IdMap; no garantiza activación/reset |
| `organization:import:employees` | `ImportEmployeesHandler` | Existente | No escribe staging/IdMap |
| `inventory:import:products` | `ImportProductsHandler` | Existente | No escribe staging/IdMap |
| `inventory:import:purchase-orders` | `ImportPurchaseOrdersHandler` | Existente | Fuera del alcance 018; no migra OC históricas |
| `inventory:import:serialized-stock` | `ImportSerializedStockHandler` | Existente | **Prohibido en 018**: crea stock directo, no `Entry`; deuda ADR-013 |
| `inventory:import:nonserialized-stock` | `ImportNonserializedStockHandler` | Existente | **Prohibido en 018**: crea stock directo, no `Entry`; deuda ADR-013 |

> Estos comandos tienen caller real (operador) y no son huérfanos, pero **no forman parte del pipeline de cutover**. Su refactor a `Entry` queda como deuda de 018/016.

---

## 10. API Endpoints

**N/A para 018.** La migración es una operación one-off de consola. No se exponen endpoints HTTP propios, no se crean controllers de migración, no se agregan pantallas ni templates Twig. La consulta de estado se hace con `migration:report` y `migration:stock-opening:preview`. Excepción de reutilización: el import center de 019 invoca `ImportStockOpeningCommand` con actor autenticado y permiso `analytics.import`; ese controller pertenece a 019, no a 018. La UI nueva, si se necesita, vive en el frontend separado (ADR-012/spec 020) y no forma parte de este spec.

| Método | Ruta | Permiso | Request | Response |
|---|---|---|---|---|
| — | — | — | — | N/A: 018 no expone API; 019 invoca `ImportStockOpeningCommand` |

---

## 11. Console Commands

| Comando | Propósito | Caller |
|---|---|---|
| `migration:stage` | Copiar legacy read-only a staging | Operador de migración |
| `migration:profile` | Perfilar staging y generar issues | Operador de migración |
| `migration:dry-run` | Simular carga y conciliar sin escribir target | Operador de migración |
| `migration:load` | Cargar un dominio transaccionalmente | Operador de migración |
| `migration:validate` | Conciliar fuente vs target | Operador de migración |
| `migration:stock-opening` | Importar Excel como `Entry` `opening` confirmada | Operador de migración |
| `migration:stock-opening:preview` | Ver preview de un batch | Operador de migración |
| `migration:cutover` | Ejecutar gates y cerrar cutover | Operador + Operaciones/TI |
| `migration:rollback` | Deshacer un load pre-cutover | Operador de migración (incidente) |
| `migration:report` | Reporte final, issues y conciliación | Operador de migración |
| `migration:issue:resolve` | Cerrar un warning con resolución | Operador de migración |
| `app:inventory:backfill-backpacks` | Crear mochilas faltantes de técnicos | Operador post-load |

**Flags y códigos:**

- `--dry-run`: obligatorio para validar stock y recomendado en load; no escribe target.
- `--actor=<ulid>`: obligatorio en comandos que escriben; debe ser un usuario existente y activo.
- `--confirm=CUTOVER|ROLLBACK`: obligatorio en operaciones destructivas/terminales.
- `--source=<legacy>`: identifica la fuente y el checksum; por defecto `cmscomec_legacy`.
- Exit `0`: éxito; exit `1`: validación/negocio; exit `2`: gate de cutover/rollback rechazado.
- **Sin cron:** la migración no se programa; se ejecuta en ventana de mantenimiento con operador.

---

## 12. Preguntas abiertas / pendientes

### 12.1 Decisiones Q-LM

| # | Pregunta | Decisión registrada | Dueño | Estado |
|---|---|---|---|---|
| Q-LM01 | ¿Se migran empleados/usuarios? | Sí. Empleados completos si la fuente existe; usuarios `UNVERIFIED` con password aleatorio y token de activación/reset; sin hash legacy. | Operaciones + Identity | resuelta |
| Q-LM02 | ¿Se migran contratos/SLA? | Sí, como `Contract` con fechas, términos y alcance. Queda condicionada a B-01 si la fuente no está disponible. | Negocio | resuelta (condicionada) |
| Q-LM03 | ¿Se migran partes instaladas actuales? | No. No hay data confiable; censo progresivo desde tickets (015). | Negocio | resuelta |
| Q-LM04 | ¿Qué pasa con assignments históricos? | Solo se cargan los vigentes; los retirados quedan en staging y reporte. El target no modela fechas de assignment. | Negocio + Client | resuelta |
| Q-LM05 | ¿Se migran imágenes? | No en v1. El modelo no tiene campo de imagen y no hay licencia/fuente verificada. | Negocio | resuelta |
| Q-LM06 | ¿Cutover big-bang o por dominio? | Carga por dominio y cutover big-bang en una ventana de mantenimiento; no hay convivencia legacy/Orbis. | Operaciones + TI | resuelta |
| Q-LM07 | ¿Quién firma la conciliación? | Operaciones + TI; `signedBy` queda en el reporte y en el run de cutover. | Operaciones + TI | resuelta |
| Q-LM08 | ¿Cómo mapear `condition` repaired/refurbished? | v1 solo acepta `new`; `repaired`/`refurbished` se rechazan. El mapeo real requiere `PartInstance` de 015 o un ADR de alineación. | Arquitectura + Negocio | **abierta (blocker B-02)** |
| Q-LM09 | ¿Dónde vive el código de migración? | Tooling transversal en `src/app/Shared/Migration/`, no es un BC; adapters en cada BC. | Arquitectura | resuelta |
| Q-LM10 | ¿Cómo se revierte el stock opening? | Solo con restore del backup verificado; no se borran `Entry`/stock confirmados ni se inventan ajustes compensatorios. | Operaciones + TI | resuelta |
| Q-LM11 | ¿El rollback borra o marca los `MigrationIdMap`? | Marca los maps del run como `rolled_back` y conserva el historial; el target se borra. Un re-load crea maps `active` nuevos; el unique es sobre `active_id_map_key`, que es NULL cuando el map no está `active`. | Arquitectura | resuelta |

### 12.2 Blockers

| # | Blocker | Impacto | Dueño | Mitigación |
|---|---|---|---|---|
| B-01 | `employees` y `contracts` no son visibles en el dump legacy actual (`CONTEXT.md` 2026-10-30) | No se pueden cargar empleados, usuarios ni contratos; el cutover queda bloqueado | TI + Operaciones | Obtener dump/CSV faltante o cargar manualmente con evidencia; no inventar datos |
| B-02 | `condition` `repaired`/`refurbished` no es representable en `EntryItem`/`SerializedStock`/`NonserializedStock`; requiere `PartInstance` de 015 o ADR | Filas no-`new` se rechazan; si hay stock reparado, el cutover queda bloqueado | Arquitectura + Negocio | Implementar 015 o aprobar ADR de mapeo; v1 solo `new` |
| B-03 | Plantilla Excel de stock pendiente (`CONTEXT.md`) | `migration:stock-opening` no puede ejecutarse | Operaciones | Publicar plantilla con columnas de §2.2 y validar cabeceras antes del load |

### 12.3 Deuda explícita

1. **Importers de stock crean stock directo**: `inventory:import:serialized-stock` y `inventory:import:nonserialized-stock` no crean `Entry`; no se usan en 018 y quedan para 018/016 (ADR-013).
2. **Importers existentes no escriben staging/IdMap**: `client:import:*`, `identity:import:users`, `organization:import:employees`, `inventory:import:products` no cumplen BR-LM01/02/04; no son el pipeline de cutover.
3. **`PartNumberRevision` y categorías**: 015 no implementado; v1 guarda el part number como `product_code` y deja categoría/revisiones en staging.
4. **Sitios**: `Site` no modela `address`/`siteType`; v1 solo migra campos soportados y reporta `FIELD_NOT_MAPPED`.
5. **Assignments históricos**: `TerminalAssignment` no modela fechas; las 456 filas retiradas no se cargan.
6. **Costos**: 016 no implementado; el opening solo registra `unitCost` y USD; no hay capas FIFO/landed cost ni valorización total.
7. **`EntryConfirmed`**: sigue sin publisher (021); 018 no lo agrega.
8. **`docs/requirements.md`**: no existe; los `REQ-MIG-018-*` son propuestos.
9. **UI/Twig**: no se toca; cualquier pantalla de migración es fuera de alcance (ADR-012/spec 020).

### 12.4 Contradicciones documentales

Las contradicciones detectadas entre el spec anterior y el código actual están resueltas en §1.6. Las principales: `Site` sin `address`/`siteType`/dedupe, `TerminalAssignment` sin fechas, `Product` sin categoría/`PartNumberRevision`, stock opening sin `condition` y fuente de `employees`/`contracts` no visible. Cualquier cambio de modelo para resolverlas requiere spec/ADR propio; no se implementa en 018.

### 12.5 Criterio de cierre

- Staging, perfilado, dry-run, load por dominio, validate y reporte implementados y testeados.
- Stock opening crea `Entry` `opening` confirmada; no hay stock directo ni `EntryItem` huérfano.
- Idempotencia, dry-run, conciliación, cutover, rollback, seriales duplicados y assignments solapados cubiertos por tests.
- `migration_id_maps`, `migration_issues` y `migration_reconciliation_results` consultables y auditables.
- `composer check` verde y `php bin/spec-check.php` sin errores.
- Blockers B-01/B-02/B-03 resueltos o aceptados formalmente por Operaciones/TI antes del cutover.
- `CONTEXT.md`, `tasks/IN_PROGRESS.md`, `docs/history.md` y `docs/modules/*` actualizados al cerrar (fuera de este spec).
