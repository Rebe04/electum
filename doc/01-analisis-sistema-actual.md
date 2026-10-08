# 01 · Análisis del sistema actual (ingeniería inversa)

Sistema analizado: `legacy/referenciados-app/` (v1.0.0, esquema de base de datos versión 3). 38 archivos, ~5.400 líneas.

## 1. Arquitectura del legado

```
Navegador (SPA vanilla JS, rutas por hash #/vista)
   │  fetch JSON same-origin, cookie "sid"
   ▼
Caddy (HTTPS Let's Encrypt, gzip)  ──►  Node.js 22 http puro (server/index.js, puerto 3000)
                                            ├─ enrutador propio (regex) + cabeceras de seguridad + CSRF por Origin/Sec-Fetch-Site
                                            ├─ server/routes/*.js  (57 rutas /api/*)
                                            ├─ node:sqlite  → datos/referenciados.db (WAL)
                                            ├─ datos/archivos/{lideres,e14}/<hex32>.<ext>  (fotos privadas)
                                            └─ respaldos: VACUUM INTO cada 24 h, conserva 30
```

- **Sin dependencias externas**: ni npm, ni frameworks. El Excel se genera y se lee a mano (ZIP + XML), las contraseñas con `crypto.scrypt`.
- **Despliegue**: Docker Compose (app + Caddy), volumen `./datos`.
- **Config** por variables de entorno (`server/config.js`).

## 2. Inventario de archivos

| Archivo | Responsabilidad |
|---|---|
| `server/index.js` | Servidor HTTP, tabla de rutas, autenticación por ruta (`publico`, `roles`, `testigo`, `permitirCambioPendiente`, `crudo`, `limite`), cabeceras de seguridad, CSRF, estáticos, `/salud`, admin inicial, apagado ordenado. |
| `server/config.js` | Variables de entorno con valores por defecto. |
| `server/db.js` | Esquema SQLite, migraciones v2 (municipios, puestos por municipio, testigos) y v3 (ficha de líder, rol testigo, candidatos, reportes E-14), `auditar()`, `tx()`, conversión de hora local. |
| `server/auth.js` | Hash scrypt, contraseña temporal, validación de contraseña, sesiones en BD (token SHA-256), login con bloqueo, limpieza horaria. |
| `server/alcance.js` | Reglas de visibilidad por rol (SQL dinámico). |
| `server/util.js` | Errores HTTP, JSON, cookies, IP real (X-Forwarded-For), limitador en memoria, validadores `texto`, `cedula`, `telefono`, `entero`. |
| `server/lugar.js` | Validación municipio + puesto (lista o texto libre) y fragmentos SQL. |
| `server/archivos.js` | Guardar/entregar/borrar fotos con validación de *magic bytes*. |
| `server/xlsx.js` | Generador de .xlsx (título, encabezado con estilo, panel congelado, autofiltro, anchos). |
| `server/hoja-leer.js` | Lector de .xlsx (primera hoja, sharedStrings, inlineStr) y CSV (detección de separador y codificación). |
| `server/respaldo.js` | Respaldo con `VACUUM INTO` + copia incremental de fotos + rotación. |
| `server/municipios.json` | 33 departamentos, 1.105 municipios de Colombia. |
| `server/routes/usuarios.js` | Sesión, cuenta, usuarios, carga masiva, fichas, fotos, export de líderes. |
| `server/routes/referidos.js` | Catálogos, municipios, verificación de cédula, CRUD de referidos, descarte/restauración, duplicados. |
| `server/routes/informes.js` | Resumen, 8 informes, exportación (uno o "completo"). |
| `server/routes/admin.js` | Listas (puestos, barrios, responsabilidades) y auditoría. |
| `server/routes/testigos.js` | Testigos, cobertura, acceso a la app, export. |
| `server/routes/diae.js` | Candidatos E-14, Mis mesas, reportes E-14, tablero Día E, export. |
| `server/routes/importar.js` | Plantilla Excel y carga masiva de referidos con vista previa. |
| `public/index.html` | Contenedor de la SPA (`#app`, `#avisos`). |
| `public/app.js` | Núcleo de UI: helper `h()`, modal, avisos, API, login, cambio de clave, menú por rol, vistas Registrar, Registros, Duplicados, Informes, Usuarios, Listas, Testigos, Auditoría, Mi cuenta. |
| `public/app-modulos.js` | Ficha de líder, importación Excel, botón Registraduría, candidatos, cola offline (IndexedDB), Mis mesas, formulario E-14, tablero Día E. |
| `public/estilos.css` | Diseño mobile first (variables CSS, tarjetas, filas, chips, KPIs, modal tipo *bottom sheet*). |
| `public/manifest.webmanifest`, `icono.svg`, `robots.txt` | PWA instalable, icono, no indexar. |
| `scripts/prueba.js` | Prueba de punta a punta: **105 verificaciones**. |
| `scripts/crear-admin.js`, `scripts/respaldo.js` | Utilidades de consola. |

