# Spec: Tracking diferido de técnicos, jornadas y privacidad

**Spec path**: `specs/017-field-tracking/spec.md`
**Status**: approved by QA (2026-11-12; implementación pendiente; B-02..B-04 abiertos)
**Owner**: Jael Parrales
**Requirements**: `REQ-TRK-001` a `REQ-TRK-026` (IDs locales; `docs/requirements.md` no existe — ver §12)
**Created**: 2026-10-23
**Updated**: 2026-10-30

---

## 1. Descripción General

### 1.1 Problema

Orbis no tiene una traza confiable del recorrido del técnico durante su jornada. Hoy se conoce el ticket y algunos hitos de Support (`Journey`, `assistanceStartAt`, `arrivedAt`), pero no los puntos de ubicación, los huecos de señal, las paradas ni el tiempo real en sitio. Se necesita reconstruir la ruta histórica sin depender de un mapa en vivo, de WebSockets ni de conexión permanente.

El tracking debe funcionar con señal intermitente, ser auditable, respetar la jornada laboral, exigir consentimiento explícito y limitar el acceso según rol. La captura en segundo plano es responsabilidad de la app nativa (Expo/React Native); la web y la app universal solo consultan.

### 1.2 Alcance v1

| ID | Requisito | Regla |
|---|---|---|
| `REQ-TRK-001` | Ciclo de jornada: iniciar, finalizar, pausar y reanudar. | BR-01, BR-10, BR-11, BR-12 |
| `REQ-TRK-002` | Una sola jornada abierta por técnico. | BR-11 |
| `REQ-TRK-003` | Captura offline con cola local y subida por lotes. | BR-03 |
| `REQ-TRK-004` | Subida de lote idempotente por `batchId`. | BR-05 |
| `REQ-TRK-005` | Punto idempotente por `clientEventId`. | BR-04 |
| `REQ-TRK-006` | `recordedAt` y `receivedAt` inmutables, en UTC. | BR-06, BR-25 |
| `REQ-TRK-007` | Ubicaciones append-only; correcciones como punto nuevo. | BR-07 |
| `REQ-TRK-008` | Consentimiento explícito, versionado y con hash del texto. | BR-09 |
| `REQ-TRK-009` | Revocación detiene la captura futura y conserva el histórico. | BR-09, BR-18 |
| `REQ-TRK-010` | Consulta de ruta histórica por técnico y rango. | BR-13 |
| `REQ-TRK-011` | Cálculo de gaps por falta de señal. | BR-13 |
| `REQ-TRK-012` | Resumen de distancia, paradas y tiempos. | BR-15 |
| `REQ-TRK-013` | Última ubicación con polling opcional. | BR-14 |
| `REQ-TRK-014` | Últimas ubicaciones del equipo. | BR-14, BR-17 |
| `REQ-TRK-015` | Cobertura por día/jornada. | BR-16 |
| `REQ-TRK-016` | Scoping propio/equipo/todo; cliente nunca. | BR-17 |
| `REQ-TRK-017` | Retención configurable de puntos, agregados y consentimientos. | BR-18 |
| `REQ-TRK-018` | Difuminado de extremos por privacidad. | BR-19 |
| `REQ-TRK-019` | Auditoría de acceso a rutas. | BR-20 |
| `REQ-TRK-020` | Vínculo opcional con ticket sin mutarlo. | BR-22, BR-27 |
| `REQ-TRK-021` | Captura solo en app nativa; web/PWA no captura. | BR-24 |
| `REQ-TRK-022` | Web/Expo solo consulta; sin Twig/Stimulus nuevos. | BR-24 |
| `REQ-TRK-023` | Sin tiempo real, WebSockets ni Mercure en v1. | BR-23 |
| `REQ-TRK-024` | Configuración de captura expuesta por API. | BR-02, BR-26 |
| `REQ-TRK-025` | Auto-cierre de jornadas abandonadas. | BR-11 |
| `REQ-TRK-026` | Eventos async para Notification. | BR-09, BR-10, §7 |

### 1.3 No-alcance

- Seguimiento en vivo, WebSockets, Mercure, Centrifugo o mapa en tiempo real.
- Geofence en v1: `GeofenceEvent`, `GeofenceEntered` y `GeofenceExited` quedan como target (§12).
- Optimización de rutas, turn-by-turn, chat, despacho automático o scoring de productividad.
- Captura de ubicación fuera de jornada, en vacaciones, en STANDBY o con consentimiento revocado.
- Background tracking desde web/PWA; la web solo consulta.
- Nuevas pantallas, templates Twig, controllers Stimulus o features en la UI legacy (ADR-012).
- Implementación de la app móvil y de las pantallas de mapa: viven en `specs/020-frontend-shell`; este spec define el contrato API y las reglas de captura.
- Mutar tickets, stock, movimientos, empleados, clientes o cualquier entidad de otro BC.
- Integración con nómina, marcador de asistencia o cálculo de horas pagadas.
- Importación de tracking legacy (`018-legacy-migration`).
- Dashboards analíticos de tracking (`019-analytics-bi`).
- Push de ubicación en vivo; solo se permiten notificaciones de pausa, reanudación y revocación vía Notification.
- API de lectura de `TrackingAccessLog`; la auditoría se consulta por BD/reporte operativo en v1.

### 1.4 Decisiones de alcance

| Tema | Decisión |
|---|---|
| Captura | Solo app nativa Expo/React Native (`expo-location` + `expo-task-manager`). |
| Consulta | Web/Expo web y app móvil consumen `/api/v1/tracking/*`; sin WebSocket. |
| Transporte | HTTPS + JSON por lotes; reintentos con `batchId` y `clientEventId`. |
| Persistencia | Append-only para ubicaciones; sin updates ni deletes por API. |
| Idempotencia | `clientEventId` por punto y `batchId` por lote. |
| Tiempo | UTC en dominio y API; agrupación diaria en zona de negocio configurable. |
| Consentimiento | Explícito, versionado, con hash del texto y revocable. |
| Retención | Puntos 90 días; agregados/uploads/access logs 12 meses; evidencia de consentimiento 5 años. |
| Scoping | Propio, equipo y todo; `client_portal` nunca. |
| Extremos | Difuminados por defecto para propio/equipo; exactos para `tracking.view_all`. |
| Geofence | Fuera de v1; target. |

