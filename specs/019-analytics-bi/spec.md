# Spec: Analytics, Cockpit Gerencial y Centro de Exportación/Importación

**Spec path**: `specs/019-analytics-bi/spec.md`
**Status**: approved by QA (2026-11-12; implementación pendiente; observaciones no bloqueantes resueltas)
**Owner**: Jael Parrales
**Requirements**: `REQ-AN-001` a `REQ-AN-012`
**Created**: 2026-10-26
**Updated**: 2026-11-12

> **Decisión arquitectónica:** Analytics es un módulo transversal read-only sobre los BCs, con proyecciones/DBAL, catálogo de KPIs, puerto de almacenamiento de exports y ruteo de importaciones a los commands dueños. Ver `ADR-018`.

> **Correcciones QA 2026-10-30:** se resolvieron las 6 preguntas abiertas, se alineó la UI con el frontend separado (ADR-012/spec 020), se agregó Definition of Done, se definió el worker async de importaciones y se cerraron permisos, SLA, MTTR, PDF y política de importación. No se agregan templates Twig ni Stimulus.

---

## 1. Descripción General

Orbis ya opera tickets, clientes, sitios, terminales, inventario, reparaciones, gastos, anticipos, personal y tracking. También existen 14 reportes, 11 importadores y dashboards aislados por BC. Sin embargo:

- El dashboard actual (`DashboardMetricsHandler`) expone solo seis KPIs operativos.
- Cada BC resuelve reportes e importaciones con UX, validación y auditoría distintas.
- No existe un cockpit gerencial cross-BC.
- No existe un catálogo único de definiciones de KPIs.
- No hay tendencias históricas propias de Orbis ni indicadores de calidad de datos.
- No hay trazabilidad de quién exportó o importó qué, con qué filtros y con qué resultado.

Este spec define una capa transversal de **inteligencia operativa** y un **centro de intercambio de datos** para responder, en casi tiempo real: qué existe, cómo está la operación y qué tan completa es la información.

### Decisiones aprobadas

| Decisión | Valor |
|---|---|
| Historia legacy | **No se migra historia de `cms-control-suite`**. Las tendencias inician en el go-live de Orbis. |
| Primer tablero | **Cockpit gerencial cross-BC**. |
| Export/Import | **Centro completo**: plantillas, dry-run, validación por fila, errores descargables, auditoría y export de vista/full. |
| Frescura | **Casi real-time**: consultas directas con cache corto para KPIs; agregados diarios para tendencias. |
| Contrato | API-first; OpenAPI 3.1. La UI del cockpit se implementa en el frontend separado (ADR-012/spec 020; web y Expo), no en Twig. |
| SLA | Calendario por defecto; si el contrato define horario laboral, el ticket nace con `slaDeadlineAt` calculado con esa configuración. Analytics solo consume `slaDeadlineAt`. |
| MTTR | Desde `createdAt` del ticket hasta su cierre; no desde la asignación. |
| PDF ejecutivo | Marca ACMS configurable por `ANALYTICS_PDF_LOGO_PATH`; período y filtros visibles; sin plantillas personalizadas por cliente en v1. |
| Importaciones | Todo-o-nada por defecto; modo parcial solo con `analytics.import.partial` y confirmación explícita. |
| Roles | `analytics.executive` para `admin`, `super_admin`, `coordinador` y `financiero`; `analytics.view` para supervisores/analistas; `analytics.export` e `analytics.import` por asignación explícita. `client_portal` no recibe permisos de analytics en v1; si se habilita, requiere scoping obligatorio a su `clientId`. |

### Alcance

1. Módulo de soporte `Analytics` (solo lectura) con consultas DBAL cross-BC.
2. Catálogo versionado de KPIs con fórmula, fuente, dueño y criterio de calidad.
3. Cockpit gerencial con KPIs, comparativos, alertas, top listas y calidad de datos.
4. Dashboards operativos por módulo: Soporte, Campo, Inventario, Financiero, Clientes y Laboratorio/Bodega.
5. Snapshots diarios para tendencias desde el go-live.
6. Centro de exportación para los 14 reportes existentes y para los dashboards.
7. Centro de importación para los 11 importadores existentes, con dry-run, errores por fila, idempotencia y auditoría.
8. Endpoints `/api/v1/analytics/*` documentados en OpenAPI.
9. Permisos y scoping por rol/cliente/zona.
10. UI del cockpit en Expo, como fase posterior al contrato API.

### No-alcance

- Migrar tickets, reparaciones, movimientos, gastos u otra historia legacy. Solo datos creados en Orbis desde el go-live.
- Predicción, IA/ML, forecasting o recomendaciones automáticas.
- Integración con Power BI, Metabase, Tableau u otra herramienta externa.
- Data warehouse separado o pipeline ETL externo.
- Nuevas reglas de negocio en los BCs transaccionales.
- Nuevas features en Twig (ADR-012). El cockpit web se construye en Expo.
- Envío programado de reportes por correo en v1.
- Tracking en vivo; los KPIs de campo usan datos persistidos por el BC Support/Tracking.

---

## 2. Business Rules

