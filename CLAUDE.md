# CLAUDE.md — Corralon Project

## Descripción del proyecto

Sistema de gestión de inventario y recursos para corralones municipales (Municipalidad de Mercedes). Permite administrar insumos, maquinarias, vehículos, empleados, choferes y eventos. Soporta múltiples corralones con control de acceso por deposito.

---

## Stack tecnológico

- **Backend:** Laravel 12, PHP 8.2+
- **Frontend:** Livewire 3 + Volt, Tailwind CSS 3, Alpine.js
- **UI Components:** Livewire Flux 2.9
- **Build tool:** Vite
- **Base de datos:** MySQL (`corralon`) + conexión secundaria `munimer_inasi` (empleados municipales)
- **Auth:** Laravel Breeze (email/password)
- **Exportación:** `maatwebsite/excel` (Excel/CSV) + `barryvdh/laravel-dompdf` (PDF) — requieren `composer install` en cada servidor

---

## Estructura del proyecto

```
app/
  Actions/                # Usuarios/GuardarUsuario (alta/edición de usuarios: pantalla y API), Intranet/*
  Console/Commands/       # RecalcularStocksInsumos, RehashPasswords (corren sin Actividad)
  Http/Controllers/       # DashboardController, Auth/VerifyEmailController, Intranet/IngresoSso, Api/Intranet/UsuarioController
  Http/Middleware/        # ClaveServicioIntranet (API intranet), CerrarSesionInactivos (grupo web)
  Support/                # Tema, RegistraActividad, ActividadLegible, SinActividad, ActorIntranet
  Livewire/               # Componentes reactivos (ABM*, Transferencias*, Dashboard)
    Actions/              # Logout
    Forms/                # LoginForm
  Exports/                # Clases de exportación a Excel (InsumosExport, MaquinariasExport, MovimientosInsumosExport, MovimientosMaquinariasExport)
  Models/                 # Modelos Eloquent (23 modelos, incluye EmpleadoMunicipal con conexión externa)
  Traits/                 # FiltraPorPermisos, FiltraPorPermisosCorralon
  View/Components/        # AppLayout, GuestLayout
database/
  migrations/             # 50+ migraciones
  seeders/                # 10 seeders de datos de prueba/inicialización
resources/views/
  livewire/               # Templates de componentes Livewire
  layouts/                # app.blade.php (layout principal), guest.blade.php
  pages/                  # Páginas de auth (Volt)
routes/
  web.php                 # Rutas principales
  api.php                 # Solo /api/intranet/v1 (sin Sanctum)
  auth.php                # Rutas de autenticación (Volt). Sin registro público: los usuarios los crea un Administrador o la intranet
```

---

## Modelos principales

| Modelo | Tabla | Descripción |
|--------|-------|-------------|
| `User` | `users` | Usuarios con roles y acceso por corralon. `dni` (opcional, único: SSO de la intranet) y `activo` (un inactivo no entra; al desactivarlo se borran sus sesiones y su "Recordarme", y `CerrarSesionInactivos` lo saca). Audita con `RegistraActividad` (menos las preferencias de dashboard/estadísticas) |
| `Actividad` | `activity_log` | Registro de spatie/laravel-activitylog (modelo propio: si no puede grabar, reporta y sigue). Audita 19 modelos (ver **Actividad (auditoría)**) |
| `Rol` | `roles` | Roles del sistema (nombre + descripción) |
| `Corralon` | `corralones` | Sedes/ubicaciones |
| `Deposito` | `depositos` | Subdivisiones dentro de un corralon |
| `Insumo` | `insumos` | Items de inventario |
| `Maquinaria` | `maquinarias` | Equipos/máquinas |
| `Vehiculo` | `vehiculos` | Flota vehicular (nro_patrimonio, marca_modelo, anio, patente, combustible, VTV, póliza, origen, jurisdiccion_procedencia, nro_telepase, estado, id_secretaria, id_deposito). Estados: `EN USO`, `BAJA`, `MANTENIMIENTO` |
| `Chofer` | `choferes` | Conductores (licencia, vencimientos, vehículos asignados). Categorías de licencia vía `categoriasLicencia()` (pivote `choferes_categorias_licencia`); la columna `tipo_licencia` queda como texto derivado ("A.1.4 B.2") que se regenera al guardar en AbmChoferes |
| `CategoriaLicencia` | `categorias_licencia` | Catálogo fijo de categorías de licencia de conducir (`codigo`, `descripcion`, `orden`), cargado por la migración `2026_10_29_120000`. Sin ABM. En el modal de choferes es una lista de checkboxes (selección múltiple) |
| `Empleado` | `empleados` | Personal (tabla local, legada — el tab `/empleados` ya no la usa) |
| `Evento` | `eventos` | Eventos programados |
| `Secretaria` | `secretarias` | Dependencias/secretarías municipales. Relaciones `areas()`, `depositos()` (belongsToMany vía `depositos_secretarias`) |
| `Area` | `areas` | Áreas dentro de una secretaría (`id_secretaria`, `area`) |
| `MovimientoInsumo` | `movimiento_insumos` | Movimientos de stock. Campos opcionales `id_secretaria` y `area` (Ajuste Negativo), `nro_orden_compra` y `observaciones` |
| `MovimientoMaquinaria` | `movimiento_maquinarias` | Movimientos de equipos. Campos opcionales `id_secretaria` y `area` (Ajuste Negativo), `nro_orden_compra` y `observaciones` |
| `TipoMovimiento` | `tipo_movimientos` | Tipos de movimiento (columna `tipo`: I=Insumos, M=Maquinaria, IM=ambos) |
| `CategoriaInsumo` | `categorias_insumos` | Categorías de insumos |
| `CategoriaMaquinaria` | `categoria_maquinarias` | Categorías de maquinaria |
| `DocumentoVehiculo` | `documentos_vehiculos` | Documentos de vehículos. Disco **privado** `local` (`DocumentoVehiculo::DISCO`), carpeta `vehiculos/documentos/{id_vehiculo}/`, nombre legible `{patente}_{descripcion}_{Y-m-d_His}.{ext}` vía `DocumentoVehiculo::rutaParaArchivo()` (sin patente → `patrimonio-N` o `vehiculo-ID`). Se sirven solo por `documentos-vehiculo.ver` / `.descargar` (`DocumentoVehiculoController`, mismo criterio de acceso que `/vehiculos`). Los existentes en el disco `public` los movió la migración `2026_10_29_130000` |
| `MovimientoEncabezado` | `movimiento_encabezados` | Cabecera para agrupar movimientos |
| `TipoVehiculo` | `tipos_vehiculos` | Tipos de vehículo |
| `Cuadrilla` | `cuadrillas` | Cuadrillas de trabajo (ligadas a corralon y deposito) |
| `UsuarioPermiso` | `usuario_permisos` | Permisos granulares: usuario + corralón + depósito + módulo + nivel |
| `ComprobanteMovimiento` | `comprobantes_movimiento` | Archivos adjuntos a movimientos de insumos (órdenes de compra, recibos) |
| `ComprobanteMovimientoMaquinaria` | `comprobantes_movimiento_maquinaria` | Archivos adjuntos a movimientos de maquinarias (FK a `movimiento_maquinarias`) |
| _(pivote)_ | `depositos_secretarias` | Pivote muchos-a-muchos secretaría ↔ depósito (`id_secretaria`, `id_deposito`). **Sin ABM** — se carga directo en la base. Relaciones `Secretaria::depositos()` / `Deposito::secretarias()`. **Gobierna el acceso a `/vehiculos`** (ver nota abajo) |
| `EmpleadoMunicipal` | `in_maestro` (BD: `munimer_inasi`) | Empleados municipales del sistema INASI (conexión secundaria, solo lectura). PK: `LEGAJO`. Const `DEPTO_CORRALON = 36`. Scopes `activos()` y `porDepto($depto)`, accessor `nombre_formateado`. Es la fuente del tab `/empleados` (que ahora lista **todos** los activos, sin filtrar por DEPTO) |

---

## Rutas principales

| Ruta | Componente | Módulo de permiso |
|------|-----------|------------------|
| `/dashboard` | DashboardController | autenticado |
| `/estadisticas` | Estadisticas | autenticado (widgets gated por módulo) |
| `/insumos` | AbmInsumos | `insumos` |
| `/maquinarias` | AbmMaquinarias | `maquinarias` |
| `/vehiculos` | AbmVehiculos | `vehiculos` |
| `/choferes` | AbmChoferes | `choferes` |
| `/depositos` | AbmDepositos | `depositos` |
| `/categorias-insumos` | AbmCategoriasInsumos | `categorias_insumos` |
| `/categorias-maquinarias` | AbmCategoriasMaquinarias | `categorias_maquinarias` |
| `/eventos` | AbmEventos | `eventos` |
| `/empleados` | AbmEmpleados (listado solo lectura desde `in_maestro`, todos los activos) | `empleados` |
| `/usuarios` | AbmUsuarios | `usuarios` |
| `/secretarias` | AbmSecretarias | `secretarias` |
| `/transferencias-insumos` | TransferenciasInsumos | `movimientos_insumos` |
| `/transferencias-maquinarias` | TransferenciasMaquinarias | `movimientos_maquinarias` |
| `/comprobantes/{id}/ver` | Closure (ruta) | autenticado |
| `/comprobantes/{id}/descargar` | Closure (ruta) | autenticado |
| `/comprobantes-maquinaria/{id}/ver` | Closure (ruta) | autenticado |
| `/comprobantes-maquinaria/{id}/descargar` | Closure (ruta) | autenticado |
| `/documentos-vehiculo/{id}/ver` | DocumentoVehiculoController@ver | autenticado + acceso al vehículo (`porCorralonesPermitidos`) |
| `/documentos-vehiculo/{id}/descargar` | DocumentoVehiculoController@descargar | autenticado + acceso al vehículo |
| `/actividad` | Actividad (solo lectura: quién creó/editó/eliminó qué) | `ACTIVIDAD_USUARIOS` del `.env` (fuera de la matriz) |
| `/sso/ingresar?ticket=` | Intranet\IngresoSso (SSO por ticket, `throttle:30,1`) | público |
| `/api/intranet/v1/*` | Api\Intranet\UsuarioController (`alta/opciones`, `usuarios/{dni}`, `POST usuarios`, `usuarios/{dni}/edicion`, `PUT usuarios/{dni}`, `PATCH usuarios/{dni}/vinculo` y `/estado`) | clave de servicio + IPs (`ClaveServicioIntranet`), `throttle:60,1` |

---

## Autorización — Sistema de Permisos Granular

