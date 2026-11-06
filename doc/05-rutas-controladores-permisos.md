# 05 · Rutas, controladores y permisos

## 1. Middleware y autorización

| Alias | Clase | Comportamiento |
|---|---|---|
| `auth` | Laravel | Exige sesión. El *user provider* solo devuelve usuarios activos (`withQuery(activo)`): un usuario desactivado o un testigo retirado queda sin sesión en su siguiente petición. Sin sesión: visita Inertia ⇒ redirect al ingreso con el aviso "Su sesión terminó. Ingrese de nuevo." y `clearHistory`; visita normal ⇒ redirect al ingreso sin aviso; JSON ⇒ 401 (doc 03 §8). |
| `auth.session` | `AuthenticateSession` | Una contraseña cambiada en otro dispositivo cierra esta sesión. Se aplica a todo el grupo `web` (`authenticateSessions()` en `bootstrap/app.php`). |
| `limite.sesion` | `LimiteSesion` | `now - session('login_en') > SESION_DIAS_MAXIMO` ⇒ termina la sesión igual que `auth`. |
| `clave.cambiada` | `CambioClavePendiente` | Con `cambiar_clave` ⇒ página: redirect a `clave.edit`; JSON: 403. Va **antes** que `can:`: un testigo con clave temporal que abre una ruta de administración va a cambiar la clave, no a un 403. |
| `can:<gate>` | Laravel (Gates) | `registrar` (admin, coordinador, líder), `supervisar` (admin, coordinador), `administrar` (admin), `reportar-e14` (testigo), `encuestar` (encuestador), `operar-almacen` (admin, almacenista), `ver-agenda` (admin, coordinador de agenda, candidato), `gestionar-agenda` (admin, coordinador de agenda), `informe-agenda` (admin, candidato), y los de lectura del candidato (RF-CAN-03): `ver-campana`, `ver-supervision`, `ver-consultas`, `ver-almacen`, `ver-mapa-entregas`, `ver-usuarios` (admin, coordinador y candidato) y `recibir-insumos` (coordinador o líder con al menos una entrega del almacén a su nombre, RF-ALM-09). No permitido ⇒ 403 (página de error Inertia). Las Policies afinan por registro (§4). |
| `throttle:login-ip` | RateLimiter | 30 / 15 min por IP en el ingreso (`RateLimiter::for('login-ip')`); su respuesta es `back()->withErrors(['usuario' => trans_choice('auth.throttle', 15, …)])`, sin página 429. El límite por cuenta (5 fallos / 900 s) vive en `LoginRequest::authenticate()` (doc 03 ADR-10). |
| `throttle:verificar-cedula` | RateLimiter | 120 / min por usuario ⇒ 429 estándar. |
| `throttle:verificar-telefono` | RateLimiter | 120 / min por usuario ⇒ 429 estándar (RF-REF-12). |
| `throttle:respuestas-consulta` | RateLimiter | 40 / min por usuario al registrar respuestas de consultas (RF-CON-12) ⇒ 429 JSON. |
| `throttle:buscar-cedula-almacen` | RateLimiter | 30 / min por usuario en la búsqueda de la persona (`almacen.persona.buscar`, RF-ALM-05) ⇒ vuelve a la pantalla con el aviso en el campo cédula. |
| `throttle:6,1` | RateLimiter | 6 / min por usuario en el cambio de la propia contraseña (`clave.update`) ⇒ página `error` 429. |
| (global) | `CabecerasSeguridad` + CSP | Cabeceras RNF-04 y `X-Robots-Tag: noindex, nofollow` en todas las respuestas. |

Orden en un grupo autenticado: `auth` → `auth.session` → `limite.sesion` → `solo.lectura` → `clave.cambiada` → `can:<gate>`. `solo.lectura` (RN-23) rechaza con 403 cualquier petición del candidato que no sea GET, salvo `logout`, `clave.update` y `cuenta.recordatorios`. `limite.sesion` y `clave.cambiada` también corren antes que `SubstituteBindings` (lista de prioridad de middleware): un id inexistente en la URL no adelanta un 404 al redirect de la sesión vencida o de la contraseña temporal.

**Regla de oro** (*default deny*): toda ruta autenticada tiene `can:` o está en la lista de **rutas comunes** (`logout`, `clave.edit`, `clave.update`, `inicio`, `cuenta`). Una prueba recorre `Route::getRoutes()` y reporta cualquier ruta autenticada que no cumpla, que no tenga `limite.sesion`, o que tenga `can:` antes de `clave.cambiada` (RN-16, RN-18).

## 2. Mapa de rutas

Tipos de respuesta: **P** página Inertia · **A** acción Inertia (redirect back + flash/errores) · **J** JSON · **F** archivo (descarga o imagen). **RF** indica el requisito que cubre la ruta (doc 02).

