# Feature Specification: Expense Management

**Spec path**: `specs/007-expense/spec.md`
**Created**: 2026-06-17
**Updated**: 2026-10-27
**Status**: implemented (base 100%; rediseño de viáticos pendiente)

---

## 1. Descripción General

El Bounded Context **Expense** gestiona los gastos operativos y los viáticos de los técnicos de campo.

**Decisiones centrales:**

- El viático (`CashAdvance`) pertenece a un **empleado elegible**, no a un ticket. Puede ser para una llamada, un viaje a otra zona, pruebas de laboratorio, capacitación o un proyecto; los tickets son referencias opcionales de costeo.
- **No hay un tope fijo de viático.** El monto se **proyecta** con el histórico de liquidaciones por ticket/propósito/zona/cliente. Si el monto se aparta del rango proyectado, se exige motivo; no se bloquea por un límite arbitrario.
- **El coordinador o quien tenga el permiso asigna el viático.** Finance no aprueba cada viático; **audita cada gasto** de la liquidación (item por item).
- El beneficiario **confirma la recepción en el sistema**. Sin confirmación no se puede enviar la liquidación.
- Todo se registra con auditoría append-only; no se entrega dinero sin registro.

Flujo: proyección → asignación → entrega → confirmación → gasto → liquidación → auditoría por gasto.

---

## 2. Business Rules (Reglas de Negocio)

| # | Regla |
|---|-------|
| EX‑01 | **Rechazo por item**: en gastos operativos, los items individuales pueden rechazarse sin afectar el resto. |
| EX‑02 | **Evidencia obligatoria**: para ciertos tipos de gasto, la evidencia (foto/recibo) es obligatoria antes de enviar la liquidación. |
| EX‑03 | **Items aprobados se mantienen**: al reenviar una liquidación, los items previamente aprobados se conservan. |
| EX‑04 | **Plazo configurable**: el plazo para liquidar un viático es configurable por política (default 5 días hábiles desde la entrega). No se codifica “3 días” en el Domain. |
| EX‑05 | **Viático por empleado, no por ticket**: el viático pertenece a un empleado y a un período/propósito. Puede no estar asociado a ninguna llamada: viaje a otra zona, pruebas de laboratorio, capacitación o proyecto. Los tickets son referencias opcionales de costeo. |
| EX‑06 | **Elegibilidad configurable**: solo empleados activos y elegibles pueden recibir viáticos. La elegibilidad se configura por empleado, perfil o rol; por defecto se deniega. Un perfil de técnico de software puede ser elegible si la regla lo permite. |
| EX‑07 | **Ciclo obligatorio**: `requested → approved → outstanding (entregado) → pending_review → settled`. No hay entrega sin asignación previa ni liquidación sin gasto auditado. |
| EX‑08 | **Asignación sin aprobación de Finance**: el coordinador/jefe de zona con `expense.advance.approve` asigna el viático. Finance no aprueba cada viático; audita los gastos. El beneficiario no puede asignarse su propio viático. |
| EX‑09 | **Liquidación con comprobantes**: la liquidación debe estar aprobada (`OperatingExpense`), tener items con evidencia y pertenecer al mismo empleado. El sistema calcula gastado, saldo y dirección (`tech_to_company`, `company_to_tech`, `no_balance`). |
| EX‑10 | **Notificación por correo**: toda transición (solicitud, asignación, rechazo, entrega, confirmación, liquidación, auditoría, vencimiento, cancelación) notifica por email a empleado, solicitante, coordinador y Finance según corresponda. |
| EX‑11 | **Auditoría append-only**: cada transición, cambio de monto, asignación, entrega, comprobante y decisión se registra con actor, fecha, estado anterior/nuevo y motivo. No se borra ni se sobrescribe historial. |
| EX‑12 | **Inmutabilidad después de asignar**: el monto y los datos del viático no se editan después de `approved`; un cambio exige cancelar/rechazar y crear una nueva solicitud. |
| EX‑13 | **Antifraude**: número de viático único, no duplicar viáticos activos del mismo empleado en períodos superpuestos, comprobante de entrega obligatorio, hash de evidencia para detectar recibos repetidos y reporte de viáticos vencidos. |
| EX‑14 | **Vencimiento derivado**: “vencido” es una condición calculada desde `deliveredAt + plazo`, no un estado que impida liquidar. Se notifica antes, al vencer y después. |
| EX‑15 | **Sin tope fijo**: no existe un límite duro de monto. El monto se proyecta con el histórico de liquidaciones; si se aparta del rango proyectado, se exige `deviationReason`. |
| EX‑16 | **Proyección histórica**: el sistema calcula un monto sugerido y un rango (mínimo/promedio/máximo) a partir de liquidaciones aprobadas, agrupadas por ticket/propósito/zona/cliente y período. La proyección es una referencia, no una aprobación. |
| EX‑17 | **Asignación por coordinador**: el coordinador o usuario con `expense.advance.approve` asigna el monto y el propósito. La asignación queda auditada; no requiere aprobación de Finance por evento. |
| EX‑18 | **Auditoría por gasto**: Finance o quien tenga `expense.advance.audit` audita **cada item** de la liquidación, no por muestreo. Cada item se aprueba o rechaza con motivo. |
| EX‑19 | **Urgencia**: fuera de horario o emergencia, el coordinador con `expense.advance.approve` puede asignar y entregar con `approvalMode=urgent` y motivo. Finance audita los gastos después; no se requiere ratificación previa. |
| EX‑20 | **Confirmación de recepción obligatoria**: el beneficiario confirma en el sistema que recibió el viático. Sin `receiptConfirmedAt` no se puede enviar la liquidación; la entrega sí puede registrarse antes. |
| EX‑21 | **Viático sin ticket**: `purposeType` clasifica el motivo (`incident`, `zone_travel`, `lab_test`, `training`, `project`, `other`). No se exige ticket para viajes, laboratorio, capacitación o proyectos. |
| EX‑22 | **Registro de la excepción**: toda urgencia o desvío de proyección registra motivo, actor, monto y referencia. Sin ese registro no se entrega. |

