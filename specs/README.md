# Specs — Reglas de autoría y verificación

> **Propósito:** un spec define **qué se construye, por qué y cómo se acepta**. No es documentación "as-built".
> El estado real (%, gaps, tests) vive en [`CONTEXT.md`](../CONTEXT.md) §2 y [`docs/history.md`](../docs/history.md).

---

## 1. Regla de oro

Ningún cambio de comportamiento entra al repo sin spec aprobado. Si es un fix pequeño, se sustituye por una descripción de 3 líneas aprobada por el humano (ver [`docs/ai-protocol.md`](../docs/ai-protocol.md) §3).

Un spec responde:

1. **Qué** se construye (alcance).
2. **Por qué** (regla de negocio / requisito).
3. **Cómo se acepta** (criterios verificables).
4. **Desde dónde se dispara** (Wiring: caller real de cada Command/Query/Event).
5. **Qué queda fuera** (no-alcance explícito).

Lo que **no** va en el spec: porcentajes de avance, conteos de tests, "estado actual del código". Eso se consulta en `CONTEXT.md`.

---

## 2. Nombre y ubicación

```
specs/{NNN}-{bc}/spec.md
```

- `NNN`: 3 dígitos (`001`, `002`, ...).
- Sufijo opcional de una letra para variantes: `010a`, `010b`.
- `{bc}`: bounded context o tema en kebab-case.
- Un solo `spec.md` por carpeta. `tasks.md`/`plan.md` son opcionales y complementarios.

**IDs únicos.** El número identifica el spec para siempre; no se reutiliza. Si hay dos carpetas con el mismo `NNN` (caso actual `001-identity-spec` y `001-organization-spec`), es una excepción registrada en el baseline hasta su renumeración.

---

## 3. Cabecera obligatoria

Todo `spec.md` empieza con:

```markdown
# Spec: <Nombre>

**Spec path**: `specs/{NNN}-{bc}/spec.md`
**Status**: draft | approved | implemented | deprecated | superseded
**Owner**: <humano que aprueba>
**Requirements**: `REQ-<BC>-NNN` (ver `docs/requirements.md`)
**Created**: YYYY-MM-DD
**Updated**: YYYY-MM-DD
```

Estados canónicos (en inglés, minúsculas):

| Estado | Significado |
|---|---|
| `draft` | En redacción; no se implementa. |
| `approved` | Aprobado por el humano y QA-Reviewer; listo para implementar. |
| `implemented` | Implementado y con evidencia de gates. |
| `deprecated` | Ya no aplica; se conserva por trazabilidad. |
| `superseded` | Reemplazado por otro spec (indicar cuál). |

---

## 4. Secciones obligatorias

| Sección | Contenido mínimo |
|---|---|
| `## 1. Descripción General` | Problema, alcance y no-alcance. |
| `## 2. Business Rules` (o `Reglas de Negocio`) | Reglas numeradas con criterio de aceptación. |
| `## 3. Criterios de Aceptación` | Tabla Given/When/Then o checklist verificable. |
| `## 4. Aggregates` | Entidades, VOs, invariantes. |
| `## 5. Commands` | Comandos + handler + reglas que aplican. |
| `## 6. Queries` | Queries + response DTO. |
| `## 7. Domain Events` | Eventos publicados y consumidores. |
| `## 8. Cross-BC Interactions` | Solo IDs entre BCs; eventos async. |
| `## 9. Wiring` | Disparador real de cada Command/Query/Event. |
| `## 10. API Endpoints` | Ruta, permiso, request/response. |
| `## 11. Console Commands` | Comando, propósito, caller (cron/operador). |
| `## 12. Preguntas abiertas / pendientes` | Decisiones no resueltas y fuera de alcance. |

### 4.1 Frontera frontend/backend (ADR-012)

- Los specs definen **dominio, API y contratos**; **ningún spec puede exigir construir nuevas pantallas, templates Twig ni controllers Stimulus**.
- La UI Twig existente es **legacy**: se puede describir como estado actual o como redirect de compatibilidad, pero no como entregable nuevo.
- Toda UI nueva vive en el frontend separado (`specs/020-frontend-shell`) y consume exclusivamente `/api/v1`.
- Si una funcionalidad necesita UI, el spec debe expresar el contrato API y remitir los criterios de aceptación visuales al spec de frontend; no se agregan tareas Twig.

