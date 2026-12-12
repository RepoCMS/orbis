# Plan de pruebas manuales - Orbis

> **Objetivo:** validar la aplicación por flujos de negocio, con casos felices, validaciones y permisos, y registrar el avance real.
> **Alcance:** UI web y API local. No reemplaza los tests automáticos (`phpunit`: 2.294 tests verdes al 2026-12-03) ni los specs.
> **Entorno:** local, `php -S 127.0.0.1:8000 -t public` con router `var/dev-router.php` y `APP_DEBUG=0` (primer request 3-15s tras warmup); BD `cmscomec_orbis` en `Version20261125180000`, datos demo sembrados con `app:seed:full`.
> **Credenciales:** ver `var/local-access.md` (archivo local, no versionado).
> **Tester:** Jael
> **Inicio:** 2026-12-03
> **Última sesión:** 2026-12-11
> **Estado:** en curso

---

## 1. Cómo registrar el avance

| Estado | Significado |
|---|---|
| `[ ]` | Pendiente |
| `IN_PROGRESS` | En ejecución o bloqueado temporalmente |
| `PASS` | Caso ejecutado y resultado correcto |
| `FAIL` | Caso ejecutado con error; abrir un `BUG-###` |
| `BLOCKED` | No se puede ejecutar por dependencia externa |
| `SKIP` | Fuera de alcance de esta sesión |

Reglas:

1. Un bloque se considera cerrado cuando todos sus casos `P0` y `P1` están `PASS`.
2. Todo `FAIL` debe registrar: pasos, resultado esperado, resultado real y evidencia.
3. Los bugs corregidos se marcan `PASS` y se conserva el `BUG-###` en la sección de hallazgos.
4. No se avanza al siguiente bloque si el flujo anterior deja datos inconsistentes.
5. Los casos `P2` son opcionales para cerrar un bloque, pero deben quedar registrados.

Canal:

- `Web`: se prueba en el navegador.
- `API`: se prueba con `Invoke-RestMethod` o `curl`.
- `Web/API`: el mismo flujo existe por ambos canales.

Prioridad:

- `P0`: bloquea el flujo principal.
- `P1`: funcionalidad core del módulo.
- `P2`: importante, no bloquea.

---

## 2. Avance global

| Bloque | Casos | PASS | IN_PROGRESS | FAIL abiertos | Pendientes |
|---|---:|---:|---:|---:|---:|
| 0. Acceso y seguridad | 19 | 19 | 0 | 0 | 0 |
| 1. Inventario base | 20 | 16 | 1 | 0 | 3 |
| 2. Entradas y stock manual | 16 | 8 | 0 | 0 | 8 |
| 3. Compras y costos 016 | 21 | 0 | 0 | 0 | 21 |
| 4. Partes 015 | 18 | 0 | 0 | 0 | 18 |
| 5. Soporte | 20 | 0 | 0 | 0 | 20 |
| 6. Solicitudes y transferencias | 10 | 0 | 0 | 0 | 10 |
| 7. Gastos | 11 | 0 | 0 | 0 | 11 |
| 8. Notificaciones, reportes y dashboards | 12 | 1 | 0 | 0 | 11 |
| 9. Identity: usuarios y roles | 12 | 0 | 0 | 0 | 12 |
| 10. Organización | 12 | 7 | 1 | 2 | 2 |
| 11. Clientes | 16 | 0 | 0 | 0 | 16 |
| 12. Inventario avanzado | 12 | 0 | 0 | 0 | 12 |
| **Total** | **199** | **51** | **2** | **2** | **144** |

---

## 3. Orden de ejecución y casos

### Bloque 0 - Acceso y seguridad

| ID | Canal | Prioridad | Qué probar | Resultado esperado | Estado |
|---|---|---|---|---|---|
| 0.1 | Web | P0 | Login web con `admin` | Entra al dashboard sin error | PASS |
| 0.2 | Web | P0 | Dashboard y menú lateral | Cargan sin error y muestran los módulos permitidos | PASS |
| 0.3 | Web | P1 | Cerrar sesión | Redirige a `/login` y la sesión queda cerrada | PASS |
| 0.4 | Web | P1 | Abrir `/users` con `tecnico` | Responde 403 / Access Denied | PASS |
| 0.5 | Web | P1 | Login web con contraseña incorrecta | Muestra error sin revelar si el usuario existe | PASS |
| 0.6 | Web | P1 | Recargar el navegador con sesión activa | La sesión persiste | PASS |
| 0.7 | Web | P2 | Recuperar contraseña con email existente | Responde con mensaje genérico de envío | PASS |
| 0.8 | Web | P2 | Recuperar contraseña con email inexistente | Mismo mensaje genérico; no enumera usuarios | PASS |
| 0.9 | Web | P2 | Reset con token válido | Permite definir nueva contraseña |SS |
| 0.10 | Web | P2 | Reset con token inválido/expirado | Muestra error y no cambia la contraseña | PASS (422) |
| 0.11 | Web | P2 | MFA: setup, QR, confirmación TOTP | MFA queda activo y muestra backup codes | PASS (auto en dev) |
| 0.12 | Web | P2 | MFA: login con TOTP y con backup code | Permite entrar y consume el backup code | PASS (auto en dev) |
| 0.13 | API | P1 | `POST /api/v1/auth/jwt/login` con `admin` | Devuelve `access_token`, `refresh_token`, `token_type` y `expires_in` | PASS |
| 0.14 | API | P1 | Login JWT con contraseña incorrecta | Responde 401 | PASS |
| 0.15 | API | P1 | `GET /api/v1/auth/me` con Bearer | Devuelve usuario, rol `admin` y 105 permisos | PASS |
| 0.16 | API | P1 | `/auth/me` con token inválido | Responde 401 | PASS |
| 0.17 | API | P1 | `POST /api/v1/auth/jwt/refresh` | Emite nuevo access y nuevo refresh; rota el anterior | PASS |
| 0.18 | API | P1 | Reutilizar el refresh token anterior | Responde 401 | PASS |
| 0.19 | API | P2 | `POST /api/v1/auth/logout` con `refresh_token` | Responde OK y el refresh posterior devuelve 401 | PASS |