---

## 3. Lifecycle

```
REQUESTED ──assign──► APPROVED ──deliver──► OUTSTANDING ──submit settlement──► PENDING_REVIEW
    │                     │                        ▲                                  │
    │                     │                        │                                  ├──audit──► SETTLED
    ├──reject──► REJECTED  └──cancel──► CANCELLED   └──────changes requested───────────┘
    │                                                      (CHANGES_REQUESTED)
    └──cancel──► CANCELLED
```

- `REQUESTED`: solicitud creada por coordinador o usuario con `expense.advance.request`.
- `APPROVED`: asignada por coordinador o usuario con `expense.advance.approve`; aún no entregada.
- `OUTSTANDING`: dinero entregado; pendiente de liquidar.
- `PENDING_REVIEW`: liquidación enviada; pendiente de auditoría de gastos.
- `CHANGES_REQUESTED`: liquidación rechazada; el empleado corrige y reenvía.
- `SETTLED`: liquidación auditada y aprobada; viático cerrado.
- `REJECTED`: solicitud rechazada; no se puede editar, se clona en una nueva.
- `CANCELLED`: solicitud asignada o pendiente cancelada antes de entregar; no aplica después de entregar.
- `overdue` es una bandera/consulta, no un estado.

**`approvalMode`** (`standard`, `urgent`) indica cómo se asignó. No hay aprobación de Finance por evento; la auditoría es sobre los gastos de la liquidación.

---

## 4. Entidades