### Tabla `usuario_permisos`
Cada fila es un permiso individual: usuario + corralón + depósito + módulo + nivel de acceso.

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id_usuario` | FK → users | Usuario al que aplica |
| `id_corralon` | FK → corralones (nullable) | NULL = permiso global (módulos sin ubicación) |
| `id_deposito` | FK → depositos (nullable) | NULL = todos los depósitos del corralón |
| `modulo` | string(50) | Clave del módulo (ver constantes en `UsuarioPermiso`) |
| `nivel_acceso` | enum: `ver`, `editar` | `ver` = solo lectura, `editar` = ABM completo |

### Roles
- **Administrador** — bypasea todas las verificaciones (`esAdministrador()` retorna true)
- **Otros roles** — usan `usuario_permisos` para definir acceso granular

### Módulos por ubicación (requieren `id_corralon`)
`insumos`, `maquinarias`, `vehiculos`, `depositos`, `movimientos_insumos`, `movimientos_maquinarias`

### Módulos globales (sin `id_corralon`)
`empleados`, `choferes`, `eventos`, `categorias_insumos`, `categorias_maquinarias`, `usuarios`, `secretarias`

### Módulos mixtos (`UsuarioPermiso::MODULOS_MIXTOS`)
`vehiculos` — es por ubicación pero **también** admite un permiso global (`id_corralon = NULL`) que da acceso a **todos** los registros. En AbmUsuarios aparece en ambas secciones: "Vehículos (todos)" en Módulos Globales, y por corralón (si tiene el global, el corralón muestra "Todos (global)" y `guardar()` no graba filas por corralón de ese módulo). `UsuarioPermiso::esPermisoGlobal($modulo, $idCorralon)` decide en qué sección cargar/resumir cada fila.

### Métodos de autorización en `User`
- `esAdministrador()` — rol Administrador, acceso total
- `tieneAccesoGlobalAModulo($modulo)` — admin o permiso sin corralón; en módulos mixtos hace que `getCorralonesParaModulo()` / `getDepositosPermitidosParaModulo()` devuelvan todos
- `tieneAccesoAModulo($modulo)` — puede ver el módulo (sidebar)
- `puedeEditarEnModulo($modulo, $corralonId?, $depositoId?)` — puede ABM
- `getCorralonesParaModulo($modulo)` — IDs de corralones para un módulo
- `getDepositosPermitidosParaModulo($modulo, $corralonId?)` — IDs de depósitos permitidos
- `getModulosPermitidos()` — array de módulos accesibles
- `puedeCrear*()`, `puedeEditar*()`, `puedeEliminar*()` — retrocompatibilidad, delegan a `puedeEditarEnModulo()`
- Cache por request: `$permisosCache` evita queries repetidas

### Traits de filtrado
- `FiltraPorPermisos` — modelos con `id_deposito` (Insumo, Maquinaria, Vehiculo). Cada modelo define `const MODULO_PERMISO`.
- `FiltraPorPermisosCorralon` — modelos con `id_corralon` (Deposito)
- Scope retrocompatible: `->porCorralonesPermitidos()` sigue funcionando

### Sidebar
- Links filtrados por `$u->tieneAccesoAModulo('modulo')` en `app.blade.php`
- Secciones enteras se ocultan si el usuario no tiene acceso a ningún módulo de esa sección

### Gestión de permisos (AbmUsuarios)
- El guardado vive en **`App\Actions\Usuarios\GuardarUsuario`** (reglas, mensajes y matriz); lo usan la pantalla y la API de la intranet. Tests de caracterización en `tests/Feature/Usuarios/AbmUsuariosCaracterizacionTest.php`: si fallan, cambió el comportamiento. La matriz se sincroniza por el modelo (lo que no cambia no se toca) para que quede en Actividad.
- Guardas: nadie se desactiva a sí mismo y siempre queda un Administrador activo (no se desactiva, ni se le saca el rol, ni se elimina al último).
- Si el rol = Administrador → acceso total, no se configuran permisos
- Si otro rol → UI de permisos:
  - **Módulos Globales**: toggle por módulo (Ver / Editar)
  - **Por Corralón**: seleccionar corralones, luego toggle módulos dentro de cada uno (Ver / Editar)
  - Soporte para depósitos específicos por módulo (opcional)

---

## Lógica de stock (Insumos)

- El stock **no se almacena directamente**, se calcula desde los movimientos
- `stock_actual` en la tabla `insumos` se sincroniza con `sincronizarStock()` tras cada movimiento
- `sincronizarStock()` usa `TipoMovimiento::NOMBRES_ENTRADA` y `NOMBRES_SALIDA` para clasificar movimientos (por nombre, no por columna `tipo`)
- **Stock calculado** = suma de Entradas − suma de Salidas
- Tipos de movimiento para insumos:
  - **Entradas** (suman stock): Carga de Stock, Ajuste Positivo, Inventario Inicial, Transferencia Entrada, Devolución, Entrada Reposición
  - **Salidas** (restan stock): Ajuste Negativo, Transferencia Salida, Asignación con Reposición, Asignación sin Reposición
  - **Neutral** (no afecta stock): Baja Reposición
- Tipos de movimiento para maquinarias:
  - **Entradas** (suman stock): Carga de Stock, Inventario Inicial Maquinaria, Transferencia Entrada Maquinaria, Devolución, Entrada Reposición Maquinaria
  - **Salidas** (restan stock): Asignación Maquinaria, Asignación Maquinaria con Reposición, Asignación Maquinaria sin Reposición, Mantenimiento Maquinaria, Transferencia Salida Maquinaria
  - **Neutral** (no afecta stock): Baja Reposición Maquinaria
- Transferencias: para el deposito origen es Salida, para el destino es Entrada (se determina por `id_deposito_entrada`)
- `calcularStockActual()` recalcula desde el historial de movimientos (usa `esEntradaPorNombre()` / `esSalidaPorNombre()`)
- `stockBajoMinimo()` — bool, compara `stock_actual` con `stock_minimo`
- Alertas de stock bajo mínimo en el dashboard
- Campo `unidad` en `insumos` usa valores fijos: `UNIDAD`, `LITROS`, `TAMBOR`, `METRO`, `ROLLO X 100 MT`, `PAQUETE`, `BOLSA`, `BALDE`, `KILOS` (validación `in:` en backend y select en UI)
- **Creación de insumo (`AbmInsumos`):** al crear un insumo con `stock_inicial > 0` se genera automáticamente un `MovimientoInsumo` de tipo **Inventario Inicial**. El modal de creación incluye un campo opcional **N° Orden de Compra / Suministro** (`nro_orden_compra`, solo en modo crear) que se guarda en ese movimiento. Ese movimiento queda editable luego en `/transferencias-insumos` (ver **Edición de movimientos**)

### Asignaciones de insumos

Los movimientos de asignación permiten asignar insumos a **vehículos**, **eventos**, **empleados** o **secretarías**:

- **Asignación con Reposición** — salida temporal (ej: insumo prestado a un evento, se devuelve después). Destinos: vehículo, evento, empleado o secretaría.
- **Asignación sin Reposición** — salida definitiva (ej: repuesto instalado en un vehículo). Destinos: vehículo, evento, empleado o secretaría.
- **Entrada Reposición** — devolver insumos previamente asignados (suma stock)
- **Baja Reposición** — cancelar pendencia sin devolver stock (ej: se usaron como repuesto definitivo). No está en NOMBRES_ENTRADA ni NOMBRES_SALIDA, no afecta stock.

Flujo en TransferenciasInsumos (modal "Nuevo Movimiento"):
1. Seleccionar insumo (paso 1)
2. Elegir tipo de movimiento (paso 2) — las asignaciones solo aparecen si hay stock > 0
3. Seleccionar tipo de destino (Vehículo, Evento o Empleado) + buscar/seleccionar el registro + cantidad (paso 3)

Los movimientos se guardan con `tipo_referencia = 'vehiculo'`, `'evento'` o `'empleado'` e `id_referencia` apuntando al registro seleccionado. Para empleados, `id_referencia` es el `LEGAJO` de la tabla `in_maestro` en la BD `munimer_inasi`.

#### Panel "Asignaciones Pendientes de Reposición"

Panel colapsable en TransferenciasInsumos (arriba de la lista de movimientos) que muestra asignaciones con reposición que aún no fueron devueltas ni dadas de baja.

- **Visibilidad**: el panel **solo se muestra si hay al menos una asignación pendiente**; si no hay pendientes, el colapsable no aparece. `$asignacionesPendientes` se calcula siempre en `render()` (ya no depende de `showAsignacionesPendientes`) y la vista lo envuelve en `@if($asignacionesPendientes->count() > 0)`.
- **Cálculo pendiente**: `SUM(Asignación con Reposición) - SUM(Entrada Reposición) - SUM(Baja Reposición)` por cada combinación insumo + tipo_referencia + id_referencia
- **Acciones por fila**: campo de cantidad + botón "Devolver" (crea Entrada Reposición, suma stock) y botón "Dar de baja" (crea Baja Reposición, no afecta stock; pide confirmación con `<x-ui.modal-confirmacion>`: `confirmarBajaAsignacion(...)` guarda `$bajaAsignacion`, `bajaAsignacionConfirmada()` llama a `darDeBajaAsignacion()`, `cancelarBajaAsignacion()`)
- Métodos: `devolverAsignacion()`, `darDeBajaAsignacion()`, `calcularPendiente()`

#### Movimientos Múltiples (varios insumos → un destinatario)

Botón **"Movimientos Múltiples"** (teal) en el header de `/transferencias-insumos`, junto a "Nuevo Movimiento" (solo con `puedeCrearMovimientosInsumos()`). Permite asignar varios insumos con distintos tipos de asignación a **un mismo destinatario** en una sola operación; se registra **un `MovimientoInsumo` suelto por línea** (sin `MovimientoEncabezado`).

- **El destinatario puede ser cualquier entidad**: **Vehículo, Evento, Empleado o Secretaría** (mismo selector de destino que "Nuevo Movimiento"). El destinatario elegido se aplica a **todas** las líneas.
- **Modal de 2 pasos**:
  1. **Seleccionar destinatario** — 4 botones de tipo (vehículo/evento/empleado/secretaría) + buscador/select del registro. Secretaría muestra además el combo **Área** (select de áreas + texto libre con Alpine.js). Botón **"Continuar"** avanza al paso 2 (valida que haya destinatario).
  2. **Insumos + tipos** — layout de 2 columnas: izquierda buscador+lista de insumos con stock > 0 (botón `(+)`), derecha las líneas agregadas, cada una con `select` de tipo + cantidad + quitar.
- **Permisos**: los insumos (orígenes) se filtran por `getDepositosAccesibles()` (igual que "Nuevo Movimiento"); las listas de destino (vehículos/eventos/empleados/secretarías) son globales, idénticas a "Nuevo Movimiento".
- **Tipos disponibles por línea**: solo `Asignación con Reposición` y `Asignación sin Reposición`. Cada movimiento se guarda con los campos de destino resueltos por `multiDestinoFields()`: `tipo_referencia`/`id_referencia`/`id_secretaria`/`area` según el tipo (empleado→LEGAJO; secretaría→`id_referencia=id_secretaria` + `area`).
- **Observaciones**: `multi_observaciones` es un textarea opcional (máx. 1000 caracteres) al pie del paso 2. Es **una sola observación para toda la carga**: se guarda en el campo `observaciones` de **cada** `MovimientoInsumo` generado.
- **Marca `es_multiple`** (boolean en `movimiento_insumos`, migración `2026_10_16_120000`): `guardarMultiple()` la pone en `true`. Los históricos se marcaron en la migración por heurística (asignaciones sueltas con mismo usuario + `created_at` + destinatario, ≥ 2 líneas); una carga múltiple de **una sola línea** anterior a la migración no se pudo distinguir. En el filtro **Tipo de Movimiento** hay una opción extra **"Movimientos Múltiples"** (valor `TransferenciasInsumos::FILTRO_MULTIPLES = 'multiples'`, aplicado por `aplicarFiltroTipo()`; oculta las transferencias), y en el modal de Estadísticas el gráfico "Movimientos por tipo" agrupa esos movimientos como "Movimientos Múltiples" en vez de por su tipo de asignación. En los reportes: el **Excel** tiene la columna "Movimiento Múltiple" (Sí/No, después de E/S) y el **PDF** muestra la etiqueta "Movimiento Múltiple" (teal) debajo del tipo.
- **Validación de stock**: se valida por insumo sumando todas las líneas del mismo insumo contra `stock_actual` (permite el mismo insumo en varias líneas con distinto tipo). Guardado en `DB::transaction`; `sincronizarStock()` una vez por insumo afectado.
- **Mensajes de error dentro del modal**: los errores de operación (sin destinatario, stock insuficiente, etc.) son toasts, que se ven por encima del modal; el bloque rojo del body (en ambos pasos) muestra los errores de validación (`$errors->all()`). Los `addError` de cada línea (`multi_lineas.*.tipo` / `multi_lineas.*.cantidad`) incluyen el nombre del insumo para identificar la línea con problema.
- **Propiedades**: prefijo `multi_*` (`showModalMultiple`, `multi_paso`, `multi_tipo_destino`, `multi_id_referencia`, `multi_id_secretaria`, `multi_area`, `multi_areas_disponibles`, `multi_lineas`, `multi_observaciones`, buscadores). **Métodos**: `abrirModalMultiple()`, `cerrarModalMultiple()`, `multiSeleccionarTipoDestino()`, `multiSeleccionarDestino()`, `updatedMultiIdSecretaria()`, `multiContinuar()`, `multiVolverPaso()`, `agregarLineaMultiple()`, `quitarLineaMultiple()`, `guardarMultiple()`, `resetFormMultiple()`. Helpers privados: `multiDestinoValido()`, `multiDestinoFields()`, `multiNombreDestino()`.

> Header de `/transferencias-insumos`: los botones **Filtros / Estadísticas / Exportar** son **solo ícono** (con `title` y badge flotante de filtros activos) para dar más ancho al buscador; los botones de acción (Nueva Transferencia / Nuevo Movimiento / Movimientos Múltiples) usan `whitespace-nowrap`.

### Comprobantes adjuntos en movimientos

Los movimientos de tipo **Carga de Stock** y **Ajuste Positivo** (insumos **y** maquinarias) permiten adjuntar comprobantes (órdenes de compra, recibos, etc.):

- **Modelos:** `ComprobanteMovimiento` (tabla `comprobantes_movimiento`, FK a `movimiento_insumos`) y `ComprobanteMovimientoMaquinaria` (tabla `comprobantes_movimiento_maquinaria`, FK a `movimiento_maquinarias`)
- **Almacenamiento:** disco `local` (privado), insumos en `storage/app/private/comprobantes/` y maquinarias en `storage/app/private/comprobantes-maquinaria/`, no accesibles por URL directa
- **Archivos permitidos:** PDF, JPG, PNG — máximo 5 archivos por movimiento, 5 MB cada uno
- **Seguridad y preview:** ver sección **Seguridad de uploads** más abajo (regla `ArchivoSeguro`, preview con miniatura y botón de eliminar).
- **Campo opcional** en paso 3 del modal de nuevo movimiento
- **`nro_orden_compra`:** campo opcional en `movimiento_insumos` y `movimiento_maquinarias` para registrar el número de orden de compra o suministro (solo Carga de Stock y Ajuste Positivo). Se muestra en la lista como "OC: ..." debajo del tipo de movimiento.
- **`observaciones`:** campo opcional (text nullable) en ambas tablas de movimientos. El textarea se muestra para **todos** los tipos del modal "Nuevo Movimiento" y **se guarda en todos**: insumos (Carga de Stock, Ajuste Positivo, Ajuste Negativo, Asignaciones, Entrada Reposición) y maquinarias (los mismos + Devolución y Mantenimiento), además de en las líneas de **Movimientos Múltiples**. En ambos listados se muestra en la columna de detalle del movimiento (ícono de comentario + `line-clamp-2`, completo en el `title`) y se exporta en la última columna del Excel y del PDF. El bloque de observaciones del detalle expandible de transferencias es otro: corresponde al `MovimientoEncabezado`, no a los movimientos sueltos.
- **Visualización:** ícono de clip en la lista de movimientos, con dropdown que muestra los archivos adjuntos
- **Acciones:** ver (abre inline en el navegador) y descargar (fuerza descarga) — rutas protegidas por autenticación (`comprobantes.*` y `comprobantes-maquinaria.*`)
- Ambos componentes (`TransferenciasInsumos`, `TransferenciasMaquinarias`) usan `WithFileUploads` de Livewire para la subida de archivos

### Edición de movimientos (Carga de Stock / Ajuste Positivo)

Cada movimiento de tipo **Carga de Stock** o **Ajuste Positivo** en la lista muestra un **botón de edición** (`<x-ui.accion>` con el lápiz) en la columna Usuario (solo visible con permiso de crear movimientos). Abre un modal que permite editar **únicamente**:
- `nro_orden_compra`
- `observaciones`
- Comprobantes adjuntos: agregar nuevos, ver y eliminar existentes (tope total de 5 archivos)

Métodos en ambos componentes: `abrirEdicion($id)`, `guardarEdicion()`, `confirmarEliminarComprobante($id)` / `eliminarComprobanteExistente()` / `cancelarEliminarComprobante()` (confirmación apilada `:z="60"`, `$eliminarComprobanteId`), `removeEditComprobante($index)`, `cerrarEdicion()`. Propiedades con prefijo `edit_*`. La edición valida que el tipo de movimiento esté en `TIPOS_EDITABLES`:
- **Insumos** (`TransferenciasInsumos`): `['Carga de Stock', 'Ajuste Positivo', 'Inventario Inicial']` — Inventario Inicial **sí** es editable.
- **Maquinarias** (`TransferenciasMaquinarias`): `['Carga de Stock', 'Ajuste Positivo']`.

El resto de los tipos (asignaciones, ajuste negativo, transferencias) **no** muestran el botón. El `in_array(...)` del blade debe coincidir con la constante de cada componente.

### Seguridad de uploads y preview

Todos los uploads del sistema (comprobantes de insumos/maquinarias y documentos de vehículos) comparten un esquema de seguridad y UX común.

**Seguridad (defensa anti web-shell):**
- **Regla `app/Rules/ArchivoSeguro.php`** (`ValidationRule` reutilizable): (1) lista negra de extensiones ejecutables/peligrosas (`php`, `phtml`, `phar`, `exe`, `sh`, `js`, `svg`, `html`, etc.), (2) lista blanca de extensiones (`pdf`, `jpg`, `jpeg`, `png` por defecto), (3) verifica el **MIME real por contenido** (`getMimeType()`/finfo) contra `application/pdf`, `image/jpeg`, `image/png`. El constructor admite listas custom.
- Se aplica como array de reglas: `['file', 'max:5120', new ArchivoSeguro()]` en `comprobantes.*` / `edit_comprobantes.*` (ambos componentes de Transferencias) y en `nuevo_documento` (AbmVehiculos). **Reemplazó** al viejo `mimes:pdf,jpg,jpeg,png`.
- **`config/livewire.php`** (publicado): `temporary_file_upload.rules` valida ya en la subida temporal: `['required','file','mimetypes:application/pdf,image/jpeg,image/png','max:10240']`. Se removió `svg` de `preview_mimes` (riesgo XSS). Es global, pero solo esos 3 componentes suben archivos.
- **`storage/app/public/.htaccess`**: impide ejecución/acceso a scripts en la carpeta pública (defensa en profundidad). Hoy **ningún upload va al disco `public`**: comprobantes y documentos de vehículos están en el disco privado `local`.

**Preview con miniatura + eliminar:**
- **Partial `resources/views/livewire/partials/preview-archivos.blade.php`** — recibe `$files` (array de `TemporaryUploadedFile`) y `$removeMethod` (nombre del método Livewire). Renderiza miniatura (`temporaryUrl()`) para jpg/jpeg/png e ícono PDF para el resto, con botón rojo de eliminar (X) por archivo. Se incluye vía `@include` en los 4 bloques de comprobantes (insumos/maquinarias × crear/editar).
- AbmVehiculos usa archivo único (`nuevo_documento`, no array): tiene su propio preview inline en el blade + método `quitarNuevoDocumento()`. Borrar un documento pide confirmación con `<x-ui.modal-confirmacion>` (ver **Capa de UI**).

### Destino de Ajuste Negativo y Asignaciones (insumos y maquinarias)

Los movimientos **Ajuste Negativo**, **Asignación con Reposición** y **Asignación sin Reposición** (insumos y maquinarias) comparten un **selector de destino** con 4 opciones: **Vehículo, Evento, Empleado y Secretaría**.

- En **Ajuste Negativo** el destino es **opcional** (puede registrarse sin destino); en las asignaciones es **obligatorio**.
- El botón `seleccionarTipoDestino()` togglea (volver a tocarlo deselecciona — permite dejar Ajuste Negativo sin destino).
- Helper `destinoFields()` (en ambos componentes) resuelve `[tipo_referencia, id_referencia, id_secretaria, area]`:
  - **Secretaría** → `tipo_referencia='secretaria'`, `id_referencia=<id secretaría>`, `id_secretaria=<id>`, `area=<opcional>`
  - **Vehículo/Evento/Empleado** → `tipo_referencia=<tipo>`, `id_referencia=<id>`, `id_secretaria=null`, `area=null`
  - **Sin destino** (solo Ajuste Negativo) → `id_referencia=0`, `tipo_referencia='inventario'` (insumos) / `'deposito'` (maquinarias)
- **Secretaría**: select de secretaría (`id_secretaria_ajuste`) + campo combo **Área** (`area_ajuste`: select de áreas + texto libre con Alpine.js). El campo Área aparece **solo** cuando el destino es Secretaría.
- En la columna **Destino** del listado: badge violeta para secretaría (+ área), y el nombre del vehículo/evento/empleado para esos destinos.
- Las asignaciones a secretaría participan del panel **Asignaciones Pendientes de Reposición** y de devolver/dar de baja como cualquier otro destino.

### ABM Secretarías y Áreas

Ruta `/secretarias` — componente `AbmSecretarias`:
- CRUD de secretarías y áreas (áreas pertenecen a una secretaría)
- Modal "Ver Áreas": usa `<x-ui.modal>`, así que el body scrollea solo cuando no entra (ya no lleva `max-h-96` propio). Eliminar un área abre la confirmación apilada (`:z="60"`)
- Modal "Nueva/Editar Área": select de secretaría + nombre de área

### Columna `tipo` en `tipo_movimientos`

La columna `tipo` indica a qué **módulo** aplica el tipo de movimiento:
- `I` = solo Insumos
- `M` = solo Maquinarias
- `IM` = ambos módulos

**No** indica si es ingreso o egreso. La clasificación entrada/salida se determina por el nombre del tipo usando las constantes `NOMBRES_ENTRADA` y `NOMBRES_SALIDA` en `TipoMovimiento`.

Al buscar un tipo de movimiento en el código, usar `TipoMovimiento::where('tipo_movimiento', $nombre)->first()` — **nunca** `firstOrCreate`.

## Lógica de cantidad (Maquinarias)

- `cantidad` en `maquinarias` es la cantidad total registrada en el sistema
- `getCantidadDisponibleAttribute()` — descuenta las unidades actualmente en uso (salidas sin devolución)
- `getCantidadEnDeposito($depositoId)` — cantidad disponible en un deposito específico
- `getCantidadTotalDisponible()` — total disponible en todos los depositos

### Asignaciones de maquinarias

Los movimientos de asignación permiten asignar maquinarias a **vehículos**, **eventos**, **empleados** o **secretarías**, con la misma lógica que insumos:

- **Asignación Maquinaria con Reposición** — salida temporal (con devolución posterior). Destinos: vehículo, evento, empleado o secretaría.
- **Asignación Maquinaria sin Reposición** — salida definitiva. Destinos: vehículo, evento, empleado o secretaría.
- **Entrada Reposición Maquinaria** — devolver maquinaria previamente asignada (suma stock)
- **Baja Reposición Maquinaria** — cancelar pendencia sin devolver stock. No afecta stock.

Los movimientos se guardan con `tipo_referencia = 'vehiculo'`, `'evento'`, `'empleado'` o `'secretaria'` e `id_referencia` apuntando al registro seleccionado (para secretaría, `id_referencia` es el id de la secretaría y además se guarda `id_secretaria` + `area`). Ver **Destino de Ajuste Negativo y Asignaciones**.

#### Panel "Asignaciones Pendientes de Reposición" (Maquinarias)

Panel colapsable en TransferenciasMaquinarias (arriba de la lista de movimientos) que muestra asignaciones con reposición pendientes.

- **Visibilidad**: el panel **solo se muestra si hay al menos una asignación pendiente** (`@if($puedeCrear && $asignacionesPendientes->count() > 0)`); si no hay pendientes, el colapsable no aparece. `$asignacionesPendientes` se calcula siempre en `render()`.
- **Cálculo pendiente**: `SUM(Asignación Maquinaria con Reposición) - SUM(Entrada Reposición Maquinaria) - SUM(Baja Reposición Maquinaria)`
- **Acciones por fila**: campo de cantidad + botón "Devolver" y botón "Baja"
- Métodos: `devolverAsignacion()`, `darDeBajaAsignacion()`, `calcularPendienteMaquinaria()`

## Referencias polimórficas en movimientos

Los movimientos (`movimiento_insumos`, `movimiento_maquinarias`) tienen:
- `id_referencia` — ID de la entidad asociada
- `tipo_referencia` — enum: `empleado`, `maquina`, `evento`, `secretaria`, `inventario`, `deposito`, `mantenimiento`, `transferencia`, `vehiculo`

---

## Seeders

| Seeder | Descripción |
|--------|-------------|
| `CorralonesSeeder` | Corralones de prueba |
| `DepositosSeeder` | Depósitos vinculados a corralones |
| `CategoriasInsumosSeeder` | Categorías de insumos |
| `CategoriasMaquinariasSeeder` | Categorías de maquinaria |
| `InsumosSeeder` | Insumos con movimientos de Inventario Inicial (crea `MovimientoEncabezado` + `MovimientoInsumo` por cada insumo con stock > 0) |
| `InsumosEconomiaSeeder` | Insumos de la secretaría de economía con movimientos de Inventario Inicial |
| `MaquinariasSeeder` | Maquinarias con movimientos de Inventario Inicial Maquinaria (crea `MovimientoMaquinaria` por cada maquinaria con cantidad > 0) |
| `VehiculosSeeder` | Vehículos con fechas de VTV y póliza |
| `ChoferesSeeder` | Choferes con licencias y asignaciones de vehículos |

Orden de ejecución: Corralones → Depositos → Categorías → Insumos → InsumosEconomia → Maquinarias → Vehículos → Choferes

---

## Acceso a Vehículos — GLOBAL o POR DEPÓSITO/SECRETARÍA

`vehiculos` es un **módulo mixto** (ver Autorización). Dos formas de dar acceso:

- **Global** (fila en `usuario_permisos` con `id_corralon = NULL`, "Vehículos (todos)" en la UI) → ve **todos** los vehículos, incluidos los sin secretaría. Igual que el admin.
- **Por corralón/depósito** → ve un vehículo si su `id_deposito` está entre sus depósitos permitidos **o** si su `id_secretaria` está vinculada (pivote `depositos_secretarias`) a alguno de esos depósitos. Hoy **ningún vehículo tiene `id_deposito`**, así que en la práctica decide el pivote: las secretarías que no están en el pivote no se ven, y los vehículos sin secretaría tampoco.
- Implementado en `Vehiculo::scopePorCorralonesPermitidos()` (sobrescribe el del trait solo en este modelo) + `Vehiculo::scopeEnDepositos(array $depositos)`. Es **la única fuente del criterio**: la usan `AbmVehiculos` (listado y `verificarAccesoVehiculo()` para editar/eliminar/documentos), `Dashboard::filtrarPorDepositos()` / `DashboardController` y `Estadisticas::vehiculosFiltrados()` (con acceso global y sin filtros de ubicación → todos; con filtros → `enDepositos(depositosConstraint())`).
- En `AbmVehiculos::guardar()` el depósito es opcional y solo se valida contra los permitidos si se elige uno.

## Solapa Estadísticas (`/estadisticas`)

Solapa dedicada de estadísticas con **gráficos customizables por usuario** (mismo patrón que los widgets del dashboard). Componente `App\Livewire\Estadisticas`, vista `resources/views/livewire/estadisticas.blade.php`, link en el sidebar (bajo Dashboard, gated por acceso a algún módulo con estadísticas).

- **Config fuente única:** `config/estadisticas.php` → `grupos` (Insumos/Maquinarias/Vehículos/Movimientos/Otros) y `widgets` (cada uno: `label`, `grupo`, `permiso` de módulo, `chart` en `donut|barras|series|lista`, opcional `usa_fecha`).
- **Preferencias por usuario:** columna JSON `users.estadisticas_widgets` (nullable; null = mostrar todos los que tenga permiso). Método `User::estadisticasActivas()` combina preferencias + `tieneAccesoAModulo`. Migración `2026_07_24_120000_add_estadisticas_widgets_to_users_table`.
- **Filtros globales de la solapa:** corralón, depósito (dependiente del corralón), fecha desde, fecha hasta, **categoría de insumo**, **categoría de maquinaria**, **tipos de movimiento** y **destino** (secretaría + área) — todos `wire:model.live`. El helper `depositosConstraint($modulo)` combina permisos del usuario con los filtros corralón/depósito; los widgets `usa_fecha` (movimientos, eventos) respetan el rango.
- **Multi-selección (`<x-ui.multiselect>`):** son arrays, y **array vacío = todos**, `filtro_deposito`, `filtro_categoria_insumo`, `filtro_categoria_maquinaria`, `filtro_tipo_movimiento` y `filtro_destino_legajos` (empleados). Corralón, los otros destinos (vehículo/evento/secretaría) y Área siguen de selección única con `<x-ui.combobox>` (decisión del usuario, 2026-12-11). Cada uno pasa por un helper que los limpia (`depositosSeleccionados()`, `categoriasInsumoSeleccionadas()`, `categoriasMaquinariaSeleccionadas()`, `tiposMovimientoSeleccionados()`, `legajosSeleccionados()`, todos sobre `seleccion()`) y filtra con `whereIn`. `depositosConstraint()` **interseca** los depósitos elegidos con los permitidos. El botón "Limpiar" del desplegable y la X de cada chip hacen `$wire.set(prop, [...], true)` desde Alpine: ya no hay métodos `limpiar*` por filtro.
- **Filtros por categoría / tipo de movimiento:** `insumosQuery()` y `maquinariasQuery()` son las queries base (permisos + corralón/depósito + categorías) que usan todos los widgets de insumos/maquinarias. El filtro de categoría de insumo también acota los widgets de movimientos (vía los insumos incluidos en `movimientos()`). **La tarjeta de filtros no puede tener `overflow-hidden`** — recorta los desplegables de las multi-selecciones (por eso el header lleva `rounded-t-2xl` a mano).
- **Filtro de destino (tipo + registro + área):** dos (o tres) campos encadenados que acotan `movimientos()`:
  1. **Destino — Tipo** (`filtro_tipo_destino`): select con `Vehículo / Evento / Empleado / Secretaría` (const `Estadisticas::TIPOS_DESTINO`). Filtra por `tipo_referencia`.
  2. **Registro concreto** — con tipo **Empleado** es `filtro_destino_legajos` (array de legajos) en un `<x-ui.multiselect>` en modo servidor (`buscar-en="filtro_destino_busqueda"`, sin `accion`): filtra con `whereIn('id_referencia', ...)` y los elegidos que no están entre los 50 resultados se nombran con `empleadosElegidos()` (prop `etiquetas`). Con los demás tipos es `filtro_destino_id`: `<x-ui.combobox>` en **modo servidor** (`buscar-en="filtro_destino_busqueda"`, `accion="seleccionarDestino"`, `wire:model.live` para mostrar el elegido; la vista le antepone el elegido si no está entre los resultados) que lista hasta 50 opciones del tipo elegido vía `opcionesDestino()` (vehículos por nombre/patente/marca/patrimonio, eventos por nombre, empleados activos de `in_maestro` por NOMBRE/LEGAJO/DNI, secretarías por nombre). Se elige con `seleccionarDestino($id)`; la opción "Todos" deja `filtro_destino_id` en `''` y `updatedFiltroDestinoId()` llama a `limpiarDestino()`. Con 50 resultados el campo avisa "refiná la búsqueda" (ayuda del `<x-ui.campo>`). El botón muestra el nombre resuelto por `destinoLabel()`. Para **secretaría** se filtra por `id_secretaria`; para el resto, por `id_referencia` (empleado = LEGAJO).
  3. **Destino — Área** (`filtro_area`): aparece **solo** si el tipo es Secretaría y hay una elegida; lista las áreas de esa secretaría (tabla `areas`). `updatingFiltroTipoDestino()` limpia registro, buscador y área.
  Ojo: `movimiento_insumos.area` es texto libre en la carga, y hay valores guardados que no existen en el ABM de áreas (typos, áreas nunca cargadas) — esos movimientos no son alcanzables desde el select. La collation (`utf8mb4_uca1400_ai_ci`) sí ignora mayúsculas y acentos.
- `limpiarFiltros()` resetea todos los filtros y el badge de filtros activos los cuenta.
- **Gráficos en SVG/CSS server-side** (sin JS ni dependencias): partials reutilizables en `resources/views/livewire/partials/`: `chart-donut.blade.php` (torta SVG con leyenda + %), `chart-barras.blade.php` (barras horizontales CSS), `chart-series.blade.php` (barras verticales agrupadas Entradas vs. Salidas). El tipo `lista` (choferes con licencia por vencer) se renderiza inline en la vista.
- **Widget paginado "Insumos por stock"** (key `ins_top_stock`, ex "Top 10"): muestra **todos** los insumos ordenados por stock, de a 10 por página. Propiedad `pagina_ins_stock` + const `INS_STOCK_POR_PAGINA` + método `irAPaginaInsStock($n)`; el hook `updated()` vuelve a la página 1 ante cualquier cambio de filtro. `calcular()` devuelve además `max` (stock máximo global, para que las barras sean comparables entre páginas) y `paginacion` (`pagina`, `total_paginas`, `total`, `desde`, `hasta`, `metodo`). `chart-barras.blade.php` acepta los props opcionales `maxFijo` y `paginacion`: en modo paginado no descarta los ítems con valor 0 y dibuja el pie de navegación. Los demás widgets de barras no cambian.
- **Widget paginado "Insumos más movidos"** (key `mov_top_insumos`, ex "Top insumos más movidos"): mismo esquema que el anterior pero sobre el ranking de movimientos (`$movsCache` agrupado por insumo), **todos** los insumos movidos de a 10 por página. Propiedad `pagina_mov_insumos` + const `MOV_INSUMOS_POR_PAGINA` + método `irAPaginaMovInsumos($n)`. El helper privado `resetPaginasWidgets()` resetea **ambos** widgets paginados y se llama desde `updated()` (cualquier propiedad `filtro_*` / `fecha_*`, multi-selecciones incluidas), `limpiarFiltros()`, `seleccionarDestino()` y `limpiarDestino()` — al agregar otro widget paginado, sumar su propiedad ahí.
- **Widgets incluidos:** Insumos (por categoría, estado de stock, **por stock — paginado**, por unidad, stock por depósito), Maquinarias (por categoría, disponibles vs. asignadas, por depósito), Vehículos (por estado, por secretaría, por combustible, estado VTV), Movimientos de insumos (entradas/salidas por mes, por tipo, top insumos movidos, asignaciones por tipo de destino, por usuario), Choferes (licencias por vencer 60d), Eventos (por mes).
- **Cálculo:** `Estadisticas::calcular($key, $cfg, &$movsCache)` (un `switch` por widget). Los widgets de movimientos comparten una colección `$movsCache` (helper `movimientos()`) filtrada por permisos + depósito + fechas para evitar refetch. Solo se calculan los widgets activos (como el dashboard).
- **Modal "Personalizar":** checkboxes agrupados por `grupos`, filtrados por permiso; guarda en `estadisticas_widgets`.
- **Widgets vacíos = ocultos:** `tieneDatos($w)` decide por tipo de gráfico (donut: suma > 0; barras: algún valor > 0, o `paginacion['total'] > 0` si es paginado; series: entradas+salidas > 0; lista: count > 0). `render()` descarta los vacíos y `exportarPdf()` tampoco los exporta. Si hay widgets elegidos pero **todos** quedan vacíos por los filtros, la vista muestra el estado `todosVacios` ("Ningún gráfico tiene datos con estos filtros" + botón Limpiar), distinto de `hayWidgets`/`sinOpciones`.
- **Exportación a PDF ("Imprimir PDF"):** botón en el header del panel de filtros → `Estadisticas::exportarPdf()`. Recalcula los **mismos widgets activos con los mismos filtros** que se ven en pantalla y renderiza `resources/views/exports/estadisticas-pdf.blade.php` (A4 vertical, un bloque por gráfico con `page-break-inside: avoid`). Subtítulo con los filtros activos vía `descripcionFiltros()`. Sigue el patrón del resto de las exportaciones: `$pdf->save($path)` + `response()->download(...)->deleteFileAfterSend(true)` (nunca `streamDownload`).
  - **Donas → PNG:** dompdf no renderiza el SVG de `chart-donut` (usa `stroke-dasharray` sobre círculos), así que la torta se dibuja con GD en `App\Support\GraficoPng::donut()` (supersampling 4x + `imagecopyresampled` para suavizar) y se embebe como data URI. `GraficoPng::PALETA` es la misma paleta de los partials.
  - **Barras / series / lista → HTML:** barras horizontales con divs de ancho porcentual y color de fondo; la serie Entradas vs. Salidas se dibuja como pares de barras horizontales (dompdf no maneja bien las barras verticales); la lista de choferes es una tabla.
  - Ojo con `table-layout: fixed` en dompdf: los anchos en px no se respetan bien (el chip de color de la leyenda va **dentro** de la celda del label, no en una columna aparte).
  - El widget paginado "Insumos por stock" se exporta con la **página actual** (el encabezado del bloque indica "página X de Y").
- **Agregar un widget nuevo:** 1) entrada en `config/estadisticas.php`, 2) case en `calcular()`, 3) ya se renderiza solo por su `chart` (donut/barras/series) o agregar bloque inline si es un tipo nuevo.

## Dashboard — Alertas

El dashboard muestra:
- **Stock bajo mínimo** — insumos donde `stock_actual < stock_minimo`
- **Vencimientos de vehículos** — 3 widgets (`vtv_vencer`, `poliza_vencer`, `oblea_vencer`) con un partial común `partials/dashboard-vencimiento.blade.php`: vencidos + por vencer en `Vehiculo::DIAS_ALERTA_VENCIMIENTO` (30) días, cabecera "X vencidas · Y por vencer" y aviso de cuántos vehículos no tienen la fecha cargada (para que "sin vencimientos" no engañe). La oblea aplica solo a `tipo_combustible = 'gas'`.
- **Vehículos con datos incompletos** (`vehiculos_datos`) y **Vehículos a revisar** (`vehiculos_revisar`: en mantenimiento, en uso sin chofer, patente repetida) — partial `partials/dashboard-contadores-vehiculos.blade.php`, una fila por alerta con contador (las que dan 0 se ocultan).
- **Licencias de choferes próximas a vencer** — via `licenciaProximaAVencer()`
- **Eventos próximos** — eventos con fecha cercana
- **Vehículos en uso** — vehículos con estado activo/en circulación

**Alertas de vehículos — fuente única:** `Vehiculo::ALERTAS` (clave → grupo `vencimientos`/`datos`/`operativos` + label + campo) y el scope `Vehiculo::conAlerta($clave)`. Todas excluyen BAJA (`scopeNoDadosDeBaja`). "Sin dato" = NULL o texto vacío (`scopeSinDato`; en fechas e `id_*` solo NULL — `nro_patrimonio` está guardado como `''`). `PATENTES_NO_POSEE` (`'no posee'`) no cuenta como patente repetida. Cada fila/contador linkea a `/vehiculos?alerta=<clave>`: `AbmVehiculos::$filtro_alerta` (`#[Url(as: 'alerta')]`) aplica `conAlerta()` y muestra un banner ámbar con botón "Quitar". Agregar una alerta = entrada en `ALERTAS` (+ caso en `conAlerta()` si es operativa).

