# 05 · Rutas, controladores y permisos

## 1. Middleware

| Alias | Clase | Comportamiento |
|---|---|---|
| `auth` | Laravel | Sin sesión: página ⇒ redirect `/login` (flash "Su sesión terminó. Ingrese de nuevo." si la había); JSON ⇒ 401 `{error, codigo:'sesion'}`. |
| `usuario.activo` | `UsuarioActivo` | Usuario inactivo ⇒ logout + igual que sin sesión. |
| `limite.sesion` | `LimiteSesion` | `now - session('login_en') > SESION_DIAS_MAXIMO` ⇒ logout + igual que sin sesión. |
| `clave.cambiada` | `CambioClavePendiente` | `cambiar_clave` ⇒ página: redirect `/cambiar-clave`; JSON: 403 `{error:'Debe cambiar su contraseña.', codigo:'cambiar_clave'}`. |
| `rol:a,b` | `VerificarRol` | Rol no incluido ⇒ página GET: redirect a la primera vista del menú del usuario (paridad con la SPA); mutación/JSON/archivo: 403 "No tiene permiso para esta acción.". |
| `throttle:login-ip` | RateLimiter | 30 / 15 min por IP ⇒ 429 "Demasiados intentos desde esta conexión. Espere 15 minutos.". |
| `throttle:verificar-cedula` | RateLimiter | 120 / min por usuario ⇒ 429 "Demasiadas consultas. Espere un momento.". |
| (global) | `CabecerasSeguridad` + CSP | Cabeceras RNF-04 y `X-Robots-Tag: noindex, nofollow` en todas las respuestas. |

**Regla de oro**: toda ruta autenticada pertenece a un grupo con `rol:` explícito (*default deny*). Una prueba recorre `Route::getRoutes()` y verifica que el testigo recibe 403/redirect en todo salvo la lista blanca (RN-16).

## 2. Mapa de rutas

Tipos de respuesta: **P** página Inertia · **A** acción Inertia (redirect back + flash/errores) · **J** JSON (axios) · **F** archivo (descarga o imagen).

### 2.1 Público y acceso

| Método | URI | Nombre | Controlador | Tipo | Middleware | Legado |
|---|---|---|---|---|---|---|
| GET | `/login` | `login` | `Auth\SesionController@create` | P | guest | SPA login |
| POST | `/login` | `login.store` | `Auth\SesionController@store` | A | guest, throttle:login-ip | `POST /api/login` |
| POST | `/logout` | `logout` | `Auth\SesionController@destroy` | A | auth, usuario.activo, limite.sesion | `POST /api/logout` |
| GET | `/cambiar-clave` | `clave.edit` | `Auth\CambioClaveController@edit` | P | auth, usuario.activo, limite.sesion | pantalla obligatoria |
| PUT | `/cuenta/clave` | `clave.update` | `Auth\CambioClaveController@update` | A | auth, usuario.activo, limite.sesion | `POST /api/cuenta/clave` |
| GET | `/salud` | `salud` | closure → `ok` (text/plain) | — | — (sin el grupo `web`: no abre sesión) | `GET /salud` |
| GET | `/up` | — | Laravel health | — | — | — |

`GET /api/app` y `GET /api/yo` se reemplazan por las props compartidas `app` y `yo` (doc 03 §7). Se conserva `GET /yo` (J) solo si un cliente externo lo necesita; no es requerido por la UI.

### 2.2 Común a todos los roles autenticados (`auth, usuario.activo, limite.sesion, clave.cambiada`)

| Método | URI | Nombre | Controlador | Tipo | Roles | Legado |
|---|---|---|---|---|---|---|
| GET | `/` | `inicio` | redirect a la primera vista del menú | — | todos | hash vacío |
| GET | `/cuenta` | `cuenta` | `CuentaController@show` | P | todos | vista `cuenta` |
| GET | `/candidatos` | `candidatos.index` | `CandidatoController@index` | J | todos | `GET /api/candidatos` |

### 2.3 Registro y consulta (roles `admin, coordinador, lider`)