### 4.1 CashAdvance — `cash_advances` (target)

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | `CashAdvanceIdValueObject` | ULID |
| `advanceNumber` | string | Único e inmutable |
| `employeeId` | string | Beneficiario (Org BC) |
| `requestedBy` | string | Coordinador/solicitante (Identity BC) |
| `amount` | `MoneyValueObject` | Monto asignado; decimal, no float |
| `currency` | string | Default `USD` |
| `purposeType` | `CashAdvancePurposeType` | incident / zone_travel / lab_test / training / project / other |
| `purpose` | string | Detalle del motivo |
| `destination` | ?string | Destino/zona |
| `ticketIds` | string[] | Referencias opcionales; no es obligatorio que exista ticket |
| `periodStart`, `periodEnd` | `DateTimeImmutable` | Período cubierto |
| `status` | `CashAdvanceStatus` | Ver §3 |
| `approvalMode` | `CashAdvanceApprovalMode` | standard / urgent |
| `projectedAmount` | ?`MoneyValueObject` | Sugerido por histórico |
| `projectionLow`, `projectionHigh` | ?`MoneyValueObject` | Rango histórico |
| `projectionSampleSize` | ?int | Muestras usadas |
| `projectionBasis` | ?string | Criterio (ticket/propósito/zona/cliente) |
| `deviationReason` | ?string | Obligatorio si se aparta del rango proyectado |
| `urgentReason` | ?string | Obligatorio en `urgent` |
| `approvedBy`, `approvedAt` | ?string/?datetime | Asignación |
| `rejectedBy`, `rejectedAt`, `rejectionReason` | ?string/?datetime/?string | Rechazo |
| `deliveredBy`, `deliveredAt` | ?string/?datetime | Entrega |
| `deliveryMethod` | ?`CashDeliveryMethod` | cash / transfer / check |
| `deliveryVoucherPath` | ?string | Comprobante de entrega |
| `receiptConfirmedBy` | ?string | Usuario beneficiario que confirma |
| `receiptConfirmedAt` | ?datetime | Confirmación obligatoria para liquidar |
| `settlementDeadlineAt` | ?datetime | Calculado al entregar |
| `settlementExpenseId` | ?string | Liquidación vinculada |
| `settlementDirection` | ?`SettlementDirection` | Dirección del saldo |
| `settledAt` | ?datetime | Cierre |
| `cancelledBy`, `cancelledAt`, `cancelReason` | ?string/?datetime/?string | Cancelación |
| `overdueAt`, `lastOverdueNoticeAt` | ?datetime | Control de vencimiento |
| `createdAt`, `updatedAt`, `deletedAt` | datetime | Auditoría |

**Invariantes**

- `amount > 0` y `currency` válida.
- No se entrega si `status !== APPROVED`.
- No hay tope fijo; si `amount` está fuera de `[projectionLow, projectionHigh]`, existe `deviationReason`.
- `approvalMode=urgent` exige `urgentReason`.
- No se liquida si no existe `CashAdvanceSettlement` aprobado.
- No se envía a liquidación si `receiptConfirmedAt` es null; la confirmación la hace el beneficiario.
- `employeeId` debe estar activo y ser elegible al solicitar y al entregar.
- `employeeId` no puede ser `approvedBy`; el beneficiario no se asigna su propio viático.
- `deliveredAt >= approvedAt` y `settledAt >= deliveredAt`.
- No se elimina un viático después de `REQUESTED`; solo se cancela/rechaza con motivo.

### 4.2 CashAdvanceEligibilityRule — `cash_advance_eligibility_rules` (nuevo)

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | ULID | Identificador |
| `subjectType` | `EligibilitySubjectType` | `employee` / `profile` / `role` |
| `subjectRef` | string | ID de empleado, código de perfil o código de rol |
| `enabled` | bool | Permite o deniega |
| `validFrom`, `validTo` | datetime | Vigencia |
| `reason` | ?string | Justificación |
| `createdBy` | string | Quién configura |
| `createdAt`, `updatedAt` | datetime | Auditoría |

**Precedencia:** regla `employee` > `profile` > `role` > denegar por defecto. Una regla de empleado `enabled=false` gana sobre cualquier regla de perfil/rol.

### 4.3 CashAdvanceSettlement — `cash_advance_settlements` (nuevo)

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | ULID | Identificador |
| `cashAdvanceId` | string | Viático |
| `expenseId` | ?string | `OperatingExpense` aprobado; null solo para devolución total |
| `type` | `SettlementType` | `expenses` / `full_refund` |
| `advanceAmount` | `MoneyValueObject` | Monto entregado |
| `spentAmount` | `MoneyValueObject` | Suma de items auditados |
| `balanceAmount` | `MoneyValueObject` | `advance - spent` (puede ser negativo) |
| `direction` | `SettlementDirection` | `tech_to_company` / `company_to_tech` / `no_balance` |
| `status` | `SettlementStatus` | `submitted` / `approved` / `rejected` |
| `submittedBy`, `submittedAt` | string/datetime | Empleado |
| `reviewedBy`, `reviewedAt` | ?string/?datetime | Auditor |
| `rejectionReason` | ?string | Obligatorio al rechazar |
| `createdAt` | datetime | Auditoría |

Un viático tiene una liquidación activa; las rechazadas quedan como historial.