| ID | Regla | Criterio de aceptación |
|---|---|---|
| BR-01 | Las estadísticas inician en el go-live. No se importa historia legacy para analítica. | Un KPI de período anterior al go-live devuelve 0 o “sin datos”, nunca valores legacy. |
| BR-02 | Todo KPI publicado debe existir en el catálogo con ID, definición, fórmula, fuente, filtros, dueño y versión. | El endpoint de catálogo lista el 100% de los KPIs usados por cockpit y dashboards; no hay KPI sin definición. |
| BR-03 | Analytics es solo lectura sobre los BCs. No modifica tickets, stock, gastos, clientes ni usuarios. | Las consultas usan proyecciones/DBAL; no se instancian entidades de otros BCs ni se ejecutan writes fuera del centro de importación. |
| BR-04 | Todo acceso aplica permisos y scoping. Un usuario de cliente solo ve su cliente; un técnico solo su alcance operativo; gerencias ven según su rol. | Tests de autorización por rol y por cliente; un cliente no puede obtener datos de otro alterando filtros. |
| BR-05 | Los KPIs operativos se calculan casi en tiempo real con cache máximo de 30 segundos. Las tendencias usan snapshots diarios. | Repetir la consulta dentro de 30 s no ejecuta la query; pasados 30 s refleja cambios. |
| BR-06 | El snapshot diario es idempotente y se ejecuta una vez por día y dimensión. | Re-ejecutar el comando del mismo día actualiza el registro, no duplica. |
| BR-07 | Toda exportación y toda descarga se auditan. La generación registra usuario, reporte, filtros, formato, cantidad de filas y hash en `analytics_export_run`; la descarga registra usuario, fecha, IP/user-agent y hash en `analytics_export_download`. | Cada generación crea un `analytics_export_run`; cada descarga crea un `analytics_export_download` append-only; descargar no modifica el run. |
| BR-08 | Toda importación exige dry-run previo. El commit solo acepta un archivo validado con el mismo hash y vigencia. El dry-run persiste el run de validación, issues y staging del stock cuando aplique, pero no escribe datos de negocio ni consume la clave de idempotencia. | Un commit sin validación vigente devuelve error; un archivo alterado invalida la validación; el dry-run deja `analytics_import_run`/issues auditables y no modifica datos fuente. |
| BR-09 | Las importaciones son idempotentes por clave de idempotencia y hash de archivo. | Repetir el mismo commit no duplica registros ni genera dos runs exitosos. |
| BR-10 | Por defecto, una importación es todo-o-nada. El modo parcial requiere permiso explícito y confirmación del usuario. | Sin permiso parcial, una fila inválida impide el commit completo. |
| BR-11 | Importaciones de más de 500 filas se procesan de forma asíncrona vía Messenger. | El endpoint responde `202` con `runId`; el estado se consulta por separado. |
| BR-12 | Los exports enmascaran datos sensibles salvo permiso explícito. | Un usuario sin permiso no ve documentos, teléfonos ni correos completos. |
| BR-13 | El cockpit siempre muestra calidad de datos y cobertura, no solo resultados operativos. | Incluye cards de sitios sin zona, terminales sin asignación, clientes sin contacto, tickets sin SLA y empleados sin usuario. |
| BR-14 | Un fallo del snapshot o de una exportación no bloquea la operación transaccional. | El error se registra y el resto del sistema sigue operativo. |
| BR-15 | Las definiciones de KPI y reportes se versionan en código; los cambios de fórmula requieren PR y actualización del catálogo. | El catálogo expone `version`; un cambio sin versión falla en revisión. |

---

## 3. Criterios de Aceptación