### Bloque 1 - Inventario base

| ID | Canal | Prioridad | Qué probar | Resultado esperado | Estado |
|---|---|---|---|---|---|
| 1.1 | Web | P0 | Abrir Inventario > Productos | Lista paginada sin error | PASS |
| 1.2 | Web | P0 | Crear producto desde admin | Aparece en la lista y se puede abrir | PASS |
| 1.3 | Web | P1 | Abrir detalle de producto | Muestra datos, stock y acciones | PASS |
| 1.4 | Web | P1 | Editar nombre/descripción del producto | Guarda cambios y los muestra | PASS |
| 1.5 | Web | P1 | Buscar/filtrar productos | Filtra por nombre/código sin error | PASS |
| 1.6 | Web | P1 | Paginar la lista de productos | Cambia de página y conserva el filtro | IN_PROGRESS: paginación server-side lista; con 18 productos la página 2 queda vacía |
| 1.7 | Web | P1 | Crear producto con código de proveedor duplicado | Muestra error de código existente | PASS |
| 1.8 | Web | P1 | Eliminar producto sin stock | Soft delete; deja de aparecer en la lista | PASS (2026-12-09) |
| 1.9 | Web | P1 | Cambiar tracking type de un producto con stock | La operación se rechaza | PASS (2026-12-09) |
| 1.10 | Web | P0 | Abrir Inventario > Ubicaciones | Lista las 8 ubicaciones demo | PASS (2026-12-09) |
| 1.11 | Web | P1 | Crear ubicación | Aparece en la lista y en los selects | PASS (2026-12-09): ubicación temporal creada y eliminada |
| 1.12 | Web | P1 | Editar/desactivar ubicación con stock | Respeta la regla de negocio o muestra error claro | PASS (2026-12-09): borrado de Bodega con stock rechazado; reubicación de 5 uds a ubicación temporal y borrado del origen; datos limpiados |
| 1.13 | Web | P2 | Crear/editar/eliminar sububicación | Se asocia a la ubicación padre | [ ]: la UI actual no expone ubicación padre |
| 1.14 | API | P1 | `GET /api/v1/inventory/suppliers` | Lista proveedores (puede estar vacía) | PASS |
| 1.15 | API | P1 | `POST /api/v1/inventory/suppliers` con código único | Crea el proveedor y aparece en la lista | PASS |
| 1.16 | API | P1 | `PUT /api/v1/inventory/suppliers/{id}` | Actualiza datos y conserva el código | PASS (2026-12-09): `PROV-JAEL-01` actualizado, código conservado |
| 1.17 | Web | P1 | Ver stock general y stock por producto | Muestra cantidades y lotes/series | PASS (2026-12-09) |
| 1.18 | Web | P2 | Configurar stock mínimo y ver alerta | La alerta aparece al quedar bajo el mínimo | [ ] |
| 1.19 | Web | P2 | Importar productos o stock desde plantilla | Carga filas válidas y reporta errores | [ ] |
| 1.20 | Web | P2 | Producto serializado con stock sin número de serie | La lista muestra badge "Stock sin serie" y el detalle una advertencia; no bloquea | PASS (2026-12-09): badge y banner verificados con lote temporal en `BAND-5B-001`; dato eliminado |

### Bloque 2 - Entradas y stock manual