El gate `spec-check` valida hoy: `**Status**`, `Business Rules` y `Wiring`. Las demás secciones se exigen en la revisión de specs (fase siguiente).

---

## 5. Wiring

Cada Command, Query, Domain Event y Subscriber debe declarar **desde dónde se dispara**:

```markdown
## 9. Wiring

| Disparador | Tipo | Caller real |
|---|---|---|
| `POST /api/v1/inventory/transfers` | Command | `ApiInventoryTransferController::create()` |
| `inventory:cleanup-reservations` | Command | cron `config/packages/messenger.yaml` |
| `TransferCreated` | Event | `TransferNotificationSubscriber` |
```

Regla: si no hay caller real, el código es huérfano y no entra (Apéndice A, regla 11). Se verifica con `composer wiring` y CodeGraph (`codegraph_callers`).

---

## 6. Verificación automática

```bash
php bin/spec-check.php     # o: composer spec
```

- **Errores** (bloquean): spec sin `**Status**`, sin `Business Rules`, sin `Wiring`, carpeta con ID inválido o ID duplicado no baselined.
- **Warnings** (no bloquean): estado no canónico (deuda de normalización).
- Las violaciones preexistentes aceptadas están en [`specs/.spec-check-baseline.txt`](./.spec-check-baseline.txt). **Cada línea debe eliminarse al revisar el spec**; una violación nueva no listada falla el gate.

El gate corre en CI (job `spec`) y en `composer check`.

---

## 7. Índice de specs

| ID | Tema / BC | Spec |
|---|---|---|
| 001 | Identity | [`001-identity-spec/spec.md`](./001-identity-spec/spec.md) |
| 001 | Organization | [`001-organization-spec/spec.md`](./001-organization-spec/spec.md) |
| 002 | Client | [`002-client/spec.md`](./002-client/spec.md) |
| 003 | Support | [`003-support/spec.md`](./003-support/spec.md) |
| 004 | Inventory | [`004-inventory/spec.md`](./004-inventory/spec.md) |
| 005 | Location | [`005-location/spec.md`](./005-location/spec.md) |
| 006 | Notification | [`006-notification/spec.md`](./006-notification/spec.md) |
| 007 | Expense | [`007-expense/spec.md`](./007-expense/spec.md) |
| 009 | Cross-BC | [`009-cross-bc/spec.md`](./009-cross-bc/spec.md) |
| 010a | Employee-User invariant | [`010a-employee-user-invariant/spec.md`](./010a-employee-user-invariant/spec.md) |
| 010b | SparePart request scope | [`010b-sparepart-request-scope/spec.md`](./010b-sparepart-request-scope/spec.md) |
| 011 | Notifications stock requests | [`011-notifications-stock-requests/spec.md`](./011-notifications-stock-requests/spec.md) |
| 012 | Multi-item request | [`012-multi-item-request/spec.md`](./012-multi-item-request/spec.md) |
| 013 | ATM module tree | [`013-atm-module-tree/spec.md`](./013-atm-module-tree/spec.md) |
| 014 | Governance | [`014-governance/spec.md`](./014-governance/spec.md) |
| 015 | Parts lifecycle | [`015-parts-lifecycle/spec.md`](./015-parts-lifecycle/spec.md) |
| 016 | Procurement costing | [`016-procurement-costing/spec.md`](./016-procurement-costing/spec.md) |
| 017 | Field tracking | [`017-field-tracking/spec.md`](./017-field-tracking/spec.md) |
| 018 | Legacy migration | [`018-legacy-migration/spec.md`](./018-legacy-migration/spec.md) |
| 019 | Analytics/BI | [`019-analytics-bi/spec.md`](./019-analytics-bi/spec.md) |
| 020 | Frontend shell | [`020-frontend-shell/spec.md`](./020-frontend-shell/spec.md) |
| 021 | Inventory stock entry | [`021-inventory-stock-entry/spec.md`](./021-inventory-stock-entry/spec.md) |

### Excepciones conocidas

- **`001` duplicado** (`identity` y `organization`): se conserva por trazabilidad histórica; el baseline lo acepta. Renumerar al revisar ambos specs.
- **`008` ausente**: no existe spec con ese número. Si fue intencional, documentarlo aquí; si no, crear el spec o corregir la secuencia.