| Escenario | Given | When | Then |
|---|---|---|---|
| CA-01 | Dataset de referencia con tickets, stock, gastos y clientes | Se consulta `GET /api/v1/analytics/cockpit` | Devuelve el 100% de los KPIs del catálogo con valores consistentes con las fuentes. |
| CA-02 | Rango de fechas y filtros de cliente/zona | Se consulta el cockpit con `from`, `to`, `clientId`, `zoneId` | Los KPIs respetan los filtros y el comparativo con el período anterior. |
| CA-03 | Usuario con `analytics.view` y scope del cliente A | Solicita cockpit o export con `clientId` del cliente B | Recibe `403`; nunca datos del cliente B. `client_portal` no tiene `analytics.view` en v1 y recibe 403 en todo endpoint. |
| CA-04 | Dos consultas del mismo cockpit dentro de 30 s | Se ejecutan ambas | La segunda se sirve desde cache y no golpea la base. |
| CA-05 | Go-live sin historia legacy | Se consulta una tendencia de 12 meses | Los meses previos al go-live aparecen vacíos/0; no hay datos legacy. |
| CA-06 | Cockpit filtrado | Se exporta en XLSX y CSV | El archivo contiene exactamente las filas y filtros de la vista; se crea un registro de auditoría. |
| CA-07 | Cockpit gerencial | Se exporta el resumen ejecutivo en PDF | El PDF incluye período, filtros, KPIs, comparativos, alertas y fecha de generación. |
| CA-08 | Archivo de importación con filas inválidas | Se ejecuta dry-run | Devuelve errores por fila/columna, no escribe datos de negocio y no consume la clave de idempotencia; persiste `analytics_import_run` e issues de validación (y staging del stock vía 018 cuando aplique). |
| CA-09 | Archivo validado sin cambios | Se ejecuta commit | Importa todas las filas en una transacción y registra el run como completado. |
| CA-10 | Mismo archivo y misma clave de idempotencia | Se reintenta el commit | No se duplican datos; se devuelve el run existente. |
| CA-11 | Archivo de 1.000 filas | Se ejecuta commit | Responde `202` con `runId`; el worker procesa y actualiza el estado. |
| CA-12 | Los 14 reportes y 11 importadores existentes | Se listan los centros | Todos aparecen registrados, con permisos, formatos y plantilla cuando aplica; cada import key resuelve un `ImportPortInterface` registrado. |
| CA-13 | Dataset de referencia 100k tickets / 1M movimientos | Se mide el cockpit | p95 menor a 2 s; export de 10k filas menor a 10 s. |
| CA-14 | Usuario sin `analytics.view` | Solicita cualquier endpoint de analytics | Recibe `403`; el permiso se valida en el controller. |
| CA-15 | Snapshot diario ejecutado dos veces | Se consulta la tendencia | No hay duplicados y el valor coincide con la última ejecución. |
| CA-16 | Export run existente | Se descarga dos veces el mismo archivo | Se crean dos filas `analytics_export_download` append-only con usuario, fecha e IP/user-agent; `analytics_export_run` no cambia; el hash descargado coincide con el registrado. Sin `analytics.export` no hay descarga ni fila de auditoría. |
| CA-17 | Commit de `serialized_stock` o `nonserialized_stock` | Se ejecuta `CommitImportHandler` | El `ImportPortRegistry` resuelve el adapter de stock y este invoca `ImportStockOpeningCommand` de 018 (`Entry` opening) con `actor=scope.actorId()`; `Entry.createdBy` y `Movement.createdByUserId` quedan con ese actor; no se escribe stock directo. Una key sin adapter falla con `IMPORT_KEY_NOT_SUPPORTED`. |

---

## 4. Aggregates y Read Models

Este módulo es de soporte y solo lectura; no define aggregates de negocio. Persiste proyecciones y auditoría técnica.

| Read model / tabla | Invariantes |
|---|---|
| `analytics_daily_metric` | Clave única `(metric_key, metric_date, dimension_type, dimension_id)` con `dimension_id` NOT NULL y centinela `""` para `total`; `metric_key` existe en el catálogo; `value` es numérico; `metric_date` no es futura; upsert idempotente. |
| `analytics_export_run` | Append-only; `report_key` registrado; `user_id` obligatorio; formato permitido; `row_count >= 0`; `file_hash` presente. |
| `analytics_export_download` | Append-only; `export_run_id` existente; `user_id` obligatorio; `downloaded_at`, `ip`, `user_agent` y `file_hash` presentes; nunca se actualiza ni elimina mientras viva el run. |
| `analytics_import_run` | Máquina de estados `validated → queued → processing → completed/failed`; dry-run nunca llega a `completed`; `(import_key, idempotency_key)` único para commits. |
| `analytics_import_error` | Asociado a un `import_run`; `row_number >= 1`; código y mensaje obligatorios; no se elimina mientras viva el run. |

El catálogo de KPIs vive en código (`KpiCatalog`), no en base de datos; se versiona con el repositorio y se expone por el endpoint de catálogo.

**Value Objects (Application, no Domain):** `AnalyticsPeriodValueObject`, `AnalyticsScopeValueObject`, `MetricKeyValueObject`, `ReportKeyValueObject`, `ImportKeyValueObject`, `ImportRunIdValueObject`, `ExportRunIdValueObject`, `ImportFileValueObject`, `FileHashValueObject`.

`AnalyticsScopeValueObject` transporta `actorId` (ULID del usuario autenticado resuelto por el controller), además de rol y filtros de scope. Los puertos no leen el Security context directamente; el actor viaja explícito hasta el command dueño.

**Enums:** `ExportFormat` (`xlsx`, `csv`, `pdf`), `ImportRunStatus` (`validated`, `queued`, `processing`, `completed`, `failed`), `MetricDimension` (`total`, `client`, `zone`, `site`, `technician`). Todos string-backed en lowercase; si se persisten, usar custom DBAL type.

---

## 5. Commands

| Command | Handler | Reglas que aplica |
|---|---|---|
| `BuildAnalyticsDailySnapshotCommand` | `BuildAnalyticsDailySnapshotHandler` | BR-01, BR-05, BR-06, BR-14 |
| `ExportReportCommand` | `ExportReportHandler` | BR-04, BR-07, BR-12 |
| `RecordExportDownloadCommand` | `RecordExportDownloadHandler` | BR-04, BR-07 |
| `ValidateImportCommand` | `ValidateImportHandler` | BR-04, BR-08, BR-10 |
| `CommitImportCommand` | `CommitImportHandler` | BR-08, BR-09, BR-10, BR-11 |
| `PruneAnalyticsRunsCommand` | `PruneAnalyticsRunsHandler` | BR-07, BR-14 |
| `SeedAnalyticsPermissionsCommand` | `SeedAnalyticsPermissionsHandler` | BR-04; idempotente |