Inertia primero: solo siete rutas responden JSON (`/referidos/verificar`, `/referidos/verificar-telefono`, `/mis-mesas`, `/mis-mesas/{mesa}`, `/reportes`, `/mis-barrios/datos` y `/mis-barrios/respuestas`), porque la verificación al salir del campo y las colas *offline* del E-14 y de las consultas no recargan la página. Los catálogos (candidatos, municipios, puestos, barrios) son *props* de las páginas que los usan; la ficha de un líder y el detalle de un reporte se piden con **recarga parcial** (`router.reload({ only: [...] })`) a la misma página.

### 2.1 Público y acceso

| Método | URI | Nombre | Controlador | Tipo | Middleware | RF |
|---|---|---|---|---|---|---|
| GET | `/login` | `login` | `Auth\SesionController@create` | P | guest | RF-AUT-01 |
| POST | `/login` | `login.store` | `Auth\SesionController@store` | A | guest, throttle:login-ip | RF-AUT-01 |
| POST | `/logout` | `logout` | `Auth\SesionController@destroy` | A | auth, auth.session, limite.sesion | RF-AUT-03 |
| GET | `/cambiar-clave` | `clave.edit` | `Auth\CambioClaveController@edit` | P | auth, auth.session, limite.sesion | RF-AUT-04 |
| PUT | `/cuenta/clave` | `clave.update` | `Auth\CambioClaveController@update` | A | auth, auth.session, limite.sesion, throttle:6,1 | RF-AUT-05 |
| GET | `/up` | — | Laravel (salud) | — | — | RF-SIS-01 |

El nombre de la campaña y los datos del usuario no tienen ruta: llegan como las props compartidas `app` y `auth.user` (doc 03 §7).

### 2.2 Común a todos los roles autenticados (`auth, auth.session, limite.sesion, clave.cambiada`)

| Método | URI | Nombre | Controlador | Tipo | Roles | RF |
|---|---|---|---|---|---|---|
| GET | `/` | `inicio` | `InicioController` (redirect a la pantalla de entrada del rol, RF-SIS-07) | — | todos | RF-SIS-07 |
| GET | `/cuenta` | `cuenta` | `CuentaController@show` | P | todos | RF-CTA-01 |
| GET | `/ayuda` | `ayuda` | `AyudaController` (invocable) | P | todos | RF-SIS-11 |

### 2.3 Registro y consulta (`can:registrar`: admin, coordinador, líder)

| Método | URI | Nombre | Controlador | Tipo | Roles | RF |
|---|---|---|---|---|---|---|
| GET | `/inicio` | `tablero` | `TableroController` (`throttle:informes`) | P (`lideres` y `barrios` diferidas) | a,c,l | RF-INF-06 |
| GET | `/registrar` | `referidos.create` | `ReferidoController@create` | P (con catálogos) | a,c,l | RF-REF-03, RF-REF-11 |
| POST | `/referidos` | `referidos.store` | `ReferidoController@store` | A | a,c,l | RF-REF-03 |
| GET | `/registros` | `referidos.index` | `ReferidoController@index` | P | a,c,l | RF-REF-05 |
| GET | `/referidos/verificar` | `referidos.verificar` | `VerificarCedulaController` | J | a,c,l + throttle | RF-REF-04 |
| GET | `/referidos/verificar-telefono` | `referidos.verificar-telefono` | `VerificarTelefonoController` | J | a,c,l + throttle | RF-REF-12 |
| PUT | `/referidos/{referido}` | `referidos.update` | `ReferidoController@update` | A | a,c,l (policy) | RF-REF-06 |
| POST | `/referidos/{referido}/descartar` | `referidos.descartar` | `ReferidoController@descartar` | A | a,c (`can:supervisar`) | RF-REF-07 |
| POST | `/referidos/{referido}/restaurar` | `referidos.restaurar` | `ReferidoController@restaurar` | A | a,c (`can:supervisar`) | RF-REF-08 |
| DELETE | `/referidos/{referido}` | `referidos.destroy` | `ReferidoController@destroy` | A | a (`can:administrar`) | RF-REF-09 |
| GET | `/referidos/plantilla` | `importacion.plantilla` | `ImportacionController@plantilla` | F | a,c,l | RF-IMP-01 |
| POST | `/referidos/importar` | `importacion.store` | `ImportacionController@store` | A (multipart ≤ 9 MB; la vista previa vuelve como prop) | a,c,l | RF-IMP-02…06 |
| GET | `/informes` | `informes.index` | `InformeController@index` | P (`?tipo=` + filtros) | a,c,l | RF-INF-01…03 |

> Las rutas literales (`/referidos/verificar`, `/referidos/verificar-telefono`, `/referidos/plantilla`, `/referidos/importar`) se declaran **antes** que `/referidos/{referido}` y el parámetro lleva `->whereNumber('referido')`.

### 2.4 Supervisores (`can:supervisar`: admin, coordinador)

