# Spec: Gobernanza de Calidad y Enforcement de Máquina

**Spec path**: `specs/014-governance/spec.md`
**Status**: approved (base implementada; DD-3/T29 pendiente)
**Owner**: Jael Parrales
**Requirements**: `REQ-GOV-014`
**Created**: 2026-08-06
**Updated**: 2026-10-30

---

## 1. Descripción General

Definir el **contrato de calidad** del proyecto Orbis y el **enforcement de máquina** que lo hace cumplir sin supervisión humana:

- **Definition of Ready (DoR)** — cuándo una tarea/spec está lista para implementar.
- **Definition of Done (DoD)** — cuándo un cambio está listo para merge, con criterios **medibles**.
- **Gates de CI** — GitHub Actions que validan cada PR: tests, análisis estático, estilo, wiring, reglas del Apéndice A de AGENTS.md.
- **Wiring check automático** — todo Command/Query/Event debe tener al menos un caller real (regla 11 del Apéndice A), verificado por script, no a mano.
- **Seguridad como gate** — checklist automatizable de permisos, secrets e input validation.

**Principio rector:** el agente propone, la máquina decide. Ninguna regla de AGENTS.md es una "sugerencia": toda regla automatizable tiene un chequeo en CI; las que no son automatizables se auditan por QA-Reviewer con checklist explícito.

**Contexto:** ya existen AGENTS.md (reglas), `~/.agents/` (agentes), CONTEXT.md (estado), tablero `tasks/` y 2.165 tests verdes (baseline 2026-10-30). El enforcement ya existe (CI, PHPStan, CS-Fixer, wiring, validate y spec-check); falta el gate de coverage (DD-3).

---

## 2. Business Rules

| Regla | Descripción |
|---|---|
| **GOV-01** | Un cambio solo entra a `main` por PR con CI verde; el merge manual con CI rojo está prohibido salvo hotfix documentado. |
| **GOV-02** | Los gates bloqueantes son `test`, `stan`, `cs`, `wiring`, `spec`, `openapi:check` y `validate` (los 7 de `composer check`); cualquier job rojo bloquea el merge. `composer audit` es un chequeo de seguridad recomendado, todavía sin job bloqueante en CI. |
| **GOV-03** | Todo Command, Query, Domain Event, Subscriber y comando CLI debe tener al menos un caller real; el wiring check falla si hay huérfanos. |
| **GOV-04** | Todo spec debe declarar `Status`, `Business Rules` y `Wiring`; un spec sin esas secciones falla `composer spec`. |
| **GOV-05** | El baseline de `spec-check` solo acepta violaciones preexistentes; no se agregan claves nuevas y cada spec revisado elimina su línea del baseline. |
| **GOV-06** | La cobertura Domain ≥ 80% es gate obligatorio cuando T29 esté implementado; hasta entonces el estado máximo es `approved`, no `implemented`. |
| **GOV-07** | `declare(strict_types=1)`, enums lowercase, VOs con sufijo `ValueObject`, Commands/Queries `final readonly class` y accessors sin `get` son obligatorios. |
| **GOV-08** | Los secretos (tokens, DSNs reales, claves) no se commitean; `validate` falla si aparecen. |
| **GOV-09** | Agentes, skills y prompts viven solo en `~/.agents/`; versionarlos en el repo es una violación de `validate`. |
| **GOV-10** | Toda decisión arquitectónica requiere ADR en `docs/adr/` y actualización de `docs/architecture.md` + `CONTEXT.md`. |
| **GOV-11** | El estado canónico de un spec es `draft`, `approved` o `implemented`; `implemented` exige todos los CAs verificados. |
| **GOV-12** | El tablero (`tasks/`) y `CONTEXT.md` deben reflejar el estado real al cerrar una tarea; sin eso no hay DoD. |

---

## 3. Definition of Ready (DoR) — una tarea está lista para implementar

