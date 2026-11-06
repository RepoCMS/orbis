# Feature Specification: Support (Ticketing & Field Service)

**Spec path**: `specs/003-support/spec.md`
**Created**: 2026-06-17
**Updated**: 2026-10-27
**Status**: implemented (base ticket lifecycle; clasificación/revisión/facturación/checklist/mejoras target)
**Owner**: Negocio ACMS

> **Nota de alcance (2026-10-27):** la base implementada es el ciclo operativo actual (`CREATED` → `ASSIGNED` → `IN_TRANSIT_OUT` → `WAITING` → `IN_ASSISTANCE` → `IN_TRANSIT_BACK` → `PENDING_CLOSURE` → `CLOSED`/`CANCELLED`, con `Ticket.serviceType` y `Ticket.slaDeadlineAt`). Las reglas SU‑07..SU‑13 y SU‑17..SU‑19, `ReviewStatus`, facturación, snapshots/ciclos SLA, checklist y mejoras describen el **target** y todavía no existen. Ver §12.

---

## 1. Descripción General

El Bounded Context **Support** gestiona el ciclo de vida de tickets de servicio técnico de campo: creación, asignación, atención, revisión, cierre, reapertura, hallazgos, repuestos, evidencias, SLA y clasificación de facturación.

Este spec se actualiza para corregir cuatro problemas de diseño detectados en la referencia operativa CMS-control-suite:

1. **Tipo de servicio mezclado con facturación.** “Facturable” no es un tipo de servicio; es una decisión de cobertura/cobro.
2. **Clasificación de problema reducida a hardware/software/equipo completo.** Son dimensiones distintas: dominio, alcance, severidad y causa.
3. **Hallazgos por módulo sin granularidad.** Se necesita registrar módulo, componente, código de error, acción, parte saliente/entrante y evidencia por hallazgo.
4. **Cierre y reapertura inconsistentes.** El cierre debe depender de la revisión/aprobación del coordinador, no de la llegada a base; la reapertura debe devolver el ticket a un estado editable.

**No-alcance:** facturación electrónica, contabilidad, valoración de inventario, nómina y liquidación contable. Este spec define la **clasificación** y los datos que esos procesos consumirán; no implementa el motor de facturación.

---

## 2. Decisiones cerradas (2026-10-22)

| # | Decisión |
|---|----------|
| D-01 | El ticket nace `CREATED` y se asigna después. La UI puede asignar en el mismo formulario. |
| D-02 | La creación se gobierna por `ticket.create`; el perfil base `technician` **no** incluye ese permiso. |
| D-03 | Existe un rol `coordinator` en Identity con permisos explícitos (`ticket.approve`, `ticket.reopen`, `ticket.cancel`, `ticket.reassign`, `ticket.reschedule`). |
| D-04 | El cierre es por aprobación del coordinador. La llegada a base es un dato logístico opcional, no un requisito. |
| D-05 | La reapertura devuelve el ticket a un estado editable, conserva historial y exige nueva aprobación. |
| D-06 | Solo el técnico `in_charge` edita la atención; los acompañantes solo leen; el coordinador aprueba/reabre, no edita. |
| D-07 | La evidencia exigida es obligatoria **antes** de enviar a revisión, según tipo de servicio/incidencia. |
| D-08 | Support no modela viáticos. El ticket solo aporta `ticketIds[]` como referencia opcional de costeo; el ciclo del viático pertenece a Expense y se revisará por separado. |
| D-09 | El SLA sale del contrato por cliente + zona + criticidad; el ticket copia la política al crearse y el reloj corre desde la creación/reporte. |
| D-10 | La criticidad/VIP vive en la identidad lógica del ATM, con default del contrato. |
| D-11 | La identidad lógica se extiende en `TerminalAssignment`; `Site` queda como ubicación física. `Site.terminalId` es legacy y se elimina en la migración de identidad lógica. |
| D-12 | La garantía inicia en activación; si no existe, en instalación. Fin según contrato/orden de compra y notificación previa. |
| D-13 | Visibilidad: el técnico ve solo tickets que creó o donde está asignado; el coordinador ve su ámbito; admin ve todo. |
| D-14 | El tipo de servicio se separa en `requestedServiceType` (planificado) y `executedServiceType` (ejecutado). El técnico registra el ejecutado; el coordinador lo confirma al aprobar. Si difieren, motivo obligatorio. |
| D-15 | El checklist es configurable por servicio, modelo/familia de ATM y cliente/contrato; se versiona y se copia al ticket. No se codifican campos fijos por cliente. |
| D-16 | Las validaciones extras (voltajes, mejoras, pruebas) son items del checklist con reglas de rango/obligatoriedad, no campos globales del ticket. |
| D-17 | Las mejoras se gestionan por catálogo + campaña + estado por terminal (`TerminalImprovement`); el checklist marca la aplicación y deja evidencia. |

---

## 3. Business Rules