| Método | URI | Nombre | Controlador | Tipo | Roles | Legado |
|---|---|---|---|---|---|---|
| GET | `/registrar` | `referidos.create` | `ReferidoController@create` | P | a,c,l | vista `registrar` + `/api/catalogos` + `/api/municipios` |
| POST | `/referidos` | `referidos.store` | `ReferidoController@store` | A | a,c,l | `POST /api/referidos` |
| GET | `/registros` | `referidos.index` | `ReferidoController@index` | P | a,c,l | vista `registros` + `GET /api/referidos` |
| GET | `/referidos/verificar` | `referidos.verificar` | `VerificarCedulaController` | J | a,c,l + throttle | `GET /api/referidos/verificar` |
| PUT | `/referidos/{referido}` | `referidos.update` | `ReferidoController@update` | A | a,c,l (policy) | `PUT /api/referidos/:id` |
| POST | `/referidos/{referido}/descartar` | `referidos.descartar` | `ReferidoController@descartar` | A | a,c | `POST …/descartar` |
| POST | `/referidos/{referido}/restaurar` | `referidos.restaurar` | `ReferidoController@restaurar` | A | a,c | `POST …/restaurar` |
| DELETE | `/referidos/{referido}` | `referidos.destroy` | `ReferidoController@destroy` | A | a | `DELETE /api/referidos/:id` |
| GET | `/referidos/plantilla` | `importacion.plantilla` | `ImportacionController@plantilla` | F | a,c,l | `GET /api/referidos/plantilla` |
| POST | `/referidos/importar` | `importacion.store` | `ImportacionController@store` | J | a,c,l (multipart ≤ 9 MB) | `POST /api/referidos/importar` |
| GET | `/informes` | `informes.index` | `InformeController@index` | P | a,c,l | vista `informes` + `/api/informes/resumen` y `/:tipo` (`?tipo=` + filtros) |
| GET | `/municipios` | `municipios.index` | `MunicipioController` | J (cacheable) | a,c,l | `GET /api/municipios` |

> Las rutas literales (`/referidos/verificar`, `/referidos/plantilla`, `/referidos/importar`) se declaran **antes** que `/referidos/{referido}` y el parámetro lleva `->whereNumber('referido')`.

### 2.4 Supervisores (`admin, coordinador`)

| Método | URI | Nombre | Controlador | Tipo | Roles | Legado |
|---|---|---|---|---|---|---|
| GET | `/duplicados` | `duplicados.index` | `DuplicadoController@index` | P | a,c | `GET /api/duplicados` |
| POST | `/duplicados/resolver` | `duplicados.resolver` | `DuplicadoController@resolver` | A | a,c | `POST /api/duplicados/resolver` |
| GET | `/exportar/{tipo}` | `exportar` | `ExportacionController` | F | a,c | `GET /api/exportar/:tipo` |
| GET | `/usuarios` | `usuarios.index` | `UsuarioController@index` | P | a,c ("Mis líderes") | `GET /api/usuarios` |
| GET | `/usuarios/exportar` | `usuarios.exportar` | `UsuarioController@exportar` | F | a,c | `GET /api/exportar-lideres` |
| POST | `/usuarios/{usuario}/restablecer-clave` | `usuarios.restablecer` | `UsuarioController@restablecerClave` | A (flash credenciales) | a,c | `POST …/restablecer-clave` |
| GET | `/usuarios/{usuario}/ficha` | `fichas.show` | `FichaController@show` | J | a,c | `GET …/ficha` |
| PUT | `/usuarios/{usuario}/ficha` | `fichas.update` | `FichaController@update` | J | a,c | `PUT …/ficha` |
| POST | `/usuarios/{usuario}/foto` | `fichas.foto.store` | `FotoLiderController@store` | J (multipart ≤ 1,5 MB) | a,c | `POST …/foto` |
| DELETE | `/usuarios/{usuario}/foto` | `fichas.foto.destroy` | `FotoLiderController@destroy` | J | a,c | `DELETE …/foto` |
| GET | `/usuarios/{usuario}/foto` | `fichas.foto.show` | `FotoLiderController@show` | F | a,c | `GET …/foto` |
| GET | `/testigos` | `testigos.index` | `TestigoController@index` | P (`?vista=lista|cobertura` + filtros) | a,c | `GET /api/testigos`, `/cobertura` |
| GET | `/testigos/exportar` | `testigos.exportar` | `TestigoController@exportar` | F | a,c | `GET /api/testigos/exportar` |
| POST | `/testigos` | `testigos.store` | `TestigoController@store` | A (flash avisos) | a,c | `POST /api/testigos` |
| PUT | `/testigos/{testigo}` | `testigos.update` | `TestigoController@update` | A | a,c | `PUT /api/testigos/:id` |
| POST | `/testigos/{testigo}/estado` | `testigos.estado` | `TestigoController@estado` | A | a,c | `POST …/estado` |
| POST | `/testigos/{testigo}/acceso` | `testigos.acceso` | `AccesoTestigoController` | A (flash credenciales) | a,c | `POST …/acceso` |
| DELETE | `/testigos/{testigo}` | `testigos.destroy` | `TestigoController@destroy` | A | a | `DELETE /api/testigos/:id` |
| GET | `/dia-e` | `diae.index` | `DiaEController@index` | P (+ `usePoll(30000)`) | a,c | `GET /api/dia-e` |
| GET | `/dia-e/exportar` | `diae.exportar` | `DiaEController@exportar` | F | a,c | `GET /api/dia-e/exportar` |
| GET | `/dia-e/reportes/{reporte}` | `diae.reporte` | `DiaEController@reporte` | J | a,c | `GET /api/dia-e/reportes/:id` |
| GET | `/dia-e/reportes/{reporte}/foto` | `diae.foto` | `DiaEController@foto` | F | a,c | `GET …/foto` |