## 3. Roles y alcance

| Rol | Prefijo de código | Ve / gestiona |
|---|---|---|
| `admin` | `A-###` | Todo. |
| `coordinador` | `C-###` | Sus registros y los de los líderes con `coordinador_id = él`. Testigos que **él registró**. |
| `lider` | `L-###` | Solo sus registros. No exporta, no ve duplicados ajenos ni fichas. |
| `testigo` | `T-###` | Solo "Mis mesas" y el reporte E-14. Se crea desde el módulo Testigos ("Dar acceso"). |

Funciones de alcance (`server/alcance.js`):

- `alcanceReferidos(u)`: admin `1=1`; coordinador `lider_id IN (yo ∪ mis líderes)`; líder `lider_id = yo`.
- `alcanceUsuarios(u)`: admin `1=1`; coordinador `id = yo OR coordinador_id = yo`; líder `id = yo`.
- Testigos y reportes E-14: admin todo; coordinador `testigos.registrado_por = yo`.
- **Excepción**: la **cobertura de mesas** muestra todos los testigos de la campaña también al coordinador (documentado en la UI).

## 4. Módulos funcionales

1. **Acceso**: login por *usuario* (insensible a mayúsculas), bloqueo por intentos, límite por IP, contraseña temporal obligatoria de cambiar, sesiones con vencimiento por inactividad (8 h) y absoluto (3 días).
2. **Registro de referenciados**: formulario con municipio de inscripción (departamento → municipio → puesto de la lista o escrito), mesa opcional, barrio/vereda, autorización Ley 1581, verificación de cédula al salir del campo, botón Registraduría.
3. **Registros**: listado paginado (50) con búsqueda y filtros; editar (y reasignar líder), descartar/restaurar, eliminar (admin).
4. **Duplicados**: cruces por cédula; resolución a favor de un líder (descarta los demás). El coordinador solo resuelve si todos los involucrados están en su alcance.
5. **Informes**: resumen (KPIs + gráfica 30 días) y 8 tablas; exportación a Excel por informe o libro completo.
6. **Importación desde Excel/CSV**: plantilla con 4 hojas, mapeo flexible de encabezados, vista previa (nuevos, duplicados, ya registrados, errores) y guardado.
7. **Usuarios**: alta individual, carga masiva por texto pegado, edición (rol, coordinador, activo, código), restablecer clave, cerrar sesiones. Para el coordinador: "Mis líderes".
8. **Ficha del líder**: datos personales tipo referido + foto (cámara frontal), estadísticas, aviso si su cédula está como referido; exportación de fichas.
9. **Listas**: puestos por municipio (con número de mesas), barrios/veredas, responsabilidades de testigo, candidatos del E-14 (con orden).
10. **Testigos electorales**: registro con mesas (`1, 2, 5-7`), avisos de mesas repetidas, cobertura por puesto, dar/restablecer acceso, retirar/reactivar, eliminar (admin), exportación.
11. **Día E**: testigo reporta E-14 (foto cámara trasera + votos por candidato, blanco, nulos, no marcados, sufragantes, urna), validación de cuadre, cola offline con reintento, corrección; tablero con avance por puesto, consolidado, alertas, detalle con foto, exportación; refresco cada 30 s.
12. **Auditoría**: listado paginado (100) con filtro por acción y usuario.
13. **Mi cuenta**: datos propios, cambiar contraseña, cerrar sesión.
14. **Sistema**: admin inicial, respaldos, `/salud`, cabeceras de seguridad, `robots.txt`.

## 5. Inventario de endpoints (57 rutas `/api` + `/salud`)