| # | Regla | Criterio de aceptación |
|---|-------|------------------------|
| SU-01 | **Ciclo de vida** | El ticket tiene estados operativos y un estado de revisión separado. `CLOSED` y `CANCELLED` son terminales. Cancelable desde cualquier estado no terminal. |
| SU-02 | **Asignación** | Debe existir exactamente un técnico `in_charge` cuando el ticket está asignado. Reasignar solo desde `CREATED` o `ASSIGNED`. |
| SU-03 | **Jerarquía** | Un ticket puede tener tickets hijos y un ticket padre; no se permiten ciclos. |
| SU-04 | **Creación** | Solo usuarios con `ticket.create`. El perfil base `technician` no lo tiene; una excepción debe ser auditada. |
| SU-05 | **Visibilidad** | Técnico: tickets que creó o donde está asignado. Coordinador: su ámbito. Admin: todos. Aplica web y API. |
| SU-06 | **Edición** | Solo el `in_charge` edita tiempos, diagnóstico, hallazgos, repuestos y evidencia. Acompañantes solo lectura. El coordinador aprueba/reabre. |
| SU-07 | **Revisión** | El técnico envía a revisión cuando la atención terminó y la evidencia exigida está completa. El coordinador aprueba o devuelve con cambios. |
| SU-08 | **Cierre** | Solo se cierra desde `PENDING_CLOSURE` con revisión `PENDING_REVIEW`, aprobación del coordinador y CAT registrado. El CAT se exige para todos los servicios excepto `remote_support`. No se exige llegada a base. |
| SU-09 | **Reapertura** | Se permite desde `PENDING_CLOSURE` o `CLOSED`. El ticket vuelve a `REOPENED`, editable, conserva historial y exige nueva aprobación. La reapertura genera un nuevo ciclo de SLA; no borra el ciclo original. |
| SU-10 | **SLA** | La política sale del contrato por cliente + zona + criticidad. El ticket guarda snapshot y ciclos de respuesta/resolución. El reloj corre desde `reportedAt`. Reprogramar no resetea el SLA; registra excepción. Reabrir agrega un ciclo nuevo y conserva los anteriores. |
| SU-11 | **Criticidad** | La criticidad (`vip`, `critical`, `standard`, `low`) vive en `TerminalAssignment`; si falta, hereda la del contrato/cliente. |
| SU-12 | **Tipo de servicio** | Se separan `requestedServiceType` (al crear) y `executedServiceType` (al ejecutar). El técnico `in_charge` registra el ejecutado; el coordinador lo confirma al aprobar. Si difieren, motivo obligatorio y auditoría. Ninguno incluye “facturable” ni categoría de cobro. |
| SU-13 | **Clasificación del problema** | Se compone de dominio (`hardware`, `software`, `communication`, `infrastructure`, `consumable`, `operator`, `environment`, `vandalism`, `security`, `unknown`), alcance (`component`, `module`, `subsystem`, `complete_atm`, `site`, `network`, `application`), severidad y causa. No se reduce a hardware/software/equipo completo. |
| SU-14 | **Hallazgos por módulo** | Cada hallazgo se registra por módulo/componente del árbol ATM. Un ticket puede tener varios hallazgos. Cada hallazgo incluye código de error, tipo de hallazgo, acción, notas y evidencia propia. |
| SU-15 | **Cambio de partes** | Cada cambio registra parte saliente y entrante (código, serial si aplica), cantidad, motivo, evidencia y vínculo al hallazgo. `isIncoming` solo no alcanza para reconstruir el cambio. |
| SU-16 | **Evidencia** | La evidencia se asocia a ticket, hallazgo por módulo, cambio de parte y decisión de facturación. Es obligatoria antes de enviar a revisión según la matriz mínima de §4.8. |
| SU-17 | **Facturación separada** | La clasificación de facturación es independiente del tipo de servicio y del problema: cobertura (`covered`, `not_covered`, `pending_assessment`, `not_applicable`), motivos múltiples, base de cobro y estado. |
| SU-18 | **Decisión de facturación** | El técnico puede marcar candidatos y motivos. La decisión final la define el coordinador a nivel de ticket; Finance solo revisa/consulta, no aprueba, rechaza ni valida. La decisión requiere motivo y evidencia cuando aplique. |
| SU-19 | **Motivos de cobro** | Se permiten varios motivos simultáneos: fuera de garantía, fuera de alcance, repuesto no contemplado, tiempo de espera excedido, llamada en falso, mal uso, agente ambiental, vandalismo, infraestructura, proyecto, visita adicional, fuera de horario, otro. |
| SU-20 | **Auditoría** | Toda transición, cambio de clasificación, hallazgo, parte, evidencia y decisión de facturación se registra en `TicketAuditLog`. |
| SU-21 | **Portal de cliente** | El cliente solo ve sus tickets y la información marcada como visible; nunca ve datos internos de facturación salvo que se publiquen explícitamente. |
| SU-22 | **Garantía** | Support consulta la garantía del ATM en Client BC; no la duplica. Un ticket cubierto por garantía no debería clasificarse como cobrable sin motivo explícito. |
| SU-23 | **CAT obligatorio** | Todo ticket aprobado debe tener `catCode` válido, excepto `executedServiceType=remote_support`. Si el servicio cambia de remoto a campo, el CAT pasa a ser obligatorio. |
| SU-24 | **Checklist configurable** | El checklist se define por `serviceType` + modelo/familia + cliente/contrato, con secciones e items versionados. Al iniciar el ticket se copia la versión aplicable; cambios posteriores no alteran tickets cerrados. |
| SU-25 | **Validaciones como items** | Voltajes, pruebas, mejoras y observaciones se modelan como items con tipo, unidad, rango, obligatoriedad, evidencia y resultado (`pass`, `fail`, `na`). Un item bloqueante impide aprobar; un warning solo alerta. |
| SU-26 | **Mejoras por terminal** | Cada mejora tiene catálogo y campaña. `TerminalImprovement` registra si el ATM la tiene (`pending`, `applied`, `not_applicable`, `verified`), con fecha, técnico, ticket y evidencia. |
| SU-27 | **Imágenes de catálogo** | Modelo, módulo y parte pueden tener imagen/thumbnail con fuente y licencia. Se almacenan localmente o en object storage; no se hace hotlink a e-partner. |
| SU-28 | **Checklist obligatorio** | Para servicios que lo exijan (al menos `preventive`), no se puede `SubmitForReview` sin checklist completo, evidencia mínima y firma del técnico; la firma del cliente es opcional/configurable. |
| SU-29 | **Cobertura cruzada por zona** | El ticket guarda snapshot de `siteId`, `serviceZoneId` y `cityId` al crear. La asignación guarda `homeZoneId` del técnico al asignar y marca `crossZone` si `serviceZoneId != homeZoneId`; no se recalcula si la zona del técnico o del sitio cambia después. |
| SU-30 | **Cobertura para capacidad** | La cobertura cruzada se reporta por zona/cliente/técnico/periodo con horas de viaje, SLA y utilización. No se usa sola para decidir contratación: se combina con demanda no cubierta, capacidad disponible y tiempos de traslado. |

---

## 4. Taxonomía de clasificación

### 4.1 Tres dimensiones independientes

| Dimensión | Responde | Ejemplo |
|---|---|---|
| **Tipo de servicio** | ¿Qué se hizo? | Correctivo, preventivo, instalación, activación, visita, proyecto. |
| **Clasificación del problema** | ¿Qué se encontró y dónde? | Hardware en módulo BRM/BMU, error 77877, severidad alta. |
| **Clasificación de facturación** | ¿Quién paga y por qué? | No cubierto por contrato, repuesto no contemplado + tiempo de espera excedido. |

> Regla: “Facturable” **no** es un tipo de servicio. “Equipo completo” **no** es un tipo de problema; es un alcance. “Hardware/Software” **no** es suficiente para clasificar un ticket.

### 4.2 Tipo de servicio (`ServiceType`)

Valores objetivo:

| Valor | Descripción |
|---|---|
| `pre_staging` | Prealistamiento del ATM |
| `installation` | Instalación |
| `deinstallation` | Desinstalación |
| `activation` | Activación |
| `deactivation` | Desactivación |
| `corrective` | Mantenimiento correctivo |
| `preventive` | Mantenimiento preventivo |
| `visit` | Visita técnica / inspección |
| `remote_support` | Asistencia remota |
| `project` | Proyecto específico |
| `other` | Otro, requiere detalle |

El tipo planificado (`requestedServiceType`) lo registra quien crea el ticket. El técnico `in_charge` registra el ejecutado (`executedServiceType`) al cerrar la atención. El coordinador confirma ambos al aprobar; si difieren, exige motivo.

Cambios respecto al enum actual:

- `mantenimiento` se separa en `preventive` (y `corrective` ya existe).
- Se agregan `remote_support`, `project` y `other`.
- No se agrega `facturable` ni ninguna categoría de cobro.

### 4.3 Clasificación del problema

**Dominio del problema (`ProblemDomain`)**

| Valor | Cuándo usarlo |
|---|---|
| `hardware` | Falla física de componente, módulo o parte. |
| `software` | Aplicativo, firmware, configuración, imagen, logs. |
| `communication` | Red, conectividad, IP, enlace con host. |
| `infrastructure` | Energía, anclaje, gabinete, obra civil, climatización. |
| `consumable` | Papel, tinta, cassette, elemento consumible. |
| `operator` | Error de operación del cajero o del cliente. |
| `environment` | Polvo, humedad, temperatura, agente ambiental. |
| `vandalism` | Daño intencional. |
| `security` | Compromiso de seguridad, acceso no autorizado. |
| `unknown` | No determinado. |

**Alcance afectado (`AffectedScope`)**

| Valor | Cuándo usarlo |
|---|---|
| `component` | Una parte puntual (ej. lector de tarjetas). |
| `module` | Un módulo del árbol ATM (ej. BRM > BMU). |
| `subsystem` | Varios módulos relacionados (ej. dispensador completo). |
| `complete_atm` | El ATM completo no opera. |
| `site` | El sitio/ubicación (energía, infraestructura, acceso). |
| `network` | Enlace o red del sitio. |
| `application` | Aplicativo central/host. |

**Severidad (`Severity`)**

`critical` (ATM fuera de servicio), `high` (operación degradada), `medium` (falla parcial), `low` (cosmético/mejora), `informational` (sin impacto).

**Causa (`ProblemCause`)**

`wear`, `physical_damage`, `foreign_object`, `electrical`, `configuration`, `software_bug`, `network`, `operator_error`, `customer_misuse`, `environmental`, `vandalism`, `unknown`.

**Reportado vs diagnosticado**