> Los imports delegan en los Command/Handler existentes de cada BC. El centro no reimplementa reglas de negocio: valida forma, orquesta y audita.

**Async (>500 filas):** `CommitImportHandler` valida la vigencia/hash y despacha `ProcessImportMessage` a `async_events`; `ProcessImportMessageHandler` ejecuta los Commands del BC, actualiza `analytics_import_run` (`processing -> completed/failed`) y registra errores. El `ProcessImportMessage` transporta `runId` e `actorId`; el worker no depende del request HTTP. El endpoint responde `202 {runId}`; el cliente consulta `GET /api/v1/analytics/imports/{runId}`. Si el worker falla, el run queda `failed` y puede reintentarse con la misma idempotency key.

**Puertos de import (Application):**

| Puerto / servicio | Contrato | Implementación |
|---|---|---|
| `ImportPortInterface` | `key(): ImportKeyValueObject`; `validate(ImportFileValueObject, AnalyticsScopeValueObject): ImportValidationResult`; `commit(ImportRunIdValueObject, ImportFileValueObject, AnalyticsScopeValueObject): ImportResult` | Un adapter por key, etiquetado `analytics.import_port` |
| `ImportPortRegistry` | Resuelve `ImportKeyValueObject` -> `ImportPortInterface`; key desconocida lanza `IMPORT_KEY_NOT_SUPPORTED` | Application service con `iterable<ImportPortInterface>` |
| `StockOpeningImportPort` | Keys `serialized_stock` y `nonserialized_stock`; `validate` ejecuta `ImportStockOpeningCommand` con `dryRun=true`; `commit` con `dryRun=false` y `actor=scope.actorId()` | Infrastructure adapter; nunca escribe stock directo |
| `ExistingImporterPort` | Adapta los 9 importadores restantes a los Commands/Handlers existentes de su BC | Infrastructure adapter por key |

`ValidateImportHandler` y `CommitImportHandler` dependen solo de `ImportPortRegistry`; `ProcessImportMessageHandler` usa el mismo registry. `ImportValidationResult` (`acceptedRows`, `rejectedRows`, `errors[]`) e `ImportResult` (`inserted`, `updated`, `skipped`, `errors[]`, `targetRunId?`) son DTOs de Application.

`StockOpeningImportPort` pasa `scope.actorId()`; 018 valida que el actor exista y esté activo, y falla con `DEPENDENCY_MISSING` sin crear `Entry`.

**Puerto de almacenamiento de exports:** `ExportFileStorageInterface`
(`store(ExportRunIdValueObject, string $contents, string $mimeType): ExportFile`,
`read(ExportRunIdValueObject): ExportFile`, `delete(ExportRunIdValueObject): void`) abstrae el almacenamiento del
archivo generado. `ExportReportHandler` llama `store()`; `GetExportDownloadHandler` llama `read()`, valida run, scope
y hash; `RecordExportDownloadHandler` inserta `analytics_export_download` antes de streaming;
`PruneAnalyticsRunsHandler` llama `delete()` para archivos vencidos. El controller no lee el filesystem directamente.

---

## 6. Queries

| Query | Handler | Response DTO |
|---|---|---|
| `GetCockpitQuery` | `GetCockpitHandler` | `CockpitResponse` |
| `GetModuleDashboardQuery` | `GetModuleDashboardHandler` | `ModuleDashboardResponse` |
| `GetAnalyticsTrendQuery` | `GetAnalyticsTrendHandler` | `TrendResponse` |
| `GetDataQualityQuery` | `GetDataQualityHandler` | `DataQualityResponse` |
| `ListKpiDefinitionsQuery` | `ListKpiDefinitionsHandler` | `KpiDefinitionListResponse` |
| `ListReportDefinitionsQuery` | `ListReportDefinitionsHandler` | `ReportDefinitionListResponse` |
| `ListImportDefinitionsQuery` | `ListImportDefinitionsHandler` | `ImportDefinitionListResponse` |
| `GetImportTemplateQuery` | `GetImportTemplateHandler` | `ImportTemplateResponse` |
| `GetImportRunQuery` | `GetImportRunHandler` | `ImportRunResponse` |
| `GetExportRunQuery` | `GetExportRunHandler` | `ExportRunResponse` |
| `GetExportDownloadQuery` | `GetExportDownloadHandler` | `ExportDownloadResponse` |

---

## 7. Domain Events

No se publican eventos de dominio en v1. El módulo es de lectura y auditoría; los eventos de negocio siguen perteneciendo a cada BC. Si en el futuro se requiere notificación de importaciones, se evaluará un evento propio con consumidor real.

---

## 8. Cross-BC Interactions