| # | Criterio | Verificado por |
|---|----------|----------------|
| DR-1 | Spec existe en `specs/{num}-{bc}/spec.md` con estado canónico (`draft`/`approved`) | QA-Reviewer + CI (`spec`) |
| DR-2 | Spec tiene sección **Wiring**: cada Command/Query/Event que se implementará tiene su caller de origen declarado | QA-Reviewer + CI (`spec`) |
| DR-3 | Spec incluye las reglas de negocio con criterios de aceptación (Gherkin o tabla Given/When/Then) | QA-Reviewer |
| DR-4 | El checklist DDD de QA-Reviewer está aprobado (firma en el spec) | QA-Reviewer |
| DR-5 | Las tareas están en `tasks/BOARD.md` (sección TODO) con prioridad y fuente (`[TODO-REAL]`) | docs (custodio) |

---

## 4. Definition of Done (DoD) — un cambio está listo para merge

| # | Criterio | Gate | Evidencia |
|---|----------|------|-----------|
| DD-1 | `declare(strict_types=1)` en todo archivo PHP nuevo/editado | CI (`validate`) | `bin/validate-project.php` |
| DD-2 | Tests del BC corren verdes + no se rompe el suite completo | CI (`test`) | PHPUnit |
| DD-3 | Cobertura de Domain ≥ 80% en el BC tocado | CI (`test`) | Pendiente: T29 (no hay job de coverage) |
| DD-4 | PHPStan nivel configurado pasa (sin errores nuevos fuera del baseline) | CI (`stan`) | PHPStan + baseline |
| DD-5 | Estilo PSR-12 + convenciones del proyecto (dry-run) | CI (`cs`) | PHP-CS-Fixer |
| DD-6 | Todo Command/Query/Event nuevo tiene caller real | CI (`wiring`) | `bin/wiring-check.php` |
| DD-7 | Sin agentes/skills duplicados en el repo (fuente única `~/.agents/`) | CI (`validate`) | `bin/validate-project.php` |
| DD-8 | Sin secrets en el diff (tokens, claves, DSNs reales) | CI (`validate`) | grep de patrones |
| DD-9 | Permisos REST correctos en controllers nuevos (`#[IsGranted]` con permiso existente) | QA-Reviewer (no automatizable) | checklist |
| DD-10 | Tablero actualizado: tarea movida a la sección DONE de `tasks/BOARD.md` con evidencia | docs | fila en DONE de BOARD.md |
| DD-11 | CONTEXT.md refleja el estado real (%, conteos) si cambió el código | docs | CONTEXT.md §2 |
| DD-12 | ADR creado/actualizado si hubo decisión arquitectónica | docs | `docs/adr/` |

**DD-9, DD-11, DD-12** no son automatizables hoy → los audita QA-Reviewer antes del merge y docs al cerrar.

**DD-13** (nuevo): el spec del cambio debe pasar `composer spec` (Status, Business Rules, Wiring). Gate: CI (`spec`).

---

## 5. Flujo de trabajo completo (Spec → CI → Merge)

```
1. PLANNER        → spec en specs/{num}-{bc}/ (DoR DR-1..DR-5)
2. QA-REVIEWER    → aprueba spec (checklist DDD + Wiring)
3. DEVELOPER      → branch feature/xyz → implementa Domain→App→Infra→Presentation
4. TEST-ENGINEER  → tests del BC (Domain ≥ 80% en el BC tocado)
5. QA-REVIEWER    → revisa código final (checklist + wiring local)
6. CI (GitHub Actions) → corre los 7 gates (test, stan, cs, wiring, spec, openapi, validate)
7. MERGE          → solo si CI está verde (branch protection, sin merge manual)
8. DOCS           → tablero (DD-10) + CONTEXT.md (DD-11) + ADR (DD-12)
9. PUSH           → commit firmado a main
```

**Regla:** un cambio sin PR con CI verde NO entra a `main`. Si un agente commitea directo a main (hotfix documentado), debe correr los 7 gates localmente y registrarlo en el commit.

---

## 6. Gates de CI (GitHub Actions)

