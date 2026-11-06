# Checklist de Pruebas — Frontend Separado (Expo)

> **Alcance:** UI web/móvil del frontend universal Expo. **No** aplica a la UI Twig legada.
> **Estado:** frontend no iniciado; no existe `frontend/`.
> **Última actualización:** 2026-10-26
> **Referencias:** `docs/adr/ADR-012.md`, `public/openapi.json`, `docs/testing/ui-test-checklist.md` (Twig legado).

---

## 1. Estado actual

| Elemento | Estado | Evidencia |
|---|---|---|
| Frontend separado | No iniciado | No existe `frontend/` |
| Backend API | Existe, contrato parcial | 42 controllers API; OpenAPI con 5 paths |
| Auth API | Listo para consumo | login, refresh y `/auth/me` documentados; login + `/auth/me` verificados localmente con `admin` |
| Tickets API | Parcialmente documentado | list/create/show en OpenAPI |
| Cockpit/Analytics | Bloqueado | Spec 019 rechazado por QA; sin código |
| Reportes/Importaciones API | Existe por BC, sin contrato unificado | 14 reportes y 11 importadores |
| E2E frontend | No iniciado | Sin Playwright/Maestro |
| Twig | Fuera de alcance | Congelado por ADR-012 |

**Conclusión:** hoy no hay una UI separada que probar. Lo único verificable es la API con curl/Postman y los endpoints documentados. La primera meta es el shell Expo + login + `/auth/me` + navegación por permisos.

---

## 2. Matriz de readiness

Leyenda: `Sí` = disponible; `Parcial` = existe pero incompleto o sin contrato; `No` = no existe; `Bloqueado` = depende de una decisión o spec.

| Capacidad | API | OpenAPI | UI | E2E | Estado para probar en UI |
|---|---|---|---|---|---|
| Auth / sesión | Sí | Sí | No | No | Bloqueado: falta frontend |
| Shell / navegación | Sí | Parcial | No | No | Bloqueado: falta frontend |
| Cockpit gerencial | No | No | No | No | Bloqueado: spec 019 |
| Soporte / tickets | Sí | Parcial | No | No | Bloqueado: falta frontend |
| Clientes / sitios / terminales | Sí | No | No | No | Bloqueado: falta frontend |
| Organización / empleados / zonas | Sí | No | No | No | Bloqueado: falta frontend |
| Inventario / stock / reparaciones | Sí | No | No | No | Bloqueado: falta frontend |
| Gastos / anticipos | Sí | No | No | No | Bloqueado: falta frontend |
| Notificaciones | Sí | No | No | No | Bloqueado: falta frontend |
| Ubicaciones | Sí | No | No | No | Bloqueado: falta frontend |
| Reportes | Parcial | No | No | No | Bloqueado: falta centro unificado |
| Importaciones | Parcial | No | No | No | Bloqueado: falta centro unificado |
| Tracking / jornada | Parcial | No | No | No | Bloqueado: spec 017 |
| Usuarios / roles / permisos | Sí | No | No | No | Bloqueado: falta frontend |

---

## 3. Qué se puede probar hoy

| Flujo | Cómo | Resultado esperado |
|---|---|---|
| Login API | `POST /api/v1/auth/jwt/login` | Access token + refresh token |
| Refresh | `POST /api/v1/auth/jwt/refresh` | Nuevo access token y rotación |
| Capacidades | `GET /api/v1/auth/me` con Bearer | Usuario, rol y permisos |
| Tickets list | `GET /api/v1/support/tickets` | Lista paginada |
| Ticket create | `POST /api/v1/support/tickets` | Ticket creado |
| Ticket show | `GET /api/v1/support/tickets/{id}` | Detalle |

Todo lo demás debe probarse por API hasta que exista la pantalla correspondiente. La UI Twig no cuenta para este checklist.

**Verificado 2026-10-26:** login y `/auth/me` responden correctamente contra `php -S 127.0.0.1:8014 -t public` con `admin` (token + 104 permisos). Nota: en Windows PowerShell, `curl.exe` elimina las comillas internas del JSON; usar `Invoke-RestMethod` o `--data-binary` con un archivo.