### 4.4 OperatingExpense — `operating_expenses` (existente, ajustar)

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | `OperatingExpenseIdValueObject` | ULID |
| `sequence` | int | Secuencia |
| `employeeId` | string | Debe coincidir con el viático |
| `reason` | string | Motivo |
| `startDate`, `endDate` | datetime | Período |
| `status` | `ExpenseStatus` | draft / submitted / approved / rejected |
| `cashAdvanceId` | ?string | Viático que liquida (opcional si es reembolso) |
| `ticketIds` | string[] | **Solo costeo**, no dueño del gasto |
| `submittedAt`, `approvedBy`, `approvedAt` | datetime/string | Auditoría |

### 4.5 ExpenseItem — `expense_items` (existente, ajustar)

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | `ExpenseItemIdValueObject` | ULID |
| `type` | `ExpenseItemType` | Tipo de gasto |
| `amount` | `MoneyValueObject` | Monto positivo |
| `evidenceRequired` | bool | Según tipo |
| `evidencePath` | ?string | Comprobante |
| `evidenceHash` | ?string | SHA-256 para detectar duplicados |
| `ticketIds` | string[] | Referencias opcionales de costeo |
| `notes` | ?string | Detalle |
| `status` | `ExpenseItemStatus` | pending / approved / rejected |
| `reviewedBy`, `reviewedAt`, `rejectionReason` | ?string/?datetime/?string | Auditoría |

### 4.6 CashAdvanceAuditLog — `cash_advance_audit_logs` (nuevo)

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | ULID | Identificador |
| `cashAdvanceId` | string | Viático |
| `action` | `CashAdvanceAuditAction` | request / approve / reject / deliver / confirm_receipt / submit_settlement / approve_settlement / reject_settlement / cancel / overdue_notice |
| `fromStatus`, `toStatus` | ?string | Transición |
| `actorId` | string | Quién ejecuta |
| `reason` | ?string | Motivo |
| `metadata` | json | Montos, rutas, hashes, referencias |
| `createdAt` | datetime | Inmutable |

---

## 5. Commands

### 5.1 Implementados (15)

`CreateOperatingExpense`, `UpdateOperatingExpense`, `AddExpenseItem`, `SubmitExpense`, `ApproveOperatingExpense`, `ApproveExpenseItem`, `RejectExpenseItem`, `ResubmitExpense`, `DeleteOperatingExpense`, `UploadEvidence`, `CreateCashAdvance`, `UpdateCashAdvance`, `SettleCashAdvance`, `CheckOverdueCashAdvances`, `ImportOperatingExpenses` (CLI).

### 5.2 Target: nuevos o a modificar

| Command | Estado | Regla |
|---|---|---|
| `RequestCashAdvance` | Nuevo | Crea `REQUESTED`; valida empleado activo/elegible, propósito, período y duplicados; calcula proyección histórica. No aplica tope fijo. |
| `ApproveCashAdvance` | Nuevo | Coordinador o `expense.advance.approve` asigna monto; prohíbe autoasignación del beneficiario; exige `deviationReason` si se aparta del rango; pasa a `APPROVED`. |
| `RejectCashAdvance` | Nuevo | Exige motivo; `REQUESTED → REJECTED`; notifica. |
| `DeliverCashAdvance` | Nuevo | Solo `expense.advance.deliver`; exige `APPROVED`, comprobante y método; pasa a `OUTSTANDING`; calcula deadline. |
| `ConfirmCashAdvanceReceipt` | Nuevo | El beneficiario confirma recepción; registra `receiptConfirmedBy`/`receiptConfirmedAt`; sin confirmación no se puede liquidar. |
| `SubmitCashAdvanceSettlement` | Nuevo | Exige recepción confirmada, `OperatingExpense` aprobado o devolución total; calcula saldo/dirección; `OUTSTANDING → PENDING_REVIEW`. |
| `ApproveCashAdvanceSettlement` | Nuevo | Solo `expense.advance.audit`; revisor ≠ empleado; audita cada item; `PENDING_REVIEW → SETTLED`. |
| `RejectCashAdvanceSettlement` | Nuevo | Exige motivo; `PENDING_REVIEW → CHANGES_REQUESTED`; notifica. |
| `CancelCashAdvance` | Nuevo | Solo antes de entregar; exige motivo; `REQUESTED/APPROVED → CANCELLED`. |
| `ManageCashAdvanceEligibility` | Nuevo | Alta/edición de reglas por empleado/perfil/rol; solo `expense.advance.eligibility.manage`. |
| `CreateCashAdvance` | Deprecar | Se mantiene como alias temporal de `RequestCashAdvance` durante la migración. |
| `SettleCashAdvance` | Modificar | Delega en `ApproveCashAdvanceSettlement`; ya no settle directo sin liquidación. |
| `CheckOverdueCashAdvances` | Modificar | No cambia a `PENDING_REVIEW`; publica `CashAdvanceOverdue` y actualiza `overdueAt`/`lastOverdueNoticeAt`. |
| `CreateOperatingExpense` | Modificar | Acepta `cashAdvanceId`; valida que el empleado coincida; tickets opcionales. |