> `GET /api/testigos/cobertura` como JSON separado se conserva opcionalmente (`/testigos/cobertura`, J) para pruebas de paridad; la página lo recibe como prop.

### 2.5 Administrador (`admin`)

| Método | URI | Nombre | Controlador | Tipo | Legado |
|---|---|---|---|---|---|
| POST | `/usuarios` | `usuarios.store` | `UsuarioController@store` | A (flash credenciales) | `POST /api/usuarios` |
| POST | `/usuarios/importar` | `usuarios.importar` | `CargaMasivaUsuarioController` | A (flash `creados`) o errores `{errores[]}` | `POST /api/usuarios/importar` |
| PUT | `/usuarios/{usuario}` | `usuarios.update` | `UsuarioController@update` | A | `PUT /api/usuarios/:id` |
| POST | `/usuarios/{usuario}/cerrar-sesiones` | `usuarios.cerrar-sesiones` | `UsuarioController@cerrarSesiones` | A | `POST …/cerrar-sesiones` |
| GET | `/listas` | `listas.index` | `ListaController@index` | P (incluye candidatos) | `GET /api/listas` + `/api/candidatos` |
| POST | `/listas` | `listas.store` | `ListaController@store` | A | `POST /api/listas` |
| PUT | `/listas/{lista}` | `listas.update` | `ListaController@update` | A | `PUT /api/listas/:id` |
| DELETE | `/listas/{lista}` | `listas.destroy` | `ListaController@destroy` | A | `DELETE /api/listas/:id` |
| POST | `/candidatos` | `candidatos.store` | `CandidatoController@store` | A | `POST /api/candidatos` |
| PUT | `/candidatos/{candidato}` | `candidatos.update` | `CandidatoController@update` | A | `PUT /api/candidatos/:id` |
| DELETE | `/candidatos/{candidato}` | `candidatos.destroy` | `CandidatoController@destroy` | A | `DELETE /api/candidatos/:id` |
| GET | `/auditoria` | `auditoria.index` | `AuditoriaController@index` | P | `GET /api/auditoria` |

### 2.6 Testigo (`testigo`)

| Método | URI | Nombre | Controlador | Tipo | Legado |
|---|---|---|---|---|---|
| GET | `/mesas` | `mesas.index` | `MisMesasController@index` | P | vista `mesas` + `GET /api/mis-mesas` |
| GET | `/mis-mesas` | `mesas.datos` | `MisMesasController@datos` | J | `GET /api/mis-mesas` (refresco/offline) |
| GET | `/mis-mesas/{mesa}` | `mesas.show` | `MisMesasController@show` | J | `GET /api/mis-mesas/:mesa` |
| POST | `/reportes` | `reportes.store` | `ReporteMesaController@store` | J (multipart ≤ 6 MB, foto ≤ 4,5 MB) | `POST /api/reportes` |