| Job | Comando | Bloquea merge | Notas |
|-----|---------|---------------|-------|
| `test` | `composer test` | ✅ | PHPUnit completo (Unit + Integration + Functional) sobre MySQL 8 service |
| `stan` | `composer stan` | ✅ | PHPStan nivel 5 (objetivo 9), con baseline versionado |
| `cs` | `composer cs` | ✅ | PHP-CS-Fixer dry-run, reglas PSR-12 + custom |
| `wiring` | `composer wiring` | ✅ | `bin/wiring-check.php`: 0 huérfanos |
| `spec` | `composer spec` | ✅ | `bin/spec-check.php`: estructura + Wiring declarado |
| `openapi` (step de `validate`) | `composer openapi:check` | ✅ | `bin/openapi.php --check`: contrato `public/openapi.json` actualizado; no es un job separado |
| `validate` | `composer validate:project` | ✅ | `bin/validate-project.php` ampliado: estructura, Apéndice A automatizable, secrets, tablero |

Todos los jobs corren con PHP 8.4. El workflow se dispara en `pull_request` y `push` a `main`. El workflow tiene **6 jobs** (`test`, `stan`, `cs`, `wiring`, `spec`, `validate`); `openapi:check` corre como step dentro de `validate`. `composer check` agrupa los **7 gates**; `composer audit` se ejecuta localmente o en un job `security` futuro, pero no forma parte del gate actual.

---

## 7. Reglas del Apéndice A de AGENTS.md → chequeo automatizable

| # | Regla | Chequeo en CI | Herramienta |
|---|-------|---------------|-------------|
| 1 | `declare(strict_types=1)` en TODO archivo PHP | ✅ | validate |
| 2 | Enum values lowercase snake_case | ✅ | validate (regex sobre enums) |
| 3 | Constructor `private` + factory en Entities | ⚠️ Parcial | validate (regex heurística; auditoría QA) |
| 4 | Accessors sin prefijo `get` | ⚠️ Parcial | validate (solo Domain) |
| 5 | Domain sin framework leakage | ❌ No automatizable | QA-Reviewer checklist |
| 6 | Commands/Queries `final readonly class` | ✅ | validate (regex) |
| 7 | Controllers delgados | ❌ No automatizable | QA-Reviewer checklist |
| 8 | Domain coverage ≥ 80% | ⚠️ Pendiente T29 (sin job de coverage) | test (coverage) |
| 9 | Sufijo `ValueObject` en VOs | ✅ | validate (regex) |
| 10 | Repositorios solo interfaces del Domain | ❌ No automatizable | QA-Reviewer checklist |
| 11 | Todo Command/Query con caller real | ✅ | wiring (script) |

**Política de baseline:** las reglas con chequeo automático corren desde el día 1 con baseline (errores preexistentes permitidos, nuevos errores bloquean). El baseline se reduce en cada ciclo hasta llegar a cero.

---

## 8. Wiring check automático (`bin/wiring-check.php`)

Script PHP standalone (sin framework) que verifica la regla 11 del Apéndice A:

1. Escanea `src/app/**/Application/Command/**/*Command.php` y `src/app/**/Application/Query/**/*Query.php`.
2. Extrae el nombre de clase (FQCN).
3. Busca referencias al FQCN en todo el código **excepto** su propio archivo, su Handler pareja (`{Name}Handler.php`) y archivos de tests.
4. Cada clase sin referencias → **huérfana** → exit 1 con lista.
5. Igual para Domain Events (`**/Domain/Event/*.php`) y Subscribers (`**/*Subscriber.php`).

**Regla DDD:** solo se cuentan callers reales (injection, `new`, dispatch, route). El false-positive de "mismo nombre en otro BC" se resuelve con FQCN completo.

---

## 9. Seguridad como gate

| Chequeo | Automatizable | Herramienta |
|---------|---------------|-------------|
| Secrets en código (tokens, passwords, DSNs reales, RSA keys) | ✅ | validate (grep patrones: `sk-`, `AKIA`, `BEGIN RSA`, `.env` reales, DSNs con credenciales) |
| `#[IsGranted]` en todo controller nuevo | ⚠️ Parcial | validate (regex: todo `class Api*Controller` debe tener `#[IsGranted]`) |
| Input validation en Commands (Request DTOs) | ❌ No automatizable | QA-Reviewer + security-reviewer |
| Dependencias vulnerables | ✅ | `composer audit` (local/recomendado; job CI `security` pendiente) |