| ID | Canal | Prioridad | Qué probar | Resultado esperado | Estado |
|---|---|---|---|---|---|
| 2.1 | Web | P0 | Registrar stock desde un producto no serializado | Redirige al formulario de Entrada con producto y ubicación precargados | PASS (2026-12-09): `/inventory/entries/new?sourceType=found&productId=...&locationId=...` |
| 2.2 | Web | P0 | Crear una Entrada manual | Entrada en borrador con ubicación y fecha | PASS (2026-12-09): origen `found` + referencia de origen; entrada `draft` creada |
| 2.3 | Web | P0 | Agregar ítem no serializado | Ítem en la lista con cantidad y costo | PASS (2026-12-09): `FUS-10A-001` x2, costo 10.00 |
| 2.4 | Web | P1 | Agregar ítem serializado con serie | Ítem con serie única | PASS (2026-12-11): `ENT-MANUAL-2-4-2026-12-11` con `SENS-IR-001` y serie `SN-MANUAL-24-001` |
| 2.5 | Web | P1 | Repetir una serie en la misma entrada | Error de serie duplicada | PASS (2026-12-11): el segundo POST rechazó la serie; la entrada quedó con un solo ítem |
| 2.6 | Web | P1 | Editar cantidad/costo de un ítem | Se actualiza el total | [ ] |
| 2.7 | Web | P1 | Eliminar un ítem de la Entrada | Desaparece y recalcula el total | PASS (2026-12-09) |
| 2.8 | Web | P0 | Confirmar la Entrada | Entrada confirmada sin error | PASS (2026-12-09): `ENT-JAEL-2026-12-09-02` confirmada |
| 2.9 | Web | P0 | Ver stock del producto después de confirmar | Aumenta en la ubicación elegida | PASS (2026-12-09): `FUS-10A-001` pasó de 48 a 49 en Bodega Central |
| 2.10 | Web | P1 | Ver movimientos después de confirmar | Aparece el movimiento de entrada | PASS (2026-12-09): movimiento `entry` con `source_entry_item_id` |
| 2.11 | Web | P1 | Cancelar una Entrada en borrador | Queda cancelada y no afecta stock | PASS (2026-12-09) |
| 2.12 | Web | P1 | Confirmar una Entrada vacía | Muestra validación; no rompe la pantalla | PASS (2026-12-11): confirmación rechazada; la entrada siguió en borrador y se pudo cancelar |
| 2.13 | Web | P1 | Confirmar dos veces la misma Entrada | La segunda operación se rechaza | PASS (2026-12-11): `ENT-MANUAL-2-4-2026-12-11` confirmada; el segundo POST no duplicó stock ni movimientos |
| 2.14 | API | P1 | Agregar ítem con producto inexistente | Responde error de dominio/validación | PASS (2026-12-11): 422 `Formato de ID de producto inválido` |
| 2.15 | Web | P1 | Entrar a Entradas con `tecnico` | Solo lectura o sin acceso, según permisos | [ ] |
| 2.16 | Web | P2 | Dar de baja stock serializado/no serializado | Genera el movimiento y ajusta el stock | [ ] |

### Bloque 3 - Compras y costos 016

| ID | Canal | Prioridad | Qué probar | Resultado esperado | Estado |
|---|---|---|---|---|---|
| 3.1 | Web | P0 | Crear OC en borrador con proveedor | OC en `draft` con proveedor y moneda | [ ] |
| 3.2 | Web | P0 | Agregar ítem a la OC | Línea con producto, cantidad y precio | [ ] |
| 3.3 | Web | P0 | Enviar la OC | OC pasa a `open` | [ ] |
| 3.4 | Web | P1 | Cancelar una OC abierta | OC queda cancelada sin afectar stock | [ ] |
| 3.5 | Web | P0 | Recibir la OC desde la UI | Se crea una Entrada asociada a la OC | [ ] |
| 3.6 | Web | P0 | Ver la Entrada creada desde la OC | Toma las líneas y cantidades de la OC | [ ] |
| 3.7 | API | P0 | Registrar procurement (factura, moneda, tasa) | Datos guardados y visibles | [ ] |
| 3.8 | API | P1 | Procurement con moneda inválida | Responde 422 | [ ] |
| 3.9 | API | P1 | Procurement con tasa 0 o negativa | Responde 422 | [ ] |
| 3.10 | API | P1 | Procurement con fecha futura | Responde 422 | [ ] |
| 3.11 | Web/API | P0 | Confirmar Entrada con recepción parcial | Entra stock y la OC pasa a `partial` | [ ] |
| 3.12 | Web/API | P0 | Confirmar la recepción total restante | La OC pasa a `completed` | [ ] |
| 3.13 | Web/API | P1 | Sobre-recepción sin tolerancia/permiso | Se rechaza con mensaje claro | [ ] |
| 3.14 | API | P0 | Consultar CostLayer del ítem | `unitCost` y `baseUnitCost` correctos; cantidad restante | [ ] |
| 3.15 | API | P1 | Repetir confirmación/recepción | No duplica capas ni movimientos | [ ] |
| 3.16 | Web/API | P1 | Consumir stock con FIFO | Se consume la capa más antigua primero | [ ] |
| 3.17 | API | P1 | Registrar landed cost en la Entrada | Costo `pending` con tipo y monto | [ ] |
| 3.18 | API | P1 | Asignar landed cost por valor | Distribuye por valor y queda `allocated` | [ ] |
| 3.19 | API | P1 | Asignar landed cost por cantidad/peso | Distribuye por cantidad/peso | [ ] |
| 3.20 | API | P1 | Consultar breakdown de landed costs | Lista costos y capas con montos coherentes | [ ] |
| 3.21 | API | P1 | Probar permisos `inventory.cost.*` | Técnico sin permiso recibe 403 | [ ] |

### Bloque 4 - Partes 015