| BC origen | BC destino | Contrato | Tipo |
|---|---|---|---|
| Analytics | Support | Proyecciones de tickets, SLA, reparaciones y asignaciones por IDs | sync, solo lectura |
| Analytics | Inventory | Proyecciones de stock, movimientos, partes y reparaciones por IDs | sync, solo lectura |
| Analytics | Expense | Proyecciones de gastos, anticipos y aprobaciones | sync, solo lectura |
| Analytics | Client | Proyecciones de clientes, sitios, terminales, contratos y asignaciones | sync, solo lectura |
| Analytics | Organization | Proyecciones de empleados, equipos, portafolios y zonas | sync, solo lectura |
| Analytics | Identity | Proyecciones de usuarios, roles y eventos de seguridad | sync, solo lectura |
| Analytics | BCs existentes | Adaptadores de reportes (`ReportGeneratorInterface`) | sync |
| Analytics | BCs existentes | `ImportPortInterface`/`ImportPortRegistry` -> Commands existentes; stock -> `ImportStockOpeningCommand` (018) | sync/async |

Regla: nunca se instancian entidades de otro BC ni se accede a sus repositorios de dominio. Las consultas usan DBAL y devuelven IDs/escalares.

---

## 9. Wiring

| Disparador | Tipo | Caller real |
|---|---|---|
| `GET /api/v1/analytics/cockpit` | Query | `ApiAnalyticsCockpitController::__invoke()` → `GetCockpitHandler` |
| `GET /api/v1/analytics/modules/{module}` | Query | `ApiAnalyticsModuleController::__invoke()` → `GetModuleDashboardHandler` |
| `GET /api/v1/analytics/trends` | Query | `ApiAnalyticsTrendController::__invoke()` → `GetAnalyticsTrendHandler` |
| `GET /api/v1/analytics/data-quality` | Query | `ApiAnalyticsDataQualityController::__invoke()` → `GetDataQualityHandler` |
| `GET /api/v1/analytics/kpis` | Query | `ApiAnalyticsCatalogController::listKpis()` → `ListKpiDefinitionsHandler` |
| `GET /api/v1/analytics/reports` | Query | `ApiAnalyticsCatalogController::listReports()` → `ListReportDefinitionsHandler` |
| `POST /api/v1/analytics/reports/{key}/exports` | Command | `ApiAnalyticsExportController::create()` → `ExportReportHandler` |
| `GET /api/v1/analytics/exports/{runId}/download` | Query + Command | `ApiAnalyticsExportController::download()` → `GetExportDownloadHandler` (valida run/scope/hash) → `RecordExportDownloadHandler` (audita) → stream |
| `GET /api/v1/analytics/imports` | Query | `ApiAnalyticsImportController::index()` → `ListImportDefinitionsHandler` |
| `GET /api/v1/analytics/imports/{key}/template` | Query | `ApiAnalyticsImportController::template()` → `GetImportTemplateHandler` |
| `POST /api/v1/analytics/imports/{key}/validate` | Command | `ApiAnalyticsImportController::validate()` → `ValidateImportHandler` |
| `POST /api/v1/analytics/imports/{key}/commit` | Command | `ApiAnalyticsImportController::commit()` → `CommitImportHandler` |
| `GET /api/v1/analytics/imports/{runId}` | Query | `ApiAnalyticsImportController::show()` → `GetImportRunHandler` |
| `GET /api/v1/analytics/exports/{runId}` | Query | `ApiAnalyticsExportController::show()` → `GetExportRunHandler` |
| `analytics:build-daily-snapshot` | Command | `src/Schedule.php` (diario 00:10) → `BuildAnalyticsDailySnapshotHandler` |
| `analytics:prune-runs` | Command | `src/Schedule.php` (mensual) → `PruneAnalyticsRunsHandler` |
| `analytics:seed-permissions` | Command | Deploy/manual → `SeedAnalyticsPermissionsHandler` |
| `ProcessImportMessage` | Message | `CommitImportHandler` → Messenger `async_events` → `ProcessImportMessageHandler` → `ImportPortRegistry` |
| `ExportReportHandler` | Reporte | Invoca el `ReportGeneratorInterface` del BC correspondiente y `ExportFileStorageInterface` |
| `CommitImportHandler` | Import | Valida hash/vigencia, resuelve `ImportPortRegistry` y despacha `ProcessImportMessage`; stock se enruta a 018 (`ImportStockOpeningCommand`), nunca escribe stock directo |
| `ImportPortInterface` (11 adapters) | Port | Servicios etiquetados `analytics.import_port`; `ImportPortRegistry` los resuelve desde `ValidateImportHandler`, `CommitImportHandler` y `ProcessImportMessageHandler` |
| `StockOpeningImportPort` | Port | Adapter de `serialized_stock`/`nonserialized_stock`; invoca `ImportStockOpeningCommand` (018) con dry-run/commit y `actor=scope.actorId()` |
| `ExportFileStorageInterface` | Port | Infraestructura local/S3; `store()` por `ExportReportHandler`, `read()` por `GetExportDownloadHandler`, `delete()` por `PruneAnalyticsRunsHandler` |

> Verificar con `composer wiring` y CodeGraph. Todo Command/Query debe tener al menos un caller real; no se aceptan clases huérfanas.

---

## 10. API Endpoints