| Método | URI | Nombre | Controlador | Tipo | Roles | RF |
|---|---|---|---|---|---|---|
| GET | `/duplicados` | `duplicados.index` | `DuplicadoController@index` | P | a,c | RF-DUP-01 |
| POST | `/duplicados/resolver` | `duplicados.resolver` | `DuplicadoController@resolver` | A | a,c | RF-DUP-02 |
| GET | `/exportar/{tipo}` | `exportar` | `ExportacionController` | F | a,c | RF-INF-04 |
| GET | `/usuarios` | `usuarios.index` | `UsuarioController@index` | P ("Mis líderes"; `?ficha={id}` carga la ficha por recarga parcial) | a,c,can | RF-USU-02, RF-FIC-02 |
| GET | `/usuarios/exportar` | `usuarios.exportar` | `UsuarioController@exportar` | F | a,c,can | RF-FIC-05 |
| POST | `/usuarios/{usuario}/restablecer-clave` | `usuarios.restablecer` | `UsuarioController@restablecerClave` | A (flash credenciales) | a,c | RF-USU-06 |
| PUT | `/usuarios/{usuario}/ficha` | `fichas.update` | `FichaController@update` | A | a,c | RF-FIC-03 |
| POST | `/usuarios/{usuario}/foto` | `fichas.foto.store` | `FotoLiderController@store` | A (multipart ≤ 1,5 MB) | a,c | RF-FIC-04 |
| DELETE | `/usuarios/{usuario}/foto` | `fichas.foto.destroy` | `FotoLiderController@destroy` | A | a,c | RF-FIC-04 |
| GET | `/usuarios/{usuario}/foto` | `fichas.foto.show` | `FotoLiderController@show` | F | a,c,can | RF-FIC-04 |
| GET | `/testigos` | `testigos.index` | `TestigoController@index` | P (`?vista=lista\|cobertura` + filtros; la cobertura llega como prop) | a,c | RF-TES-03, RF-TES-08 |
| GET | `/testigos/exportar` | `testigos.exportar` | `TestigoController@exportar` | F | a,c | RF-TES-09 |
| POST | `/testigos` | `testigos.store` | `TestigoController@store` | A (flash avisos) | a,c | RF-TES-04 |
| PUT | `/testigos/{testigo}` | `testigos.update` | `TestigoController@update` | A | a,c | RF-TES-04 |
| POST | `/testigos/{testigo}/estado` | `testigos.estado` | `TestigoController@estado` | A | a,c | RF-TES-05 |
| POST | `/testigos/{testigo}/acceso` | `testigos.acceso` | `AccesoTestigoController` | A (flash credenciales) | a,c | RF-TES-06 |
| DELETE | `/testigos/{testigo}` | `testigos.destroy` | `TestigoController@destroy` | A (`can:administrar`) | a | RF-TES-07 |
| GET | `/dia-e` | `diae.index` | `DiaEController@index` | P (`usePoll(30000)`; `?reporte={id}` carga el detalle por recarga parcial) | a,c | RF-DIA-07, RF-DIA-08 |
| GET | `/dia-e/exportar` | `diae.exportar` | `DiaEController@exportar` | F | a,c | RF-DIA-09 |
| GET | `/dia-e/reportes/{reporte}/foto` | `diae.foto` | `DiaEController@foto` | F | a,c | RF-DIA-08 |
| GET | `/mapa` | `mapa.index` | `MapaController@index` | P (`?nivel=&coordinador=&lider=`; los datos geográficos son archivos estáticos) | a,c | RF-MAP-01 a RF-MAP-03 |

### 2.5 Administrador (`can:administrar`: admin)

