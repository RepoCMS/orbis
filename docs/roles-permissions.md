# Roles y capacidades — Orbis

> Fuente ejecutable: `src/app/Identity/Infrastructure/Console/SeedRolesCommand.php`.
> Catálogo de permisos: `src/app/Identity/Infrastructure/Console/SeedPermissionsCommand.php`.
> Aplicar cambios: `php bin/console app:permissions:seed && php bin/console app:roles:seed`.

## Principios

1. **Rol = capacidad funcional.** No define qué filas ve el usuario; el scoping se resuelve en Application Services (`*ViewScopeResolver`) y en el Domain.
2. **Permiso = acción atómica.** Los permisos se agrupan por recurso (`ticket.*`, `inventory.*`, etc.). La clave admite dos o tres segmentos (`módulo.acción` o `módulo.recurso.acción`), por ejemplo `inventory.purchase_order.create`.
3. **Supervisor no restringe por permiso.** El `SupervisorPortfolio` (cliente/zona) limita la operación; el rol conserva validación global del parque.
4. **Cliente portal no usa `view_all`.** Usa `ticket.view_own`; `ClientPortalController` filtra lista/detalle por el `Contact` activo del usuario. El permiso por sí solo no filtra filas. La web legacy de tickets exige `ticket.view_all`; la API mantiene el gate OR y su `TicketViewScopeResolver`. No habilitar el portal en producción hasta probar el aislamiento entre clientes.
5. **Slugs estables.** `super_admin`, `admin`, etc. no se renombran; el nombre visible sí puede cambiar.

## Rol vs perfil de empleado (no confundir)

| Concepto | BC | Naturaleza | ¿Autoriza acciones? | Dónde se usa |
|---|---|---|---|---|
| `Role` + `Permission` | Identity | Capacidad funcional y acción atómica | **Sí** (`#[IsGranted]`, firewall/JWT) | Control de acceso a endpoints y UI |
| `EmployeeProfile` | Organization | Atributo operativo del empleado (`technician`, `coordinator`, `administrative`) | **No** como permiso | Comportamiento y alcance operativo |

1. Un `User` tiene **un solo `Role`**; sus permisos efectivos salen de ese rol.
2. El `EmployeeProfile` **no se consulta en `#[IsGranted]`** ni concede permisos.
3. El profile sí condiciona **comportamiento y alcance de datos**: solo `technician` recibe mochila (`AutoCreateBackpackHandler`), puede transferir desde su mochila (`TransferAuthorizationService`) y los `*ViewScopeResolver` limitan su stock/movimientos/repuestos a esa mochila.
4. Al crear el acceso de un `Employee` se elige el `Role` por separado; **no se deriva del profile ni viceversa**. Ejemplo: un `coordinator` puede tener rol `coordinador` o `supervisor_tecnico`; un `technician` normalmente `tecnico`.
5. Cambiar el profile **no** cambia permisos; cambiar el rol **no** cambia el perfil. Son operaciones independientes y auditables.

## Roles base (11)

| Slug | Nombre | Alcance funcional | Permisos |
|---|---|---|---:|
| `super_admin` | Super Administrador | Todo el sistema, incluida seguridad y configuración | Todos |
| `admin` | Administrador | Operación completa; reservado para administración central | Todos |
| `coordinador` | Coordinador | Tickets, clientes, sitios, terminales, zonas y aprobación de gastos | 45 |
| `supervisor_tecnico` | Supervisor Técnico | Supervisión de tickets, asignación, aprobación y reportes | 25 |
| `tecnico` | Técnico | Ejecución de tickets, asistencia, gastos y anticipos | 17 |
| `encargado_laboratorio` | Encargado de Laboratorio | Inventario/laboratorio, reparaciones y reportes | 19 |
| `asistente_laboratorio` | Asistente de Laboratorio | Soporte operativo de laboratorio e inventario | 12 |
| `encargado_bodega` | Encargado de Bodega | Inventario, importación, movimientos y reportes | 14 |
| `asistente_bodega` | Asistente de Bodega | Movimientos y soporte de bodega | 9 |
| `financiero` | Financiero | Gastos, anticipos, reportes y lectura transversal | 13 |
| `client_portal` | Portal de Cliente | Tickets propios, sitios y terminales propios | 6 |

> Los conteos son los del seed actual; crecen cuando se agregan permisos. La verdad exacta está en `SeedRolesCommand`.

## Matriz por capacidad

| Capacidad | Roles |
|---|---|
| Seguridad, roles y permisos | `super_admin`, `admin` |
| Usuarios y empleados | `super_admin`, `admin`; lectura `coordinador`, `supervisor_tecnico`, laboratorio/bodega |
| Clientes y contactos | `super_admin`, `admin`, `coordinador`; lectura `supervisor_tecnico`, laboratorio/bodega, `financiero`, `client_portal` |
| Sitios y terminales | `super_admin`, `admin`, `coordinador`; lectura `supervisor_tecnico`, `tecnico`, laboratorio/bodega, `client_portal` |
| Zonas de servicio | `super_admin`, `admin`, `coordinador`; asignación `supervisor_tecnico` |
| Tickets: crear/editar | `super_admin`, `admin`, `coordinador`; lectura `supervisor_tecnico`, `tecnico`, laboratorio/bodega, `financiero` |
| Tickets: asignar/reprogramar | `super_admin`, `admin`, `coordinador`, `supervisor_tecnico` |
| Tickets: aprobar/cancelar | `super_admin`, `admin`, `coordinador`, `supervisor_tecnico` |
| Tickets: asistencia/cierre técnico | `super_admin`, `admin`, `supervisor_tecnico`, `tecnico`, laboratorio |
| Tickets: portal del cliente | `client_portal` con `ticket.view_own`; lista/detalle filtran por `Contact` activo |
| Inventario: ver | Todos los roles operativos; `client_portal` no |
| Inventario: movimientos | `super_admin`, `admin`, laboratorio, bodega, `tecnico` |
| Inventario: catálogo/importación | `super_admin`, `admin`, laboratorio, bodega |
| Gastos: crear/enviar | `tecnico`; admin/coordinador pueden operar según permisos |
| Gastos: aprobar/rechazar | `super_admin`, `admin`, `coordinador`, `financiero` |
| Anticipos de caja | `tecnico` (crear/liquidar), `financiero` (liquidar) |
| Plantillas rápidas | `super_admin`, `admin`, `coordinador`, `supervisor_tecnico`, `tecnico`, laboratorio/bodega (lectura/edición según seed) |
| Dashboards/reportes | `super_admin`, `admin`; reportes por área para `coordinador`, `supervisor_tecnico`, laboratorio, bodega, `financiero` |

## Reglas de mantenimiento

1. Todo permiso usado en un `#[IsGranted]` debe existir en `SeedPermissionsCommand`.
2. Todo rol nuevo debe declararse en `SeedRolesCommand` y en esta matriz.
3. `app:roles:seed` es idempotente: crea roles faltantes y **reemplaza** los permisos de los roles existentes con la matriz declarada.
4. No asignar permisos directamente en BD ni por UI para roles base; la UI queda para roles personalizados.
5. Los permisos no implementan scoping. Si un rol debe ver “solo lo suyo”, se crea/usa un `ViewScopeResolver`; no se resuelve con `view_all`.
6. **Validación pendiente:** el aislamiento del portal está implementado en código (`Contact` + `ticket.view_own`); falta una prueba funcional con dos clientes antes de exponerlo en producción. La web legacy no es para `client_portal`.