| Método | Ruta | Permiso | Request | Response |
|---|---|---|---|---|
| GET | `/api/v1/analytics/cockpit` | `analytics.executive` | `from`, `to`, `clientId`, `zoneId` | `{"data": CockpitResponse}` |
| GET | `/api/v1/analytics/modules/{module}` | `analytics.view` | `from`, `to`, `clientId`, `zoneId`, `siteId` | `{"data": ModuleDashboardResponse}` |
| GET | `/api/v1/analytics/trends` | `analytics.view` | `metric`, `from`, `to`, `dimension`, `dimensionId` | `{"data": TrendResponse}` |
| GET | `/api/v1/analytics/data-quality` | `analytics.view` | `clientId`, `zoneId` | `{"data": DataQualityResponse}` |
| GET | `/api/v1/analytics/kpis` | `analytics.view` | — | `{"data": [...]}` |
| GET | `/api/v1/analytics/reports` | `analytics.view` | — | `{"data": [...]}` |
| POST | `/api/v1/analytics/reports/{key}/exports` | `analytics.export` | `{format, filters}` | `201 {data: ExportRunResponse}` |
| GET | `/api/v1/analytics/exports/{runId}/download` | `analytics.export` | — | Archivo XLSX/CSV/PDF; crea `analytics_export_download` antes del stream |
| GET | `/api/v1/analytics/imports` | `analytics.import` | — | `{"data": [...]}` |
| GET | `/api/v1/analytics/imports/{key}/template` | `analytics.import` | — | Archivo XLSX/CSV |
| POST | `/api/v1/analytics/imports/{key}/validate` | `analytics.import` | `multipart/form-data: file` | `{"data": ImportRunResponse}` |
| POST | `/api/v1/analytics/imports/{key}/commit` | `analytics.import` (+ `analytics.import.partial` si `allowPartial=true`) | `runId`, `idempotencyKey`, `allowPartial` | `{"data": ImportRunResponse}`; `202` si >500 filas |
| GET | `/api/v1/analytics/imports/{runId}` | `analytics.import` | — | `{"data": ImportRunResponse}` |
| GET | `/api/v1/analytics/exports/{runId}` | `analytics.export` | — | `{"data": ExportRunResponse}` |

Módulos válidos para `{module}`: `support`, `field`, `inventory`, `finance`, `clients`, `lab`, `warehouse`.

---

## 11. Console Commands

| Comando | Propósito | Caller |
|---|---|---|
| `analytics:build-daily-snapshot` | Construir/actualizar snapshots del día anterior para tendencias | Cron 00:10 |
| `analytics:prune-runs` | Purgar runs/errores y archivos de export vencidos vía `ExportFileStorageInterface::delete()` | Cron mensual |
| `analytics:seed-permissions` | Sembrar/actualizar permisos y asignación a roles | Deploy / manual |

Retención: `analytics_export_run`, `analytics_export_download` y `analytics_import_run` 12 meses; `analytics_import_error` 12 meses; archivos temporales 24 horas.

---

## 12. Preguntas abiertas / pendientes

| # | Pregunta / pendiente | Decisión v1 | Estado |
|---|---|---|---|
| 1 | ¿UI del cockpit en Expo o spec de frontend separado? | Frontend separado (ADR-012/spec 020; web y Expo). Este spec solo contrato API. | resuelta |
| 2 | ¿SLA en horas calendario o horario laboral? | Calendario por defecto; contrato puede definir horario laboral y el ticket nace con `slaDeadlineAt` ya calculado. Analytics no recalcula SLA. | resuelta |
| 3 | ¿MTTR desde creación o asignación? | Desde `createdAt` hasta cierre. | resuelta |
| 4 | ¿PDF ejecutivo con marca ACMS y qué período? | Logo ACMS configurable (`ANALYTICS_PDF_LOGO_PATH`), período y filtros visibles, fecha de generación; sin plantillas por cliente en v1. | resuelta |
| 5 | ¿Todo-o-nada por defecto? | Sí; modo parcial exige `analytics.import.partial` y `allowPartial=true`. | resuelta |
| 6 | ¿Roles con `analytics.executive`? | `admin`, `super_admin`, `coordinador`, `financiero`; `analytics.view` para supervisores/analistas; export/import por asignación explícita. | resuelta |
| 7 | ¿Worker async de importación? | `ProcessImportMessage` + `ProcessImportMessageHandler` en `async_events`; estado por `GET /imports/{runId}`. | resuelta |
| 8 | ¿Vigencia de validación de import? | 24 h y mismo SHA-256; vencido o alterado exige nuevo dry-run. | resuelta |
| 9 | ¿Retención de runs? | 12 meses; archivos temporales 24 h. | resuelta |
| 10 | ¿Cache de KPIs? | 30 s por combinación de filtros + scope; invalidación por TTL, no por evento. | resuelta |
| 11 | ¿Dónde se audita la descarga de un export? | Tabla append-only `analytics_export_download`; el run no se muta. | resuelta |
| 12 | ¿Cómo se despachan los 11 importadores? | `ImportPortRegistry` resuelve un `ImportPortInterface` por key; stock se enruta a 018. | resuelta |

---