- `TicketReportedIssue`: lo que reportó el cliente (síntoma, módulo/dispositivo reportado, código de error reportado, canal, fecha).
- `TicketFinding`: diagnóstico del técnico (resumen, solución, batería OK, CAT, documento físico, registrado por).
- `TicketModuleFinding`: hallazgo granular por módulo/componente.

El `primaryProblemDomain` del ticket puede derivarse de los hallazgos o confirmarse por el coordinador; no reemplaza el detalle por módulo. Si hay dominios distintos, se usa `mixed` solo como valor de reporte, no como sustituto del detalle.

### 4.4 Hallazgo por módulo (`TicketModuleFinding`)

| Campo | Tipo | Obligatorio | Descripción |
|---|---|---|---|
| `id` | ULID | Sí | Identificador |
| `ticketId` | ULID | Sí | Ticket |
| `moduleNodeId` | ?ULID | Condicional | Nodo del árbol ATM; obligatorio si no hay `bomLineId` |
| `bomLineId` | ?ULID | No | Línea de BOM de Inventory (spec 015); autocompleta módulo/posición/parte |
| `modulePath` | `ModulePathValueObject` | Sí | Ruta del árbol ATM, ej. `CDM > CST` |
| `componentName` | ?string | No | Componente snapshot, ej. `CST1`; se deriva del nodo/BOM |
| `positionCode` | ?string | No | Código visible de posición, ej. `CST1`, `CDM` |
| `affectedPartProductId` | ?ULID | No | Producto/parte afectada (Inventory) |
| `affectedPartInstanceId` | ?ULID | No | Parte/serial afectado si aplica |
| `partNumberSnapshot` | ?string | No | Código de parte al momento del hallazgo |
| `partSerialSnapshot` | ?string | No | Serial al momento del hallazgo |
| `problemDomain` | `ProblemDomain` | Sí | Dominio |
| `affectedScope` | `AffectedScope` | Sí | Alcance |
| `severity` | `Severity` | Sí | Severidad |
| `cause` | `ProblemCause` | Sí | Causa |
| `symptomCode` | ?string | No | Código de síntoma/falla de catálogo o manual |
| `symptom` | ?string | Condicional | Texto libre solo si no hay `symptomCode` |
| `errorCode` | ?string | No | Código de error, ej. `77877`, `AAA` |
| `findingType` | `FindingType` | Sí | Resultado del hallazgo |
| `actionTaken` | `ActionTaken` | Sí | Acción ejecutada |
| `notes` | ?string | No | Notas adicionales |
| `evidence[]` | `FindingEvidence[]` | Condicional | Evidencia del hallazgo |
| `partChanges[]` | `TicketPartChange[]` | Condicional | Partes salientes/entrantes |
| `registeredBy` | string | Sí | Técnico |
| `registeredAt` | datetime | Sí | Fecha/hora |

**`FindingType` objetivo**

`ok`, `faulty`, `replaced`, `repaired_without_part`, `cleaned`, `adjusted`, `configured`, `pending`, `not_applicable`.

**`ActionTaken` objetivo**

`none`, `diagnosis`, `replaced`, `repaired`, `cleaned`, `adjusted`, `configured`, `software_update`, `reboot`, `reset`, `installed`, `removed`, `other`.

**Selección estructurada (sin texto libre obligatorio)**

1. El técnico elige modelo → módulo/posición (`CDM > CST1`) desde el árbol.
2. El sistema resuelve el BOM de Inventory y muestra las partes de esa posición.
3. Al elegir la parte afectada se autocompletan `bomLineId`, `modulePath`, `componentName`, `positionCode`, `affectedPartProductId`, `partNumberSnapshot` y `partSerialSnapshot` (si aplica).
4. `symptomCode` se elige de catálogo/manual; `symptom` y `notes` quedan opcionales.
5. Si no hay BOM, se permite fallback a `moduleNodeId` + texto, marcado como `unmapped`.

**Ejemplo:** CDM → `CST1` → parte `S7310000649` → `symptomCode=CST1_INOPERATIVE` → `findingType=faulty` → `actionTaken=replaced`. Sin escribir párrafos.

**Invariante:** todo hallazgo debe tener al menos `moduleNodeId` o `bomLineId`; `symptom` es obligatorio solo cuando no hay `symptomCode`.

### 4.5 Cambio de parte (`TicketPartChange`)

| Campo | Tipo | Descripción |
|---|---|---|
| `partOutInstanceId` | ?ULID | Parte/serial de Inventory que sale; null si no estaba registrada |
| `partOutRevisionId` | ?ULID | Revisión de part number que sale |
| `partOutCode` | ?string | Snapshot del código que sale |
| `partOutSerial` | ?string | Snapshot del serial que sale |
| `partOutUnknown` | bool | La parte saliente no estaba registrada; se documenta snapshot/motivo |
| `partOutSource` | ?string | `bom`, `manual`, `label`, `unknown` |
| `partInInstanceId` | ?ULID | Parte/serial de Inventory que entra |
| `partInRevisionId` | ?ULID | Revisión de part number que entra |
| `partInCode` | ?string | Snapshot del código que entra |
| `partInSerial` | ?string | Snapshot del serial que entra |
| `quantity` | int | Cantidad |
| `reason` | `PartChangeReason` | Desgaste, daño físico, mejora/proyecto, eléctrico, falla, otro |
| `evidence[]` | `FindingEvidence[]` | Fotos antes/después, seriales |
| `billableImpact` | `BillingImpact` | Candidato: `covered`, `not_covered`, `pending`, `not_applicable` |
| `billingReason` | ?`BillingReason` | Motivo candidato si impacta facturación |

Regla: no se puede registrar una parte entrante sin parte saliente cuando el reemplazo es 1:1; si la saliente no estaba registrada, se usa `partOutUnknown=true` + snapshot/motivo y **no se bloquea** el ticket. Si es consumo o instalación nueva, se documenta la excepción. `billableImpact` es una **propuesta** de la parte; la decisión final es `TicketBillingAssessment` a nivel de ticket.

> `partOutInstanceId`/`partInInstanceId` y sus revisiones son la fuente canónica de Inventory (spec 015). Los códigos/seriales son snapshot para mostrar; `RegisterPartChange` publica `TicketPartChanged` para que Inventory cierre/abra `PartInstallation`.

### 4.6 Clasificación de facturación (`TicketBillingAssessment`)

| Campo | Tipo | Descripción |
|---|---|---|
| `coverage` | `BillingCoverage` | `covered`, `not_covered`, `pending_assessment`, `not_applicable` |
| `reasons[]` | `BillingReason[]` | Uno o más motivos |
| `basis[]` | `BillingBasis[]` | Mano de obra, viaje, espera, repuestos, tarifa fija, fuera de horario, proyecto |
| `status` | `BillingStatus` | `not_assessed`, `pending`, `confirmed`, `rejected`, `invoiced` |
| `decidedBy` | ?string | Coordinador que confirma/rechaza |
| `decidedAt` | ?datetime | Fecha de decisión |
| `notes` | ?string | Justificación |
| `evidence[]` | `FindingEvidence[]` | Soporte de la decisión |
| `invoiceReference` | ?string | Referencia de facturación (futuro) |

**`BillingCoverage`**

`covered` (contrato/garantía), `not_covered` (cobrable), `pending_assessment` (por evaluar), `not_applicable` (interno/sin cobro).

**`BillingReason`**

`out_of_warranty`, `out_of_contract_scope`, `unplanned_part`, `waiting_time_exceeded`, `false_call`, `customer_misuse`, `operator_misuse`, `environmental_agent`, `vandalism`, `infrastructure`, `project`, `additional_visit`, `after_hours`, `other`.

**`BillingBasis`**

`labor`, `travel`, `waiting_time`, `parts`, `fixed_fee`, `after_hours`, `project`.