---

## 4. Entorno y recarga en caliente

### Backend local

```powershell
php -S 127.0.0.1:8000 -t public
```

- Cambios en PHP, Twig o templates: se aplican al refrescar; no requiere reiniciar el server.
- Cambios en `config/`, `routes/`, `services.yaml`, `security.yaml` o `.env*`: requieren `php bin/console cache:clear`.
- Migraciones nuevas: requieren `php bin/console doctrine:migrations:migrate`.
- Cambios en anotaciones OpenAPI: regenerar con `composer openapi`.

### Frontend separado (cuando exista)

```powershell
cd frontend
npx expo start --web
```

- Expo/Metro usa Fast Refresh: los cambios de pantalla se ven sin reiniciar.
- Reiniciar Metro al agregar módulos nativos, cambiar `app.json` o dependencias.
- Si el cliente TypeScript se genera desde OpenAPI, regenerarlo después de cambiar el contrato.

### Datos de prueba

Credenciales locales en `var/local-access.md` (ignorado por git):

- Usuario: `admin`
- URL: `http://127.0.0.1:8000/login`

Usuarios demo sembrados con `app:seed:demo-users`: `coordinador`, `tecnico` y `supervisor`. Falta un usuario de tipo cliente para validar scoping de `client_portal`.

---

## 5. Checklist de pruebas UI

**Prioridad:** Crítica = bloquea release; Alta = flujo core; Media = importante; Baja = pulido.
**Resultado:** `[ ]` pendiente; `PASS`; `FAIL`; `BLOCKED`; `SKIP`.

### 5.1 Auth y sesión

| ID | Caso | Prioridad | Resultado | Notas |
|---|---|---|---|---|
| AUTH-01 | La pantalla de login carga en web y móvil | Crítica | [ ] | |
| AUTH-02 | Login con credenciales válidas entra al shell | Crítica | [ ] | |
| AUTH-03 | Login inválido muestra error sin revelar si el usuario existe | Crítica | [ ] | |
| AUTH-04 | Refresh token renueva la sesión sin pedir login | Crítica | [ ] | |
| AUTH-05 | Token expirado redirige a login o refresca correctamente | Crítica | [ ] | |
| AUTH-06 | Logout limpia tokens y vuelve a login | Crítica | [ ] | |
| AUTH-07 | Sesión persiste al recargar la app web | Alta | [ ] | |
| AUTH-08 | Sesión persiste al reabrir la app móvil | Alta | [ ] | |
| AUTH-09 | Usuario sin rol/permisos no entra a módulos restringidos | Crítica | [ ] | |
| AUTH-10 | `/auth/me` alimenta nombre, rol y permisos visibles | Alta | [ ] | |
| AUTH-11 | Recuperar contraseña envía el flujo correcto | Alta | [ ] | |
| AUTH-12 | Reset de contraseña con token válido funciona | Alta | [ ] | |
| AUTH-13 | MFA se solicita y valida si está activo | Media | [ ] | |
| AUTH-14 | Cerrar sesión en un dispositivo no rompe los demás | Media | [ ] | |

> **Alcance del primer corte:** web usa refresh en cookie `httpOnly` + CSRF; nativo usa SecureStore. AUTH-08 (persistencia al reabrir app móvil) se valida manualmente/fase 2; el corte exige build nativo y tests unitarios del adaptador.

### 5.2 Shell y navegación