| ID | Canal | Prioridad | Qué probar | Resultado esperado | Estado |
|---|---|---|---|---|---|
| 4.1 | API | P0 | Registrar una parte | Queda con estado y condición inicial | [ ] |
| 4.2 | API | P1 | Registrar revisión de número de parte | Revisión activa única por producto | [ ] |
| 4.3 | API | P0 | Instalar parte en terminal | Queda `installed` con ubicación y posición | [ ] |
| 4.4 | API | P0 | Remover parte instalada | Queda `removed` y cierra la instalación | [ ] |
| 4.5 | API | P1 | Retornar parte a stock | Queda disponible en la ubicación destino | [ ] |
| 4.6 | API | P1 | Enviar parte a laboratorio | Cambia a estado de laboratorio | [ ] |
| 4.7 | API | P1 | Completar reparación | Vuelve a stock/lab con el serial original | [ ] |
| 4.8 | API | P1 | Marcar parte no reparable | Queda fuera de servicio con motivo | [ ] |
| 4.9 | API | P2 | Alcanzar el límite de reparaciones | Bloquea nuevas reparaciones | [ ] |
| 4.10 | API | P2 | Override del límite de reparaciones | Permite continuar con autorización | [ ] |
| 4.11 | API | P1 | Consultar BOM por modelo | Devuelve posiciones y cantidades | [ ] |
| 4.12 | API | P2 | Consultar alternativas de parte | Devuelve partes compatibles | [ ] |
| 4.13 | API | P1 | Consultar trazabilidad de la parte | Muestra instalaciones/reparaciones | [ ] |
| 4.14 | API | P2 | Registrar baseline de terminal | Crea/actualiza las partes del terminal | [ ] |
| 4.15 | API | P2 | Importar partes de terminal | Carga filas válidas y reporta errores | [ ] |
| 4.16 | API | P2 | Consultar partes próximas a reemplazo | Lista según política | [ ] |
| 4.17 | API | P2 | Dar de baja una parte | Queda `scrapped` con evidencia | [ ] |
| 4.18 | API | P2 | Transformar parte | Baja la parte origen y crea la destino | [ ] |

### Bloque 5 - Soporte

| ID | Canal | Prioridad | Qué probar | Resultado esperado | Estado |
|---|---|---|---|---|---|
| 5.1 | Web | P0 | Listar tickets | Lista paginada y filtrable | [ ] |
| 5.2 | Web | P0 | Crear ticket con cliente/terminal | Ticket en estado inicial | [ ] |
| 5.3 | Web | P1 | Crear ticket sin campos obligatorios | Muestra validación | [ ] |
| 5.4 | Web | P0 | Asignar técnico | Ticket asignado y visible para el técnico | [ ] |
| 5.5 | Web | P1 | Reasignar desde `CREATED`/`ASSIGNED` | Permite el cambio | [ ] |
| 5.6 | Web | P1 | Reasignar desde un estado no permitido | Rechaza la operación | [ ] |
| 5.7 | Web | P1 | Iniciar viaje, llegada, espera y asistencia | Respeta la máquina de estados | [ ] |
| 5.8 | Web | P1 | Pausar y reanudar | Conserva el estado y tiempos | [ ] |
| 5.9 | Web | P1 | Registrar finding | Finding asociado al ticket | [ ] |
| 5.10 | Web | P1 | Registrar module finding + evidencia | Finding y evidencia visibles | [ ] |
| 5.11 | Web | P1 | Solicitar repuesto | Solicitud asociada al ticket | [ ] |
| 5.12 | Web | P1 | Registrar repuesto consumido | Descuenta stock y registra el uso | [ ] |
| 5.13 | Web | P1 | Completar asistencia | Ticket listo para cierre | [ ] |
| 5.14 | Web | P0 | Aprobar/cerrar ticket | Queda cerrado y no acepta cambios inválidos | [ ] |
| 5.15 | Web | P2 | Solicitar reapertura y aprobarla | Ticket reabierto correctamente | [ ] |
| 5.16 | Web | P1 | Cancelar ticket | Queda cancelado y libera recursos | [ ] |
| 5.17 | Web | P1 | Portal cliente: lista y detalle | El cliente solo ve sus tickets | [ ] |
| 5.18 | Web | P2 | Quick templates | Crear/editar/usar plantilla | [ ] |
| 5.19 | Web | P2 | Árbol de módulos ATM | Crear/editar/eliminar nodos | [ ] |
| 5.20 | Web | P2 | Reportes de soporte | Genera reporte sin error | [ ] |

### Bloque 6 - Solicitudes y transferencias

| ID | Canal | Prioridad | Qué probar | Resultado esperado | Estado |
|---|---|---|---|---|---|
| 6.1 | Web | P0 | Crear solicitud de stock | Queda pendiente con ítems | [ ] |
| 6.2 | Web | P0 | Aprobar solicitud | Pasa a aprobada | [ ] |
| 6.3 | Web | P1 | Rechazar/cancelar solicitud | Queda rechazada/cancelada | [ ] |
| 6.4 | Web | P1 | Cumplir un ítem de la solicitud | Ítem marcado como entregado | [ ] |
| 6.5 | Web/API | P1 | Técnico acepta/rechaza solicitud | Respeta permisos y estado | [ ] |
| 6.6 | API | P2 | Aceptar/rechazar en lote | Procesa solo las solicitudes válidas | [ ] |
| 6.7 | Web | P0 | Crear transferencia | Stock de origen queda reservado | [ ] |
| 6.8 | Web | P0 | Confirmar transferencia como destinatario | Stock llega al destino y se completa | [ ] |
| 6.9 | Web | P1 | Cancelar/rechazar transferencia | El stock reservado se libera | [ ] |
| 6.10 | Web | P1 | Intentar cancelar/confirmar sin ser dueño | Rechaza por ownership | [ ] |

### Bloque 7 - Gastos