---

## 6. Queries

| Query | Estado | Uso |
|---|---|---|
| `ListOperatingExpenses` | Existente | Lista gastos |
| `GetOperatingExpenseDetail` | Existente | Detalle con items |
| `PendingExpenseItems` | Existente | Items pendientes |
| `GetExpenseDashboardSummary` | Existente | KPIs |
| `ListCashAdvances` | Existente | Lista viáticos |
| `FindCashAdvanceById` | Existente | Detalle |
| `GetCashAdvanceDetail` | Existente | Detalle con liquidación |
| `OverdueCashAdvances` | Existente | Vencidos (derivado) |
| `GetCashAdvanceProjection` | Nuevo | Monto sugerido, rango y muestra histórica |
| `PendingCashAdvanceApprovals` | Nuevo | Bandeja de asignación |
| `ListCashAdvancesByEmployee` | Nuevo | Historial del empleado |
| `CashAdvanceSettlementDetail` | Nuevo | Cálculo y comprobantes |
| `CashAdvanceAuditTrail` | Nuevo | Historial append-only |
| `CashAdvanceEligibilityByEmployee` | Nuevo | Regla efectiva y origen |

---

## 7. Notificaciones por correo

| Evento | Destinatarios |
|---|---|
| `CashAdvanceRequested` | Coordinador/aprobadores + empleado |
| `CashAdvanceApproved` | Solicitante + empleado + Finance |
| `CashAdvanceRejected` | Solicitante + empleado |
| `CashAdvanceDelivered` | Empleado + solicitante + Finance |
| `CashAdvanceReceiptReminder` | Empleado (si no confirma en X horas) |
| `CashAdvanceReceiptConfirmed` | Solicitante + Finance |
| `CashAdvanceSettlementSubmitted` | Auditor (`expense.advance.audit`) |
| `CashAdvanceSettlementApproved` | Empleado + solicitante + Finance |
| `CashAdvanceSettlementRejected` | Empleado + solicitante |
| `CashAdvanceOverdue` | Empleado + coordinador + Finance |
| `CashAdvanceCancelled` | Empleado + solicitante + Finance |

Regla: el email es obligatorio para cada transición; la notificación in-app es opcional. Envío async vía Notification BC.

---

## 8. Permisos y segregación

| Permiso | Rol base sugerido |
|---|---|
| `expense.advance.request` | coordinator |
| `expense.advance.approve` | coordinator / finance |
| `expense.advance.deliver` | finance / cashier / coordinator (configurable) |
| `expense.advance.audit` | finance |
| `expense.advance.cancel` | coordinator / finance |
| `expense.advance.view` | coordinator / finance / technician (solo propias) |
| `expense.advance.eligibility.manage` | admin / finance |

Reglas:

- El beneficiario no puede asignar, aprobar ni auditar su propio viático.
- Si el beneficiario tiene permiso de solicitud, otro usuario debe asignar.
- El auditor de la liquidación no puede ser el empleado.
- La entrega exige asignación previa y comprobante.
- El solicitante puede entregar si tiene `expense.advance.deliver` y ya existe asignación.
- Finance audita cada item de gasto; no hay aprobación por muestreo.
- El coordinador puede asignar en horario normal y en urgencia; la urgencia queda marcada y auditada.

---

## 9. Controles antifraude

