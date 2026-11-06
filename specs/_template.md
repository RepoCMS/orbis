# Spec: <Nombre del spec>

**Spec path**: `specs/{NNN}-{bc}/spec.md`
**Status**: draft
**Owner**: <humano que aprueba>
**Requirements**: `REQ-<BC>-NNN` (ver `docs/requirements.md`)
**Created**: YYYY-MM-DD
**Updated**: YYYY-MM-DD

---

## 1. Descripción General

<Problema que resuelve, alcance y no-alcance explícito.>

**No-alcance:** <qué NO se construye en este spec.>

---

## 2. Business Rules

| ID | Regla | Criterio de aceptación |
|---|---|---|
| BR-01 | <regla de negocio> | <cómo se verifica> |

---

## 3. Criterios de Aceptación

| Escenario | Given | When | Then |
|---|---|---|---|
| CA-01 | <contexto> | <acción> | <resultado observable> |

---

## 4. Aggregates

| Aggregate / Entity | Invariantes |
|---|---|
| <Nombre> | <invariante> |

**Value Objects:** <lista>
**Enums:** <lista>

---

## 5. Commands

| Command | Handler | Reglas que aplica |
|---|---|---|
| `<Action><Resource>Command` | `<Action><Resource>Handler` | BR-01 |

---

## 6. Queries

| Query | Handler | Response DTO |
|---|---|---|
| `<Find\|List><Resource>Query` | `<Find\|List><Resource>Handler` | `<Resource>Response` |

---

## 7. Domain Events

| Event | Se publica cuando | Consumidor |
|---|---|---|
| `<Resource><Action>` | <condición> | <subscriber / BC> |

---

## 8. Cross-BC Interactions

| BC origen | BC destino | Contrato (solo IDs) | Tipo |
|---|---|---|---|
| <BC> | <BC> | `<id>` | sync / async |

---

## 9. Wiring

| Disparador | Tipo | Caller real |
|---|---|---|
| `<ruta HTTP / comando CLI / evento>` | Command / Query / Event | `<Clase::método>` |

> Regla: todo Command/Query/Event debe tener al menos un caller real. Verificar con `composer wiring` y CodeGraph.

---

## 10. API Endpoints

| Método | Ruta | Permiso | Request | Response |
|---|---|---|---|---|
| POST | `/api/v1/<bc>/<recurso>` | `<recurso>.action` | `<DTO>` | `<DTO>` |

---

## 11. Console Commands

| Comando | Propósito | Caller |
|---|---|---|
| `<bc>:<action>` | <propósito> | cron / operador / manual |

---

## 12. Preguntas abiertas / pendientes

| # | Pregunta / pendiente | Dueño | Estado |
|---|---|---|---|
| 1 | <decisión no resuelta> | <humano> | abierta |