## 13. Catálogo inicial de KPIs

Toda definición incluye: ID, nombre, fórmula, fuente, dimensiones, filtros y versión.

### Operación

| ID | KPI | Definición | Fuente |
|---|---|---|---|
| KPI-01 | Tickets abiertos | Tickets en estados no terminales al cierre del período | Support |
| KPI-02 | Tickets creados | Tickets creados en el período | Support |
| KPI-03 | Tickets cerrados | Tickets cerrados/resueltos en el período | Support |
| KPI-04 | Backlog | Tickets abiertos con antigüedad mayor a 24 h | Support |
| KPI-05 | Cumplimiento SLA | Tickets cerrados dentro de SLA / tickets cerrados con SLA | Support |
| KPI-06 | SLA vencido | Tickets activos con `slaDeadlineAt` anterior a ahora | Support |
| KPI-07 | MTTR | Promedio de horas entre creación y cierre de tickets cerrados | Support |
| KPI-08 | Reaperturas | Tickets reabiertos en el período / tickets cerrados | Support |
| KPI-09 | Tickets por estado | Distribución por estado al cierre del período | Support |
| KPI-10 | Tickets por tipo de servicio | Distribución por `serviceType` | Support |

### Campo

| ID | KPI | Definición | Fuente |
|---|---|---|---|
| KPI-11 | Técnicos activos | Empleados con perfil técnico y estado activo | Organization |
| KPI-12 | Tickets asignados | Tickets activos con técnico asignado | Support |
| KPI-13 | Tasa de cierre por técnico | Tickets cerrados por técnico / asignados en el período | Support |
| KPI-14 | Asignaciones cross-zone | Tickets asignados fuera de la zona del sitio | Support |
| KPI-15 | Cobertura de agenda | Días con al menos un ticket asignado / días laborables | Support |

### Inventario

| ID | KPI | Definición | Fuente |
|---|---|---|---|
| KPI-16 | Valor de stock | Suma de cantidad disponible × costo unitario | Inventory |
| KPI-17 | Alertas de stock | Productos por debajo del umbral en alguna ubicación | Inventory |
| KPI-18 | Pendientes de revisión | Stock no serializado en `PENDING_REVIEW` | Inventory |
| KPI-19 | Reparaciones en curso | Reparaciones en estados no terminales | Inventory |
| KPI-20 | Partes consumidas | Unidades consumidas en reparaciones del período | Inventory |
| KPI-21 | Movimientos | Movimientos de stock del período por tipo | Inventory |

### Financiero

| ID | KPI | Definición | Fuente |
|---|---|---|---|
| KPI-22 | Gastos del mes | Suma de gastos aprobados del período | Expense |
| KPI-23 | Gastos pendientes | Gastos en aprobación al cierre del período | Expense |
| KPI-24 | Anticipos vigentes | Saldo pendiente de liquidar | Expense |
| KPI-25 | Anticipos vencidos | Anticipos con fecha de liquidación vencida | Expense |

### Clientes y activos

| ID | KPI | Definición | Fuente |
|---|---|---|---|
| KPI-26 | Clientes activos | Clientes en estado activo | Client |
| KPI-27 | Sitios activos | Sitios en estado activo | Client |
| KPI-28 | Terminales desplegadas | Terminales con asignación vigente | Client |
| KPI-29 | Terminales sin asignación | Terminales activas sin asignación vigente | Client |
| KPI-30 | Contratos por vencer | Contratos que vencen en 30/60/90 días | Client |

### Calidad de datos

| ID | KPI | Definición | Fuente |
|---|---|---|---|
| KPI-31 | Sitios sin zona | Sitios activos sin `serviceZoneId` | Client |
| KPI-32 | Clientes sin contacto | Clientes activos sin contacto activo | Client |
| KPI-33 | Tickets sin SLA | Tickets abiertos sin `slaDeadlineAt` | Support |
| KPI-34 | Empleados sin usuario | Empleados activos sin `userId` | Organization/Identity |
| KPI-35 | Terminales sin modelo | Terminales activas sin modelo asociado | Client |

---

## 14. Matriz de cobertura de export/import

### Reportes existentes (14)

| Key propuesta | Reporte | BC | Formatos v1 |
|---|---|---|---|
| `contracts_expiring` | Contratos por vencer | Client | xlsx, csv, pdf |
| `terminals_by_client` | Terminales por cliente | Client | xlsx, csv, pdf |
| `advances` | Anticipos | Expense | xlsx, csv, pdf |
| `expenses` | Gastos | Expense | xlsx, csv, pdf |
| `security_events` | Eventos de seguridad | Identity | xlsx, csv |
| `stock_movements` | Movimientos de stock | Inventory | xlsx, csv, pdf |
| `physical_count` | Conteo físico | Inventory | xlsx, csv, pdf |
| `resignation_return` | Devolución por renuncia | Inventory | xlsx, csv, pdf |
| `valued_inventory` | Inventario valorizado | Inventory | xlsx, csv, pdf |
| `active_personnel` | Personal activo | Organization | xlsx, csv, pdf |
| `overtime` | Horas extra | Organization | xlsx, csv, pdf |
| `scheduled_vacations` | Vacaciones programadas | Organization | xlsx, csv, pdf |
| `technician_performance` | Desempeño por técnico | Support | xlsx, csv, pdf |
| `tickets_by_client` | Tickets por cliente | Support | xlsx, csv, pdf |