### 1.5 Frontera frontend/backend (ADR-012)

Este spec define **dominio, API y contratos**. No exige construir pantallas, templates Twig ni controllers Stimulus. La UI existente en Twig es legacy y queda congelada: no se agregan features nuevas. Toda UI nueva (mapa, filtros, panel de resumen, indicador de tracking activo, pausa y revocación) vive en el frontend separado de `specs/020-frontend-shell` y consume exclusivamente `/api/v1`.

Los criterios de aceptación visuales (mapa, polyline, marcadores, responsive, estados de carga/error) pertenecen a 020. En 017 se aceptan el contrato API, la semántica de los datos, la privacidad y la verificación de que no se agregó UI legacy.

### 1.6 Dependencias y supuestos

- **BC aprobado:** `Tracking` como BC nuevo (`App\Tracking`), según ADR-014 (aceptado 2026-11-11). B-01 resuelto.
- **Modelo de equipo:** `tracking.view_team` requiere una relación supervisor→zona/técnico que hoy no existe en Organization. Se propone `ServiceZone.supervisorEmployeeId` (OQ-02). Sin esa decisión, solo se implementan `tracking.view_own` y `tracking.view_all`; `tracking.view_team` responde 403.
- **Organization:** `Employee.profile = TECHNICIAN`, `Employee.serviceZoneId` y `ServiceZoneAssignment` existen; `Employee` no tiene `supervisorId`.
- **Support:** `Ticket`, `TicketAssignment` (`releasedAt`), `Journey` y los hitos de asistencia existen. Tracking no los modifica.
- **Notification:** el bus async (`DomainEventMessage` → `async_events`) y `CrossBcDomainEventHandler` existen; se agregan `EventType` y plantillas.
- **Scheduler:** `src/Schedule.php` usa `RecurringMessage`; los comandos de retención y agregación se programan ahí.
- **Requisitos:** `docs/requirements.md` no existe; los IDs `REQ-TRK-*` son locales de este spec (§12).

---

## 2. Business Rules