**Widgets nuevos y preferencias guardadas:** `guardarPreferencias()` guarda también `dashboard_widgets.conocidos` (claves existentes al guardar). `User::dashboardActivosPara()` activa automáticamente las claves del config que el usuario no conocía; para preferencias guardadas antes de este mecanismo usa `config('dashboard.conocidos_legado')` — **no tocar esa lista**.

---

## Estadísticas y Exportación (Excel / PDF)

Los 4 listados principales tienen botones **📊 Estadísticas** (modal) y **⬇️ Exportar** (dropdown Alpine con Excel/PDF), ubicados en el header antes del botón Nuevo/Crear:

| Pantalla | Componente | Clase Export | Vista PDF |
|----------|-----------|--------------|-----------|
| `/insumos` | AbmInsumos | `InsumosExport` | `exports.insumos-pdf` |
| `/maquinarias` | AbmMaquinarias | `MaquinariasExport` | `exports.maquinarias-pdf` |
| `/transferencias-insumos` | TransferenciasInsumos | `MovimientosInsumosExport` | `exports.movimientos-insumos-pdf` |
| `/transferencias-maquinarias` | TransferenciasMaquinarias | `MovimientosMaquinariasExport` | `exports.movimientos-maquinarias-pdf` |

**Patrón en cada componente:**
- Propiedad `public $showEstadisticas` + método `toggleEstadisticas()`. `$estadisticas` se calcula en `render()` solo si `showEstadisticas` y se pasa a la vista.
- Se extrae el query filtrado a `baseQuery()` (ABMs) o `baseMovimientosQuery($depositosAccesibles)` (transferencias), **reutilizado por el listado, las estadísticas y la exportación** — los tres reflejan exactamente los mismos filtros + permisos.
- `calcularEstadisticas()` arma KPIs + distribuciones (barras CSS en el modal). `descripcionFiltros()` arma el subtítulo de filtros activos del PDF.
- `exportarExcel()` → `Excel::download(new XxxExport($query), $nombre)`.
- `exportarPdf()` → genera a archivo temporal con `$pdf->save()` y devuelve `response()->download($path, ...)->deleteFileAfterSend(true)`.