| Método | URI | Nombre | Controlador | Tipo | RF |
|---|---|---|---|---|---|
| POST | `/usuarios` | `usuarios.store` | `UsuarioController@store` | A (flash credenciales) | RF-USU-03 |
| POST | `/usuarios/importar` | `usuarios.importar` | `CargaMasivaUsuarioController` | A (flash `creados`; errores por línea como `errors`) | RF-USU-04 |
| PUT | `/usuarios/{usuario}` | `usuarios.update` | `UsuarioController@update` | A | RF-USU-05 |
| POST | `/usuarios/{usuario}/cerrar-sesiones` | `usuarios.cerrar-sesiones` | `UsuarioController@cerrarSesiones` | A | RF-USU-07 |
| PUT | `/usuarios/{usuario}/estado` | `usuarios.estado` | `UsuarioController@estado` | A (`can:cambiarEstado`, solo sobre otro admin) | RF-USU-09 |
| GET | `/listas` | `listas.index` | `ListaController@index` | P (puestos, barrios, responsabilidades y candidatos) | RF-LIS-01 |
| POST | `/puestos`, `/barrios`, `/responsabilidades` | `puestos.store`, `barrios.store`, `responsabilidades.store` | `PuestoController@store`, `BarrioController@store`, `ResponsabilidadController@store` | A | RF-LIS-02 |
| PUT | `/puestos/{puesto}`, `/barrios/{barrio}`, `/responsabilidades/{responsabilidad}` | `*.update` | ídem `@update` | A | RF-LIS-03 |
| DELETE | `/puestos/{puesto}`, `/barrios/{barrio}`, `/responsabilidades/{responsabilidad}` | `*.destroy` | ídem `@destroy` | A | RF-LIS-04 |
| POST | `/candidatos` | `candidatos.store` | `CandidatoController@store` | A | RF-LIS-06 |
| PUT | `/candidatos/{candidato}` | `candidatos.update` | `CandidatoController@update` | A | RF-LIS-06 |
| DELETE | `/candidatos/{candidato}` | `candidatos.destroy` | `CandidatoController@destroy` | A | RF-LIS-06 |
| POST | `/barrios/oficiales` | `barrios.oficiales` | `BarrioOficialController` | A (`municipio` = "Departamento/Municipio") | RF-LIS-07 |
| GET | `/puestos/plantilla` | `puestos.plantilla` | `ImportacionPuestoController@plantilla` | F | RF-LIS-08 |
| POST | `/puestos/importar` | `puestos.importar` | `ImportacionPuestoController@store` | A (multipart: `archivo`, `guardar`; vista previa en el *flash* `importacion_puestos`) | RF-LIS-08 |
| GET | `/auditoria` | `auditoria.index` | `AuditoriaController@index` | P | RF-AUD-01 |
| GET | `/consultas` | `consultas.index` | `ConsultaController@index` | P | RF-CON-02 |
| POST | `/consultas` | `consultas.store` | `ConsultaController@store` | A | RF-CON-03 |
| GET | `/consultas/{consulta}` | `consultas.show` | `ConsultaController@show` | P (`?pestana=campo\|resultados\|mapa\|metas\|configuracion&barrio=&desde=&hasta=&cruce=`; cada pestaña es una prop diferida o de recarga parcial) | RF-CON-02, RF-CON-06, RF-CON-08, RF-CON-09 |
| PUT | `/consultas/{consulta}` | `consultas.update` | `ConsultaController@update` | A (nombre, preguntas con sus opciones, opción de la campaña) | RF-CON-03 |
| POST | `/consultas/{consulta}/estado` | `consultas.estado` | `ConsultaController@estado` | A (`estado=cerrada\|abierta`) | RF-CON-04 |
| DELETE | `/consultas/{consulta}` | `consultas.destroy` | `ConsultaController@destroy` | A (la marca como eliminada) | RF-CON-04 |
| POST | `/consultas/{consulta}/restaurar` | `consultas.recuperar` | `ConsultaController@restaurar` | A (también eliminada) | RF-CON-04 |
| POST | `/consultas/{consulta}/revisiones/{revision}/aceptar` | `consultas.revisiones.aceptar` | `RevisionConsultaController@aceptar` | A | RF-CON-13 |
| DELETE | `/consultas/{consulta}/revisiones/{revision}` | `consultas.revisiones.descartar` | `RevisionConsultaController@destroy` | A (`motivo`) | RF-CON-13 |
| PUT | `/consultas/{consulta}/asignaciones` | `consultas.asignaciones` | `AsignacionConsultaController` | A (reemplaza todas) | RF-CON-05 |
| POST | `/consultas/{consulta}/anulaciones` | `consultas.anular` | `AnulacionConsultaController@store` | A (`respuestas[]`, `motivo`) | RF-CON-07 |
| DELETE | `/consultas/{consulta}/anulaciones/{respuesta}` | `consultas.restaurar` | `AnulacionConsultaController@destroy` | A | RF-CON-07 |
| GET | `/consultas/{consulta}/exportar` | `consultas.exportar` | `ConsultaController@exportar` | F (mismos filtros) | RF-CON-10 |

### 2.6 Testigo (`can:reportar-e14`: testigo)

| Método | URI | Nombre | Controlador | Tipo | RF |
|---|---|---|---|---|---|
| GET | `/mesas` | `mesas.index` | `MisMesasController@index` | P (con los candidatos activos) | RF-DIA-02 |
| GET | `/mis-mesas` | `mesas.datos` | `MisMesasController@datos` | J (refresco y modo sin señal) | RF-DIA-02, RF-DIA-05 |
| GET | `/mis-mesas/{mesa}` | `mesas.show` | `MisMesasController@show` | J | RF-DIA-03 |
| POST | `/reportes` | `reportes.store` | `ReporteMesaController@store` | J (multipart ≤ 2,5 MB, foto ≤ 1,5 MB; 201 al crear) | RF-DIA-04 |

El formulario E-14 es un **estado dentro de la página `/mesas`** (no navegación), para que funcione sin señal.