| ID | Canal | Prioridad | Qué probar | Resultado esperado | Estado |
|---|---|---|---|---|---|
| 7.1 | Web | P1 | Listar anticipos | Lista con estados y saldos | [ ] |
| 7.2 | Web | P0 | Crear anticipo | Queda en borrador | [ ] |
| 7.3 | Web | P1 | Editar anticipo en borrador | Guarda cambios | [ ] |
| 7.4 | Web | P1 | Liquidar anticipo | Queda liquidado con saldo correcto | [ ] |
| 7.5 | Web | P0 | Crear gasto operativo | Queda en borrador | [ ] |
| 7.6 | Web | P0 | Agregar ítem al gasto | Ítem con monto y tipo | [ ] |
| 7.7 | Web | P0 | Enviar a aprobación | Pasa a pendiente de aprobación | [ ] |
| 7.8 | Web | P1 | Aprobar/rechazar ítem | Cambia solo el ítem seleccionado | [ ] |
| 7.9 | Web | P1 | Reenviar con ítems aprobados | Conserva los ítems ya aprobados | [ ] |
| 7.10 | Web | P1 | Adjuntar evidencia obligatoria | Bloquea el envío si falta evidencia | [ ] |
| 7.11 | Web | P2 | Dashboard/reportes de gastos | Totales coherentes | [ ] |

### Bloque 8 - Notificaciones, reportes y dashboards

| ID | Canal | Prioridad | Qué probar | Resultado esperado | Estado |
|---|---|---|---|---|---|
| 8.1 | Web | P1 | Abrir inbox de notificaciones | Lista las notificaciones del usuario | [ ] |
| 8.2 | Web | P1 | Marcar una/todas como leídas | Actualiza el estado | [ ] |
| 8.3 | Web | P1 | Ver badge de no leídas | Muestra el contador correcto | [ ] |
| 8.4 | Web | P2 | Cambiar preferencias de notificación | Persiste la preferencia | [ ] |
| 8.5 | Web | P2 | Admin: templates, logs y retry | Lista, edita y reintenta sin error | [ ] |
| 8.6 | Web | P1 | Alertas de stock mínimo | Muestra productos bajo mínimo | [ ] |
| 8.7 | Web | P1 | Reporte de inventario valorado/movimientos | Genera/exporta sin error | [ ] |
| 8.8 | Web | P1 | Reporte de gastos | Genera/exporta sin error | [ ] |
| 8.9 | Web | P2 | Reporte de soporte | Genera/exporta sin error | [ ] |
| 8.10 | Web | P2 | Reporte de identidad | Genera/exporta sin error | [ ] |
| 8.11 | Web | P2 | Reporte de organización | Genera/exporta sin error | [ ] |
| 8.12 | Web | P1 | Dashboards general/inventario | KPIs coherentes con los datos | PASS (2026-12-09): dashboards 200; rangos y labels "esta semana"/"semana pasada"/"rango seleccionado" OK |

### Bloque 9 - Identity: usuarios y roles

| ID | Canal | Prioridad | Qué probar | Resultado esperado | Estado |
|---|---|---|---|---|---|
| 9.1 | Web | P1 | Listar usuarios y filtrar | Paginado y filtros funcionan | [ ] |
| 9.2 | Web | P1 | Crear usuario | Usuario activo con rol asignado | [ ] |
| 9.3 | Web | P1 | Crear usuario/email duplicado | Muestra error de unicidad | [ ] |
| 9.4 | Web | P1 | Editar usuario | Guarda email, rol y estado | [ ] |
| 9.5 | Web | P1 | Activar/desactivar usuario | Cambia estado y aplica seguridad | [ ] |
| 9.6 | Web | P2 | Desbloquear usuario bloqueado | Permite nuevo login | [ ] |
| 9.7 | Web | P2 | Eliminar usuario | Soft delete; no aparece en la lista | [ ] |
| 9.8 | Web | P1 | Roles: listar/crear/editar | Rol con permisos asignados | [ ] |
| 9.9 | Web | P1 | Sincronizar permisos de rol | Guarda la selección | [ ] |
| 9.10 | Web | P1 | Revocar permiso de rol | El permiso deja de aplicar | [ ] |
| 9.11 | Web | P2 | Auth logs: lista y detalle | Muestra eventos y filtros | [ ] |
| 9.12 | API | P1 | Permisos efectivos por rol | `/auth/me` refleja solo los permisos del rol | [ ] |

### Bloque 10 - Organización

| ID | Canal | Prioridad | Qué probar | Resultado esperado | Estado |
|---|---|---|---|---|---|
| 10.1 | Web | P1 | Listar empleados y filtrar | Filtros por perfil/estado/zona | FAIL (2026-12-10): lista, búsqueda y filtro por estado OK; faltan filtros de perfil y zona (BUG-011) |
| 10.2 | Web | P1 | Crear empleado | Identificación única y datos guardados | PASS (2026-12-10): `Prueba Manual 10.9` creado |
| 10.3 | Web | P1 | Editar empleado | Guarda cambios | PASS (2026-12-10): nombre, teléfono y perfil actualizados |
| 10.4 | Web | P1 | Vincular usuario existente | Empleado queda vinculado | PASS (2026-12-10): usuario `supervisor` vinculado y desvinculado |
| 10.5 | Web | P1 | Provisionar acceso | Crea usuario y lo vincula | PASS (2026-12-10): usuario `pm109a` creado y vinculado |
| 10.6 | Web | P1 | Programar vacaciones | Empleado pasa a vacaciones | PASS (2026-12-10): BUG-009 corregido; vacaciones 2027-02-01→2027-02-05 programadas para Carlos |
| 10.7 | Web | P1 | Programar standby | Standby no cambia el estado laboral | PASS (2026-12-10): standby 2027-03-01→2027-03-02 con nota; estado laboral no cambió |
| 10.8 | Web | P2 | Crear/cancelar periodo especial | Se refleja en el empleado | PASS (2026-12-10): ambos periodos cancelados y mostrados como `Cancelado` |
| 10.9 | Web | P1 | Desactivar/reactivar/eliminar empleado | Respeta reglas y cascadas | FAIL (2026-12-10): desactivar/reactivar OK; eliminar no exige INACTIVE y no tiene papelera/restore (BUG-010) |
| 10.10 | Web | P2 | Zonas de servicio CRUD | Zona con ciudades asignadas | [ ] |
| 10.11 | Web | P2 | Asignar/quitar ciudades y técnicos | Se actualiza la zona | [ ] |
| 10.12 | Web | P2 | Dashboard/import/reportes | Genera sin error | IN_PROGRESS: dashboard 200 sin error de collation; faltan import/reportes |