**Reglas críticas (aprendidas en producción):**
- **NO usar `response()->streamDownload()` + `print($pdf->output())`**: Livewire no captura bien el binario y el PDF llega vacío. Usar siempre archivo temporal + `response()->download()` (mismo tipo de respuesta `BinaryFileResponse` que `Excel::download`).
- **Memoria dompdf:** dompdf arma toda la tabla en un único "Cellmap" en memoria → una tabla gigante revienta (2000 filas ≈ 1 GB). Las vistas PDF parten el listado en **muchas tablas chicas** con `@forelse($x->chunk(40/45))` + `table-layout: fixed` y anchos de columna explícitos (2000 filas ≈ 190 MB). Cada `exportarPdf()` hace `@ini_set('memory_limit','1024M')` + `@set_time_limit(300)` y **aborta con `session()->flash('error', ...)` si `count() > 2000`** (deriva a Excel, que no tiene este límite).
- Excel: clases en `app/Exports/` implementan `FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithStyles, WithTitle`.
- **Despliegue:** tras `git pull` correr `composer install` (instala los 2 paquetes), `npm run build` y limpiar caches. No hay migraciones. Recomendado `memory_limit ≥ 512M` en el `php.ini` del servidor por si `ini_set` está bloqueado.

---

## Convenciones del proyecto