| ID | Regla | Criterio de aceptación |
|---|---|---|
| BR-01 | **Jornada como único habilitador.** Solo se aceptan puntos de una `TechnicianShift` del técnico autenticado. El `recordedAt` debe caer en `[startedAt - 5 min, endedAt + 5 min]`; si la jornada está abierta, hasta `now + 5 min`. Fuera de jornada no se captura. | Un punto anterior al inicio o posterior al fin + 5 min se rechaza con `outside_shift` y no se persiste. Un punto de otro técnico se rechaza con 403/404. |
| BR-02 | **Frecuencia configurable.** La app captura cada 120–300 s o 150–200 m, y siempre en check-in/check-out de ticket. Default: 180 s / 175 m. La configuración se expone en `GET /api/v1/tracking/config`. | La app lee la configuración al iniciar y después de un cambio; el servidor no exige una frecuencia exacta, pero rechaza lotes >500 y puntos inválidos. |
| BR-03 | **Offline-first.** Los puntos se guardan localmente (SQLite/AsyncStorage) y se suben en lote al recuperar red, al cerrar jornada o cada N puntos. El servidor acepta lotes tardíos dentro de la ventana de la jornada. | Un lote capturado sin red y subido 2 h después se acepta si cada punto está dentro de la jornada y el consentimiento era válido en `recordedAt`. |
| BR-04 | **Idempotencia por punto.** `clientEventId` es único por técnico. Reintentar el mismo punto no crea otra fila; se reporta `duplicate`. | Dos requests con el mismo `clientEventId` dejan una sola fila; la segunda respuesta marca `duplicate` y no falla. |
| BR-05 | **Idempotencia por lote.** `batchId` es único por técnico. Reenviar el mismo lote devuelve el resultado original sin reprocesar. | Reenviar el mismo `batchId` devuelve 200 con los mismos `accepted`/`duplicate`/`rejected` y no crea filas ni otro `LocationUpload`. |
| BR-06 | **Timestamps inmutables.** `recordedAt` lo pone el dispositivo; `receivedAt` el servidor. Ambos en UTC, ISO 8601 e inmutables. `recordedAt` no puede ser >5 min futuro; `receivedAt` no se acepta del cliente. | Un `recordedAt` 10 min en el futuro se rechaza con `invalid_recorded_at`; un `receivedAt` enviado por el cliente se ignora y se reemplaza por el reloj del servidor. |
| BR-07 | **Append-only.** Los puntos no se editan ni se borran por API. Una corrección es un punto nuevo. Los gaps se calculan en lectura; no existe columna `is_gap`. | No hay endpoints PUT/PATCH/DELETE de puntos; `GetTechnicianRoute` calcula `gapBefore` desde los puntos ordenados. |
| BR-08 | **Validación de servidor.** Se valida: técnico autenticado y con perfil `TECHNICIAN`, shift propio, consentimiento vigente en `recordedAt`, coordenadas, accuracy, speed, heading, battery, `ticketId` si viene, y tamaño del lote. Errores de lote no persisten puntos; errores de punto se reportan por punto. | Un lote con shift ajeno devuelve 403 y no persiste; un lote con un punto inválido persiste los válidos y reporta el inválido con su motivo. |
| BR-09 | **Consentimiento explícito y versionado.** Sin consentimiento activo no se inicia jornada. Revocar detiene la captura futura y pausa la jornada activa con motivo `consent_revoked`; no borra el histórico. Un nuevo consentimiento requiere una versión nueva. Solo hay un consentimiento activo por técnico. | Start sin consentimiento → 409 `consent_required`; revocar → 204 y shift `paused`; puntos con `recordedAt` posterior a `revokedAt` → `consent_revoked`; puntos anteriores se aceptan. |
| BR-10 | **Pausa con motivo.** Pausar solo una jornada `active`, con motivo de 1 a 255 caracteres. Durante `paused` no se aceptan puntos (`paused`). Reanudar solo una jornada `paused`; no la cierra. La app muestra el estado. | Pausa sin motivo → 422; punto durante pausa → `paused`; resume → `active` y vuelve a aceptar puntos. |
| BR-11 | **Una jornada abierta por técnico.** La BD impone unicidad sobre jornadas `active`/`paused` con columna generada + índice único. Start con el mismo `shiftId` es idempotente; con otro `shiftId` → 409. Jornadas abiertas >16 h se auto-cierran. | Dos starts concurrentes: uno crea y el otro recibe 409. `tracking:close-stale-shifts` cierra una jornada de 17 h con `autoClosed=true` y publica `TechnicianShiftEnded`. |
| BR-12 | **Cierre idempotente.** `endedAt >= startedAt`; no se puede cerrar una jornada `cancelled`; los puntos tardíos dentro de la ventana se aceptan después del cierre. | End repetido → 200 con el mismo estado; `endedAt` anterior a `startedAt` → 422; lote posterior al end con puntos dentro de la ventana → aceptado. |
| BR-13 | **Ruta histórica.** Query por técnico y rango (máximo 31 días), ordenada por `recordedAt` con desempate `receivedAt` e `id`. Límite de 2000 puntos (máximo 5000) con `truncated`. Gap cuando el delta temporal >600 s o la distancia >1000 m. Marcadores de inicio/fin y de ticket. | Ruta de 7 días devuelve puntos ordenados, `gapBefore`, `gapSeconds` y `truncated=false`; rango >31 días → 422. |
| BR-14 | **Última ubicación.** Último punto por `recordedAt`; `stale=true` si supera `maxAgeMinutes` (default 30). Polling opcional; sin promesa de tiempo real. | Un punto de hace 2 h devuelve `stale=true`; la consulta no abre WebSocket ni deja una conexión persistente. |
| BR-15 | **Resumen verificable.** Calcula distancia haversine, duración, tiempo en movimiento/detenido (umbral 0.5 m/s), paradas (clúster <=100 m durante >=5 min), velocidad promedio/máxima, gaps y cobertura. Usa puntos de los últimos 90 días y summaries diarios para lo anterior; no extrapola. | Un recorrido con 3 puntos y 2 paradas devuelve distancia y paradas coherentes; un día sin puntos devuelve 0 y `no_data`, no valores inventados. |
| BR-16 | **Cobertura.** Por día: si hay jornada, cantidad de puntos, primer/último punto y estado. Días sin jornada o sin puntos se reportan como `no_data`. | Un rango de 7 días con 2 jornadas devuelve 2 días con datos y 5 `no_data`. |
| BR-17 | **Scoping.** `tracking.view_own` solo el propio técnico; `tracking.view_team` solo técnicos de las zonas supervisadas; `tracking.view_all` todo; `client_portal` nunca. Técnico pidiendo otro → 404; supervisor fuera de equipo → 404; filtro que contradice el scope → 403. | Técnico A pide ruta de B → 404; supervisor de zona 1 pide zona 2 → 404; usuario `client_portal` → 403. |
| BR-18 | **Retención.** Puntos 90 días; summaries, uploads y access logs 12 meses; consentimientos 5 años después de la revocación o terminación. La purga se ejecuta por comando con `--dry-run`; nunca purga consentimientos activos. | `tracking:purge-retention --resource=locations --dry-run` no borra; sin `--dry-run` borra solo >90 días y conserva summaries y consentimientos. |
| BR-19 | **Privacidad de extremos.** Para `tracking.view_own`/`tracking.view_team`, el primer y último punto se muestran con radio de 500 m y horas redondeadas a 15 min; `tracking.view_all` ve exacto. Configurable. El response incluye `privacyBlurred`. | Un técnico ve `privacyBlurred=true` y coordenadas dentro de 500 m; un admin ve `privacyBlurred=false` y coordenadas exactas. |
| BR-20 | **Acceso auditado.** Cada query de ruta, última, equipo, resumen o cobertura registra `TrackingAccessLog` con `userId`, técnico(s), recurso, rango, `accessedAt`, IP y user-agent. Append-only; sin API de lectura en v1. | Una consulta de ruta crea un log; no existe `GET /api/v1/tracking/access-logs`. |
| BR-21 | **Límites de lote.** De 1 a 500 puntos; `batchSize` coincide con `points.length`; respuesta por punto; un error de BD revierte todo el lote; no se aceptan lotes vacíos. | 501 puntos → 422 sin filas; lote vacío → 422; error de persistencia → rollback total y 500. |
| BR-22 | **Vínculo con ticket.** `ticketId` es opcional; debe existir y el técnico debe tener una asignación activa (`releasedAt = null`) a ese ticket. Si no, el punto se rechaza con `invalid_ticket`. Tracking no muta el ticket; los marcadores son de lectura. | Un punto con ticket de otro técnico → `invalid_ticket`; `Ticket.status` y `TicketAssignment` no cambian. |
| BR-23 | **Sin tiempo real.** No se implementa WebSocket, Mercure ni Centrifugo. La última ubicación se consulta por polling. Solo se permiten notificaciones async de pausa, reanudación y revocación. | El front no abre WebSocket; la última ubicación se refresca por request. |
| BR-24 | **Web solo consulta.** La captura en segundo plano es solo de la app nativa. La web/Expo web solo consulta. No se crean templates Twig ni controllers Stimulus. La UI y sus CA visuales viven en el spec 020. | No hay rutas Twig nuevas ni archivos Stimulus nuevos; el frontend consume `/api/v1/tracking/*`. |
| BR-25 | **UTC y zona de negocio.** Timestamps en UTC; summaries y coverage agrupan por día en `America/Guayaquil` (configurable). | Un punto de `2026-10-30T02:00:00Z` se agrupa en `2026-10-29` si la zona es `America/Guayaquil`. |
| BR-26 | **Configuración expuesta.** `GET /api/v1/tracking/config` devuelve intervalos, máximo de lote, retención, difuminado y máximo de jornada. El servidor es la fuente de verdad. | La app lee la configuración al iniciar; un cambio de `batchMaxPoints` se refleja en la siguiente request. |
| BR-27 | **No mutación cross-BC.** Tracking solo lee Identity, Organization, Support y Client. No escribe tickets, stock, movimientos, empleados ni clientes. | Un upload con ticket válido no cambia `Ticket.status` ni crea `Movement`. |
| BR-28 | **Errores consistentes.** Envelope `{"error": "..."}`; 401/403/404/409/422/500; nunca HTML de Symfony. | Un request sin token devuelve 401 JSON; un payload inválido devuelve 422 JSON. |