1. Número de viático único y secuencial por año.
2. Bloqueo de viáticos activos superpuestos para el mismo empleado.
3. Elegibilidad explícita; default deny.
4. Proyección histórica y `deviationReason` si el monto se aparta del rango.
5. Segregación beneficiario/asignador y empleado/auditor.
6. Comprobante de entrega obligatorio y confirmación del empleado.
7. Liquidación solo con `OperatingExpense` aprobado y evidencia.
8. Hash SHA-256 de comprobantes para detectar duplicados.
9. Auditoría append-only de cada transición y cambio de monto.
10. Reporte de viáticos vencidos y escalamiento por correo.
11. No eliminación después de `REQUESTED`; solo cancelación/rechazo con motivo.
12. No edición de monto después de `APPROVED`.
13. Auditoría de cada item de gasto, con aprobación o rechazo motivado.
14. El beneficiario no puede asignar ni auditar su propio viático.
15. La urgencia no exime elegibilidad, duplicados, vencidos ni evidencia.
16. Proyección visible al asignar; el desvío queda registrado.

---

## 10. Wiring

| Punto de entrada | Command/Query | Estado |
|---|---|---|
| `POST /expense/cash-advances` | `RequestCashAdvance` | Target |
| `POST /api/v1/expense/cash-advances` | `RequestCashAdvance` | Target |
| `GET /expense/cash-advances/projection` | `GetCashAdvanceProjection` | Target |
| `POST /expense/cash-advances/{id}/approve` | `ApproveCashAdvance` | Target |
| `POST /expense/cash-advances/{id}/reject` | `RejectCashAdvance` | Target |
| `POST /expense/cash-advances/{id}/deliver` | `DeliverCashAdvance` | Target |
| `POST /expense/cash-advances/{id}/confirm-receipt` | `ConfirmCashAdvanceReceipt` | Target |
| `POST /expense/cash-advances/{id}/settlement` | `SubmitCashAdvanceSettlement` | Target |
| `POST /expense/cash-advances/{id}/settlement/approve` | `ApproveCashAdvanceSettlement` | Target |
| `POST /expense/cash-advances/{id}/settlement/reject` | `RejectCashAdvanceSettlement` | Target |
| `POST /expense/cash-advances/{id}/cancel` | `CancelCashAdvance` | Target |
| `/expense/cash-advance-eligibility` | `ManageCashAdvanceEligibility` | Target |
| `Schedule.php` + `expense:check-overdue-advances` | `CheckOverdueCashAdvances` | Existente (ajustar) |
| `ExpenseController::create` | `CreateOperatingExpense` | Existente |
| `ApiExpenseOperatingExpenseController::create` | `CreateOperatingExpense` | Existente |
| `ExpenseController::addItem` / `ApiExpenseOperatingExpenseController::addItem` | `AddExpenseItem` | Existente |
| `ExpenseController::submit` / `ApiExpenseOperatingExpenseController::submit` | `SubmitExpense` | Existente |
| `ExpenseController::approve` / `ApiExpenseOperatingExpenseController::approve` | `ApproveOperatingExpense` | Existente |
| `ExpenseController::createAdvance` | `CreateCashAdvance` | Existente (deprecar) |

> Los endpoints target deben implementarse y verificarse con `bin/wiring-check.php` antes de cerrar la tarea.

---

## 11. Reportes

| Reporte | Formato | Estado |
|---------|---------|--------|
| Gastos por Período | XLSX/PDF | ✅ |
| Adelantos Pendientes | XLSX/PDF | ✅ |
| Viáticos por Empleado / Período | XLSX/PDF | Target |
| Proyección vs Monto Asignado | XLSX/PDF | Target |
| Antigüedad de Viáticos (aging) | XLSX/PDF | Target |
| Conciliación Viático vs Liquidación | XLSX/PDF | Target |
| Auditoría de Gastos por Item | XLSX/PDF | Target |

---

## 12. Tests

Estado actual: **156 tests, 289 assertions**, 30 archivos. Cubren 14/15 command handlers (`ImportOperatingExpenses` sin test), 8 query handlers, entidades/VOs, cross-BC y controllers web/API.

Tests nuevos requeridos:

- Lifecycle completo: request → assign → deliver → confirm → settle.
- Empleado no elegible / inactivo.
- Duplicado de período.
- Entrega sin asignación bloqueada.
- Liquidación sin gasto aprobado bloqueada.
- Liquidación sin confirmación de recepción bloqueada.
- Cálculo `tech_to_company`, `company_to_tech`, `no_balance`.
- Devolución total sin items.
- Rechazo de liquidación y reenvío.
- Vencimiento sin cambio de estado.
- Notificaciones por transición.
- Auditoría append-only.
- Hash duplicado de evidencia.
- Proyección histórica y `deviationReason`.
- Viático sin ticket: viaje a otra zona y pruebas de laboratorio.
- Auditoría de cada item por Finance.
- Autoasignación del beneficiario bloqueada.
- Urgencia sin ratificación previa, auditada después.