Leyenda de banderas: **P** público · **R** roles · **T** permitido a testigo · **C** permitido con cambio de clave pendiente · **X** respuesta binaria (archivo).

| # | Método | Ruta legado | Banderas | Origen |
|---|---|---|---|---|
| 1 | GET | `/api/app` | P | usuarios.js:45 |
| 2 | POST | `/api/login` | P | usuarios.js:47 |
| 3 | POST | `/api/logout` | C | usuarios.js:54 |
| 4 | GET | `/api/yo` | C | usuarios.js:62 |
| 5 | POST | `/api/cuenta/clave` | C | usuarios.js:69 |
| 6 | GET | `/api/usuarios` | R admin, coordinador | usuarios.js:84 |
| 7 | POST | `/api/usuarios` | R admin | usuarios.js:114 |
| 8 | POST | `/api/usuarios/importar` | R admin | usuarios.js:135 |
| 9 | PUT | `/api/usuarios/:id` | R admin | usuarios.js:180 |
| 10 | POST | `/api/usuarios/:id/restablecer-clave` | R admin, coordinador | usuarios.js:219 |
| 11 | POST | `/api/usuarios/:id/cerrar-sesiones` | R admin | usuarios.js:236 |
| 12 | GET | `/api/usuarios/:id/ficha` | R admin, coordinador | usuarios.js:249 |
| 13 | PUT | `/api/usuarios/:id/ficha` | R admin, coordinador | usuarios.js:253 |
| 14 | POST | `/api/usuarios/:id/foto` | R admin, coordinador · 4 MB | usuarios.js:280 |
| 15 | DELETE | `/api/usuarios/:id/foto` | R admin, coordinador | usuarios.js:291 |
| 16 | GET | `/api/usuarios/:id/foto` | R admin, coordinador · X | usuarios.js:301 |
| 17 | GET | `/api/exportar-lideres` | R admin, coordinador · X | usuarios.js:308 |
| 18 | GET | `/api/catalogos` | — | referidos.js:111 |
| 19 | GET | `/api/municipios` | — | referidos.js:142 |
| 20 | GET | `/api/referidos/verificar` | — · 120/min | referidos.js:153 |
| 21 | GET | `/api/referidos` | — | referidos.js:166 |
| 22 | POST | `/api/referidos` | — | referidos.js:178 |
| 23 | PUT | `/api/referidos/:id` | — | referidos.js:198 |
| 24 | POST | `/api/referidos/:id/descartar` | R admin, coordinador | referidos.js:224 |
| 25 | POST | `/api/referidos/:id/restaurar` | R admin, coordinador | referidos.js:237 |
| 26 | DELETE | `/api/referidos/:id` | R admin | referidos.js:249 |
| 27 | GET | `/api/duplicados` | R admin, coordinador | referidos.js:260 |
| 28 | POST | `/api/duplicados/resolver` | R admin, coordinador | referidos.js:265 |
| 29 | GET | `/api/informes/resumen` | — | informes.js:177 |
| 30 | GET | `/api/informes/:tipo` | — (según tipo) | informes.js:181 |
| 31 | GET | `/api/exportar/:tipo` | R admin, coordinador · X | informes.js:190 |
| 32 | GET | `/api/listas` | R admin | admin.js:10 |
| 33 | POST | `/api/listas` | R admin | admin.js:21 |
| 34 | PUT | `/api/listas/:id` | R admin | admin.js:42 |
| 35 | DELETE | `/api/listas/:id` | R admin | admin.js:61 |
| 36 | GET | `/api/auditoria` | R admin | admin.js:76 |
| 37 | GET | `/api/testigos` | R admin, coordinador | testigos.js:164 |
| 38 | GET | `/api/testigos/cobertura` | R admin, coordinador | testigos.js:168 |
| 39 | POST | `/api/testigos` | R admin, coordinador | testigos.js:172 |
| 40 | PUT | `/api/testigos/:id` | R admin, coordinador | testigos.js:183 |
| 41 | POST | `/api/testigos/:id/estado` | R admin, coordinador | testigos.js:196 |
| 42 | POST | `/api/testigos/:id/acceso` | R admin, coordinador | testigos.js:211 |
| 43 | DELETE | `/api/testigos/:id` | R admin | testigos.js:238 |
| 44 | GET | `/api/testigos/exportar` | R admin, coordinador · X | testigos.js:254 |
| 45 | GET | `/api/candidatos` | T (todos los roles) | diae.js:139 |
| 46 | POST | `/api/candidatos` | R admin | diae.js:146 |
| 47 | PUT | `/api/candidatos/:id` | R admin | diae.js:161 |
| 48 | DELETE | `/api/candidatos/:id` | R admin | diae.js:183 |
| 49 | GET | `/api/mis-mesas` | R testigo · T | diae.js:196 |
| 50 | GET | `/api/mis-mesas/:mesa` | R testigo · T | diae.js:211 |
| 51 | POST | `/api/reportes` | R testigo · T · 6 MB | diae.js:223 |
| 52 | GET | `/api/dia-e` | R admin, coordinador | diae.js:275 |
| 53 | GET | `/api/dia-e/reportes/:id` | R admin, coordinador | diae.js:279 |
| 54 | GET | `/api/dia-e/reportes/:id/foto` | R admin, coordinador · X | diae.js:289 |
| 55 | GET | `/api/dia-e/exportar` | R admin, coordinador · X | diae.js:299 |
| 56 | GET | `/api/referidos/plantilla` | — · X | importar.js:132 |
| 57 | POST | `/api/referidos/importar` | — · 9 MB | importar.js:164 |
| — | GET | `/salud` | P (texto `ok`) | index.js:113 |