### 2.6-bis Encuestador (`can:encuestar`: encuestador)

| Método | URI | Nombre | Controlador | Tipo | RF |
|---|---|---|---|---|---|
| GET | `/mis-barrios` | `barrios.mios` | `MisBarriosController@index` | P | RF-CON-11 |
| GET | `/mis-barrios/datos` | `barrios.mios.datos` | `MisBarriosController@datos` | J (refresco y modo sin señal) | RF-CON-11 |
| POST | `/mis-barrios/respuestas` | `respuestas.store` | `RespuestaConsultaController@store` | J (`throttle:respuestas-consulta`; 201 al crear, 200 `repetida` o `por_revisar`) | RF-CON-12 |

El flujo de una consulta es un **estado dentro de la página `/mis-barrios`** (no navegación), para que funcione sin señal.

### 2.6-ter Almacén (`can:operar-almacen`: admin y almacenista; RF-ALM)

| Método | URI | Nombre | Controlador | Tipo | Roles | RF |
|---|---|---|---|---|---|---|
| GET | `/almacen` | `almacen.index` | `AlmacenController@index` | P | a, alm | RF-ALM-02 |
| GET | `/almacen/insumos` | `almacen.insumos.index` | `InsumoController@index` | P | a (`can:administrar`) | RF-ALM-03 |
| POST | `/almacen/insumos` | `almacen.insumos.store` | `InsumoController@store` | A | a | RF-ALM-03 |
| PUT | `/almacen/insumos/{insumo}` | `almacen.insumos.update` | `InsumoController@update` | A | a | RF-ALM-03 |
| GET | `/almacen/entrada` | `almacen.entradas.create` | `EntradaAlmacenController@create` | P | a, alm | RF-ALM-04 |
| POST | `/almacen/entradas` | `almacen.entradas.store` | `EntradaAlmacenController@store` | A | a, alm | RF-ALM-04 |
| GET | `/almacen/entrega` | `almacen.entregas.create` | `EntregaAlmacenController@create` | P (`persona`: la última búsqueda, guardada en la sesión) | a, alm | RF-ALM-05, RF-ALM-06 |
| POST | `/almacen/persona` | `almacen.persona.buscar` | `BuscarPersonaAlmacenController` | A (`cedula`, `pantalla` = entrega o devolucion; audita, `throttle:buscar-cedula-almacen`, guarda la cédula en la sesión con una marca al azar y vuelve a esa pantalla con `?busqueda={marca}`; sin la marca la pantalla sale vacía) | a, alm | RF-ALM-05 |
| POST | `/almacen/entregas` | `almacen.entregas.store` | `EntregaAlmacenController@store` | A | a, alm | RF-ALM-06 |
| GET | `/almacen/devolucion` | `almacen.devoluciones.create` | `DevolucionAlmacenController@create` | P (igual que la entrega) | a, alm | RF-ALM-05, RF-ALM-06 |
| POST | `/almacen/devoluciones` | `almacen.devoluciones.store` | `DevolucionAlmacenController@store` | A | a, alm | RF-ALM-06 |
| GET | `/almacen/movimientos` | `almacen.movimientos.index` | `MovimientoAlmacenController@index` | P | a, alm | RF-ALM-07 |
| GET | `/almacen/movimientos/excel` | `almacen.movimientos.excel` | `MovimientoAlmacenController@excel` | F | a, alm | RF-ALM-08 |
| POST | `/almacen/movimientos/{movimiento}/anular` | `almacen.movimientos.anular` | `MovimientoAlmacenController@anular` | A | a, alm | RF-ALM-07 |
| GET | `/almacen/mapa` | `almacen.mapa` | `MapaEntregasController` | P | a (`can:administrar`) | RF-ALM-10 |

### 2.6-quater Mis insumos (`can:recibir-insumos`: coordinador y líder con entregas)

| Método | URI | Nombre | Controlador | Tipo | RF |
|---|---|---|---|---|---|
| GET | `/mis-insumos` | `insumos.mios` | `MisInsumosController@index` | P | RF-ALM-09 |
| POST | `/mis-insumos/{movimiento}/confirmar` | `insumos.confirmar` | `MisInsumosController@confirmar` | A (policy: entrega suya, vigente y sin confirmar; otra ⇒ 404) | RF-ALM-09 |

### 2.6-quinquies Agenda (`can:ver-agenda`; RF-AGE)