### 2.1 Trazabilidad de las reglas del borrador anterior

| Regla original | Regla nueva |
|---|---|
| TR1 | BR-01 |
| TR2 | BR-02 |
| TR3 | BR-03 |
| TR4 | BR-04, BR-05 |
| TR5 | BR-06 |
| TR6 | BR-07 |
| TR7 | BR-08, BR-09 |
| TR8 | BR-13, BR-23 |
| TR9 | BR-14, BR-23 |
| TR10 | BR-13 |
| TR11 | BR-15 |
| TR12 | BR-09, BR-18 |
| TR13 | BR-17 |
| TR14 | BR-18 |
| TR15 | BR-10, BR-24 |
| TR16 | BR-24 |

---

## 3. Criterios de Aceptación

| Escenario | Given | When | Then |
|---|---|---|---|
| CA-01 | Técnico con consentimiento activo | Inicia jornada con `shiftId` y `startedAt` | 201 con jornada `active`; se guarda `consentId` y `consentVersion`; publica `TechnicianShiftStarted`. |
| CA-02 | Técnico sin consentimiento activo | Intenta iniciar jornada | 409 `consent_required`; no se crea jornada. |
| CA-03 | Jornada activa con `shiftId` X | Reintenta start con el mismo `shiftId` X | 200 idempotente con la misma jornada; no duplica. |
| CA-04 | Jornada activa con `shiftId` X | Intenta start con otro `shiftId` Y | 409 `shift_already_open` con el `shiftId` activo. |
| CA-05 | Jornada activa | Finaliza con `endedAt` válido | 200 `ended`; publica `TechnicianShiftEnded`; un segundo end devuelve 200 sin cambios. |
| CA-06 | Jornada activa | Pausa con motivo y luego reanuda | `paused` y después `active`; publica `TechnicianShiftPaused` y `TechnicianShiftResumed`; no cierra la jornada. |
| CA-07 | Jornada pausada | Envía un punto con `recordedAt` durante la pausa | El punto se rechaza con `paused`; los demás puntos válidos del lote se aceptan. |
| CA-08 | App sin red capturó 500 puntos | Sube el lote al recuperar red | 200; 500 filas; `LocationUpload` con `acceptedCount=500`; publica `LocationBatchUploaded`. |
| CA-09 | Lote ya procesado con `batchId` B | Reenvía el mismo lote B | 200 con los mismos contadores y resultados; no crea filas ni otro upload. |
| CA-10 | Punto ya guardado con `clientEventId` C | Envía un lote nuevo con C | El punto se reporta `duplicate`; no se duplica la fila. |
| CA-11 | Punto con `recordedAt` anterior al inicio de jornada | Sube el lote | El punto se rechaza `outside_shift`; los demás se aceptan. |
| CA-12 | Punto con `recordedAt` posterior a la revocación del consentimiento | Sube el lote | El punto se rechaza `consent_revoked`; el histórico anterior se conserva. |
| CA-13 | Punto grabado antes de revocar, subido después | Sube el lote | Se acepta porque el consentimiento era válido en `recordedAt`. |
| CA-14 | Punto con latitud 100 o batería 150 | Sube el lote | Se rechaza `invalid_point`; no se persiste. |
| CA-15 | Punto con `ticketId` de un ticket sin asignación activa del técnico | Sube el lote | Se rechaza `invalid_ticket`; el ticket no cambia. |
| CA-16 | Lote de 501 puntos | Sube el lote | 422 `batch_too_large`; no se persiste ningún punto. |
| CA-17 | Lote con `shiftId` de otro técnico | Sube el lote | 403/404; no se persiste ningún punto. |
| CA-18 | Ruta de 7 días con puntos y un hueco | Consulta la ruta | Puntos ordenados por `recordedAt`; `gapBefore=true` y `gapSeconds` en el primer punto tras el hueco; `truncated=false`. |
| CA-19 | Ruta con más de 2000 puntos | Consulta con `limit=2000` | Devuelve 2000 puntos y `truncated=true`; no falla. |
| CA-20 | Ruta de 32 días | Consulta la ruta | 422 `range_too_large`; no ejecuta la query. |
| CA-21 | Último punto de hace 2 h | Consulta última ubicación | 200 con `stale=true`; `maxAgeMinutes=30`. |
| CA-22 | Supervisor con equipo en zona 1 | Consulta últimas ubicaciones del equipo | Solo devuelve técnicos de zona 1; no incluye zona 2. |
| CA-23 | Técnico A | Consulta ruta de técnico B | 404; no se filtra la existencia. |
| CA-24 | Usuario `client_portal` | Consulta cualquier ruta | 403; no hay acceso. |
| CA-25 | Admin con `tracking.view_all` | Consulta ruta | Ve coordenadas y horas exactas; `privacyBlurred=false`. |
| CA-26 | Técnico consultando su propia ruta | Consulta ruta | `privacyBlurred=true`; extremos con radio 500 m y horas redondeadas a 15 min. |
| CA-27 | Resumen de un día con 2 paradas | Consulta summary | Devuelve distancia, duración, paradas, tiempos y gaps; no inventa datos de días sin puntos. |
| CA-28 | Rango de 7 días con 2 jornadas | Consulta coverage | 2 días con datos y 5 `no_data`. |
| CA-29 | Consentimiento activo | Revoca el consentimiento | 204; jornada activa pasa a `paused` con motivo `consent_revoked`; histórico intacto; publica `TrackingConsentRevoked` y `TechnicianShiftPaused`. |
| CA-30 | Puntos de hace 100 días | Ejecuta `tracking:purge-retention --resource=locations` | Borra solo los puntos >90 días; conserva summaries y consentimientos; `--dry-run` no borra. |
| CA-31 | Consulta de ruta | Se ejecuta | Se crea un `TrackingAccessLog` con usuario, técnico, recurso y rango; no hay endpoint de lectura. |
| CA-32 | App inicia | Llama `GET /api/v1/tracking/config` | Recibe intervalos, batch máximo, retención y difuminado; los usa en la captura. |
| CA-33 | Punto de `2026-10-30T02:00:00Z` | Se agrega al summary diario | Se agrupa en `2026-10-29` con zona `America/Guayaquil`. |
| CA-34 | Jornada abierta hace 17 h | Ejecuta `tracking:close-stale-shifts` | Se cierra con `autoClosed=true`; publica `TechnicianShiftEnded`. |
| CA-35 | Cambio implementado | Se corre `composer check` | Pasan test, stan, cs, wiring, spec, openapi y validate; no hay comandos/queries/eventos huérfanos. |
| CA-36 | Cambio implementado | Se revisa el repo | No hay templates Twig ni controllers Stimulus nuevos; la UI nueva está en el frontend separado (spec 020). |