Todas deben tener equivalente en Laravel (ver doc 05).

## 6. Pantallas (vistas de la SPA)

Menú por rol (`app.js:233`), en este orden:

| Vista (hash) | Admin | Coordinador | Líder | Testigo |
|---|---|---|---|---|
| `registrar` — Registrar | ✓ | ✓ | ✓ | |
| `registros` — Registros / **Mis registros** | ✓ | ✓ | ✓ (Mis registros) | |
| `duplicados` — Duplicados | ✓ | ✓ | | |
| `testigos` — Testigos | ✓ | ✓ | | |
| `diae` — Día E | ✓ | ✓ | | |
| `informes` — Informes / **Mi resumen** | ✓ | ✓ | ✓ (Mi resumen) | |
| `usuarios` — Usuarios / **Mis líderes** | ✓ (Usuarios) | ✓ (Mis líderes) | | |
| `listas` — Listas | ✓ | | | |
| `auditoria` — Auditoría | ✓ | | | |
| `mesas` — Mis mesas | | | | ✓ |
| `cuenta` — Mi cuenta | ✓ | ✓ | ✓ | ✓ |

- Vista por defecto: la primera del menú (`registrar`; para testigo `mesas`). Una vista no permitida redirige a la primera.
- Pantallas fuera del marco: **Login** y **Cambiar contraseña (obligatorio)**.
- Ventanas modales: editar referido, descartar, confirmar duplicado, resolver cruce, nuevo/editar usuario, carga masiva + credenciales, restablecer clave (muestra clave), ficha de líder, importar Excel, mesas del puesto, renombrar, eliminar, nuevo/editar testigo, dar acceso (muestra clave), ver E-14.
- El formulario E-14 reemplaza el contenido de "Mis mesas" (no es modal).

Detalle completo del comportamiento de cada pantalla en **doc 06**.

## 7. Particularidades y detalles finos que hay que conservar