**`BillingStatus`**

`not_assessed`, `pending`, `confirmed`, `rejected`, `invoiced`.

### 4.7 Ejemplos de clasificación

| Caso | Tipo de servicio | Problema | Hallazgo | Facturación |
|---|---|---|---|---|
| BRM/BMU error 77877, parte A reemplazada por B, evidencia antes/después | `corrective` | `hardware`, `module`, `high`, `wear` | `replaced`; acción `replaced`; `partOutCode=A`, `partInCode=B`; evidencia | `covered` si está en garantía/contrato; si la parte no está contemplada, `not_covered` + `unplanned_part` |
| Lector de tarjetas con atasco, error AAA, sin cambio de parte, evidencia | `corrective` | `hardware`, `component`, `medium`, `foreign_object`/`wear` | `repaired_without_part`; acción `cleaned`/`adjusted`; sin parte; evidencia | `covered` si es mantenimiento normal; `false_call` solo si no había falla real |
| Correctivo que se cobra porque se excedió el tiempo de espera | `corrective` | según hallazgo | según hallazgo | `not_covered` + `waiting_time_exceeded`; base `waiting_time`; evidencia del tiempo |
| Correctivo con repuesto no contemplado en contrato | `corrective` | según hallazgo | `replaced`; parte no cubierta | `not_covered` + `unplanned_part`; base `parts` |
| Preventivo con actualización de aplicativo | `preventive` | `software`, `application`, `low` | `configured`; acción `software_update`; evidencia | `covered` por contrato de mantenimiento |
| ATM completo fuera de servicio | según servicio | dominio según causa; alcance `complete_atm`; severidad `critical` | uno o más hallazgos por módulo | según cobertura; no usar “equipo completo” como tipo de problema |

### 4.8 Matriz mínima de evidencia

La evidencia se exige **antes** de `SubmitForReview`. El coordinador puede pedir evidencia adicional, pero no puede aprobar sin la mínima.

| `executedServiceType` | Evidencia mínima | CAT |
|---|---|---|
| `corrective` | Foto antes/después del componente o módulo; código de error; serial de parte si hubo cambio | Obligatorio |
| `preventive` | Checklist antes/después; foto del ATM o módulo intervenido | Obligatorio |
| `installation` | Foto del sitio y del ATM instalado; serial/activo; checklist de instalación | Obligatorio |
| `deinstallation` | Foto del ATM retirado; serial/activo; acta de retiro | Obligatorio |
| `activation` | Evidencia de puesta en producción; serial/activo | Obligatorio |
| `deactivation` | Evidencia de desactivación; serial/activo | Obligatorio |
| `pre_staging` | Checklist pre/post; foto del ATM o componente | Obligatorio |
| `visit` | Foto del sitio/ATM; reporte de visita | Obligatorio |
| `project` | Entregable/checklist del proyecto; evidencia por hito | Obligatorio |
| `remote_support` | Log, captura o evidencia de sesión remota | No aplica |
| `other` | Detalle del trabajo y evidencia que justifique el cierre | Obligatorio |

Reglas:
- Si no hay evidencia aplicable, el coordinador debe registrar `not_applicable` con motivo; no se puede omitir en silencio.
- `remote_support` no exige CAT; si el servicio deriva a campo, el CAT pasa a obligatorio.
- La evidencia se vincula al ticket y, cuando corresponda, al hallazgo o cambio de parte.

### 4.9 Checklist de servicio (target)

**`ChecklistTemplate`**

| Campo | Tipo | Descripción |
|---|---|---|
| `id` | ULID | Identificador |
| `name` | string | Nombre visible |
| `serviceType` | `ServiceType` | Servicio al que aplica |
| `scopeType` | `ChecklistScopeType` | `global`, `client`, `contract` |
| `clientId` | ?ULID | Obligatorio si `scopeType=client/contract` |
| `contractId` | ?ULID | Opcional para contrato específico |
| `atmModelId` | ?ULID | Modelo exacto; null = familia/todos |
| `modelFamily` | ?string | Familia de modelo |
| `version` | int | Versión inmutable |
| `status` | `ChecklistTemplateStatus` | `draft`, `published`, `retired` |
| `effectiveFrom`, `effectiveTo` | datetime | Vigencia |
| `createdBy`, `publishedBy` | string | Auditoría |

**`ChecklistSection`**

| Campo | Tipo | Descripción |
|---|---|---|
| `id` | ULID | Identificador |
| `templateId` | ULID | Plantilla |
| `title` | string | Ej. `MICROCOMPUTADOR`, `DISPENSER > BMU` |
| `modulePath` | ?string | Ruta del árbol ATM (`BRM > BMU > BC`) |
| `order` | int | Orden |
| `showIf` | ?string | Condición declarativa (modelo/módulo/respuesta previa) |
| `notes` | ?string | Ayuda |

**`ChecklistItem`**

| Campo | Tipo | Descripción |
|---|---|---|
| `id` | ULID | Identificador |
| `sectionId` | ULID | Sección |
| `code` | string | Código estable, ej. `VOLTAGE_PHASE_NEUTRAL` |
| `label` | string | Texto visible |
| `inputType` | `ChecklistInputType` | `boolean`, `select`, `number`, `text`, `photo`, `signature` |
| `required` | bool | Obligatorio |
| `options` | ?string[] | Para `select` |
| `unit` | ?string | `V`, `mm`, etc. |
| `minValue`, `maxValue` | ?float | Rango esperado |
| `evidenceRequired` | bool | Exige foto/archivo |
| `blocking` | bool | `fail` impide aprobar |
| `naAllowed` | bool | Permite `na` con motivo |
| `improvementId` | ?ULID | Si el item aplica una mejora |
| `helpText` | ?string | Instrucción |
| `order` | int | Orden |

**`TicketChecklist`**

| Campo | Tipo | Descripción |
|---|---|---|
| `id` | ULID | Identificador |
| `ticketId` | ULID | Ticket |
| `templateId`, `templateVersion` | ULID/int | Snapshot de plantilla |
| `status` | `TicketChecklistStatus` | `pending`, `in_progress`, `completed` |
| `startedBy`, `startedAt` | string/datetime | Técnico |
| `completedBy`, `completedAt` | string/datetime | Técnico |
| `technicianSignaturePath` | ?string | Firma del técnico |
| `clientSignaturePath` | ?string | Firma del cliente (configurable) |
| `notes` | ?string | Observaciones |

**`TicketChecklistAnswer`**

| Campo | Tipo | Descripción |
|---|---|---|
| `id` | ULID | Identificador |
| `checklistId` | ULID | Checklist |
| `itemId` | ULID | Item |
| `valueBool`, `valueNumber`, `valueText`, `valueOption` | ?mixed | Según `inputType` |
| `unit` | ?string | Unidad copiada del item |
| `result` | `ChecklistResult` | `pass`, `fail`, `na` |
| `observation` | ?string | Obligatorio en `fail`/`na` |
| `evidenceIds` | ULID[] | Evidencia |
| `answeredBy`, `answeredAt` | string/datetime | Técnico |

**Reglas del checklist:**
- La plantilla se copia al iniciar el ticket; si cambia después, el ticket conserva la versión.
- `showIf` evita mostrar secciones que no aplican al modelo/módulo.
- `na` requiere motivo y solo si `naAllowed=true`.
- Un `fail` bloqueante impide `SubmitForReview`; un `fail` no bloqueante genera observación.
- No se edita el checklist después de `ApproveTicket`.
- El encabezado del checklist (fecha, técnico, IP, ATM ID, agencia, modelo, CAT, horas, versiones BCU/VDM) se autocompleta desde el ticket/asignación cuando exista.

### 4.10 Mejoras y campañas (target)

**`Improvement`**