### Bloque 11 - Clientes

| ID | Canal | Prioridad | Qué probar | Resultado esperado | Estado |
|---|---|---|---|---|---|
| 11.1 | Web | P1 | Listar clientes y filtrar | Paginado y filtros funcionan | [ ] |
| 11.2 | Web | P0 | Crear cliente con RUC válido | Cliente activo con contacto | [ ] |
| 11.3 | Web | P1 | Crear cliente con RUC duplicado | Error de RUC existente | [ ] |
| 11.4 | Web | P1 | Crear cliente con RUC inválido | Error de formato | [ ] |
| 11.5 | Web | P1 | Editar/activar/desactivar cliente | Cambia estado correctamente | [ ] |
| 11.6 | Web | P1 | Desactivar cliente con contactos/usuarios | Aplica cascada definida | [ ] |
| 11.7 | Web | P2 | Eliminar cliente | Soft delete; no aparece | [ ] |
| 11.8 | Web | P1 | Contactos: crear/editar/desactivar | Cambios visibles en el cliente | [ ] |
| 11.9 | Web | P1 | Vincular/desvincular usuario a contacto | Relación actualizada | [ ] |
| 11.10 | Web | P2 | Provisionar acceso a contacto | Crea usuario y lo vincula | [ ] |
| 11.11 | Web | P1 | Sitios CRUD | Sitio asociado al cliente | [ ] |
| 11.12 | Web | P1 | Terminales CRUD | Terminal con vendor/tipo/estado | [ ] |
| 11.13 | Web | P1 | Asignar terminal a sitio/cliente | Asignación activa visible | [ ] |
| 11.14 | Web | P1 | Contratos CRUD | Vigencia y terminal asociados | [ ] |
| 11.15 | Web | P2 | Garantías CRUD | Expiración y terminal asociados | [ ] |
| 11.16 | Web | P2 | Dashboard/import de clientes | KPIs e importación funcionan | [ ] |

### Bloque 12 - Inventario avanzado

| ID | Canal | Prioridad | Qué probar | Resultado esperado | Estado |
|---|---|---|---|---|---|
| 12.1 | Web | P1 | Crear conteo físico | Conteo en borrador con ubicación | [ ] |
| 12.2 | Web | P1 | Enviar/aprobar/rechazar conteo | Ajusta stock según resultado | [ ] |
| 12.3 | Web | P1 | Asignar custodia | Stock asignado al empleado | [ ] |
| 12.4 | Web | P1 | Retornar custodia | Stock vuelve a la ubicación | [ ] |
| 12.5 | Web | P1 | Crear préstamo a técnico | Préstamo pendiente | [ ] |
| 12.6 | Web | P1 | Aprobar/rechazar/cancelar préstamo | Estado y stock coherentes | [ ] |
| 12.7 | Web | P2 | Transformación de producto | Baja origen y crea destino | [ ] |
| 12.8 | Web | P1 | Reparación web: crear/iniciar/completar | Reparación con estados correctos | [ ] |
| 12.9 | Web | P2 | Importar productos/stock/OC | Carga y reporta errores | [ ] |
| 12.10 | Web | P2 | Importar empleados | Carga y reporta errores | [ ] |
| 12.11 | Web | P2 | Reporte de inventario | Genera/exporta sin error | [ ] |
| 12.12 | Web | P2 | Reporte de organización | Genera/exporta sin error | [ ] |

---

## 4. Hallazgos y bugs