---

## 4. Aggregates

| Aggregate / Entity | Invariantes |
|---|---|
| `TechnicianShift` (root) | `technicianId` obligatorio; una sola jornada `active`/`paused` por técnico (columna generada `active_shift_key` + índice único); `endedAt >= startedAt`; pausa exige motivo de 1..255; no se aceptan puntos fuera de `[startedAt - 5 min, endedAt + 5 min]`; `cancelled` no se cierra; `autoClosed` solo lo pone el comando de stale shifts; `consentId`/`consentVersion` se guardan al iniciar. |
| `TechnicianLocation` (append-only) | `clientEventId` único por técnico; `recordedAt` y `receivedAt` inmutables en UTC; latitud [-90,90], longitud [-180,180], accuracy >= 0, speed >= 0, heading [0,360), battery [0,100]; `ticketId` opcional y solo si el técnico tiene asignación activa; no se edita ni borra por API. |
| `LocationUpload` | `batchId` único por técnico; guarda contadores `accepted`/`duplicate`/`rejected`, `pointCount`, `payloadHash`, `receivedAt`; reenviar el mismo lote devuelve el resultado original; un error de persistencia revierte todo el lote. |
| `TrackingConsent` | Solo un consentimiento activo por técnico (columna generada `active_consent_key` + índice único); `version` y `textHash` obligatorios; `acceptedAt` inmutable; `revokedAt` cierra la vigencia; un nuevo consentimiento exige versión nueva; se conserva 5 años. |
| `TrackingAccessLog` | Append-only; registra `userId`, `technicianIds`, `resource`, rango, `accessedAt`, IP y user-agent; sin endpoint de lectura en v1. |
| `DailyTrackingSummary` | Único por `(technicianId, date)`; agrega distancia, tiempos, paradas, velocidades, gaps y puntos; se recalcula desde puntos, no se edita a mano; fecha en zona de negocio configurable. |
| `TrackingConfig` (VO de configuración) | Intervalos, distancia, batch máximo, retención, difuminado y máximo de jornada; el servidor es la fuente de verdad; valores validados y versionados. |

**Límite de consistencia:** `TechnicianShift` es la raíz de la jornada. `TechnicianLocation`, `LocationUpload` y `TrackingConsent` se validan contra la jornada/consentimiento vigente en el handler; no se aceptan escrituras directas desde controllers.

**Columnas generadas (MySQL 8):**
- `technician_shifts.active_shift_key`: `VARCHAR(26) GENERATED ALWAYS AS (CASE WHEN status IN ('active','paused') THEN technician_id ELSE NULL END) STORED`, unique `(active_shift_key)`.
- `tracking_consents.active_consent_key`: `VARCHAR(26) GENERATED ALWAYS AS (CASE WHEN revoked_at IS NULL THEN technician_id ELSE NULL END) STORED`, unique `(active_consent_key)`.

MySQL 8 no soporta índices parciales: las filas cerradas generan `NULL` y el unique permite múltiples `NULL`.

---

## 5. Commands