### Código y UI
- Todo el código y la UI están en **español** (variables, columnas, labels, comentarios)
- Los componentes ABM (Alta/Baja/Modificación) usan `WithPagination` + modales
- Los formularios en modales tienen validación con `rules()` en Livewire
- Color de marca: verde `#77BF43` (sidebar activo, hover)
- Los seeders proveen datos de prueba para desarrollo local

### Naming conventions
- **Tablas:** plural en español (`corralones`, `depositos`, `insumos`, `choferes`)
- **Foreign keys:** `id_[modelo]` (`id_corralon`, `id_deposito`, `id_usuario`, `id_rol`)
- **Scopes:** `scopePorCorralonesPermitidos()`, `scopeConStockBajo()`
- **Métodos de permiso:** `puedeCrear*()`, `puedeEditar*()`, `puedeEliminar*()`
- **Métodos de tipo:** `esEntrada()`, `esSalida()`, `esTransferencia()`
- **Accesors:** patrón `get[Atributo]Attribute()` con `$appends`

### Patrones de componentes Livewire (ABM)
- `WithPagination` — paginación (10 ítems por página por defecto)
- Filtros: búsqueda por texto + filtros múltiples (categoría, unidad, deposito, estado de stock)
- Modales para crear/editar
- Verificación de permisos antes de cada operación CRUD
- Filtrado automático por corralon via `->porCorralonesPermitidos()`