| ID | Caso | Prioridad | Resultado | Notas |
|---|---|---|---|---|
| NAV-01 | Sidebar/bottom nav se adapta a desktop, tablet y móvil | Alta | [ ] | |
| NAV-02 | Solo aparecen módulos permitidos por rol | Crítica | [ ] | |
| NAV-03 | Ruta activa se resalta y el breadcrumb es correcto | Media | [ ] | |
| NAV-04 | Menú de usuario muestra perfil, cambio de contraseña y logout | Alta | [ ] | |
| NAV-05 | Badge de notificaciones refleja no leídas | Media | [ ] | |
| NAV-06 | Deep link a ruta protegida sin sesión redirige a login | Crítica | [ ] | |
| NAV-07 | Deep link a ruta sin permiso muestra 403 amigable | Crítica | [ ] | |
| NAV-08 | Ruta inexistente muestra 404 | Media | [ ] | |
| NAV-09 | Loading, empty y error states son consistentes | Alta | [ ] | |
| NAV-10 | Cambio de rol/permisos se refleja al renovar sesión | Alta | [ ] | |

### 5.3 Cockpit gerencial

| ID | Caso | Prioridad | Resultado | Notas |
|---|---|---|---|---|
| COCK-01 | Tarjetas de KPIs cargan con datos reales | Crítica | [ ] | |
| COCK-02 | Filtros de período, cliente y zona actualizan todo el tablero | Crítica | [ ] | |
| COCK-03 | Comparativo contra período anterior se muestra correctamente | Alta | [ ] | |
| COCK-04 | Alertas de SLA, stock y datos incompletos son visibles | Alta | [ ] | |
| COCK-05 | Calidad de datos muestra cobertura y faltantes | Alta | [ ] | |
| COCK-06 | Drill-down desde un KPI abre la lista filtrada | Media | [ ] | |
| COCK-07 | Tendencias respetan el go-live y no muestran historia legacy | Crítica | [ ] | |
| COCK-08 | Exportar XLSX/CSV/PDF respeta filtros y permisos | Alta | [ ] | |
| COCK-09 | Un usuario de cliente no ve datos de otro cliente | Crítica | [ ] | |

### 5.4 Soporte / tickets

| ID | Caso | Prioridad | Resultado | Notas |
|---|---|---|---|---|
| SUP-01 | Lista paginada con filtros por cliente, estado, fecha y técnico | Alta | [ ] | |
| SUP-02 | Crear ticket con cliente, sitio, terminal y tipo de servicio | Crítica | [ ] | |
| SUP-03 | Terminales se cargan dinámicamente según el cliente/sitio | Alta | [ ] | |
| SUP-04 | Detalle muestra estado, SLA, técnico, comentarios y evidencias | Crítica | [ ] | |
| SUP-05 | Asignar/reasignar técnico respeta permisos y estado | Alta | [ ] | |
| SUP-06 | Cambios de estado válidos se reflejan sin recargar | Alta | [ ] | |
| SUP-07 | Comentarios internos y públicos se distinguen | Alta | [ ] | |
| SUP-08 | Hallazgos y repuestos se agregan desde el ticket | Alta | [ ] | |
| SUP-09 | Evidencias con cámara/galería se suben correctamente | Alta | [ ] | |
| SUP-10 | Flujo de espera, asistencia y pausa funciona | Media | [ ] | |
| SUP-11 | Aprobar/cerrar ticket valida reglas y evidencia obligatoria | Crítica | [ ] | |
| SUP-12 | Cancelar/reabrir respeta estados y permisos | Alta | [ ] | |
| SUP-13 | Journey/recorrido del técnico se muestra en el detalle | Media | [ ] | |
| SUP-14 | Técnico solo ve sus tickets; cliente solo los de su empresa | Crítica | [ ] | |
| SUP-15 | Plantillas rápidas cargan y aplican al ticket | Media | [ ] | |

### 5.5 Clientes / sitios / terminales