| Método | URI | Nombre | Controlador | Tipo | Roles | RF |
|---|---|---|---|---|---|---|
| GET | `/agenda` | `agenda.index` | `AgendaController@index` | P (`?semana=AAAA-MM-DD`) | a, ag | RF-AGE-02 |
| POST | `/agenda/eventos` | `agenda.eventos.store` | `AgendaController@store` | A (`can:gestionar-agenda`) | a, ag | RF-AGE-03 |
| PUT | `/agenda/eventos/{evento}` | `agenda.eventos.update` | `AgendaController@update` | A | a, ag | RF-AGE-03 |
| POST | `/agenda/eventos/{evento}/reprogramar` | `agenda.eventos.reprogramar` | `EstadoEventoController@reprogramar` | A | a, ag | RF-AGE-04 |
| POST | `/agenda/eventos/{evento}/realizado` | `agenda.eventos.realizado` | `EstadoEventoController@realizado` | A | a, ag | RF-AGE-05 |
| POST | `/agenda/eventos/{evento}/cancelar` | `agenda.eventos.cancelar` | `EstadoEventoController@cancelar` | A | a, ag | RF-AGE-05 |
| PUT | `/agenda/ajustes` | `agenda.ajustes` | `AjustesAgendaController` | A (`can:administrar`) | a | RF-AGE-08 |
| GET | `/agenda/informe` | `agenda.informe` | `InformeAgendaController@index` | P (`can:informe-agenda`) | a | RF-AGE-09 |
| GET | `/agenda/informe/excel` | `agenda.informe.excel` | `InformeAgendaController@excel` | F | a | RF-AGE-09 |

Mi cuenta: `PUT /cuenta/recordatorios` (`cuenta.recordatorios`, RF-CTA-02), solo para quien recibe recordatorios. Tarea programada: `agenda:recordatorios` cada minuto (RF-AGE-07).

### 2.7 Archivos estáticos
`public/robots.txt` (`User-agent: *` / `Disallow: /`), `public/icono.svg`, `manifest.webmanifest` y `sw.js` (generados por Vite PWA), y los datos geográficos del mapa (`public/geo/*.json` y el plano de fondo; RF-MAP-04).

## 3. Matriz de permisos (resumen)

| Acción | Admin | Coordinador | Líder | Testigo | Encuestador |
|---|---|---|---|---|---|
| Registrar referido (a su nombre) | ✓ | ✓ | ✓ | ✗ (403) | ✗ (403) |
| Ver/editar referidos | todos | suyos + sus líderes (otro ⇒ 404) | suyos (otro ⇒ 404) | ✗ (403) | ✗ (403) |
| Reasignar líder de un referido | ✓ (cualquiera activo) | ✓ (dentro de su alcance) | ✗ (se ignora) | ✗ (403) | ✗ (403) |
| Descartar / restaurar | ✓ | ✓ (alcance; otro ⇒ 404) | ✗ (403) | ✗ (403) | ✗ (403) |
| Eliminar referido | ✓ | ✗ (403) | ✗ (403) | ✗ (403) | ✗ (403) |
| Ver estado de cédula (`otros`) | ✓ (cuántos) | ✓ (cuántos) | solo "duplicado" | ✗ | ✗ |
| Ver/resolver cruces | ✓ todos | ✓ si todos en su alcance | ✗ | ✗ | ✗ |
| Informes resumen, municipio, barrio, puesto, mesa, sin mesa | ✓ | ✓ | ✓ (suyos) | ✗ | ✗ |
| Informes por líder, duplicados | ✓ | ✓ | ✗ (404) | ✗ | ✗ |
| Informe por coordinador | ✓ | ✗ (404) | ✗ | ✗ | ✗ |
| Exportar a Excel | ✓ | ✓ | ✗ (403) | ✗ | ✗ |
| Importar referidos | ✓ (a nombre de cualquiera activo) | ✓ (alcance) | ✓ (a su nombre) | ✗ | ✗ |
| Ver usuarios (RF-USU-02) | todos menos testigos y soporte | sus líderes ("Mis líderes") | ✗ (403) | ✗ (403) | ✗ (403) |
| Crear/editar usuarios, carga masiva, cerrar sesiones | ✓ (un testigo ⇒ 404: se gestiona en Testigos; cerrar las propias conserva la sesión actual) | ✗ (403) | ✗ (403) | ✗ (403) | ✗ (403) |
| Restablecer clave | ✓ (la propia o la de otro admin ⇒ 403; un testigo ⇒ 404) | ✓ solo sus líderes (cualquier otra cuenta, también la propia ⇒ 404) | ✗ (403) | ✗ (403) | ✗ (403) |
| Editar, degradar, desactivar, restablecer la clave o cerrar sesiones de **otro admin** | solo el soporte (RN-20); otro admin ⇒ 403 | ✗ | ✗ | ✗ | ✗ |
| Cualquier acción sobre el **usuario de soporte** | ✗ (404, está oculto; también para el propio soporte, que se gestiona con `campana:soporte`) | ✗ | ✗ | ✗ | ✗ |
| Fichas (ver/editar/foto) | todo el equipo con ficha: líder, coordinador, coordinador de agenda, almacenista y encuestador (2026-10-21) | sus líderes | ✗ (403) | ✗ | ✗ |
| Exportar fichas | ✓ | ✓ (sus líderes) | ✗ | ✗ | ✗ |
| Listas y candidatos (escribir) | ✓ | ✗ | ✗ | ✗ | ✗ |
| Ver candidatos | todos (con usos) | activos | activos | activos | ✗ |
| Testigos (CRUD, acceso, retirar) | ✓ todos | ✓ los que registró | ✗ (403) | ✗ | ✗ |
| Eliminar testigo | ✓ | ✗ | ✗ | ✗ | ✗ |
| Cobertura de mesas | ✓ (todos) | ✓ (todos) | ✗ | ✗ | ✗ |
| Tablero Día E, detalle, foto, export | ✓ todos | ✓ sus testigos | ✗ (403) | ✗ | ✗ |
| Mis mesas / reportar E-14 | ✗ | ✗ | ✗ | ✓ | ✗ |
| Mapa de la campaña | ✓ todo | ✓ su equipo | ✗ (403) | ✗ | ✗ |
| Consultas: crear, asignar, campo, resultados, mapa, anular, Excel | ✓ | ✗ (403) | ✗ (403) | ✗ | ✗ |
| Mis barrios / registrar respuestas de consulta | ✗ | ✗ | ✗ | ✗ | ✓ (sus barrios asignados) |
| Cargar barrios y veredas oficiales | ✓ | ✗ | ✗ | ✗ | ✗ |
| Almacén: existencias, entradas, entregas, devoluciones, movimientos, anular, Excel | ✓ | ✗ (403) | ✗ (403) | ✗ | ✗ |
| Almacén: insumos y mapa de entregas | ✓ | ✗ | ✗ | ✗ | ✗ |
| Agenda: ver, crear, editar, reprogramar, cerrar, cancelar | ✓ | ✗ (403) | ✗ (403) | ✗ | ✗ |
| Agenda: ajustes e informe | ✓ | ✗ | ✗ | ✗ | ✗ |
| Mis insumos (ver y confirmar las propias) | ✗ | ✓ si tiene entregas | ✓ si tiene entregas | ✗ | ✗ |
| Auditoría | ✓ | ✗ | ✗ | ✗ | ✗ |
| Mi cuenta / cambiar clave / salir | ✓ | ✓ | ✓ | ✓ | ✓ |