El formulario E-14 es un **estado dentro de la página `/mesas`** (no navegación), para que funcione sin señal.

### 2.7 Archivos estáticos
`public/robots.txt` (`User-agent: *` / `Disallow: /`), `public/icono.svg`, `manifest.webmanifest` y `sw.js` (generados por Vite PWA).

## 3. Matriz de permisos (resumen)

| Acción | Admin | Coordinador | Líder | Testigo |
|---|---|---|---|---|
| Registrar referido (a su nombre) | ✓ | ✓ | ✓ | ✗ |
| Ver/editar referidos | todos | suyos + sus líderes | suyos | ✗ |
| Reasignar líder de un referido | ✓ (cualquiera activo) | ✓ (dentro de su alcance) | ✗ | ✗ |
| Descartar / restaurar | ✓ | ✓ (alcance) | ✗ | ✗ |
| Eliminar referido | ✓ | ✗ | ✗ | ✗ |
| Ver estado de cédula (`otros`) | ✓ (cuántos) | ✓ (cuántos) | solo "duplicado" | ✗ |
| Ver/resolver cruces | ✓ todos | ✓ si todos en su alcance | ✗ | ✗ |
| Informes resumen, municipio, barrio, puesto, mesa, sin mesa | ✓ | ✓ | ✓ (suyos) | ✗ |
| Informes por líder, duplicados | ✓ | ✓ | ✗ (404) | ✗ |
| Informe por coordinador | ✓ | ✗ (404) | ✗ | ✗ |
| Exportar a Excel | ✓ | ✓ | ✗ (403) | ✗ |
| Importar referidos | ✓ (a nombre de cualquiera activo) | ✓ (alcance) | ✓ (a su nombre) | ✗ |
| Crear/editar usuarios, carga masiva, cerrar sesiones | ✓ | ✗ (403) | ✗ | ✗ |
| Restablecer clave | ✓ (no a sí mismo) | ✓ solo sus líderes | ✗ | ✗ |
| Fichas (ver/editar/foto) | líderes y coordinadores | sus líderes | ✗ (403) | ✗ |
| Exportar fichas | ✓ | ✓ (sus líderes) | ✗ | ✗ |
| Listas y candidatos (escribir) | ✓ | ✗ | ✗ | ✗ |
| Ver candidatos | todos (con usos) | activos | activos | activos |
| Testigos (CRUD, acceso, retirar) | ✓ todos | ✓ los que registró | ✗ (403) | ✗ |
| Eliminar testigo | ✓ | ✗ | ✗ | ✗ |
| Cobertura de mesas | ✓ (todos) | ✓ (todos) | ✗ | ✗ |
| Tablero Día E, detalle, foto, export | ✓ todos | ✓ sus testigos | ✗ (403) | ✗ |
| Mis mesas / reportar E-14 | ✗ | ✗ | ✗ | ✓ |
| Auditoría | ✓ | ✗ | ✗ | ✗ |
| Mi cuenta / cambiar clave / salir | ✓ | ✓ | ✓ | ✓ |

## 4. Policies

```php
// ReferidoPolicy — usada por update/descartar/restaurar/destroy
public function ver(Usuario $u, Referido $r): bool   // Referido::visiblePara($u)->whereKey($r->id)->exists()
// Fuera de alcance ⇒ el controlador hace throw new ErrorNegocio('Registro no encontrado.', 404) (no 403)

// UsuarioPolicy
public function verFicha(Usuario $u, Usuario $x): bool   // admin: x es lider|coordinador; coord: x lider con coordinador_id = u
public function restablecerClave(Usuario $u, Usuario $x): bool // admin; coord solo si x es su líder

// TestigoPolicy / ReporteMesaPolicy
public function gestionar(Usuario $u, Testigo $t): bool  // admin o t.registrado_por = u
```

Para conservar el 404 del legado, la resolución del modelo se hace con el *scope* de alcance: `Referido::visiblePara($u)->findOr($id, fn () => throw new ErrorNegocio('Registro no encontrado.', 404))` en lugar de *route model binding* directo (o binding personalizado con `resolveRouteBindingQuery`).

## 5. Contratos JSON (endpoints tipo J)