| ID | Caso | Prioridad | Resultado | Notas |
|---|---|---|---|---|
| CLI-01 | Lista de clientes con búsqueda y filtros | Alta | [ ] | |
| CLI-02 | Crear/editar cliente valida RUC y campos obligatorios | Alta | [ ] | |
| CLI-03 | Activar/desactivar cliente refleja cascada | Crítica | [ ] | |
| CLI-04 | Contactos del cliente: crear, editar, vincular usuario | Alta | [ ] | |
| CLI-05 | Sitios: crear/editar y tipo de sitio | Alta | [ ] | |
| CLI-06 | Terminales: crear/editar con modelo, tipo y estado | Alta | [ ] | |
| CLI-07 | Asignación de terminal a sitio/cliente vigente | Crítica | [ ] | |
| CLI-08 | Contratos y vigencias | Media | [ ] | |
| CLI-09 | Garantías y alertas de vencimiento | Media | [ ] | |
| CLI-10 | Dashboard del cliente carga sus KPIs | Media | [ ] | |
| CLI-11 | Importación de clientes: plantilla, dry-run y errores | Alta | [ ] | |
| CLI-12 | Importación de terminales: plantilla, dry-run y errores | Alta | [ ] | |

### 5.6 Organización

| ID | Caso | Prioridad | Resultado | Notas |
|---|---|---|---|---|
| ORG-01 | Lista de empleados con filtros y paginación | Alta | [ ] | |
| ORG-02 | Crear/editar empleado valida identificación única | Alta | [ ] | |
| ORG-03 | Activar/desactivar/reactivar empleado | Alta | [ ] | |
| ORG-04 | Vincular/desvincular usuario a empleado | Alta | [ ] | |
| ORG-05 | Programar vacaciones y standby | Media | [ ] | |
| ORG-06 | Zonas de servicio: CRUD y asignación de técnicos | Alta | [ ] | |
| ORG-07 | Asignar/quitar ciudades a zona | Media | [ ] | |
| ORG-08 | Horas extra: registrar y aprobar | Media | [ ] | |
| ORG-09 | Dashboard de organización | Media | [ ] | |
| ORG-10 | Importación de empleados con validación | Alta | [ ] | |

### 5.7 Inventario

| ID | Caso | Prioridad | Resultado | Notas |
|---|---|---|---|---|
| INV-01 | Productos: lista, creación y categorización | Alta | [ ] | |
| INV-02 | Ubicaciones: bodegas, mochilas y jerarquía | Alta | [ ] | |
| INV-03 | Entradas de stock con comprobante | Alta | [ ] | |
| INV-04 | Movimientos/transferencias entre ubicaciones | Crítica | [ ] | |
| INV-05 | Custodia de terminales y devoluciones | Alta | [ ] | |
| INV-06 | Órdenes de compra y recepciones | Media | [ ] | |
| INV-07 | Reparaciones: entrada, técnico, estados y salida | Alta | [ ] | |
| INV-08 | Conteo físico y conciliación | Media | [ ] | |
| INV-09 | Transformaciones y préstamos a técnicos | Media | [ ] | |
| INV-10 | Solicitudes de stock multi-item | Alta | [ ] | |
| INV-11 | Alertas de stock y pendientes de revisión | Alta | [ ] | |
| INV-12 | Dashboard de inventario | Media | [ ] | |
| INV-13 | Importación de productos/stock/OC con dry-run | Alta | [ ] | |
| INV-14 | Exportación de inventario valorizado y movimientos | Alta | [ ] | |

### 5.8 Gastos / anticipos

| ID | Caso | Prioridad | Resultado | Notas |
|---|---|---|---|---|
| EXP-01 | Lista de anticipos con filtros | Alta | [ ] | |
| EXP-02 | Crear anticipo con monto y concepto | Alta | [ ] | |
| EXP-03 | Aprobar/rechazar anticipo | Alta | [ ] | |
| EXP-04 | Rendir anticipo con comprobantes | Alta | [ ] | |
| EXP-05 | Gastos operativos: crear, editar, adjuntar evidencia | Alta | [ ] | |
| EXP-06 | Aprobar/rechazar gasto por ítem | Alta | [ ] | |
| EXP-07 | Reporte de gastos y anticipos | Media | [ ] | |
| EXP-08 | Dashboard financiero | Media | [ ] | |

### 5.9 Notificaciones