1. **Normalización de cédula**: quita espacios, puntos, comas y guiones; exige 3–11 dígitos; quita ceros a la izquierda (`util.js:98`).
2. **Normalización de teléfono**: quita espacios, `()`, `.`, `+`, `-`; quita prefijo `57` si quedan 10 dígitos; exige 7–10 dígitos (`util.js:105`).
3. **Texto**: colapsa espacios internos y recorta; mínimos/máximos por campo (`util.js:87`).
4. **Login** compara el usuario sin distinguir mayúsculas (`COLLATE NOCASE`); `l-002` entra como `L-002`.
5. **Usuario inexistente**: se ejecuta una verificación de hash de relleno para igualar tiempos (anti enumeración).
6. **Bloqueo**: al 5.º fallo se bloquea 15 min y el contador vuelve a 0.
7. **Sesión**: `ultima_actividad` solo se actualiza si pasó más de 1 minuto.
8. **Cambio de clave**: cierra todas las demás sesiones del usuario, conserva la actual.
9. **Duplicado**: el líder recibe un mensaje que **no** revela quién tiene la persona; el campo `otros` se elimina de la respuesta para líderes.
10. **Edición** de un registro descartado está prohibida hasta restaurarlo.
11. **Restaurar** puede fallar si el mismo líder ya tiene otra fila activa con esa cédula (índice único parcial).
12. **Informes** siempre fuerzan `estado = activo` e ignoran la búsqueda `q`.
13. **"Personas"** en informes = cédulas distintas; **"Registros"** = filas.
14. Informe **Por líder**: incluye administradores solo si tienen registros.
15. **Export** "completo" incluye la hoja "Por coordinador" solo para admin.
16. **Listas**: eliminar se bloquea si hay *cualquier* referido o testigo (activo o no) que la use; el conteo `usos` solo cuenta activos.
17. **Puestos**: un puesto pertenece a un municipio; si el municipio tiene puestos activos, el puesto es obligatorio de la lista; si no, se escribe (3–120 caracteres).
18. **Mesas de testigo**: `"1, 2, 5-7"` → `[1,2,5,6,7]`; rango máximo 60; total máximo 60; no puede superar las mesas del puesto si están definidas. Se guardan como texto `"1, 2, 5, 6, 7"`.
19. **Reporte E-14 idempotente** por `cliente_id` (reintentos de la cola offline no duplican).
20. **Consolidado Día E** suma solo la versión más reciente por (puesto, mesa) entre todos los testigos (`principal`).
21. **Porcentaje** de cada candidato sobre votos válidos = candidatos + blanco, 1 decimal.
22. **Fotos**: el cliente reduce la imagen antes de subirla (ficha 720 px/0,82; E-14 1800 px/0,8 JPEG). El servidor verifica *magic bytes* y guarda con nombre aleatorio de 32 hex.
23. **Avisos (toasts)**: máximo 2 visibles; 3,5 s (6 s si es error).
24. **CSV de credenciales** en carga masiva: BOM UTF-8, separador `;`, protección contra inyección de fórmulas (prefijo `'` si empieza con `= + - @`).
25. **Excel generado**: fila 1 título (negrita 14), fila 3 encabezado (blanco negrita sobre `#1F4E79`), panel congelado bajo el encabezado, autofiltro, anchos por columna, números como celdas numéricas, nombre de hoja ≤ 31 caracteres sin `\ / ? * [ ] :`.
26. **Hora local** = UTC − 5 (`DESFASE_HORAS`), formato `AAAA-MM-DD HH:MM:SS` en la API; la UI corta `HH:MM` con `slice(11,16)`.

## 8. Defectos y huecos detectados en el legado (a resolver como MEJORA)

| ID | Hallazgo | Propuesta |
|---|---|---|
| H-1 | La auditoría no tiene etiqueta legible para `ficha_actualizada`, `foto_lider`, `foto_lider_eliminada`, `importacion`, `acceso_testigo_creado`, `candidatos_agregados`, `candidato_editado`, `candidato_eliminado`, `e14_reportado`, `e14_corregido`, `admin_restablecido_consola`, `admin_creado_consola`. | Completar el diccionario de etiquetas (MEJORA-01). |
| H-2 | Sin *service worker*: si el testigo recarga la página sin señal, la app no abre (el README lo advierte). | PWA con caché del *shell* (MEJORA-02). |
| H-3 | Las fotos se envían en base64 dentro de JSON (+33 % de peso). | `multipart/form-data` con `Blob` (MEJORA-03); se conserva la reducción en el cliente. |
| H-4 | El limitador de intentos es en memoria (se pierde al reiniciar). | `RateLimiter` de Laravel sobre Redis (MEJORA-04). |
| H-5 | Respaldos solo locales; el README pide copiarlos fuera a mano. | `spatie/laravel-backup` directo a DigitalOcean Spaces (MEJORA-05). |
| H-6 | `GET /api/usuarios` acepta `rol=testigo` pero siempre excluye testigos. | Mantener comportamiento (testigos solo en su módulo). Documentado, sin cambio. |
| H-7 | El cambio de código de un usuario no cambia su `usuario` de ingreso (nota en UI). | Mantener. Documentado. |