**Almacenista** (RN-21): solo las filas del almacén (sin insumos ni mapa), Ayuda y Mi cuenta; todo lo demás ✗ (403).

**Coordinador de agenda** (RN-22): solo la Agenda (sin ajustes ni informe), Ayuda y Mi cuenta; todo lo demás ✗ (403).

**Candidato** (RN-23, RF-CAN-02): lectura de Inicio, Registros, Informes (+ Excel), Día E (+ foto y Excel), Mapa, Consultas (Resultados, Mapa y Excel), Almacén (existencias, movimientos, Excel y mapa de entregas), Agenda (+ informe y Excel) y Usuarios (lista, ficha de solo lectura con foto y Excel de fichas; 2026-10-21), como el administrador y sin alcance; cualquier escritura ✗ (403).

## 4. Autorización y alcance

Las capacidades por rol son los **Gates** de §1 (se declaran en `AppServiceProvider` y se comparten con la interfaz como `auth.can`). Las **Policies** afinan por registro:

```php
// ReferidoPolicy — usada por update/descartar/restaurar/destroy
public function update(Usuario $u, Referido $r): Response
{
    return Referido::visiblePara($u)->whereKey($r->id)->exists()
        ? Response::allow()
        : Response::denyAsNotFound();   // fuera de alcance ⇒ 404 (no revela que existe)
}

// UsuarioPolicy
public function verFicha(Usuario $u, Usuario $x): bool   // admin: x es lider|coordinador; coord: x lider con coordinador_id = u
public function update(Usuario $u, Usuario $x): Response           // testigo o soporte (también para sí mismo) ⇒ 404; otro admin sin ser u soporte ⇒ 403 (RN-20)
public function restablecerClave(Usuario $u, Usuario $x): Response // admin; coord solo si x es su líder (si no, denyAsNotFound ⇒ 404); nadie a sí mismo; otro admin solo el soporte
public function cerrarSesiones(Usuario $u, Usuario $x): Response   // admin; otro admin solo el soporte

// TestigoPolicy / ReporteMesaPolicy
public function gestionar(Usuario $u, Testigo $t): bool  // admin o t.registrado_por = u
```

**Alcance (404).** Un registro fuera del alcance del usuario se trata como inexistente. Se resuelve de una de dos formas estándar: *route model binding* acotado (el modelo se resuelve con `resolveRouteBindingQuery()` o `Route::bind` usando `visiblePara(auth()->user())`, que lanza `ModelNotFoundException` ⇒ 404), o una Policy que responde `Response::denyAsNotFound()`. Los listados usan siempre `visiblePara`.

## 5. Respuestas JSON y errores estándar