| ID | Estado | Prioridad | Descripción | Resolución |
|---|---|---|---|---|
| BUG-001 | Corregido | P0 | `ProductResponse` no exponía `lastPurchasePrice`; la lista de productos fallaba con error Twig en `list.html.twig:80`. | Se agregó el campo al response y se validó la API. |
| BUG-002 | Resuelto | P0 | No existían ubicaciones en la BD; el select de "Cargar stock" salía vacío. | Se ejecutó `app:seed:full`: 8 ubicaciones y datos demo. |
| BUG-003 | Abierto | P1 | `app:seed:demo` no crea el usuario `carlos`: `User::register(): Argument #4 ($roleId) must be RoleIdValueObject, null given`. | Pendiente de revisar la resolución del rol en `SeedDemoDataCommand`. No bloquea a `admin`. |
| BUG-004 | Corregido | P1 | `POST /api/v1/auth/forgot-password` devolvía 500: `CrossBcUserByEmailResolver` envolvía un `UserIdValueObject` en otro y `ContactRepositoryInterface` no exponía `findByEmail()`. | Se corrigió el resolver, se agregó `findByEmail()` a la interfaz/implementación y un test unitario. |
| BUG-005 | Corregido | P1 | El enlace del email de reset usaba `getenv('APP_BASE_URL')` (no lee `.env`) y apuntaba a `/reset-password` en vez de `/forgot-password/reset-password`; el correo llevaba a `https://orbis.app`. | Se resolvió `APP_BASE_URL` desde `$_ENV`/`$_SERVER` con fallback y se corrigió la ruta; test unitario del enlace. |
| BUG-006 | Corregido | P1 | El formulario de reset enviaba `password`, pero la API espera `newPassword`; respondía 400 “Token y nueva contraseña son requeridos” aunque el token estuviera presente. | Se alineó el template a `newPassword`, la API acepta `newPassword` o `password` por compatibilidad y se agregó test funcional (token inválido → 422). |
| BUG-007 | Corregido | P2 | `POST /api/v1/auth/logout` respondía 200 pero no revocaba el refresh token; usarlo después del logout seguía emitiendo tokens. | El endpoint acepta `refresh_token` en body o cookie `orbis_refresh`, calcula SHA-256 y ejecuta `RevokeRefreshTokenHandler`; sin token responde 400. Test unitario (4) y verificación HTTP: refresh posterior 401. |
| OBS-001 | Observado | P2 | La primera petición web tras caché fría tarda más de 30 s y puede dar timeout. | `cache:warmup` lo resuelve. |
| OBS-002 | Observado | P2 | El texto "Cargar stock" sugiere registro directo, pero redirige al formulario de Entrada. | Ajustar el texto o el flujo, según ADR-013/021. |
| OBS-003 | Observado | P2 | El servidor PHP embebido es de un solo hilo; dos llamadas API en paralelo producen timeouts. | Ejecutar las pruebas API de forma secuencial. |
| OBS-004 | Observado | P2 | Cada `POST /auth/forgot-password` elimina el token anterior; los correos viejos dejan de servir. | Usar solo el correo más reciente y no reenviar mientras se prueba. |
| OBS-005 | Observado | P2 | MFA se omite en `APP_ENV=dev` (`MfaSubscriber` y login JWT); la UX de 2FA no se puede validar manualmente en desarrollo. | Cobertura automatizada: 30 tests Mfa + 4 Totp + 13 BackupCode, todos verdes. Validar UX en staging/prod. |
| OBS-006 | Resuelto parcialmente | P2 | El listado web de productos no paginaba: cargaba todos y el filtro era client-side. | Paginación y búsqueda server-side en `ListProductsPageHandler` + `_pagination`; con 18 productos la página 2 queda vacía, falta dataset >20 para validar cambio de página. |
| OBS-007 | Resuelto | P2 | `DeleteProductHandler` no validaba stock: hacía soft delete aunque el producto tuviera stock. | Se agregó guard con `ProductHasStockException` y test. 1.8 verificado el 2026-12-09 con `NCT-TOP-5412` (soft delete) y producto restaurado. |
| OBS-008 | Corregido | P1 | `/organization/dashboard` fallaba con `Illegal mix of collations` al contar técnicos disponibles. | Se normalizó el collation en `GetOrganizationDashboardHandler::countAvailableTechnicians()`; dashboard 200 el 2026-12-09. |
| OBS-009 | Resuelto | P2 | No hay dato demo de producto serializado con lote sin serie, por lo que el badge/banner de "Stock sin serie" no se puede validar visualmente. | Se insertó un lote temporal `disponible` para `BAND-5B-001` en Bodega Central: lista mostró el badge, detalle mostró el banner y "Regularizar el stock"; el lote se eliminó y el badge desapareció. |
| OBS-010 | Observado | P2 | Con `APP_DEBUG=1` el servidor dev tarda 20-180s por request; con `APP_DEBUG=0` baja a 0.3-3.6s. | Usar `APP_DEBUG=0` para pruebas manuales; el task `OrbisDevServer` debe arrancar con logs redirigidos o mantenerse el proceso manual. |
| BUG-008 | Corregido | P1 | El formulario de Nueva Entrada no enviaba `source_type` ni `origin_reference`; toda creación manual fallaba con "El origen de la entrada es obligatorio". | Se agregaron select de origen, campo de referencia de origen, hidden `source_type=purchase_order` para OC y hidden `product_id`/`location_id` para prefill; 2.2 verificado el 2026-12-09. |
| BUG-009 | Corregido | P1 | El bloque de acciones de `templates/employee/show.html.twig` exigía `linkedUser` activo; un empleado sin acceso no podía desactivarse, programar vacaciones ni standby, ni reactivarse. Además `canStandby` nunca se definía, por lo que Standby nunca aparecía. | Se desacopló el gating del User vinculado; las acciones se rigen por estado + `employee.update`. Vacaciones y standby verificados el 2026-12-10 (10.6/10.7 PASS). |
| BUG-010 | Abierto | P1 | Soft delete deja el empleado en `ACTIVE` (caso María), no exige `INACTIVE` ni valida blockers, no tiene papelera/restore y la UI ofrece Eliminar sobre empleados activos. | Spec/ADR-021 en estado Proposed: separar inactivación, soft delete con papelera/restore y purga `super_admin`. Implementación pendiente de aprobación. |
| BUG-011 | Abierto | P1 | El listado de empleados solo filtra por estado (client-side) y búsqueda; no expone filtro por perfil ni zona, aunque el caso 10.1 lo espera. | Agregar filtros de perfil y zona al listado o ajustar el alcance del caso/spec. |
| OBS-011 | Observado | P2 | El flujo de solicitud/aprobación/rechazo/cancelación de vacaciones (C-19..C-22) solo existe por API; la UI web del empleado solo permite programar vacaciones directamente (C-28). No hay pantalla web de solicitud ni de aprobación por supervisor. | Si producto requiere el flujo completo en web, agregar UI y ajustar el spec (hoy API-only). |
| OBS-012 | Observado | P2 | `EmployeeProfile` solo tiene `technician`, `coordinator` y `administrative`; "Supervisor Técnico" es un rol de Identity, no un perfil. Tras BUG-009, Vacaciones/Standby se muestran para cualquier empleado ACTIVE con `employee.update`; el spec OR-07/OR-08 no restringe por perfil ni rol. | Definir si estos períodos deben limitarse a técnicos o al rol Supervisor Técnico; si sí, actualizar spec y gating. |
| BUG-012 | Corregido | P1 | El botón "Desactivar" del modal de confirmación era invisible: el HTML sí lo renderizaba, pero `bg-amber-600` no estaba en el CSS compilado de Tailwind. Carlos apareció soft-deleted tras el intento fallido. | Se ejecutó `tailwind:build` + `asset-map:compile`; el CSS nuevo incluye amber, Carlos fue restaurado y el POST de desactivar/reactivar quedó verificado. |