| ID | Caso | Prioridad | Resultado | Notas |
|---|---|---|---|---|
| NOT-01 | Inbox paginado y filtro leídas/no leídas | Media | [ ] | |
| NOT-02 | Marcar una/todas como leídas | Media | [ ] | |
| NOT-03 | Preferencias por canal y evento | Media | [ ] | |
| NOT-04 | Plantillas administrativas | Baja | [ ] | |
| NOT-05 | Deep link de notificación abre el recurso correcto | Media | [ ] | |

### 5.10 Ubicaciones

| ID | Caso | Prioridad | Resultado | Notas |
|---|---|---|---|---|
| LOC-01 | Ciudades: listar, buscar y crear | Media | [ ] | |
| LOC-02 | Provincias y países | Baja | [ ] | |
| LOC-03 | Jerarquía ciudad/zona se refleja en filtros | Media | [ ] | |
| LOC-04 | Importación/migración de ciudades | Baja | [ ] | |

### 5.11 Reportes e importaciones

| ID | Caso | Prioridad | Resultado | Notas |
|---|---|---|---|---|
| RPT-01 | Catálogo de reportes disponible por rol | Alta | [ ] | |
| RPT-02 | Filtros del reporte se aplican antes de exportar | Alta | [ ] | |
| RPT-03 | Exportar XLSX/CSV/PDF descarga el archivo correcto | Alta | [ ] | |
| RPT-04 | Exportar la vista actual vs dataset completo | Media | [ ] | |
| RPT-05 | Historial de exportaciones con usuario y filtros | Media | [ ] | |
| IMP-01 | Catálogo de importadores y descarga de plantilla | Alta | [ ] | |
| IMP-02 | Dry-run muestra errores por fila sin escribir | Crítica | [ ] | |
| IMP-03 | Commit importa y reporta filas importadas/omitidas | Crítica | [ ] | |
| IMP-04 | Errores descargables y reintento idempotente | Alta | [ ] | |
| IMP-05 | Importación grande se procesa async y muestra estado | Media | [ ] | |

### 5.12 Tracking / móvil

| ID | Caso | Prioridad | Resultado | Notas |
|---|---|---|---|---|
| TRK-01 | Iniciar jornada y registrar ubicación | Alta | [ ] | |
| TRK-02 | Pausar/reanudar jornada | Alta | [ ] | |
| TRK-03 | Envío batch funciona sin conexión y reintenta | Alta | [ ] | |
| TRK-04 | Permisos de ubicación denegados se explican | Alta | [ ] | |
| TRK-05 | Mapa/historial de ruta se muestra correctamente | Media | [ ] | |
| TRK-06 | Cierre de jornada consolida kilómetros y tiempos | Media | [ ] | |

### 5.13 Seguridad y permisos

| ID | Caso | Prioridad | Resultado | Notas |
|---|---|---|---|---|
| SEC-01 | Un cliente no puede ver datos de otro cambiando IDs | Crítica | [ ] | |
| SEC-02 | Un técnico no puede actuar fuera de su alcance | Crítica | [ ] | |
| SEC-03 | UI oculta acciones sin permiso y API devuelve 403 | Crítica | [ ] | |
| SEC-04 | Tokens no quedan expuestos en logs ni URLs | Crítica | [ ] | |
| SEC-05 | Logout/expiración limpia almacenamiento seguro | Crítica | [ ] | |
| SEC-06 | Cambio de rol invalida sesión según `security_version` | Alta | [ ] | |
| SEC-07 | Archivos/evidencias respetan permisos y no son públicos | Alta | [ ] | |
| SEC-08 | Rate limit/lockout se refleja en login | Media | [ ] | |

### 5.14 Calidad cross-platform

| ID | Caso | Prioridad | Resultado | Notas |
|---|---|---|---|---|
| UX-01 | Layout usable en 1920×1080, 1366×768, tablet y móvil | Alta | [ ] | |
| UX-02 | Navegación táctil con targets adecuados | Alta | [ ] | |
| UX-03 | Formularios con teclado, focus y validación accesible | Alta | [ ] | |
| UX-04 | Contraste y textos legibles | Media | [ ] | |
| UX-05 | Fechas y zonas horarias consistentes | Alta | [ ] | |
| UX-06 | Red lenta/caída muestra estados y reintentos | Alta | [ ] | |
| UX-07 | Cámara y galería funcionan en móvil | Alta | [ ] | |
| UX-08 | La app web no requiere instalación | Media | [ ] | |
| UX-09 | No hay errores en consola ni warnings críticos | Alta | [ ] | |
| UX-10 | Textos en español y mensajes de negocio claros | Media | [ ] | |