**Base de seguridad pendiente (prerequisitos, ya en backlog):** T06 (bcrypt vs argon2), T18 (rate limiting login), T17 (refresh token cleanup).

---

## 10. Wiring (disparadores de este spec)

| Script/comando | Quién lo dispara | Desde dónde |
|----------------|------------------|-------------|
| `composer test` | CI `test` + agentes | `.github/workflows/ci.yml`, comandos del agente developer/test-engineer |
| `composer stan` | CI `stan` | `.github/workflows/ci.yml` |
| `composer cs` | CI `cs` | `.github/workflows/ci.yml` |
| `composer wiring` (`bin/wiring-check.php`) | CI `wiring` + QA-Reviewer | `.github/workflows/ci.yml`, checklist de QA |
| `composer spec` (`bin/spec-check.php`) | CI `spec` + QA-Reviewer | `.github/workflows/ci.yml`, checklist de QA |
| `composer openapi:check` (`bin/openapi.php --check`) | CI `validate` (step openapi) + QA-Reviewer | `.github/workflows/ci.yml`, checklist de QA |
| `composer validate:project` (`bin/validate-project.php`) | CI `validate` + docs agent | `.github/workflows/ci.yml`, agente docs |
| `composer audit` | Local/recomendado; job CI `security` pendiente | `composer.json` |
| `php bin/spec-check.php` | Agente docs al cerrar ciclo | tasks/BOARD.md protocolo |

---

## 11. Criterios de Aceptación

- [x] GIVEN un PR con código que rompe un test WHEN CI corre THEN el PR queda rojo y no se mergea
- [x] GIVEN un Command nuevo sin caller WHEN `composer wiring` corre THEN falla con la lista de huérfanos
- [x] GIVEN un archivo PHP sin `strict_types` WHEN `composer validate:project` corre THEN falla con el nombre del archivo
- [x] GIVEN un archivo PHP con error de estilo WHEN `composer cs` corre THEN falla y reporta el archivo
- [x] GIVEN un archivo PHP con error de tipo WHEN `composer stan` corre THEN falla con el archivo y línea
- [x] GIVEN un secret (token/DSN real) commiteado WHEN validate corre THEN falla
- [x] GIVEN un agente que crea `.opencode/agent/` o `.claude/skills/` en el repo WHEN validate corre THEN falla (regla global vs repo)
- [x] GIVEN un cambio con CI verde y tablero actualizado WHEN se mergea THEN main queda estable (tests verdes en el push)
- [x] GIVEN un spec sin seccion Wiring WHEN `composer spec` corre THEN falla con el spec y la seccion faltante
- [ ] GIVEN un BC sin cobertura Domain ≥ 80% WHEN CI corre THEN falla (pendiente DD-3/T29; hoy no hay job de coverage)

---

## 12. Aggregates

N/A — spec de proceso/gobernanza; no define entidades de dominio.

## 13. Commands

N/A — los comandos del proyecto se rigen por las reglas de `AGENTS.md` y los gates descritos en este spec.

## 14. Queries

N/A — no define queries de dominio.

## 15. Domain Events

N/A — no define eventos de dominio.

## 16. Cross-BC Interactions

N/A — aplica a todos los BCs por igual; no introduce contratos entre BCs.

## 17. API Endpoints

N/A — no expone endpoints de negocio.

## 18. Console Commands

Los disparadores son scripts de calidad (`composer test`, `stan`, `cs`, `wiring`, `spec`, `openapi:check`, `validate:project`) y se ejecutan desde CI o localmente; `composer audit` es un chequeo de seguridad recomendado, fuera del gate actual. Ver §10.

## 19. Preguntas abiertas / pendientes

| # | Pregunta / pendiente | Dueño | Estado |
|---|---|---|---|
| 1 | Implementar el job de coverage Domain ≥ 80% (DD-3, T29) con Xdebug/PCOV | Infra/QA | pendiente de implementación; no cambia el contrato de gobernanza |