| Command | Handler | Reglas | Caller |
|---|---|---|---|
| `StartTechnicianShiftCommand` | `StartTechnicianShiftHandler` | BR-01, BR-09, BR-11, BR-12 | `ApiTrackingShiftController::start()` |
| `PauseTechnicianShiftCommand` | `PauseTechnicianShiftHandler` | BR-10 | `ApiTrackingShiftController::pause()` |
| `ResumeTechnicianShiftCommand` | `ResumeTechnicianShiftHandler` | BR-10 | `ApiTrackingShiftController::resume()` |
| `EndTechnicianShiftCommand` | `EndTechnicianShiftHandler` | BR-12 | `ApiTrackingShiftController::end()` |
| `UploadLocationBatchCommand` | `UploadLocationBatchHandler` | BR-03..BR-08, BR-21, BR-22 | `ApiTrackingLocationController::uploadBatch()` |
| `RecordTrackingConsentCommand` | `RecordTrackingConsentHandler` | BR-09 | `ApiTrackingConsentController::record()` |
| `RevokeTrackingConsentCommand` | `RevokeTrackingConsentHandler` | BR-09, BR-18 | `ApiTrackingConsentController::revoke()` |
| `CloseStaleShiftsCommand` | `CloseStaleShiftsHandler` | BR-11 | `CloseStaleShiftsMessageHandler` (scheduler) / `tracking:close-stale-shifts` (manual) |
| `PurgeTrackingRetentionCommand` | `PurgeTrackingRetentionHandler` | BR-18 | `PurgeTrackingRetentionMessageHandler` (scheduler) / `tracking:purge-retention` (manual) |
| `GenerateDailyTrackingSummariesCommand` | `GenerateDailyTrackingSummariesHandler` | BR-15, BR-25 | `GenerateDailyTrackingSummariesMessageHandler` (scheduler) / `tracking:generate-summaries` (manual) |

**Contratos:**

- `StartTechnicianShiftCommand`: `technicianId`, `shiftId`, `startedAt`, `consentId`, `consentVersion`. Idempotente por `shiftId`; rechaza si no hay consentimiento activo o si ya hay otra jornada abierta.
- `UploadLocationBatchCommand`: `technicianId`, `shiftId`, `batchId`, `points[]` (`clientEventId`, `recordedAt`, `latitude`, `longitude`, `accuracy`, `speed?`, `heading?`, `battery?`, `ticketId?`). Valida lote 1..500, idempotencia y cada punto; devuelve resultado por punto.
- `RecordTrackingConsentCommand`: `technicianId`, `version`, `textHash`, `acceptedAt`, `ip`, `userAgent`.
- `RevokeTrackingConsentCommand`: `technicianId`, `revokedAt`, `reason`; pausa la jornada activa con `consent_revoked`.
- Los comandos de consola son one-off/idempotentes y aceptan `--dry-run` cuando aplique.

**Errores de aplicación:** `ShiftNotFoundException`/`TrackingConsentNotFoundException` -> 404; `ShiftAlreadyOpenException`/`ConsentRequiredException` -> 409; validaciones de dominio -> 422; permisos -> 403; envelope JSON `{"error": "..."}`.

---

## 6. Queries

| Query | Handler | Response |
|---|---|---|
| `GetTrackingConfigQuery` | `GetTrackingConfigHandler` | `TrackingConfigResponse` |
| `GetTechnicianRouteQuery` | `GetTechnicianRouteHandler` | `TechnicianRouteResponse` (puntos, gaps, marcadores, `truncated`, `privacyBlurred`) |
| `GetTechnicianRouteSummaryQuery` | `GetTechnicianRouteSummaryHandler` | `TechnicianRouteSummaryResponse` (distancia, tiempos, paradas, velocidades, gaps, cobertura) |
| `GetTechnicianLastLocationQuery` | `GetTechnicianLastLocationHandler` | `TechnicianLastLocationResponse` (`stale`, `maxAgeMinutes`) |
| `GetTeamLastLocationsQuery` | `GetTeamLastLocationsHandler` | `TechnicianLastLocationResponse[]` filtrado por scope |
| `GetTrackingCoverageQuery` | `GetTrackingCoverageHandler` | `TrackingCoverageResponse[]` por día (`no_data` cuando aplica) |

**Reglas de lectura:** rango máximo 31 días; límite por defecto 2000 y máximo 5000 con `truncated`; orden por `recordedAt`, `receivedAt`, `id`; gap si delta temporal > 600 s o distancia > 1000 m; scoping por permiso; `TrackingAccessLog` se crea en cada query; el cliente nunca accede.

**Auditoría de lectura:** los Query Handlers escriben `TrackingAccessLog` vía `TrackingAccessLogWriter` (puerto de Application, implementado en Infrastructure). Es una excepción CQS deliberada y auditada: la query no muta datos de negocio, solo agrega el log append-only. El Domain no conoce el writer.

---

## 7. Domain Events

| Evento | Cuándo | Consumidor |
|---|---|---|
| `TechnicianShiftStarted` | Se inicia una jornada | `TrackingAuditSubscriber::onTechnicianShiftStarted()` (auditoría, async) |
| `TechnicianShiftPaused` | Se pausa una jornada | `CrossBcDomainEventHandler::onTechnicianShiftPaused()` (Notification, async) + `TrackingAuditSubscriber::onTechnicianShiftPaused()` (auditoría) |
| `TechnicianShiftResumed` | Se reanuda una jornada | `CrossBcDomainEventHandler::onTechnicianShiftResumed()` (Notification, async) + `TrackingAuditSubscriber::onTechnicianShiftResumed()` (auditoría) |
| `TechnicianShiftEnded` | Se cierra una jornada (manual o auto) | `TrackingAuditSubscriber::onTechnicianShiftEnded()` (auditoría, async) |
| `LocationBatchUploaded` | Se procesa un lote | `TrackingAuditSubscriber::onLocationBatchUploaded()` (auditoría, async) |
| `TrackingConsentRecorded` | Se registra consentimiento | `TrackingAuditSubscriber::onTrackingConsentRecorded()` (auditoría, async) |
| `TrackingConsentRevoked` | Se revoca consentimiento | `CrossBcDomainEventHandler::onTrackingConsentRevoked()` (Notification, async) + `TrackingAuditSubscriber::onTrackingConsentRevoked()` (auditoría) |
| `TrackingRetentionPurged` | Se ejecuta la purga | `TrackingAuditSubscriber::onTrackingRetentionPurged()` (auditoría, async) |