Solo las cuatro rutas de tipo J responden JSON. Usan **API Resources** (`JsonResource`) y estas respuestas estándar: 200 al leer, 201 al crear, y para los errores 422 `{ message, errors }`, 401, 403, 404, 419 y 429 con `{ message }`. No hay formatos de error propios ni códigos de negocio (doc 03 §8).

```jsonc
// GET /referidos/verificar?cedula=1122334455[&excluir=12]
{ "estado": "nuevo" | "duplicado" | "propio" }

// GET /referidos/verificar-telefono?telefono=3001234567[&cedula=1122334455][&excluir=12]  (RF-REF-12)
{ "repetido": true | false }

// GET /mis-mesas
{ "testigo": {"nombre":"…","puesto":"…","municipio":"…","responsabilidad":"…","mesas_asignadas":"1, 2, 3"},
  "mesas": [1,2,3] | null, "reportes": [{"id":1,"mesa":1,"votos_urna":207,"hora":"2026-…","cliente_id":"…"}],
  "candidatos": [{"id":1,"nombre":"…"}] }

// GET /mis-mesas/{mesa}
{ "reporte": null | { "id":…, "puesto_id":…, "mesa":1, "sufragantes":300, "votos_urna":207, "blanco":4, "nulos":2,
  "no_marcados":1, "observaciones":null, "cliente_id":"…", "creado_en":"…", "actualizado_en":null, "hora":"…",
  "votos":[{"candidato_id":1,"votos":120}] } }

// POST /reportes (multipart: mesa, cliente_id, sufragantes?, votos_urna, blanco, nulos, no_marcados, votos[<id>], observaciones?, foto?)
// 201 al crear, 200 en un reintento con el mismo cliente_id (idempotente)
{ "id": 10, "alertas": ["…"], "repetido": true /* solo en reintento */ }
```

**Datos que llegan como props (no son JSON aparte).** La ficha del líder (`?ficha={id}` en `/usuarios`), el detalle de un reporte (`?reporte={id}` en `/dia-e`), la vista previa de la importación y la cobertura de mesas son props de su página:

```jsonc
// prop ficha
{ "id":1, "codigo":"L-001", "nombre":"…", "rol":"lider", "telefono":"…", "cedula":"…", "municipio_id":…, "departamento":"…",
  "municipio":"San Martín (Meta)", "puesto_id":…, "puesto_texto":null, "puesto":"…", "mesa":"7", "barrio_id":…, "barrio":"…",
  "tiene_foto":true, "autorizacion_datos":true, "activo":true, "ficha_actualizada":"2026-…", "ultimo_acceso":"…", "creado_en":"…",
  "coord_codigo":"C-001", "coord_nombre":"…", "registros":2, "sin_mesa":0, "duplicados":1, "ultimo_registro":"…",
  "como_referido":[{"lider_codigo":"L-002","lider_nombre":"…"}] }

// prop reporte (detalle del tablero Día E)
{ …reporte, "votos":[{"candidato":"Candidato Azul","votos":120}], "alertas":[…], "principal":true }

// prop vista_previa (importación)
{ "total": 6, "nuevos": 2, "duplicados": 1, "ya_registrados": 0, "errores": [{"fila":4,"cedula":"…","nombre":"…","mensaje":"…"}],
  "total_errores": 3, "a_guardar": 2, "muestra": [ … ], "lista_duplicados": [ … ], "lista_ya_registrados": [ … ],
  "guardado": false, "guardados": 3 /* solo si guardado */ }
```

## 6. Esqueleto de `routes/web.php`

```php
Route::middleware('guest')->group(function () {
    Route::get('/login', [SesionController::class, 'create'])->name('login');
    Route::post('/login', [SesionController::class, 'store'])->middleware('throttle:login-ip')->name('login.store');
});

Route::middleware(['auth', 'auth.session', 'limite.sesion'])->group(function () {
    Route::post('/logout', [SesionController::class, 'destroy'])->name('logout');
    Route::get('/cambiar-clave', [CambioClaveController::class, 'edit'])->name('clave.edit');
    Route::put('/cuenta/clave', [CambioClaveController::class, 'update'])->middleware('throttle:6,1')->name('clave.update');

    // clave.cambiada va ANTES que can: (un testigo con clave temporal va a cambiarla, no a un 403)
    Route::middleware('clave.cambiada')->group(function () {
        Route::get('/', InicioController::class)->name('inicio');
        Route::get('/cuenta', [CuentaController::class, 'show'])->name('cuenta');

        Route::middleware('can:registrar')->group(base_path('routes/web/registro.php'));
        Route::middleware('can:supervisar')->group(base_path('routes/web/supervision.php'));
        Route::middleware('can:administrar')->group(base_path('routes/web/admin.php'));
        Route::middleware('can:reportar-e14')->group(base_path('routes/web/testigo.php'));
    });
});
```