| Campo | Tipo | Descripción |
|---|---|---|
| `id` | ULID | Identificador |
| `code` | string | Código único, ej. `SHUTTER_GUIDES_V2` |
| `name` | string | Nombre |
| `description` | ?string | Detalle |
| `atmModelId` | ?ULID | Modelo aplicable |
| `modelFamily` | ?string | Familia |
| `modulePath` | ?string | Módulo afectado |
| `partCodes` | string[] | Partes involucradas |
| `active` | bool | Vigente |

**`ImprovementCampaign`**

| Campo | Tipo | Descripción |
|---|---|---|
| `id` | ULID | Identificador |
| `improvementId` | ULID | Mejora |
| `name` | string | Nombre de campaña |
| `clientId` | ?ULID | Cliente objetivo |
| `serviceZoneId` | ?string | Zona objetivo |
| `targetRule` | string | Modelo, rango de seriales, query o criterio |
| `startsAt`, `endsAt` | datetime | Vigencia |
| `status` | `ImprovementCampaignStatus` | `draft`, `active`, `closed` |
| `createdBy` | string | Auditoría |

**`TerminalImprovement`**

| Campo | Tipo | Descripción |
|---|---|---|
| `id` | ULID | Identificador |
| `terminalAssignmentId` | ULID | ATM (identidad lógica) |
| `improvementId` | ULID | Mejora |
| `campaignId` | ?ULID | Campaña |
| `status` | `TerminalImprovementStatus` | `pending`, `applied`, `not_applicable`, `verified` |
| `appliedAt`, `appliedBy` | ?datetime/string | Aplicación |
| `ticketId` | ?ULID | Ticket que la aplicó |
| `evidenceIds` | ULID[] | Evidencia |
| `verifiedBy`, `verifiedAt` | ?string/?datetime | Verificación |
| `notes` | ?string | Observaciones |

**Reglas de mejoras:**
- `TerminalImprovement` es único por `terminalAssignmentId + improvementId`.
- Una campaña selecciona terminales por cliente/zona/modelo/rango de seriales; no se cargan una por una.
- El checklist marca `applied` y adjunta evidencia; `verified` requiere revisión del coordinador.
- El reporte de cobertura muestra `applied / total objetivo` por campaña y por modelo.
- No se aplica una mejora a un terminal que ya la tiene; si hay duda, se marca `verified` o `not_applicable` con motivo.

### 4.11 Catálogo de modelos, partes e imágenes (target)

| Catálogo | Dueño | Campos de imagen |
|---|---|---|
| `TerminalModel` | Client (002) | `imagePath`, `thumbnailPath`, `imageSource`, `imageLicense`, `imageAttribution` |
| `ModelPart` | Client (002) | `imagePath`, `thumbnailPath`, `imageSource`, `imageLicense`, `imageAttribution` |
| `ModuleNode` | Support (013) | `imagePath`, `thumbnailPath`, `imageSource`, `imageLicense`, `imageAltText` |

**Reglas de imágenes:**
- Se guardan en almacenamiento local/object storage; **no hotlink** a e-partner.
- Cada imagen registra fuente (`e_partner`, `manual`, `own_photo`), licencia/autorización y texto alternativo.
- Si no hay imagen, se usa un placeholder por tipo (ATM, módulo, parte).
- La imagen es referencial; no reemplaza el `partNumber` ni el `modulePath`.
- La carga de imágenes es un proceso de catálogo, no parte del cierre del ticket.

---

## 5. Estado del ticket y revisión

### 5.1 `TicketStatus` (operativo)

`CREATED`, `ASSIGNED`, `IN_TRANSIT_OUT`, `WAITING`, `IN_ASSISTANCE`, `PAUSED`, `IN_TRANSIT_BACK`, `PENDING_CLOSURE`, `CLOSED`, `CANCELLED`, `REOPENED`.

`PENDING_CLOSURE` significa “trabajo terminado, pendiente de revisión/cierre”; no significa que ya está aprobado.

### 5.2 `ReviewStatus` (target, no implementado)

`NOT_SUBMITTED`, `PENDING_REVIEW`, `CHANGES_REQUESTED`, `APPROVED`.

> Hoy `Ticket` no tiene `reviewStatus`; el cierre se gobierna con `TicketStatus` y la aprobación del coordinador.

### 5.3 Transiciones

```text
CREATED -> ASSIGNED -> IN_TRANSIT_OUT -> WAITING -> IN_ASSISTANCE
                                              IN_ASSISTANCE <-> PAUSED
IN_ASSISTANCE -> PENDING_CLOSURE                    (target: envío directo a revisión)
IN_ASSISTANCE -> IN_TRANSIT_BACK -> PENDING_CLOSURE (implementado: regreso a base)
PENDING_CLOSURE -> CLOSED                            (aprobación)
PENDING_CLOSURE -> REOPENED                          (cambios solicitados)
CLOSED -> REOPENED                                   (reapertura)
REOPENED -> PENDING_CLOSURE                          (reenvío)
Cualquier estado no terminal -> CANCELLED
```

> Implementado: `completeAssistance()` fuerza `IN_TRANSIT_BACK`; solo `arriveAtBase()` llega a `PENDING_CLOSURE`. La transición directa es target.

| Acción | Desde | Hacia | ReviewStatus |
|---|---|---|---|
| `submitForReview` | `IN_ASSISTANCE`, `IN_TRANSIT_BACK` | `PENDING_CLOSURE` | `PENDING_REVIEW` |
| `approve` | `PENDING_CLOSURE` | `CLOSED` | `APPROVED` |
| `requestChanges` | `PENDING_CLOSURE` | `REOPENED` | `CHANGES_REQUESTED` |
| `reopen` | `CLOSED` | `REOPENED` | `CHANGES_REQUESTED` |
| `resubmit` | `REOPENED` | `PENDING_CLOSURE` | `PENDING_REVIEW` |
| `cancel` | Cualquier no terminal | `CANCELLED` | Sin cambio (se conserva en historial) |

Reglas:

- `arriveAtBase` no es requisito de cierre; solo registra el regreso si se usa tracking logístico.
- `approve` exige `PENDING_CLOSURE`, `ReviewStatus=PENDING_REVIEW`, finding/diagnóstico y CAT; el CAT no aplica si `executedServiceType=remote_support`.
- `requestChanges/reopen` exige motivo, deja el ticket editable y abre un nuevo ciclo de SLA sin borrar el anterior.
- `REOPENED` debe tener salida; no puede quedar como callejón sin salida.
- `CANCELLED` no se reabre; se crea ticket nuevo con referencia. La cancelación conserva el `ReviewStatus` previo en el historial; no lo sobrescribe con `NOT_SUBMITTED`.

---

## 6. Aggregates y entidades

### 6.1 Ticket (Aggregate Root)