```jsonc
// GET /referidos/verificar?cedula=1122334455[&excluir=12]
{ "estado": "nuevo" | "duplicado" | "propio" }

// POST /referidos/importar  (multipart: archivo, lider_id?, duplicados=omitir|marcar, autorizacion_datos?, guardar?)
{ "total": 6, "nuevos": 2, "duplicados": 1, "ya_registrados": 0, "errores": [{"fila":4,"cedula":"…","nombre":"…","mensaje":"…"}],
  "total_errores": 3, "a_guardar": 2, "muestra": [ … ], "lista_duplicados": [ … ], "lista_ya_registrados": [ … ],
  "guardado": false, "guardados": 3 /* solo si guardado */ }

// GET /usuarios/{id}/ficha  ·  PUT devuelve lo mismo
{ "id":1, "codigo":"L-001", "nombre":"…", "rol":"lider", "telefono":"…", "cedula":"…", "municipio_id":…, "departamento":"…",
  "municipio":"San Martín (Meta)", "puesto_id":…, "puesto_texto":null, "puesto":"…", "mesa":"7", "barrio_id":…, "barrio":"…",
  "tiene_foto":true, "autorizacion_datos":true, "activo":true, "ficha_actualizada":"2026-…", "ultimo_acceso":"…", "creado_en":"…",
  "coord_codigo":"C-001", "coord_nombre":"…", "registros":2, "sin_mesa":0, "duplicados":1, "ultimo_registro":"…",
  "como_referido":[{"lider_codigo":"L-002","lider_nombre":"…"}] }

// GET /mis-mesas
{ "testigo": {"nombre":"…","puesto":"…","municipio":"…","responsabilidad":"…","mesas_asignadas":"1, 2, 3"},
  "mesas": [1,2,3] | null, "reportes": [{"id":1,"mesa":1,"votos_urna":207,"hora":"2026-…","cliente_id":"…"}],
  "candidatos": [{"id":1,"nombre":"…"}] }

// GET /mis-mesas/{mesa}
{ "reporte": null | { "id":…, "puesto_id":…, "mesa":1, "sufragantes":300, "votos_urna":207, "blanco":4, "nulos":2,
  "no_marcados":1, "observaciones":null, "cliente_id":"…", "creado_en":"…", "actualizado_en":null, "hora":"…",
  "votos":[{"candidato_id":1,"votos":120}] } }

// POST /reportes (multipart: mesa, cliente_id, sufragantes?, votos_urna, blanco, nulos, no_marcados, votos[<id>], observaciones?, foto?)
{ "ok": true, "id": 10, "alertas": ["…"], "repetido": true /* solo en reintento */ }

// GET /dia-e/reportes/{id}
{ …reporte, "votos":[{"candidato":"Candidato Azul","votos":120}], "alertas":[…], "principal":true }

// Errores JSON
{ "error": "mensaje literal", "codigo": "sesion|cambiar_clave|propio|duplicado", "errores": ["Línea 2: …"] }
```

## 6. Esqueleto de `routes/web.php`

```php
Route::get('/salud', fn () => response('ok', 200, ['Content-Type' => 'text/plain']))->withoutMiddleware('web');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SesionController::class, 'create'])->name('login');
    Route::post('/login', [SesionController::class, 'store'])->middleware('throttle:login-ip')->name('login.store');
});

Route::middleware(['auth', 'usuario.activo', 'limite.sesion'])->group(function () {
    Route::post('/logout', [SesionController::class, 'destroy'])->name('logout');
    Route::get('/cambiar-clave', [CambioClaveController::class, 'edit'])->name('clave.edit');
    Route::put('/cuenta/clave', [CambioClaveController::class, 'update'])->name('clave.update');

    Route::middleware('clave.cambiada')->group(function () {
        Route::get('/', InicioController::class)->name('inicio');
        Route::get('/cuenta', [CuentaController::class, 'show'])->name('cuenta');
        Route::get('/candidatos', [CandidatoController::class, 'index'])->name('candidatos.index');

        Route::middleware('rol:admin,coordinador,lider')->group(base_path('routes/web/registro.php'));
        Route::middleware('rol:admin,coordinador')->group(base_path('routes/web/supervision.php'));
        Route::middleware('rol:admin')->group(base_path('routes/web/admin.php'));
        Route::middleware('rol:testigo')->group(base_path('routes/web/testigo.php'));
    });
});
```
