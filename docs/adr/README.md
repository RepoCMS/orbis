# Architecture Decision Records

This directory contains Architecture Decision Records (ADRs) for the Orbis project.

## ADR Index

| ID | Title | Status | Date |
|----|-------|--------|------|
| ADR-001 | Domain-Driven Design with Hexagonal Architecture | Accepted | 2026-08-06 |
| ADR-002 | CQRS Pattern for Commands and Queries | Accepted | 2026-08-06 |
| ADR-003 | ULID as Primary Identifier | Accepted | 2026-08-06 |
| ADR-004 | Custom DBAL Types for Domain Primitives | Accepted | 2026-08-06 |
| ADR-005 | Doctrine ORM for Persistence | Accepted | 2026-08-06 |
| ADR-006 | Symfony Messenger for Event Bus | Accepted | 2026-08-06 |
| ADR-007 | Shared Kernel for Cross-BC Integration | Accepted | 2026-08-06 |
| ADR-008 | Soft Delete Pattern | Accepted | 2026-08-06 |
| ADR-009 | TransactionManagerInterface for Application Layer Transactions | Accepted | 2026-08-06 |
| ADR-010 | Cross-BC Event-Driven Cascade | Accepted | 2026-08-06 |
| ADR-011 | Table Prefixes per Bounded Context | Accepted | 2026-08-06 |
| ADR-012 | API-first, front universal React/Expo y retiro progresivo de Twig | Accepted | 2026-10-23 |
| ADR-013 | Entry como recepción canónica de stock y relación con GoodsReceipt (016) | Accepted | 2026-10-28 |
| ADR-014 | Tracking como Bounded Context de soporte | Accepted | 2026-11-11 |
| ADR-015 | Migración de SerializedStock a PartInstance y convivencia 1:1 | Accepted | 2026-11-11 |
| ADR-016 | Capa agentica ARP sobre la Application layer | Accepted | 2026-11-11 |
| ADR-017 | CRM como Bounded Context de soporte sobre Client y Support | Accepted | 2026-11-11 |
| ADR-018 | Analytics como módulo transversal read-only sobre los BCs | Accepted | 2026-11-12 |
| ADR-019 | Política de redondeo y residuo para costos FIFO (016) | Accepted | 2026-11-25 |
| ADR-020 | Entrada de aduana multi-OC | Accepted | 2026-12-09 |
| ADR-021 | Separación de inactivación, eliminación lógica y purga física de empleados | Proposed | 2026-12-10 |
| ADR-022 | Alta atómica Persona ↔ User y eliminación de vínculos manuales | Accepted | 2026-12-12 |
| ADR-023 | Separación de vacaciones, standby y permisos especiales en Organization | Proposed | 2026-12-13 |

---

## Template

```markdown
# ADR-XXX: [Title]

**Status:** [Proposed | Accepted | Rejected | Superseded]
**Date:** YYYY-MM-DD
**Deciders:** [Names]

## Context

[What is the issue that we're seeing that is motivating this decision or change?]

## Decision

[What is the change that we're proposing or have decided to do?]

## Consequences

### Positive
- [Benefit 1]
- [Benefit 2]

### Negative
- [Drawback 1]
- [Drawback 2]

### Neutral
- [Consideration 1]
```

---

## Convention

- Los ADRs se numeran secuencialmente `ADR-XXX.md`. Toda decisión nueva requiere su ADR.
- Los ADRs documentan decisiones **arquitectónicas**; las decisiones de proceso/producto/equipo (no arquitectónicas) viven en [`docs/decisions/`](../decisions/).

---

*Each significant architectural decision must be recorded here.*