| Campo | Tipo | Notas |
|---|---|---|
| `id` | `TicketIdValueObject` | ULID |
| `ticketNumber` | string | Único e inmutable |
| `clientId` | `ClientIdValueObject` | Client BC |
| `terminalAssignmentId` | `TerminalAssignmentIdValueObject` | Identidad lógica del ATM (no `terminalId`) |
| `siteId` | `SiteIdValueObject` | Snapshot del sitio al crear |
| `serviceZoneId` | `?string` | Snapshot de la zona del sitio (Organization BC) |
| `cityId` | `?string` | Snapshot de la ciudad del sitio (Location BC) |
| `requestedServiceType` | `ServiceType` | Servicio planificado al crear |
| `executedServiceType` | ?`ServiceType` | Servicio realmente ejecutado; lo registra el `in_charge` |
| `serviceTypeChangeReason` | ?string | Obligatorio si `executedServiceType` difiere del planificado |
| `serviceTypeConfirmedBy` | ?string | Coordinador que confirma el tipo ejecutado |
| `serviceTypeConfirmedAt` | ?datetime | Fecha de confirmación |
| `status` | `TicketStatus` | Estado operativo |
| `reviewStatus` | `ReviewStatus` | Estado de revisión |
| `reportedIssue` | `TicketReportedIssue` | Reporte del cliente |
| `finding` | `?TicketFinding` | Diagnóstico cabecera |
| `moduleFindings[]` | `TicketModuleFinding[]` | Hallazgos granulares |
| `billingAssessment` | `?TicketBillingAssessment` | Clasificación de facturación |
| `slaSnapshot` | `?TicketSlaSnapshot` | Política y snapshot inicial |
| `slaCycles[]` | `TicketSlaCycle[]` | Ciclos de SLA: inicial + reaperturas |
| `assignments[]` | `TicketAssignment[]` | Técnicos |
| `journeys[]` | `Journey[]` | Viajes |
| `pauses[]` | `TicketPause[]` | Pausas |
| `reschedules[]` | `TicketReschedule[]` | Reprogramaciones |
| `evidences[]` | `TicketEvidence[]` | Evidencia general |
| `createdBy` | `UserIdValueObject` | Identity BC |
| `scheduledAt` | ?datetime | Programación |
| `closedAt`, `cancelledAt`, `reopenedAt` | ?datetime | Timeline |
| `parentTicketId` | ?ULID | Jerarquía |

**Target (no existe hoy en `Ticket`):** `reviewStatus`, `requestedServiceType`/`executedServiceType`, `billingAssessment`, `slaSnapshot`, `slaCycles`. La entidad actual guarda un único `serviceType` y `slaDeadlineAt`.

**Invariantes**

- Exactamente un `in_charge` cuando hay asignaciones.
- No se cierra sin revisión aprobada.
- No se envía a revisión sin la evidencia exigida.
- Todo cambio de parte se vincula a un `TicketModuleFinding`.
- `requestedServiceType` y `executedServiceType` nunca son “facturable”.
- Si `executedServiceType` difiere de `requestedServiceType`, existe `serviceTypeChangeReason` y confirmación del coordinador.
- `billingAssessment.coverage=not_covered` exige al menos un `BillingReason`.
- `REOPENED` siempre tiene transición de salida.
- El ticket siempre referencia `TerminalAssignment`, nunca un terminal físico suelto.

### 6.1.1 `TicketAssignment`

| Campo | Tipo | Notas |
|---|---|---|
| `id` | `TicketAssignmentIdValueObject` | ULID |
| `technicianId` | `EmployeeIdValueObject` / `UserIdValueObject` | Técnico |
| `role` | `TicketAssignmentRole` | in_charge / accompany |
| `assignedAt` | datetime | Snapshot temporal |
| `homeZoneId` | `?string` | Zona del técnico al asignar |
| `crossZone` | `?bool` | `serviceZoneId != homeZoneId`; null si falta zona |
| `assignmentReason` | `TicketAssignmentReason` | zone_coverage / specialty / emergency / client_request / manual / other |
| `assignedBy` | `UserIdValueObject` | Quién asignó |

### 6.1.2 `Journey`

| Campo | Tipo | Notas |
|---|---|---|
| `id` | `JourneyIdValueObject` | ULID |
| `technicianId` | `EmployeeIdValueObject` | Técnico |
| `fromSiteId` | `?SiteIdValueObject` | Base u otro sitio |
| `fromZoneId` | `?string` | Zona de origen |
| `toSiteId` | `SiteIdValueObject` | Sitio del ticket |
| `toZoneId` | `?string` | Zona destino (snapshot) |
| `startedAt`, `arrivedAt` | datetime | Viaje |
| `travelMinutes` | `?int` | Calculado o manual |
| `distanceKm` | `?float` | Si hay GPS/ruta |
| `source` | `JourneySource` | gps / manual / estimated |

### 6.2 `TicketReportedIssue`

| Campo | Tipo |
|---|---|
| `channel` | `ReportChannel` (`email`, `phone`, `portal`, `monitoring`, `other`) |
| `reportedAt` | datetime |
| `reportedBy` | ?string |
| `customerTicketNumber` | ?string |
| `symptom` | string |
| `reportedComponent` | ?string |
| `errorCode` | ?string |
| `description` | string |

### 6.3 `TicketFinding` (diagnóstico cabecera)

| Campo | Tipo |
|---|---|
| `id` | ULID |
| `ticketId` | ULID |
| `summary` | string |
| `solution` | string |
| `batteryVoltageOk` | bool |
| `catCode` | ?string |
| `physicalDocNumber` | ?string |
| `registeredBy` | string |
| `registeredAt` | datetime |

### 6.4 `TicketSlaSnapshot`

| Campo | Tipo |
|---|---|
| `policyId` | ULID |
| `contractId` | ULID |
| `criticality` | `Criticality` |
| `reportedAt` | datetime |
| `responseDueAt` | datetime |
| `resolutionDueAt` | datetime |
| `pausedMinutes` | int |
| `responseMetAt` | ?datetime |
| `resolutionMetAt` | ?datetime |
| `status` | `SlaStatus` (`on_track`, `at_risk`, `breached`, `met`, `paused`) |

### 6.5 `TicketSlaCycle`

| Campo | Tipo |
|---|---|
| `id` | ULID |
| `ticketId` | ULID |
| `cycleNumber` | int |
| `reason` | `SlaCycleReason` (`initial`, `reopen`, `changes_requested`) |
| `startedAt` | datetime |
| `responseDueAt` | datetime |
| `resolutionDueAt` | datetime |
| `responseMetAt` | ?datetime |
| `resolutionMetAt` | ?datetime |
| `closedAt` | ?datetime |
| `status` | `SlaStatus` |

**Regla:** cada reapertura crea un ciclo nuevo con deadlines recalculados; los ciclos anteriores se conservan y no se editan.

### 6.6 Entidades existentes que se mantienen

`TicketAssignment`, `Journey`, `TicketPause`, `TicketReschedule`, `TicketWaiting`, `TicketEvidence`, `FindingEvidence`, `FindingComponent`, `TicketSparePart`, `TicketPendingSparePart`, `TicketAuditLog`, `QuickTemplate`, `QuickTemplateItem`, `RmaRecord`, `ScheduledMaintenance`.

### 6.7 Enums objetivo

- `ServiceType`
- `TicketStatus`
- `ReviewStatus`
- `ProblemDomain`
- `AffectedScope`
- `Severity`
- `ProblemCause`
- `FindingType`
- `ActionTaken`
- `PartChangeReason`
- `BillingCoverage`
- `BillingReason`
- `BillingBasis`
- `BillingStatus`
- `BillingImpact`
- `Criticality`
- `SlaStatus`
- `ReportChannel`

---

## 7. Commands

### 7.1 Implementados (35)

`AddEvidence`, `ApplyQuickTemplate`, `ApproveReopenTicket`, `ApproveTicket`, `ArriveAtBase`, `ArriveAtSite`, `AssignTicket`, `CancelTicket`, `CompleteAssistance`, `CreateModuleNode`, `CreateQuickTemplate`, `CreateRmaRecord`, `CreateTicket`, `DeleteModuleNode`, `DeleteQuickTemplate`, `EvaluateScheduledMaintenance`, `MonitorSla`, `PauseTicket`, `ReassignTicket`, `RecordModuleFinding`, `RegisterFinding`, `RegisterSparePart`, `RequestPendingSparePart`, `RequestReopenTicket`, `RescheduleTicket`, `ResumeTicket`, `SoftDeleteTicket`, `StartAssistanceFromWaiting`, `StartOutwardJourney`, `StartWaiting`, `UpdateModuleFinding`, `UpdateModuleNode`, `UpdateQuickTemplate`, `UpdateTicket`, `UploadFindingEvidence`.

### 7.2 Nuevos o a modificar