### Importadores existentes (11)

| Key propuesta | Importador | BC | Dry-run v1 |
|---|---|---|---|
| `clients` | Clientes | Client | sí |
| `model_parts` | Partes por modelo | Client | sí |
| `terminal_models` | Modelos de terminal | Client | sí |
| `terminals` | Terminales | Client | sí |
| `operating_expenses` | Gastos operativos | Expense | sí |
| `users` | Usuarios | Identity | sí |
| `nonserialized_stock` | Stock no serializado (routing obligatorio a `Entry` opening de 018) | Inventory | sí |
| `products` | Productos | Inventory | sí |
| `purchase_orders` | Órdenes de compra | Inventory | sí |
| `serialized_stock` | Stock serializado (routing obligatorio a `Entry` opening de 018) | Inventory | sí |
| `employees` | Empleados | Organization | sí |

> La Matriz de Cobertura es contractual: un reporte o importador nuevo no se considera terminado hasta registrarse aquí y en el catálogo. `nonserialized_stock` y `serialized_stock` se mantienen como keys de compatibilidad, pero el commit se enruta obligatoriamente a `ImportStockOpeningCommand` de 018 (`Entry` con `sourceType=opening`); el centro no escribe `serialized_stock` ni `nonserialized_stock` directamente. El CLI `migration:stock-opening` es solo un adaptador del mismo command; 019 no invoca CLI ni crea una ruta de migración.

---

## 15. Fases de implementación

| Fase | Alcance | Salida verificable |
|---|---|---|
| 1 | ADR-018, tablas `analytics_*`, catálogo de KPIs, permisos, cache, esqueleto del módulo | Migración + catálogo + tests de definiciones |
| 2 | Cockpit API + export XLSX/CSV/PDF del cockpit + auditoría de descarga | CA-01 a CA-07, CA-16 |
| 3 | Dashboards por módulo, tendencias y snapshots diarios | CA-05, CA-13, CA-15 |
| 4 | Centro de exportación con los 14 reportes | CA-06, CA-12 |
| 5 | Centro de importación con los 11 importadores, `ImportPortRegistry`, dry-run, errores e idempotencia | CA-08 a CA-12, CA-17 |
| 6 | UI cockpit en Expo (depende del shell front) | Pantalla web/móvil del cockpit |
| 7 | Hardening: performance, retención, auditoría, OpenAPI | CA-13, CA-14, gates verdes |

---

## 16. Riesgos

| Riesgo | Mitigación |
|---|---|
| Consultas cross-BC lentas | Índices compuestos, cache 30 s, snapshots diarios y dataset de performance en CI. |
| Duplicar lógica de reportes/imports | Adaptadores sobre `ReportGeneratorInterface` y Commands existentes; no reimplementar reglas. |
| Scoping incompleto en `client_portal` | Tests de aislamiento por cliente antes de habilitar el portal; bloqueo de release si falla. |
| Datos incompletos al go-live | KPIs de calidad de datos visibles desde el día uno; no ocultar faltantes. |
| Crecimiento de snapshots | Solo dimensiones total/cliente/zona; retención y agregación mensual después de 24 meses. |
| UI Expo no disponible | API + export PDF/XLSX entregan valor primero; UI en fase 6. |

---

## 17. Definition of Done

- Módulo `Analytics` (solo lectura) con tablas `analytics_*`, migraciones, mappings y custom types para enums persistidos.
- Catálogo `KpiCatalog` versionado con los 35 KPIs de §13; endpoint de catálogo cubre el 100%.
- Cockpit, dashboards por módulo, tendencias y calidad de datos con cache de 30 s y scoping por rol/cliente/zona.
- Snapshots diarios idempotentes (`analytics:build-daily-snapshot`) y retención (`analytics:prune-runs`).
- Export center con los 14 reportes, XLSX/CSV/PDF, auditoría SHA-256 de generación y descarga (`analytics_export_run` + `analytics_export_download`) y enmascarado de datos sensibles.
- Import center con los 11 importadores, `ImportPortRegistry` con un adapter por key, plantillas, dry-run, errores por fila, idempotencia, todo-o-nada y worker async >500 filas; stock enrutado a 018 (`ImportStockOpeningCommand`).
- Permisos `analytics.executive`, `analytics.view`, `analytics.export`, `analytics.import`, `analytics.import.partial` sembrados y asignados; `analytics:seed-permissions` idempotente.
- Endpoints `/api/v1/analytics/*` en OpenAPI 3.1; `401/403/404/409/422/500` con envelope.
- Tests de autorización por cliente/rol, performance p95 <2 s (cockpit) y export 10k <10 s.
- Sin templates Twig, controllers Stimulus ni pantallas nuevas; UI en 020.
- `composer check` verde y `php bin/spec-check.php` sin errores.
- Retención, hash/vigencia 24 h y política de importación verificadas en tests.