### Capa de UI (kit de especificaciones)

La interfaz se está adaptando al kit `C:\Users\Usuario\Desktop\especificaciones` (specs 10-19) **sin cambiar funcionalidad**. Piezas en `resources/views/components/ui/` y `app/Livewire/Traits/`, tests en `tests/Feature/Ui/` (no usan base de datos):

- **`<x-ui.modal>`** — todo modal nuevo o migrado. Props `titulo`, `icono` (Font Awesome, `fa-plus`), `cerrar` (acción de X y Esc), `ancho` (`sm`…`6xl`), `submit`, `z` (50/60/70 para apilados); slots `footer` y `encabezado`. Header y footer fijos, **solo el body scrollea**, Esc cierra el de más arriba, **el click en el backdrop NO cierra**, foco atrapado, Enter pasa al campo siguiente (en el último guarda), **F2 guarda**. Los controles con error llevan `@error('x') aria-invalid="true" @enderror` para que el foco vaya al primer error.
- **`<x-ui.modal-confirmacion>`** — reemplaza `wire:confirm` y `confirm()`. Patrón: `confirmarEliminar($id)` guarda `$eliminarId`, `eliminar()` lo usa, `cancelarEliminar()` lo limpia.
- **Toasts** (`<x-ui.toasts />` montado en `layouts/app` y `layouts/guest`) + trait **`EnviaToasts`** (`toastExito/toastError/toastAviso/toastInfo`). Reemplazan a los banners `session()->flash` + bloque verde/rojo del blade.
- **`ConfirmaDescarte`** — cerrar un formulario con cambios pide confirmación. El componente define `camposFormulario()` y `cerrarFormulario()`, llama a `marcarFormularioLimpio()` al abrir, y el modal usa `cerrar="intentarCerrar"`.
- **`App\Support\Tema`** — clases de color de las piezas, con los colores de siempre del Corralón (botones azules, header blanco). Clases literales (Tailwind escanea `app/**/*.php`).
- Font Awesome viene de npm (`@fortawesome/fontawesome-free`, importado en `resources/js/app.js`): tras `git pull`, `npm install` + `npm run build`.

**Controles y botones (specs 14 y 15)** — piezas en `resources/views/components/ui/`, test `tests/Feature/Ui/PiezasPantallaTest.php`. Mismo aspecto de siempre (inputs `rounded-xl px-4 py-2.5 border-gray-200`, texto de 16px, botón primario con el degradé azul):
- **`<x-ui.campo etiqueta nombre obligatorio ayuda>`** + **`<x-ui.input nombre type>`** / **`<x-ui.textarea nombre filas>`** — rótulo con `for="campo-<nombre>"`, asterisco rojo, error inline debajo (`id="error-<nombre>"`, `data-error`), ayuda (`id="ayuda-<nombre>"`), borde rojo + `aria-invalid` + `aria-describedby` solos. `nombre` = la propiedad Livewire. Grilla del modal: `grid grid-cols-1 sm:grid-cols-2 gap-4`; un campo ancho lleva `class="sm:col-span-2"`.
- **`<x-ui.checkbox nombre etiqueta ayuda>`**. Los **grupos** de casillas o radios (categorías de licencia, vehículos del chofer, rol del usuario) **no van en `<x-ui.campo>`** (no hay un control con ese id): van en **`<x-ui.grupo etiqueta nombre obligatorio ayuda>`** (fieldset + legend + error/ayuda con las clases de `campo`) o, los viejos, en `<fieldset class="w-full min-w-0">` + `<legend>` con el `@error` a mano.

**Combobox y opciones (spec 16)** — tests `tests/Feature/Ui/ComboboxTest.php` y `OpcionesTest.php`. **Nunca un `<select>` nativo**: `test_ninguna_vista_usa_un_select_nativo` recorre las vistas Livewire y falla si queda uno (modales y paneles de filtros).
- **`<x-ui.combobox nombre wire:model :opciones placeholder vacio ordenar clave etiqueta disabled buscar limpiable>`** — toda lista de **datos** (corralones, depósitos, secretarías, áreas, categorías) y las listas fijas largas (Unidad del insumo). Va dentro de `<x-ui.campo>`; mismo aspecto que `<x-ui.input>` (`Tema::controlCombobox()`). Opciones: array `valor => texto`, lista de modelos (`etiqueta="secretaria"`, `"descripcion"`, `"deposito"`) o lista de cadenas; para un texto compuesto, `->mapWithKeys(fn ($d) => [$d->id => ...])`. Ordena solo (`:ordenar="false"` para respetar el orden de la consulta) y con más de 10 opciones muestra buscador que ignora tildes. **El vacío es `''`** (como el `<option value="">`), la X lo limpia. Panel `fixed` sobre el modal (`z-[80]`), se abre hacia arriba o se achica si no entra. Teclado: flechas/Enter/Escape (Escape con el panel cerrado cierra el modal), tipear sobre el botón abre el buscador, Enter al elegir pasa al campo siguiente. Combos dependientes (corralón → depósito, secretaría → área) andan solos: Alpine relee `data-opciones` cuando Livewire lo cambia (también dentro de `<template x-if>`).
- **Modo servidor** (`buscar-en="propiedad" accion="metodo"` + `x-on:combobox-abierto="$wire.mostrarLista()"`) — para listas que pueden pasar de ~200 (insumos 1364, vehículos 457, empleados 1270): las opciones son los resultados que arma el componente en `render()` (hasta 50) y el texto del buscador va a esa propiedad con `$wire.set` (300 ms; **no** `wire:model.live`: la respuesta del pedido que carga la lista pisaba lo tipeado). Al elegir llama a `accion(valor)` (avanzar de paso, agregar la línea, marcar el destino) y, cuando vuelve la respuesta, el foco pasa al campo que sigue al `<x-ui.campo>` del combobox (destino → Cantidad) o al último que coincide con `enfocar="selector"` (Nueva Transferencia: la cantidad de la línea recién agregada). Opciones de dos líneas con claves `detalle`, `insignia` (chip azul: la categoría), `cifra`/`subcifra`/`cifra_color` (stock + unidad, verde/naranja), `nota` y `deshabilitada` ("(agregado)"). Partial **`livewire.partials.combobox-destino`** = buscador de vehículo/evento/empleado de Transferencias (ambas) y Movimientos Múltiples; el destino elegido sigue mostrándose en la tarjeta verde/teal con su X.
- **`<x-ui.multiselect nombre wire:model.live :elegidos :opciones vacio plural genero chips buscar-en :etiquetas>`** — el hermano del combobox para elegir **varios** valores: mismo aspecto (`Tema::controlCombobox()`), desplegable con una casilla por opción, resumen en el botón ("3 depósitos seleccionados") y chips con X debajo cuando hay más de uno. La propiedad Livewire es un **array**; vacío = todos. Va dentro de `<x-ui.campo>` y recibe lo elegido por `:elegidos` (un componente Blade no ve las propiedades del Livewire). Con más de 10 opciones aparece buscador en el navegador (ignora tildes); con `buscar-en` va en modo servidor como el combobox (texto con `$wire.set` a los 300 ms) y los elegidos que no estén entre los resultados se nombran con `:etiquetas` (valor => texto). Test: `tests/Feature/Ui/MultiselectTest.php`. Hoy lo usan los 5 filtros múltiples de `/estadisticas`. El desplegable es `absolute`: el contenedor no puede llevar `overflow-hidden`.
- **`<x-ui.opciones nombre wire:model :opciones>`** dentro de `<x-ui.grupo>` — 2 a 4 valores fijos como botones segmentados (radios `sr-only` + `peer-checked`): licencia del chofer (Sin especificar / Profesional / Común), estado de maquinaria, combustible y estado del vehículo, tipo de cada línea de Movimientos Múltiples ("Con reposición" / "Sin reposición", con `aria-label`). En un alta ninguna queda marcada hasta que se elige (la validación es la de siempre). El modal trata el grupo como un solo campo para Enter.
- **No pasó a combobox:** la lista de insumos del paso 2 de Movimientos Múltiples (decisión del usuario: es una lista visible para agregar varios seguidos, no un selector) y el buscador de vehículos del chofer (checkboxes).
- **`<x-ui.boton variante tamano icono href type>`** — variantes `primario` | `secundario` | `peligro` | `exito` (esmeralda, las altas de Áreas) | `enlace`; `tamano="chico"` para acciones de dominio en filas (nunca achicar a mano con `px-`/`py-` extra). `type="button"` por omisión; `href` interno pone `wire:navigate` solo. En Alpine usar `x-on:click`, no `@click`, como atributo del componente.
- **`<x-ui.accion icono etiqueta color>`** — acción de fila **solo icono** (36 px), etiqueta obligatoria en `title`/`aria-label`. `color`: neutro (azul), `peligro`, `exito`. Iconos de trazo: `fa-regular fa-pen-to-square`, `fa-regular fa-trash-can`.
- **`<x-ui.badge color>`** — `gris` | `verde` (green-100/800, como siempre) | `rojo` | `ambar` | `azul` | `violeta`.
- **`<x-ui.vacio icono>`** — estado vacío dentro del `<td colspan>`; el texto distingue "Todavía no hay…" de "No hay … que coincidan con la búsqueda".
- **`<x-ui.pagina titulo icono>`** + slot `acciones` — título de la pantalla (antes no había) y botones a la derecha (Estadísticas, Exportar, Nuevo). Adaptado: fila dentro del relleno del layout, no barra a sangre. La vista Livewire queda con `<x-ui.pagina>` como raíz. **Ojo:** no escribir `<x-ui.algo>` ni en un comentario HTML (`<!-- -->`): Blade lo compila como componente abierto y la vista da ParseError; en comentarios usar `{{-- --}}` y sin el `<`.