Los eventos se publican desde los handlers con `DomainEventPublisher`; los cross-BC usan `DomainEventMessage` -> `async_events`. BR-23 se mantiene: solo pausa, reanudación y revocación generan notificación; inicio, fin, lote, consentimiento registrado y purga solo van a auditoría. No se publican eventos con datos personales completos: solo IDs y metadatos mínimos.

---

## 8. Cross-BC Interactions

| BC origen | BC destino | Contrato (solo IDs) | Tipo |
|---|---|---|---|
| Tracking | Identity | `userId` autenticado, `employeeId` del técnico | sync, lectura |
| Tracking | Organization | `employeeId`, `serviceZoneId` para scoping de equipo | sync, lectura |
| Tracking | Support | `ticketId` y asignación activa (`releasedAt = null`) | sync, lectura |
| Tracking | Client | `siteId`/`terminalAssignmentId` para marcadores (target) | sync, lectura |
| Tracking | Notification | eventos de jornada/consentimiento | async |

Tracking no escribe tickets, stock, movimientos, empleados, clientes ni contratos. Las lecturas cross-BC usan DBAL/read models o Queries de Application; Tracking no inyecta repositorios de dominio ajenos.

---

## 9. Wiring

| Disparador | Tipo | Caller real |
|---|---|---|
| `POST /api/v1/tracking/shifts` | Command | `ApiTrackingShiftController::start()` -> `StartTechnicianShiftHandler` |
| `POST /api/v1/tracking/shifts/{id}/pause` | Command | `ApiTrackingShiftController::pause()` -> `PauseTechnicianShiftHandler` |
| `POST /api/v1/tracking/shifts/{id}/resume` | Command | `ApiTrackingShiftController::resume()` -> `ResumeTechnicianShiftHandler` |
| `POST /api/v1/tracking/shifts/{id}/end` | Command | `ApiTrackingShiftController::end()` -> `EndTechnicianShiftHandler` |
| `POST /api/v1/tracking/locations/batch` | Command | `ApiTrackingLocationController::uploadBatch()` -> `UploadLocationBatchHandler` |
| `POST /api/v1/tracking/consent` | Command | `ApiTrackingConsentController::record()` -> `RecordTrackingConsentHandler` |
| `DELETE /api/v1/tracking/consent` | Command | `ApiTrackingConsentController::revoke()` -> `RevokeTrackingConsentHandler` |
| `GET /api/v1/tracking/config` | Query | `ApiTrackingConfigController::show()` -> `GetTrackingConfigHandler` |
| `GET /api/v1/tracking/technicians/{id}/route` | Query | `ApiTrackingRouteController::route()` -> `GetTechnicianRouteHandler` |
| `GET /api/v1/tracking/technicians/{id}/summary` | Query | `ApiTrackingRouteController::summary()` -> `GetTechnicianRouteSummaryHandler` |
| `GET /api/v1/tracking/technicians/{id}/last-location` | Query | `ApiTrackingRouteController::lastLocation()` -> `GetTechnicianLastLocationHandler` |
| `GET /api/v1/tracking/team/last-locations` | Query | `ApiTrackingTeamController::lastLocations()` -> `GetTeamLastLocationsHandler` |
| `GET /api/v1/tracking/technicians/{id}/coverage` | Query | `ApiTrackingRouteController::coverage()` -> `GetTrackingCoverageHandler` |
| `tracking:close-stale-shifts` | Command | `CloseStaleShiftsMessageHandler` (scheduler) / CLI manual -> `CloseStaleShiftsHandler` |
| `tracking:purge-retention` | Command | `PurgeTrackingRetentionMessageHandler` (scheduler) / CLI manual -> `PurgeTrackingRetentionHandler` |
| `tracking:generate-summaries` | Command | `GenerateDailyTrackingSummariesMessageHandler` (scheduler) / CLI manual -> `GenerateDailyTrackingSummariesHandler` |
| `TechnicianShiftStarted` / `Ended` / `LocationBatchUploaded` / `TrackingConsentRecorded` / `TrackingRetentionPurged` | Event | handlers -> `DomainEventPublisher` -> `TrackingAuditSubscriber` (audit, async) |
| `TechnicianShiftPaused` / `Resumed` / `TrackingConsentRevoked` | Event | handlers -> `DomainEventPublisher` -> `CrossBcDomainEventHandler` (Notification, async) + `TrackingAuditSubscriber` (audit) |
| `TrackingAccessLogWriter` | Service | Query Handlers de ruta/summary/last/team/coverage -> `TrackingAccessLogWriter` (audit) |

**Cadena de scheduler (única):** `src/Schedule.php` -> `RecurringMessage(new CloseStaleShiftsMessage())` -> `CloseStaleShiftsMessageHandler` -> `CloseStaleShiftsHandler`. Igual para `PurgeTrackingRetentionMessage` y `GenerateDailyTrackingSummariesMessage`. Los comandos CLI son adaptadores manuales que invocan el mismo handler; el scheduler nunca llama al handler directamente.

Los controllers son `Target` hasta implementar 017; deben crearse en `src/app/Tracking/Presentation/Http/` y verificar wiring con `composer wiring`.

---

## 10. API Endpoints