---

## 13. Gaps y migración

| # | Gap | Acción |
|---|---|---|
| G‑04 | `CashAdvance` nace directo en `OUTSTANDING` sin solicitud/asignación | Introducir `REQUESTED/APPROVED` y comandos |
| G‑05 | No existe elegibilidad configurable | Crear `CashAdvanceEligibilityRule` |
| G‑06 | No existe `CashAdvanceSettlement` ni auditoría | Crear entidades y migración |
| G‑07 | `CheckOverdueCashAdvances` solo publica `CashAdvancePaymentPending`; no cambia de estado | Cerrado: el vencimiento no muta el estado |
| G‑08 | No hay segregación de funciones | Validar en Domain/Handler |
| G‑09 | Notificaciones parciales: 5 eventos (`CashAdvanceCreated/Updated/PaymentPending/PendingReview/Settled`) están cableados; faltan transiciones del rediseño | Completar al implementar el nuevo lifecycle |
| G‑10 | `amount` es `float` | Migrar a `MoneyValueObject`/decimal |
| G‑11 | `givenBy` mezcla solicitante y asignador | Separar `requestedBy`/`approvedBy`/`deliveredBy` |
| G‑12 | `ticketIds` no existe en `CashAdvance` actual | N/A para la base; aplica al rediseño de viáticos |
| G‑13 | No hay comprobante de entrega ni confirmación | Agregar campos y endpoints |
| G‑14 | No hay wiring para comandos nuevos | Implementar rutas y verificar |
| G‑15 | No hay reporte de aging/conciliación | Agregar queries/reportes |
| G‑16 | No hay proyección histórica | Implementar `GetCashAdvanceProjection` |
| G‑17 | No se clasifica el propósito sin ticket | Agregar `purposeType` |
| G‑18 | La recepción no bloquea la liquidación | Exigir `receiptConfirmedAt` |
| G‑19 | Auditoría por item | Cerrado: `ApproveExpenseItem`/`RejectExpenseItem` existen y están cableados a API/web |
| G‑20 | No hay motivo de desvío de proyección | Agregar `deviationReason` |

---

## 14. Open Questions

| # | Pregunta | Propuesta |
|---|---|---|
| Q‑01 | ¿Quién asigna el viático? | Coordinador o `expense.advance.approve`; Finance no aprueba por evento |
| Q‑02 | ¿Se exige confirmación del empleado? | Sí; obligatoria para enviar a liquidación |
| Q‑03 | ¿Plazo en días hábiles o calendario? | Configurable por política; default 5 días hábiles |
| Q‑04 | ¿Se permiten liquidaciones parciales? | No; una liquidación por viático, salvo devolución total |
| Q‑05 | ¿Quién audita los gastos? | Finance o `expense.advance.audit`; cada item, no muestreo |
| Q‑06 | ¿Qué pasa si el gasto supera el viático? | `company_to_tech` por la diferencia, con auditoría |
| Q‑07 | ¿Qué pasa si sobra dinero? | `tech_to_company`; se registra devolución con comprobante |
| Q‑08 | ¿Se permite viático sin tickets? | Sí; `purposeType` es suficiente |
| Q‑09 | ¿Se permite más de un viático activo? | No en períodos superpuestos; sí secuenciales |
| Q‑10 | ¿Integración contable? | Evento `CashAdvanceSettled` para asiento; definir ERP fuera de alcance |
| Q‑11 | ¿Cómo se calcula la proyección? | Promedio/rango de liquidaciones aprobadas por ticket/propósito/zona/cliente |
| Q‑12 | ¿Se puede cancelar después de entregar? | No; se liquida o se registra devolución total |
| Q‑13 | ¿Qué pasa si no hay histórico? | Monto manual con motivo; la proyección se marca como sin muestra |
| Q‑14 | ¿La urgencia requiere ratificación? | No; se asigna y luego se auditan los gastos |
| Q‑15 | ¿Quién puede ver la proyección? | Coordinador, Finance y auditor; no el cliente |