**Migradas a controles/botones:** Depósitos, Categorías de Insumos/Maquinarias, Eventos, Choferes, Secretarías, Usuarios, Empleados (solo encabezado y vacío), Insumos, Maquinarias, Vehículos (incluido el modal de Documentos), Dashboard y Estadísticas (encabezado con "Personalizar"/"Imprimir PDF" en acciones, modal y vacíos; el panel de filtros de Estadísticas queda para la fase de listados)., Transferencias de Insumos y de Maquinarias (todos sus modales, el panel de Asignaciones Pendientes y la lista). **Fase terminada en todas las pantallas.**

**Migradas a combobox/opciones:** Depósitos, Eventos, Secretarías (Área), Choferes, Insumos, Maquinarias, Vehículos, Transferencias de Maquinarias y de Insumos (incluidas las búsquedas de insumo/maquinaria/destino). **Fase terminada; ya no existe `x-ui.select-nativo`.**
- **Transferencias:** las acciones de alta van en el slot `acciones` de `<x-ui.pagina>` (Insumos: Nueva Transferencia y Movimientos Múltiples como secundarios, Nuevo Movimiento primario; Maquinarias: Estadísticas/Exportar/Nuevo como en los ABM). Los botones violeta/verde azulado/ámbar de los footers pasaron al primario azul. Los selectores de destino (Vehículo/Evento/Empleado/Secretaría) y de tipo de movimiento son grupos: `<fieldset>` + `<legend>` con `aria-pressed`. Los campos de líneas (`insumos_transferencia.N.cantidad`, `multi_lineas.N.*`) usan `<x-ui.campo>` sin rótulo + `aria-label`; para fijarles ancho, envolver el campo en un `<div class="w-44">` (el `w-full` del campo le gana a una clase de ancho pasada al componente).

**Listados (spec 17)** — piezas en `resources/views/components/ui/` + trait `app/Livewire/Traits/OrdenaPorColumna.php`, tests `tests/Feature/Ui/ListadoTest.php`, `OrdenaPorColumnaTest.php` y `PaginacionTest.php`. Mismo aspecto de siempre (tarjeta `rounded-2xl`, cabecera gris con degradé, botones secundarios):
- **`<x-ui.tabla>`** — slots `cabecera` (los `<x-ui.th>`), default (las filas `<tr wire:key="fila-{{ $x->id }}">` del `<tbody>`) y `pie` (la paginación). Sin `cabecera`, el slot va directo en el `<table>`.
- **`<x-ui.th columna :orden="$this->orden()" derecha centro>`** — con `columna` es un botón que llama `ordenarPor()` (flecha + `aria-sort`); sin `columna`, cabecera común.
- **Trait `OrdenaPorColumna`** — el componente define `columnasOrdenables()` (clave => columna, varias, o closure; las relaciones van con subconsulta: `->orderBy(Modelo::select('campo')->whereColumn(...), $dir)`, el corralón de un insumo con `Deposito::join('corralones', ...)`, los conteos con `withCount` + `*_count`) y `ordenInicial()`, y en el listado `$this->aplicarOrden($query)->paginate(n)` (desempate por id). **Va en todos los ABM** (Depósitos, Categorías x2, Eventos, Secretarías, Choferes, Usuarios —reemplazó su `orden_campo` propio—, Empleados, Insumos, Maquinarias, Vehículos). **Transferencias no**: siguen por fecha desc (decisión del usuario). En Insumos/Maquinarias el orden se aplica solo al listado: `baseQuery()` (Estadísticas y Excel/PDF) no cambió.
- **`<x-ui.paginacion :paginador="$x" />`** — reemplaza a `->links()` (también con el `LengthAwarePaginator` armado a mano de Transferencias de Insumos). "Mostrando X a Y de Z registros", números con "…", `gotoPage` y sube la pantalla como los links de Livewire. La cantidad por página quedó la de siempre (10/15): `PaginacionResponsive` (5 en móvil) va con las cards.
- **`<x-ui.buscador wire:model.live="search" placeholder>`** — lupa + X que limpia (`$wire.set`). Sigue filtrando el paginado con `like` (decisión del usuario: **no BuscaEntidad**), así el texto llega a Estadísticas y a la exportación.
- **`<x-ui.boton-filtros :activos solo-icono>`** + **`<x-ui.panel-filtros mostrar="showFilters" :activos limpiar="limpiarFiltros" columnas="4">`** — burbuja con la cantidad, "Limpiar filtros" solo con alguno aplicado, sin `overflow-hidden`. Cada vista calcula `$filtrosActivos` una vez en un `@php` arriba. Los campos van con `<x-ui.campo>` + `<x-ui.combobox wire:model.live vacio="Todos los ..." placeholder="Todos los ...">` (también los fijos cortos: Tipo de acceso, Estado; `:ordenar="false"`) o `<x-ui.input type="date">`. Un filtro en la fila del buscador (corralón en Depósitos) usa `<x-ui.campo oculto>` (rótulo `sr-only`).
- **Estadísticas** conserva su tarjeta de filtros siempre visible (no es colapsable); solo cambiaron los controles.
- **Cards mobile: quedan para una pasada final** (decisión del usuario). Mientras tanto la tabla scrollea horizontal en pantallas chicas. Al hacerlas: `<x-ui.cards>`, corte `md`/`xl` según columnas y `PaginacionResponsive`.

**Migradas a listados:** Depósitos, Categorías de Insumos/Maquinarias, Eventos, Secretarías, Choferes, Usuarios, Empleados, Insumos, Maquinarias, Vehículos, Transferencias de Maquinarias y de Insumos, y el panel de filtros de Estadísticas. **Fase terminada** salvo las cards mobile.

**Migradas a modales/toasts:** todas las pantallas (Depósitos, Categorías de Insumos/Maquinarias, Eventos, Choferes, Secretarías, Usuarios, Insumos, Maquinarias, Vehículos, Transferencias de Insumos/Maquinarias, Dashboard, Estadísticas).

**Mensajes de validación en español:** `lang/es/validation.php` (tomado del kit, demotaller) + `APP_LOCALE=es` / `APP_FALLBACK_LOCALE=es` en `.env`. Redacción neutra en género ("Falta la descripción.", "El valor elegido para la secretaría no es válido.") y `:Attribute` con mayúscula cuando abre la oración. Los nombres legibles van en la clave `attributes`, **con artículo y en singular** (`'nuevo_documento' => 'el documento'`; para plurales, `'observaciones' => 'el texto de las observaciones'`, así "no puede tener más de…" concuerda). Al agregar un campo con reglas, sumarlo ahí. Los `$messages` propios de cada componente siguen teniendo prioridad. Test: `tests/Feature/Ui/MensajesValidacionTest.php`.
- **Al desplegar:** en el `.env` del servidor poner `APP_LOCALE=es` y `APP_FALLBACK_LOCALE=es` (y `APP_FAKER_LOCALE=es_AR`), y después `php artisan config:clear` (o `config:cache` si el servidor cachea la config). Sin eso los mensajes siguen en inglés aunque `lang/es/` esté subido.

- **Transferencias (insumos y maquinarias):** un `ConfirmaDescarte` para varios modales: `camposFormulario()` devuelve los campos del modal abierto (edición → múltiple → transferencia → movimiento) y `cerrarFormulario()` cierra ese. "Nuevo Movimiento" no lleva `<form>`: el botón Guardar del paso 3 (y Continuar/Registrar en Movimientos Múltiples) tiene `data-atajo-guardar`, así F2/Enter en el último campo no disparan `guardar()` en los pasos 1-2. El indicador de pasos va en el slot `encabezado`. Las listas de búsqueda dentro de los modales son `relative` (ocupan lugar en el body): con `absolute` el body scrolleable las recortaba.
- **Dashboard / Estadísticas:** el modal "Personalizar" usa `<x-ui.modal>` + `ConfirmaDescarte` sobre `seleccionCards`/`seleccionWidgets`.
- **Modal de Estadísticas** de los listados (Insumos/Maquinarias/Transferencias): `<x-ui.modal cerrar="toggleEstadisticas" ancho="3xl">`, sin footer.
- **Vehículos — Documentos:** el modal de Documentos usa el mismo `ConfirmaDescarte` que el de alta/edición: `camposFormulario()` devuelve `nuevo_documento` + `nueva_descripcion` cuando `showModalDocumentos`, y `cerrarFormulario()` cierra el modal que esté abierto. Borrar un documento usa `confirmarEliminarDocumento($id)` / `eliminarDocumento()` / `cancelarEliminarDocumento()` (`$eliminarDocumentoId`, confirmación apilada `:z="60"`). El botón "Agregar" lleva `data-atajo-guardar` (F2 agrega el documento).