| Método | Ruta | Permiso | Request | Response |
|---|---|---|---|---|
| POST | `/api/v1/tracking/shifts` | `tracking.capture` | `{shiftId, startedAt, consentId?, consentVersion?}` | `201 {data: TechnicianShiftResponse}` |
| POST | `/api/v1/tracking/shifts/{id}/pause` | `tracking.capture` | `{reason}` | `200 {data: TechnicianShiftResponse}` |
| POST | `/api/v1/tracking/shifts/{id}/resume` | `tracking.capture` | `{}` | `200 {data: TechnicianShiftResponse}` |
| POST | `/api/v1/tracking/shifts/{id}/end` | `tracking.capture` | `{endedAt}` | `200 {data: TechnicianShiftResponse}` |
| POST | `/api/v1/tracking/locations/batch` | `tracking.capture` | `{shiftId, batchId, points[]}` | `200 {data: {accepted, duplicate, rejected, results[]}}` |
| POST | `/api/v1/tracking/consent` | `tracking.capture` | `{version, textHash, acceptedAt}` | `201 {data: TrackingConsentResponse}` |
| DELETE | `/api/v1/tracking/consent` | `tracking.capture` | `{reason}` | `204` |
| GET | `/api/v1/tracking/config` | `tracking.capture` | - | `{data: TrackingConfigResponse}` |
| GET | `/api/v1/tracking/technicians/{id}/route` | `tracking.view_own`/`view_team`/`view_all` | `?from=&to=&limit=` | `{data: TechnicianRouteResponse}` |
| GET | `/api/v1/tracking/technicians/{id}/summary` | `tracking.view_own`/`view_team`/`view_all` | `?from=&to=` | `{data: TechnicianRouteSummaryResponse}` |
| GET | `/api/v1/tracking/technicians/{id}/last-location` | `tracking.view_own`/`view_team`/`view_all` | `?maxAgeMinutes=` | `{data: TechnicianLastLocationResponse}` |
| GET | `/api/v1/tracking/team/last-locations` | `tracking.view_team`/`view_all` | `?maxAgeMinutes=` | `{data: TechnicianLastLocationResponse[]}` |
| GET | `/api/v1/tracking/technicians/{id}/coverage` | `tracking.view_own`/`view_team`/`view_all` | `?from=&to=` | `{data: TrackingCoverageResponse[]}` |

**Errores:** 401 sin token; 403 sin permiso/scope; 404 recurso fuera de scope; 409 consentimiento/jornada; 422 validación/rango/lote; 500 con envelope JSON. No hay endpoints PUT/PATCH/DELETE de puntos.

---

## 11. Console Commands

| Comando | Propósito | Caller |
|---|---|---|
| `tracking:close-stale-shifts` | Cierra jornadas abiertas >16 h con `autoClosed=true` | CLI manual; scheduler vía `CloseStaleShiftsMessageHandler`, cada 15 min |
| `tracking:purge-retention --resource=locations|summaries|consents|uploads|access-logs [--dry-run]` | Purga según retención; nunca consentimientos activos | CLI manual; scheduler vía `PurgeTrackingRetentionMessageHandler`, diario |
| `tracking:generate-summaries --date=YYYY-MM-DD [--dry-run]` | Recalcula summaries diarios desde puntos | CLI manual; scheduler vía `GenerateDailyTrackingSummariesMessageHandler`, diario |

Los comandos son idempotentes, registran conteos y no exponen API/web. Los mensajes del scheduler viven en `src/app/Tracking/Infrastructure/Messenger/` (`CloseStaleShiftsMessage`, `PurgeTrackingRetentionMessage`, `GenerateDailyTrackingSummariesMessage`) y sus handlers delegan en los `*Handler` de Application.

---

## 12. Preguntas abiertas / pendientes

| # | Pregunta / pendiente | Decisión | Dueño | Estado |
|---|---|---|---|---|
| OQ-01 | ¿Dónde vive Tracking: BC nuevo o dentro de Organization? | BC nuevo `App\Tracking`; ADR-014 aceptado (2026-11-11) | Arquitectura | resuelta; B-01 cerrado |
| OQ-02 | ¿Cómo se modela el equipo para `tracking.view_team`? | `ServiceZone.supervisorEmployeeId` (target Organization); v1 sin team devuelve 403 hasta implementarlo | Arquitectura/Organization | resuelta para contrato; blocker B-02 para team |
| OQ-03 | ¿Geofence en v1? | Fuera de v1; target 020 | Negocio | resuelta |
| OQ-04 | ¿Retención exacta? | Puntos 90 días; summaries/uploads/access logs 12 meses; consentimientos 5 años | Negocio/Seguridad | resuelta |
| OQ-05 | ¿Difuminar extremos? | Sí por defecto para own/team (500 m, 15 min); exacto para `view_all`; configurable | Negocio/Seguridad | resuelta |
| OQ-06 | ¿API de access logs? | No en v1; consulta por BD/reporte operativo | Seguridad | resuelta |
| OQ-07 | ¿Tracking fuera de jornada? | No; solo `active`/`paused` dentro de ventana | Negocio | resuelta |
| OQ-08 | ¿Catálogo de motivos de pausa? | Texto libre 1..255 + catálogo sugerido en frontend; no bloquea | Negocio | resuelta |
| OQ-09 | ¿Permisos nuevos? | `tracking.capture`, `tracking.view_own`, `tracking.view_team`, `tracking.view_all`; seed en Identity | Seguridad | resuelta |
| OQ-10 | ¿UI de mapas? | Frontend separado 020/Expo; este spec solo API | Arquitectura | resuelta |

**Blockers:** B-01 resuelto (ADR-014 aceptado); B-02 `ServiceZone.supervisorEmployeeId` para team; B-03 seed de permisos; B-04 app nativa/020 para captura real. Los blockers no cambian el contrato API ni las reglas de privacidad.

---

## 13. Definition of Done

- Entidades, migraciones, repositorios y custom types implementados; `doctrine:schema:validate` sin drift.
- Commands/queries/handlers con tests Unit y de integración; idempotencia, scoping, retención y privacidad cubiertos.
- Endpoints `/api/v1/tracking/*` con permisos `tracking.*` y envelope de errores; OpenAPI regenerado.
- `tracking:close-stale-shifts`, `tracking:purge-retention` y `tracking:generate-summaries` programados y con `--dry-run`.
- Eventos publicados y consumidos por Notification; sin datos personales innecesarios.
- No se crean templates Twig ni controllers Stimulus; las CA visuales se validan en 020.
- `composer check` verde y `php bin/spec-check.php` sin errores.
- ADR-014 aceptado y seed de permisos resuelto antes de implementar; blockers B-02..B-04 documentados y aceptados.