| Command | Estado | Regla |
|---|---|---|
| `CreateTicket` | Modificar | Recibe `reportedIssue`, `requestedServiceType`, `terminalAssignmentId`, snapshot de criticidad/SLA y pre-clasificación de facturación. |
| `SetExecutedServiceType` | Nuevo | El `in_charge` registra `executedServiceType`; si difiere del planificado, exige `serviceTypeChangeReason`. |
| `RecordModuleFinding` | Modificar | Agrega dominio, alcance, severidad, causa, síntoma, código de error, acción y vínculo a partes. |
| `UpdateModuleFinding` | Modificar | Permite corregir clasificación y acción, con auditoría. |
| `RegisterPartChange` | Nuevo | Registra parte saliente/entrante, seriales, motivo, evidencia e impacto de facturación. |
| `SubmitForReview` | Nuevo | Exige `executedServiceType`, valida evidencia y pasa a `PENDING_CLOSURE` + `PENDING_REVIEW`. |
| `ApproveTicket` | Modificar | Confirma `executedServiceType` y la clasificación; valida el motivo si difiere del planificado. |
| `RequestChanges` | Nuevo | Coordinador devuelve el ticket a `REOPENED` + `CHANGES_REQUESTED`. |
| `AssessTicketBilling` | Nuevo | Registra propuesta de cobertura/motivos/base. |
| `ConfirmTicketBilling` | Nuevo | Coordinador/Finance confirma o rechaza la clasificación. |
| `RegisterReportedIssue` | Nuevo | Registra el reporte del cliente si no vino en la creación. |
| `CreateChecklistTemplate` | Nuevo | Crea plantilla borrador por servicio/modelo/cliente. |
| `UpdateChecklistTemplate` | Nuevo | Edita secciones/items solo en borrador; versión publicada es inmutable. |
| `PublishChecklistTemplate` | Nuevo | Publica una versión y la deja disponible para tickets nuevos. |
| `StartTicketChecklist` | Nuevo | Copia la plantilla aplicable al ticket y crea el checklist. |
| `SaveTicketChecklistAnswer` | Nuevo | Guarda respuesta, resultado, evidencia y observación. |
| `CompleteTicketChecklist` | Nuevo | Valida obligatorios/bloqueantes y firma del técnico; pasa a `completed`. |
| `CreateImprovement` | Nuevo | Crea catálogo de mejora. |
| `CreateImprovementCampaign` | Nuevo | Define alcance y terminales objetivo. |
| `ApplyTerminalImprovement` | Nuevo | Marca `applied` con ticket, técnico y evidencia. |
| `VerifyTerminalImprovement` | Nuevo | Coordinador verifica la mejora aplicada. |

---

## 8. Queries

### 8.1 Implementadas (22)

`FindQuickTemplate`, `GetActiveTerminalAssignments`, `GetAtmModuleTree`, `GetCatCodeComponents`, `GetEvidence`, `GetTicketApiDetail`, `GetTicketDetail`, `GetTicketParent`, `ListAuditLog`, `ListEvidences`, `ListQuickTemplates`, `ListQuickTemplatesByModel`, `ListRmaRecords`, `ListTicketChildren`, `ListTicketModuleFindings`, `ListTicketPendingSpareParts`, `ListTickets`, `ListTicketsByStatus`, `ListTicketSpareParts`, `SearchTickets`, `SupportDashboardMetrics`, `TicketsByRoute`.

> `GetActiveTerminalAssignments` no tiene caller de producción; `SearchTickets` y `GetTicketApiDetail` se usan en `ApiSupportTicketController`.

### 8.2 Nuevas

| Query | Propósito |
|---|---|
| `GetTicketClassification` | Devuelve tipo de servicio, problema, hallazgos y facturación consolidados. |
| `GetTicketBilling` | Detalle de cobertura, motivos, base, estado y evidencia. |
| `ListTicketsByBillingStatus` | Filtro operativo por estado de facturación. |
| `ListTicketsByProblemDomain` | Reporte por dominio/alcance/severidad. |
| `GetSlaStatus` | Deadline de respuesta/resolución y estado; incluye ciclos. |
| `ListChecklistTemplates` | Plantillas por servicio/modelo/cliente/estado. |
| `GetChecklistTemplate` | Detalle versionado con secciones e items. |
| `GetTicketChecklist` | Snapshot del checklist del ticket y respuestas. |
| `ListTerminalImprovements` | Mejoras por terminal, estado y evidencia. |
| `GetImprovementCampaignCoverage` | Cobertura de campaña: aplicados/pendientes/total. |
| `GetCrossZoneCoverage` | Cobertura cruzada por zona/cliente/técnico/periodo: tickets, horas de viaje, SLA y utilización. |

---

## 9. Domain Events

### 9.1 Implementados (21)

`SlaAboutToExpire`, `SlaBreached`, `TicketArrivedAtBase`, `TicketArrivedAtSite`, `TicketAssigned`, `TicketAssistanceCompleted`, `TicketAssistanceStarted`, `TicketCancelled`, `TicketClosed`, `TicketCreated`, `TicketDeleted`, `TicketFindingRegistered`, `TicketJourneyStarted`, `TicketModuleFindingRecorded`, `TicketPaused`, `TicketReassigned`, `TicketReopened`, `TicketReopenRequested`, `TicketRescheduled`, `TicketResumed`, `TicketWaitingStarted`.

### 9.2 Nuevos

| Evento | Se publica cuando |
|---|---|
| `TicketReportedIssueRecorded` | Se registra el reporte del cliente |
| `TicketSubmittedForReview` | Técnico envía a revisión |
| `TicketChangesRequested` | Coordinador devuelve con cambios |
| `TicketPartChanged` | Se registra parte saliente/entrante |
| `TicketBillingAssessed` | Se propone clasificación de facturación |
| `TicketBillingConfirmed` | Se confirma/rechaza la facturación |
| `SlaResponseDue` | Se cumple/incumple SLA de respuesta |
| `SlaResolutionDue` | Se cumple/incumple SLA de resolución |
| `ChecklistTemplatePublished` | Se publica una versión de checklist |
| `TicketChecklistStarted` | Se copia la plantilla al ticket |
| `TicketChecklistCompleted` | Checklist completo y firmado |
| `ChecklistItemFailed` | Un item bloqueante falla |
| `ImprovementCampaignCreated` | Se crea una campaña de mejora |
| `TerminalImprovementApplied` | Se aplica una mejora a un terminal |
| `TerminalImprovementVerified` | Se verifica una mejora aplicada |

---

## 10. Cross-BC Interactions

| BC | Tipo | Contrato |
|---|---|---|
| **Client** | Lectura | `clientId`, `terminalAssignmentId`, `contractId`, `slaPolicyId`, garantía, criticidad; catálogo de modelos/partes e imágenes |
| **Organization** | Lectura | `employeeId` de técnicos y coordinadores |
| **Inventory** | Lectura/escritura | `partInstanceId`, `partNumberRevisionId`, stock/movimientos; foto real de stock/lote (004/015) |
| **Expense** | Lectura | `ticketIds[]` solo como referencia de costeo; Support no conoce el ciclo del viático |
| **Identity** | Lectura | `createdBy`, permisos `ticket.*`, rol `coordinator` |
| **Notification** | Evento | SLA, revisión, cambios, facturación |

Regla: solo IDs entre BCs; Support no instancia entidades de Client, Inventory ni Expense.

---

## 11. Wiring