### Mensajes de feedback (éxito y error)

Toda operación que pueda fallar (eliminar con FK, crear movimiento con stock insuficiente, etc.) debe dejar **siempre** un mensaje informativo de la razón:

- **Componente:** envolver la operación en `try/catch` y avisar la razón. Capturar primero `\Illuminate\Database\QueryException` con un mensaje específico (ej: "No se puede eliminar la categoría porque tiene insumos o movimientos asociados.") y luego `\Exception` con un mensaje genérico de respaldo.
- **Vistas migradas al kit:** `$this->toastError('<razón>')` / `$this->toastExito(...)` (trait `EnviaToasts`), sin bloques de mensaje en el blade.
- **Vistas todavía sin migrar:** `session()->flash('error', ...)` / `session()->flash('message', ...)` y en el blade el bloque verde (`session()->has('message')`) y el rojo (`session()->has('error')`). Sin el bloque rojo la operación falla en silencio. `abm-empleados` es solo lectura (no aplica).

### Patrones de acceso rápido en TransferenciasInsumos

El componente `TransferenciasInsumos` implementa atajos desde la lista de movimientos:

**Abrir modal "Nuevo Movimiento" con insumo preseleccionado (paso 2):**
- Click en el nombre del insumo en cualquier fila de la lista
- Llama a `abrirModalConInsumo($insumoId)` → internamente usa `seleccionarInsumo()` que setea `insumo_seleccionado`, `tipos_movimiento_disponibles` y `paso_actual = 2`
- Solo visible si el usuario tiene `puedeCrearMovimientos`

**Abrir modal "Nueva Transferencia" con origen precargado:**
- Botón de flechas en cada fila, solo visible si `puedeCrearTransferencias`
- Para **movimientos individuales**: `abrirModalTransferenciaDesdeMovimiento($depositoId, $insumoId)` — usa el depósito del insumo como origen y pre-agrega el insumo
- Para **transferencias**: `abrirModalTransferenciaDesdeTransferencia($encabezadoId)` — usa el `depositoDestino` de la transferencia como nuevo origen y pre-agrega todos los insumos de `movimientosEntrada`
- En ambos casos se setea `id_deposito_origen` e `id_corralon_origen`

> **Atención:** `movimientosEntrada()` en `MovimientoEncabezado` tiene una condición dinámica sobre `$this->id_deposito_destino`. No usar con eager loading (`with()`); siempre llamar como método (`->movimientosEntrada()->get()`) después de tener el modelo cargado.

---

## Comandos útiles

```bash
# Desarrollo
composer install
npm install
npm run dev
php artisan serve

# Base de datos
php artisan migrate
php artisan db:seed

# Comandos personalizados
php artisan insumos:recalcular-stocks              # Recalcula stocks desde movimientos
php artisan insumos:recalcular-stocks --insumo_id= # Recalcula un insumo específico
php artisan users:rehash-passwords                 # Rehashea contraseñas a bcrypt

# Tests (SQLite en memoria, phpunit.xml; nunca contra MySQL)
php artisan test
```

---

## Actividad (auditoría)

Pantalla `/actividad` (kit, spec 38): quién creó, editó o eliminó qué y cuándo, con el
antes y el después de cada campo. Componente `App\Livewire\Actividad`, traducción en
`App\Support\ActividadLegible`, rótulos en `lang/es/actividad.php`.

### Qué se audita

Un modelo deja actividad con `use RegistraActividad;`. Hoy lo hacen **19 modelos**,
agrupados en `ActividadLegible::TIPOS` (el grupo es el filtro "Tipo de registro"):

| Grupo | Modelos |
|-------|---------|
| `usuarios` | User, UsuarioPermiso |
| `inventario` | Insumo, Maquinaria |
| `catalogos` | CategoriaInsumo, CategoriaMaquinaria |
| `vehiculos` | Vehiculo, Chofer, DocumentoVehiculo |
| `ubicaciones` | Corralon, Deposito, Cuadrilla |
| `organizacion` | Secretaria, Area, Evento |
| `movimientos` | MovimientoInsumo, MovimientoMaquinaria, ComprobanteMovimiento, ComprobanteMovimientoMaquinaria |

- **De los movimientos solo se registra la edición** (`protected static $recordEvents = ['updated']`):
  el alta ya queda en `/transferencias-*` y son miles de filas. Los comprobantes sí
  registran alta y baja (sin la ruta en disco ni el MIME).
- **`Insumo::$actividadSinRegistrar = ['stock_actual']`**: el stock se recalcula desde los
  movimientos, no es la edición de nadie. Sin eso, cada movimiento dejaría una línea.
- Afuera: los catálogos fijos (`TipoMovimiento`, `TipoVehiculo`, `CategoriaLicencia`), la
  tabla legada `empleados` y `EmpleadoMunicipal` (base externa de solo lectura).
- **Los datos de apoyo de un test o un seeder van en `SinActividad::correr()`**: si no, el
  corralón o el depósito que arma el `setUp()` aparecen como actividad y rompen los
  conteos.

### Nombre, contexto y enlace

- `nombre()` y `contexto()` tienen un `match` por modelo ("Carga de Stock de Cemento" en
  "Galpón 1 · Corralón Centro"). El corralón de un insumo o una maquinaria sale **del
  depósito**: `insumos.id_corralon` está en `$fillable` pero la columna no existe.
  `Deposito` también va por `match`: su accesor `nombre` arma "sector - deposito" y la
  columna `sector` ya no existe.
- `enUnaLinea()` colapsa saltos de línea y espacios de más: hay nombres cargados con
  enters en la base.
- `urlPanel()` arma el enlace **Ver** a la pantalla donde vive el registro
  (`ActividadLegible::PANTALLAS`), solo si quien mira tiene acceso a ese módulo. No sale
  si el registro ya no existe. Corralón y Cuadrilla no tienen pantalla: van sin enlace.

### Pantalla

- **Período**: botones Todo / Hoy / 7 días / 30 días / Elegir fechas; abre en los
  **últimos 30 días**. "Elegir fechas" abre el panel de filtros (ahí viven desde / hasta)
  y escribir una fecha a mano pasa el período a "Elegir fechas".
- **Exportar a Excel** (`App\Exports\ActividadExport`): los mismos filtros que se ven, con
  el detalle de los cambios en la última columna. Sin PDF (es un listado largo por
  naturaleza; el tope de dompdf no lo haría).
- Listado con separador por día, badge por acción, "tipo · en contexto", resumen de una
  línea y "Ver detalle" con la tabla Campo / Antes / Después.

### Acceso: `ACTIVIDAD_USUARIOS` en el `.env`

No entra en la matriz de permisos. La ven **solo los ids de `users` que figuren en
`ACTIVIDAD_USUARIOS`** (separados por coma), aunque sean Administradores; vacío = nadie,
y el link tampoco aparece en el sidebar. `config/panel.php` + middleware
`panel:actividad` (`App\Http\Middleware\VerificarPanel`) + `User::puedeVerPanel()`.
⛔ Por id y no por nombre ni email. Tras cambiar el `.env` en el servidor:
`php artisan optimize:clear` (y `config:cache` si se cachea).

Tests: `tests/Feature/Actividad/ActividadTest.php`.

---

## Integración con la intranet municipal

Contrato: `C:\xampp\htdocs\intranet\docs\integracion.md` (§5). Guía propia y forma de `alta/opciones`: `docs/api-intranet.md`. Config en `config/intranet.php` (`INTRANET_URL`, `INTRANET_CLAVE_SERVICIO`, `INTRANET_IPS`; IPs vacías = no se controla).
- Desde la API **no se crea, ni se edita, ni se activa/desactiva, ni se vincula un Administrador**, ni se le da ese rol a nadie (decisión conservadora).
- Edición desde la intranet (N37 de la intranet, 2026-12-14): `GET usuarios/{dni}/edicion` precarga los campos del alta y `PUT usuarios/{dni}` guarda con `GuardarUsuario` (sin `dni` ni `activo`; clave opcional). Forma en `docs/api-intranet.md`.
- Lo hecho por la API queda en Actividad sin causer, con `properties` `origen=intranet`, `actor_dni`, `actor_nombre` ("Intranet · Nombre (DNI n)"), vía `ActorIntranet::registrando()`.
- Actividad (spec 38 del kit): `RegistraActividad` en el modelo; lo masivo (seeders, comandos, `db:seed`/`migrate` desde artisan) corre en `SinActividad::correr()`.

### Al desplegar esta integración
1. `composer install` (paquete nuevo `spatie/laravel-activitylog`).
2. `php artisan migrate` (aditivas: `activity_log`, `users.dni`, `users.activo`; todos quedan activos).
3. `.env`: `INTRANET_URL`, `INTRANET_CLAVE_SERVICIO` (la misma que `SISTEMA_CORRALON_CLAVE_SERVICIO` de la intranet), `INTRANET_IPS` (IP de la intranet). Después `php artisan optimize:clear` (y `config:cache` si se cachea).
4. `npm run build` (vistas nuevas: Actividad, DNI/activo en Usuarios, mensaje del login).
5. Cargar el DNI de los usuarios (desde Usuarios o con `PATCH vinculo` desde la intranet) para que puedan entrar por SSO.

---

## Notas de desarrollo

- **DB local:** MySQL sin contraseña, usuario `root`, base `corralon`
- **DB secundaria:** `munimer_inasi` (empleados municipales) — conexión configurada en `config/database.php` como `munimer_inasi`, credenciales en `.env` (`DB_INASI_*`). Servidor real de RRHH: `10.0.0.19` (usuario `aplicrrhh`). Los fallbacks de la conexión están **aislados** (no usan `DB_HOST`/`DB_USERNAME` de la base local) para evitar que, si falta una `DB_INASI_*`, consulte por error la `in_maestro` de la base local con datos viejos. Tras cambiar el `.env` siempre correr `php artisan config:clear`
- **Sesiones:** almacenadas en base de datos (`SESSION_DRIVER=database`)
- **Mail:** modo `log` en desarrollo (no envía correos reales)
- **Verificación de email:** habilitada en producción
- **Caché:** driver base de datos en desarrollo
- **Cola (queue):** driver base de datos
- **Bcrypt:** `BCRYPT_ROUNDS=12`
- El proyecto está en **desarrollo activo**