---

## 6. Definition of Ready para una pantalla

Una pantalla puede entrar a pruebas UI solo si:

1. El endpoint existe y está documentado en OpenAPI.
2. Auth, refresh y `/auth/me` funcionan contra el backend objetivo.
3. Hay datos seed para el rol y el cliente que se va a probar.
4. El endpoint devuelve el envelope `{"data": ...}` o `{"error": "..."}`.
5. Los permisos y el scoping están definidos.
6. CORS/allowlist del frontend está configurado.
7. Existen criterios de aceptación y datos de prueba.

## 7. Definition of Done para una pantalla

1. Funciona en Expo Web y móvil.
2. Tiene loading, empty y error states.
3. Respeta permisos y scoping.
4. Es responsive y accesible.
5. Tiene prueba E2E o de contrato.
6. No hay errores de consola.
7. El checklist de esta pantalla está completo.
8. `CONTEXT.md` y `tasks/IN_PROGRESS.md` reflejan el avance.

---

## 8. Bitácora de avance

| Fecha | Capacidad | Estado | Evidencia |
|---|---|---|---|
| 2026-10-26 | Auth API (login, refresh, me) | Listo para consumo | OpenAPI + `ApiIdentityMeController` |
| 2026-10-26 | Auth API smoke local | PASS | Login + `/auth/me` con `admin`; 104 permisos; CORS preflight 200 |
| 2026-10-26 | Subdominio test | BLOQUEADO | 404 “File not found” en `/login`, `/dashboard` y `/api/v1/auth/me` |
| 2026-10-26 | Spec 020 frontend shell | RECHAZADO por QA | B1–B10: scoping tickets, paginación, refresh, contrato, tests/CI, seeds |
| 2026-10-26 | Spec 020 corregido | Pendiente re-QA | Scoping, cookie+CSRF, paginación, errores JSON, seeds, versiones, tests/CI; spec-check OK |
| 2026-10-26 | Spec 020 2ª QA | RECHAZADO | Gate/scope, resolver sin seguridad, detalle sin scope y compatibilidad web; lista completa truncada |
| 2026-10-26 | Spec 020 v3 | Pendiente re-QA | Gate OR, `SearchTicketsHandler` sin tocar Twig, detalle con scope, cookies/CSRF, native boundary, OpenAPI/CI/docs; spec-check OK |
| 2026-10-26 | Tickets API list/create/show | Listo para consumo | OpenAPI + `ApiSupportTicketController` |
| 2026-10-26 | Shell Expo | No iniciado | No existe `frontend/` |
| 2026-10-26 | Cockpit gerencial | Bloqueado | Spec 019 en revisión/rechazado |
| 2026-10-26 | Reportes/Importaciones | Parcial | 14 reportes + 11 importadores por BC, sin centro unificado |
| 2026-10-26 | Twig legado | Fuera de alcance | ADR-012 |

---

## 9. Próximos hitos UI

| # | Hito | Criterio de salida |
|---|---|---|
| 1 | Shell Expo + login + `/auth/me` + navegación por permisos | AUTH-01..07, 09, 10 + NAV-01..04 en PASS; AUTH-08 manual/fase 2 |
| 2 | Lista/detalle/creación de tickets | SUP-01 a SUP-05 en PASS |
| 3 | Cockpit gerencial | COCK-01 a COCK-09 en PASS |
| 4 | Clientes, organización e inventario | Checklists de secciones 5.5, 5.6 y 5.7 en PASS |
| 5 | Reportes e importaciones | RPT-01 a IMP-05 en PASS |
| 6 | Tracking móvil | TRK-01 a TRK-06 en PASS |