| Disparador | Tipo | Caller real |
|---|---|---|
| `POST /support/tickets` | `CreateTicket` | `TicketController::create` |
| `POST /api/v1/support/tickets` | `CreateTicket` | `ApiSupportTicketController::create` |
| `POST /support/tickets/{id}/register-finding` | `RegisterFinding` | `TicketActionController::registerFinding` |
| `POST /api/v1/support/tickets/{id}/register-finding` | `RegisterFinding` | `ApiSupportTicketController::registerFinding` |
| `POST /api/v1/support/tickets/{id}/module-findings` | `RecordModuleFinding` | `ApiSupportTicketModuleFindingController::store` |
| `POST /support/tickets/{id}/approve` | `ApproveTicket` | `TicketActionController::approve` |
| `POST /api/v1/support/tickets/{id}/approve` | `ApproveTicket` | `ApiSupportTicketController::approve` |
| `POST /support/tickets/{id}/request-reopen` | `RequestReopenTicket` | `TicketActionController::requestReopenTicket` |
| `POST /support/tickets/{id}/approve-reopen` | `ApproveReopenTicket` | `TicketActionController::approveReopenTicket` |
| `/support/checklist-templates` | `CreateChecklistTemplate` / `UpdateChecklistTemplate` / `PublishChecklistTemplate` | Target: `ChecklistTemplateController` |
| `/support/tickets/{id}/checklist` | `StartTicketChecklist` / `SaveTicketChecklistAnswer` / `CompleteTicketChecklist` | Target: `TicketChecklistController` |
| `/support/improvements` | `CreateImprovement` | Target: `ImprovementController` |
| `/support/improvement-campaigns` | `CreateImprovementCampaign` | Target: `ImprovementCampaignController` |
| `/support/terminal-improvements/{id}/apply` | `ApplyTerminalImprovement` | Target: `TerminalImprovementController` |
| `/support/terminal-improvements/{id}/verify` | `VerifyTerminalImprovement` | Target: `TerminalImprovementController` |
| `/support/reports/cross-zone-coverage` | `GetCrossZoneCoverage` | Target: `CrossZoneCoverageController` |

> Los commands/eventos nuevos (`SubmitForReview`, `RequestChanges`, `AssessTicketBilling`, `ConfirmTicketBilling`, `RegisterPartChange`, checklist y mejoras) quedan **sin wiring hasta su implementación**. Verificar con `php bin/wiring-check.php` y CodeGraph antes de aprobar el código.

---

## 12. Gaps de implementación

| # | Gap | Acción |
|---|---|---|
| G-01 | `ServiceType` actual usa `mantenimiento` y no tiene `remote_support`/`project`/`other` | Migrar enum y datos existentes |
| G-02 | `TicketFinding.problemTypeFound` es string libre | Reemplazar por dominio/causa/alcance o mapear legacy |
| G-03 | `TicketModuleFinding` no tiene código de error, acción, severidad, dominio ni partes; el hallazgo es texto libre | Extender con `bomLineId`/`moduleNodeId`, parte afectada, snapshots y `symptomCode`; selector desde BOM |
| G-04 | `TicketSparePart` no reconstruye parte saliente/entrante | Introducir `TicketPartChange` o extender la entidad |
| G-05 | No existe `ReviewStatus` ni `SubmitForReview` | Implementar revisión separada |
| G-06 | `REOPENED` no tiene transiciones de salida | Corregir máquina de estados |
| G-07 | No existe clasificación de facturación | Implementar `TicketBillingAssessment` |
| G-08 | SLA único y manual (`slaDeadlineAt`) | Implementar `TicketSlaSnapshot` con respuesta/resolución |
| G-09 | `ticket.approve`/`ticket.assistance` ya están en el catálogo y se usan; `ticket.close/reopen/reassign` siguen sin uso | Alinear catálogo y controllers |
| G-10 | Scoping parcial: `TicketViewScopeResolver` existe y se usa en API; el listado web sigue sin scope | Aplicar el resolver en `TicketController::list` |
| G-11 | `Site.terminalId` duplica `TerminalAssignment` | Legacy: no usar; eliminar en la migración de identidad lógica (ver spec 002) |
| G-12 | Evidencia no se exige antes de revisión | Implementar regla por tipo de servicio |
| G-13 | No hay reporte de clasificación/facturación | Agregar queries y dashboard |
| G-14 | El técnico elige el tipo de servicio sin separar planificado/ejecutado ni confirmación del coordinador | Implementar `SetExecutedServiceType` y confirmación en `ApproveTicket` |
| G-15 | No existe motor de checklist configurable | Implementar `ChecklistTemplate`, `ChecklistSection`, `ChecklistItem` y snapshot por ticket |
| G-16 | No existe checklist de preventivo ni validaciones por modelo/cliente | Migrar la hoja física a plantillas; iniciar con base + overrides |
| G-17 | No se mapea qué terminal tiene cada mejora | Implementar `Improvement`, `ImprovementCampaign` y `TerminalImprovement` |
| G-18 | Catálogo sin imágenes ni licencia | Agregar imagen/thumbnail y metadatos a modelo, parte y módulo |
| G-19 | No hay reglas de bloqueo por item | Implementar `blocking`, `na` con motivo y validación en `CompleteTicketChecklist` |
| G-20 | No se mide cobertura cruzada por zona ni capacidad | Snapshot de zona/sitio en ticket y asignación; `crossZone`; `Journey` con minutos/distancia; `GetCrossZoneCoverage` |
| G-21 | **Drift de esquema Client en SQL de Support** | `GetActiveTerminalAssignmentsHandler`, `TicketController`, `TicketActionController` y `GetCatCodeComponentsHandler` consultan `terminal_assignments`/`terminals`/`sites`; las tablas reales son `client_terminal_assignments`/`client_terminals`/`client_sites` y el estado es `operative`, no `active`. Corregir antes de dar caller a `GetActiveTerminalAssignments`. |

---

## 13. Open Questions

| # | Pregunta | Propuesta |
|---|---|---|
| Q-01 | ¿El SLA mide respuesta, reparación o indisponibilidad? | Definir `responseDueAt` y `resolutionDueAt`; disponibilidad como métrica separada |
| Q-02 | ¿El coordinador ve todos los tickets o solo su zona/cliente? | Scope por zona/cliente configurable |
| Q-03 | ¿Quién confirma la facturación: coordinador, Finance o ambos? | **Coordinador define; Finance solo revisa/consulta, no valida** |
| Q-04 | ¿La facturación se decide a nivel ticket, hallazgo o parte? | **Ticket; las partes son candidatas/evidencia** |
| Q-05 | ¿Qué evidencia mínima exige cada tipo de servicio/dominio? | **Matriz §4.8** |
| Q-06 | ¿La reapertura reinicia el SLA de resolución? | **Nuevo ciclo; conserva el original** |
| Q-07 | ¿Se puede reabrir un ticket `CANCELLED`? | No; crear ticket nuevo con referencia |
| Q-08 | ¿El umbral de espera facturable sale del contrato? | Sí, `ContractServiceCoverage.waitingTimeThresholdMinutes` |
| Q-09 | ¿Se factura la visita cuando no hubo falla? | Solo con `false_call` y evidencia |
| Q-10 | ¿La criticidad puede sobrescribirse por ticket? | Solo con permiso y auditoría; default identidad lógica |
| Q-11 | ¿Quién puede corregir el tipo de servicio después de aprobado? | Solo el coordinador vía reapertura; nunca el técnico en un ticket cerrado |
| Q-12 | ¿Quién administra las plantillas de checklist? | Admin/coordinador con `support.checklist.manage`; publicar requiere revisión |
| Q-13 | ¿Granularidad por modelo exacto o familia? | Empezar por familia + overrides por modelo; no duplicar plantillas |
| Q-14 | ¿Cómo se almacenan y licencian las imágenes? | Object storage/local; fuente y licencia por imagen; no hotlink |
| Q-15 | ¿Se exige firma del cliente? | Configurable por cliente/contrato; default solo técnico |
| Q-16 | ¿Qué servicios exigen checklist? | Al menos `preventive`; configurable para instalación/activación/proyecto |