---

## 5. Datos de prueba usados

| Dato | Valor |
|---|---|
| Usuario admin | `admin` / `Orbis2026!` |
| Email admin (Employee) | `jparrales@cms.com.ec` |
| Usuario restringido | `tecnico` / `Orbis2026!` |
| Producto para stock manual | `Fusible 10A` (`FUS-10A-001`, no serializado, 49 disponibles tras prueba 2.8) |
| Producto sin stock (1.8) | `NCT-TOP-5412` (serializado) — soft delete verificado y restaurado |
| Producto con stock (1.9) | `BAND-5B-001` (serializado) — cambio de tracking rechazado 422 |
| Ubicación con stock | `Bodega Central Quito` (8 serializados, 243 no serializados) |
| Lote mixto de prueba (1.20) | `BAND-5B-001` + 2 unidades no serializadas en `Bodega Central Quito` (temporal, eliminado) |
| Entrada de prueba (2.2/2.3/2.7/2.11) | `ENT-JAEL-2026-12-09-01` (origen `found`, ítem eliminado, entrada cancelada) |
| Entrada confirmada (2.8/2.9/2.10) | `ENT-JAEL-2026-12-09-02` (origen `found`, `FUS-10A-001` x1, stock 49) |
| Ubicaciones de reubicación (1.12) | Origen/destino temporales en Quito; 5 uds de `FUS-10A-001` reubicadas y datos limpiados |
| Producto creado en prueba | Producto de prueba del admin (serializado) |
| Ubicación demo | `Bodega Central Quito` |
| Serie de prueba | `SN-JAEL-0001` |
| Proveedor de prueba | `PROV-JAEL-01` / `Proveedor Prueba Jael` |
| OC de prueba | Pendiente de definir |
| Empleados de prueba (10.2-10.9) | `Prueba Editada` (`01M9GA8CGN1H1QQNW6G512KP4V`, soft-deleted), `Prueba Acceso` (`01M9GAD5AN5VX70XGZPDTCKCE5`, activo con usuario `pm109a`) y `Prueba Vinculo` (`01M9GAE6QHNDSPPFR979Y31DH1`, soft-deleted) |
| Periodos especiales de prueba (10.6-10.8) | Carlos Técnico: vacaciones 2027-02-01→2027-02-05 y standby 2027-03-01→2027-03-02, ambos cancelados |

### Ejemplo de login API

```powershell
$login = Invoke-RestMethod -Uri 'http://127.0.0.1:8000/api/v1/auth/jwt/login' `
  -Method Post -ContentType 'application/json' `
  -Body (@{username='admin';password='Orbis2026!'} | ConvertTo-Json)
$token = $login.data.access_token
Invoke-RestMethod -Uri 'http://127.0.0.1:8000/api/v1/auth/me' `
  -Headers @{Authorization="Bearer $token"}
```

---

## 6. Cierre de sesión

Al terminar una sesión de pruebas:

1. Actualizar la columna **Estado** de cada caso ejecutado.
2. Actualizar la tabla de **Avance global**.
3. Registrar bugs nuevos con su ID y evidencia.
4. Anotar la fecha y el build/commit probado.
5. No marcar un bloque como cerrado si quedan `FAIL` en casos `P0`/`P1`.

---

## 7. Bitácora de sesiones

| Fecha | Alcance | Resultado |
|---|---|---|
| 2026-12-03 | Bloques 0 y 1 (parcial), 2.1 | 27 PASS; 1.6 bloqueado por falta de paginación |
| 2026-12-09 | 1.8-1.12, 1.16, 1.17, 1.20, 2.1-2.3, 2.7-2.11, 8.12, 10.12 (parcial) | 44 PASS, 2 IN_PROGRESS; soft delete, tracking guard, stock overview, stock mixto, ubicaciones/reubicación, entrada manual/confirmada y dashboards/rangos verificados |
| 2026-12-10 | 10.1-10.9 | 7 PASS, 2 FAIL (BUG-010, BUG-011); BUG-009 corregido: vacaciones/standby/reactivar visibles sin User vinculado; 10.6/10.7/10.8 verificados |
| 2026-12-11 | 2.4, 2.5, 2.12-2.14; BUG-012 | 5 PASS; BUG-012 corregido (CSS Tailwind desactualizado ocultaba el botón Desactivar); Carlos restaurado y desactivar/reactivar verificado |
