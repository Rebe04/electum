# 01 · Descripción del sistema anterior (informativo)

> **Documento informativo, sin valor normativo.** Describe el sistema anterior (Node.js + SQLite) para dar contexto. **Versión de referencia: ELECTUM DATA 2.0.0** (octubre de 2026; antes se llamaba "Referenciados", versión 1.x). La 2.0.0 agregó la marca ELECTUM DATA, el mapa de la campaña, las consultas de intención de voto con el rol encuestador, la foto del E-14 desde la galería y la app sin señal (*service worker*). Las reglas que se implementan están en `doc/02-especificacion-funcional.md`; si hay diferencia, **manda doc 02**. El sistema anterior no está en el repositorio. Este es el único documento (junto con `doc/10`) donde se nombra.

## 1. Arquitectura del sistema anterior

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

Movido al anexo "Histórico", al final de este documento.

## 3. Roles y alcance

| Rol | Prefijo de código | Ve / gestiona |
|---|---|---|
| `admin` | `A-###` | Todo. |
| `coordinador` | `C-###` | Sus registros y los de los líderes con `coordinador_id = él`. Testigos que **él registró**. |
| `lider` | `L-###` | Solo sus registros. No exporta, no ve duplicados ajenos ni fichas. |
| `testigo` | `T-###` | Solo "Mis mesas" y el reporte E-14. Se crea desde el módulo Testigos ("Dar acceso"). |
| `encuestador` | `E-###` | Solo "Mis barrios": hace consultas anónimas en los barrios asignados y ve su propio avance. Lo crea el admin en Usuarios; no tiene coordinador. |

Alcance (reglas completas en doc 02, RN-02 a RN-04):

- Referidos: el admin ve todos; el coordinador los de sí mismo y de sus líderes; el líder solo los suyos.
- Usuarios: el admin todos; el coordinador a sí mismo y a sus líderes; el líder solo a sí mismo.
- Testigos y reportes E-14: el admin todos; el coordinador los testigos que él registró.
- **Excepción**: la **cobertura de mesas** muestra todos los testigos de la campaña también al coordinador.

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
11. **Día E**: testigo reporta E-14 (foto con la cámara trasera o desde la galería, reducida a 2.000 px y ≤ 1,5 MB + votos por candidato, blanco, nulos, no marcados, sufragantes, urna), validación de cuadre, cola offline con reintento, corrección; tablero con avance por puesto, consolidado, alertas, detalle con foto, exportación; refresco cada 30 s.
12. **Auditoría**: listado paginado (100) con filtro por acción y usuario.
13. **Mi cuenta**: datos propios, cambiar contraseña, cerrar sesión.
14. **Sistema**: admin inicial, respaldos, salud, cabeceras de seguridad, `robots.txt`, *service worker* para abrir la app sin señal (2.0.0).
15. **Mapa de la campaña** (2.0.0): el Meta por municipios (DANE), San Martín por 28 veredas y el casco urbano por 45 barrios sobre el plano oficial, coloreados por referidos; filtros por coordinador y líder; carga de los barrios y veredas oficiales en Listas.
16. **Consultas de intención de voto** (2.0.0, uso interno, Ley 2494 de 2025): 5 preguntas fijas, barrios y metas por encuestador, captura anónima en la calle con cola sin señal, trabajo de campo, alertas de calidad, anulación, resultados con margen de error y voto blando, mapa de resultados y Excel marcado "USO INTERNO".

## 5. Inventario de capacidades por rol

Qué puede hacer cada rol. La forma de cada una (página Inertia, acción o JSON) la decide doc 05; la regla completa está en doc 02 (RF indicado).

| Capacidad | Admin | Coordinador | Líder | Testigo | RF |
|---|---|---|---|---|---|
| Ingresar, salir, cambiar su contraseña, ver "Mi cuenta" | ✓ | ✓ | ✓ | ✓ | RF-AUT, RF-CTA |
| Registrar un referido (a su nombre) y verificar la cédula al escribirla | ✓ | ✓ | ✓ | | RF-REF-03, RF-REF-04 |
| Listar y editar referidos | todos | de su alcance | solo los suyos | | RF-REF-05, RF-REF-06 |
| Descartar y restaurar referidos | ✓ | ✓ (alcance) | | | RF-REF-07, RF-REF-08 |
| Eliminar definitivamente un referido | ✓ | | | | RF-REF-09 |
| Ver y resolver cruces de duplicados | ✓ | ✓ (si todos están en su alcance) | | | RF-DUP |
| Importar referidos desde Excel/CSV y bajar la plantilla | ✓ | ✓ | ✓ | | RF-IMP |
| Ver el resumen y los informes | ✓ | ✓ | ✓ (los suyos, sin duplicados ni por líder) | | RF-INF-01 a RF-INF-03 |
| Exportar informes a Excel | ✓ | ✓ | | | RF-INF-04, RF-INF-05 |
| Crear, editar usuarios; carga masiva; cerrar sesiones de un usuario | ✓ | | | | RF-USU-03 a RF-USU-05, RF-USU-07 |
| Listar usuarios ("Mis líderes" para el coordinador) | ✓ | ✓ | | | RF-USU-02 |
| Restablecer la contraseña de otro usuario | ✓ | ✓ (solo sus líderes) | | | RF-USU-06 |
| Fichas de líderes: ver, guardar, foto, exportar | ✓ | ✓ (sus líderes) | | | RF-FIC |
| Administrar listas (puestos, barrios, responsabilidades) y candidatos del E-14 | ✓ | | | | RF-LIS |
| Ver los candidatos activos | ✓ | ✓ | ✓ | ✓ | RF-LIS-06 |
| Testigos: registrar, editar, retirar, dar acceso, exportar | ✓ (todos) | ✓ (los que registró) | | | RF-TES |
| Eliminar un testigo | ✓ | | | | RF-TES-07 |
| Ver la cobertura de mesas | ✓ (todos) | ✓ (todos) | | | RF-TES-08 |
| Tablero del Día E, detalle y foto del E-14, exportación | ✓ | ✓ (sus testigos) | | | RF-DIA-07 a RF-DIA-09 |
| Ver "Mis mesas" y reportar el E-14 (con o sin señal) | | | | ✓ | RF-DIA-01 a RF-DIA-05 |
| Ver el mapa de la campaña | ✓ | ✓ (su equipo) | | | RF-MAP |
| Cargar los barrios y veredas oficiales | ✓ | | | | RF-LIS-07 |
| Consultas: crear, asignar barrios y metas, trabajo de campo, anular, resultados, mapa, Excel | ✓ | | | | RF-CON-01 a RF-CON-10 |
| Consultar la auditoría | ✓ | | | | RF-AUD |
| **Encuestador**: ver "Mis barrios" y registrar consultas anónimas (con o sin señal) en sus barrios asignados | | | | | RF-CON-11, RF-CON-12 |

Todas las **capacidades** deben existir en Laravel; la forma de cada una la decide doc 05.

## 6. Pantallas (vistas de la SPA)

Menú por rol, en este orden:

| Vista | Admin | Coordinador | Líder | Testigo |
|---|---|---|---|---|
| `registrar` — Registrar | ✓ | ✓ | ✓ | |
| `registros` — Registros / **Mis registros** | ✓ | ✓ | ✓ (Mis registros) | |
| `duplicados` — Duplicados | ✓ | ✓ | | |
| `testigos` — Testigos | ✓ | ✓ | | |
| `diae` — Día E | ✓ | ✓ | | |
| `informes` — Informes / **Mi resumen** | ✓ | ✓ | ✓ (Mi resumen) | |
| `mapa` — Mapa | ✓ | ✓ | | |
| `consultas` — Consultas | ✓ | | | |
| `usuarios` — Usuarios / **Mis líderes** | ✓ (Usuarios) | ✓ (Mis líderes) | | |
| `listas` — Listas | ✓ | | | |
| `auditoria` — Auditoría | ✓ | | | |
| `mesas` — Mis mesas | | | | ✓ |
| `cuenta` — Mi cuenta | ✓ | ✓ | ✓ | ✓ |

- Vista por defecto: la primera del menú (`registrar`; para testigo `mesas`; para el encuestador `encuesta` — "Mis barrios", con "Mi cuenta" como única otra opción).
- Pantallas fuera del marco: **Login** y **Cambiar contraseña (obligatorio)**.
- Ventanas modales: editar referido, descartar, confirmar duplicado, resolver cruce, nuevo/editar usuario, carga masiva + credenciales, restablecer clave (muestra clave), ficha de líder, importar Excel, mesas del puesto, renombrar, eliminar, nuevo/editar testigo, dar acceso (muestra clave), ver E-14.
- El formulario E-14 reemplaza el contenido de "Mis mesas" (no es modal).

Detalle completo del comportamiento de cada pantalla en **doc 06**.

## 7. Reglas finas del sistema anterior

Las reglas están redactadas en doc 02; esta tabla solo indica dónde buscarlas.

| Regla | Dónde |
|---|---|
| Normalización de cédula, teléfono y texto | doc 02, RN-06 a RN-08 |
| El ingreso no distingue mayúsculas; no revela si el usuario existe; bloqueo tras 5 fallos | doc 02, RF-AUT-01 |
| El cambio de clave cierra las demás sesiones | doc 02, RF-AUT-05 |
| El duplicado no revela quién tiene a la persona; el líder no ve `otros` | doc 02, RN-15, RF-REF-03 y RF-REF-05 |
| Un registro descartado no se edita hasta restaurarlo; restaurar puede chocar con otro activo | doc 02, RF-REF-06 y RF-REF-08 |
| Los informes fuerzan `estado = activo` e ignoran la búsqueda; "Personas" = cédulas distintas, "Registros" = filas; "Por líder" incluye admins solo si tienen registros; el libro completo trae "Por coordinador" solo para admin | doc 02, RF-INF-01 a RF-INF-04 |
| Eliminar un elemento de lista se bloquea si lo usa cualquier referido o testigo; `usos` cuenta solo activos | doc 02, RF-LIS-01 y RF-LIS-04 |
| El puesto es de la lista si el municipio tiene puestos activos; si no, texto libre (3–120) | doc 02, RF-REF-02 |
| Mesas de testigo: `"1, 2, 5-7"` equivale a la lista `[1,2,5,6,7]`; máximo 60; no superan las del puesto | doc 02, RF-TES-02 |
| El reporte E-14 es idempotente por `cliente_id` | doc 02, RF-DIA-04 |
| El consolidado del Día E suma solo el reporte más reciente por (puesto, mesa); el porcentaje se calcula sobre candidatos + blanco, con 1 decimal | doc 02, RF-DIA-07 |
| Las fotos se reducen en el cliente (ficha 720 px; E-14 2.000 px, JPEG 0,8 → 0,7 → 0,6 hasta ≤ 1,5 MB, sin metadatos) y se validan por contenido | doc 02, RF-FIC-04 y RF-DIA-04 |
| CSV de credenciales: BOM, `;`, protección contra fórmulas | doc 02, RF-USU-04 |
| Formato de los Excel generados | doc 02, RF-INF-05 |
| Hora local = UTC − 5 | doc 02, RN-10 |

## 8. Defectos y huecos detectados en el sistema anterior

| ID | Hallazgo | Destino |
|---|---|---|
| H-1 | La auditoría no tiene etiqueta legible para varias acciones nuevas. | **MEJORA-01**: completar el diccionario de etiquetas (doc 02, RF-AUD-02). |
| H-2 | Sin *service worker*: si el testigo recarga la página sin señal, la app no abre. | Resuelto en 2.0.0; requisito RF-SIS-08. |
| H-3 | Las fotos se enviaban en base64 dentro de JSON (+33 % de peso). | Ya no es una mejora de la spec: Laravel recibe archivos con `multipart/form-data` de forma estándar; se conserva la reducción en el cliente. |
| H-4 | El limitador de intentos era en memoria (se perdía al reiniciar). | Ya no es una mejora de la spec: se usa el `RateLimiter` estándar de Laravel sobre Redis. |
| H-5 | Respaldos solo locales. | **MEJORA-05**: `spatie/laravel-backup` directo a DigitalOcean Spaces. |
| H-6 | El listado de usuarios aceptaba `rol=testigo` pero siempre excluía testigos. | Se mantiene (testigos solo en su módulo). |
| H-7 | El cambio de código de un usuario no cambia su `usuario` de ingreso. | Se mantiene. |
| H-8 | Consultas: una respuesta anulada desaparece de la revisión y no se puede restaurar desde la pantalla. | doc 02 RF-CON-06: tabla "Respuestas anuladas" con Restaurar (D-1). |
| H-9 | Consultas: si la sesión venció al guardar, la respuesta se pierde. | doc 02 RF-CON-12: queda en la cola hasta volver a ingresar (D-2). |
| H-10 | Consultas: el servidor acepta "No sabe / No responde" como segunda opción y la pantalla no la ofrece. | doc 02 RF-CON-01: el servidor acepta lo mismo que la pantalla (D-3). |
| H-11 | Consultas: la marca se escribe distinto en pantalla ("·") y en el Excel ("—"). | doc 02 RF-CON: un solo texto, "USO INTERNO — NO PUBLICAR" (D-4). |
| H-12 | Mapa: la documentación promete zoom con los dedos y no está implementado. | doc 02 RF-MAP-03: se implementa (D-5). |
| H-13 | Mapa: el Meta y San Martín están fijos en el código; otro municipio no se cargaría. | doc 02 RF-MAP-04 y doc 04 §7: formato de mapas; todo depende del municipio predeterminado (D-6). |
| H-14 | No hay una pantalla de inicio con el estado de la campaña: el administrador y el coordinador entran a Registrar y las cifras están repartidas entre Informes, Duplicados y Testigos. | **MEJORA-07**: Inicio (tablero) por rol (doc 02 RF-INF-06), pedido por el dueño el 2026-10-17. |
| H-14 | Mapa: "líderes" de una zona puede contar dos veces al mismo líder; los barrios se igualan por nombre y no hay navegación por teclado. | doc 02 RF-MAP-02: líderes distintos por zona, con la coincidencia en el servidor (D-7); RF-MAP-03. |
| H-15 | Consultas: "ver resultados" se audita en cada recarga sin registrar los filtros. | doc 02 RF-CON-08: cada consulta de resultados con sus filtros (D-8). |
| H-17 | El límite de 30 ingresos cada 15 minutos por IP cuenta también los ingresos correctos: el Día E, con muchos testigos detrás de la misma IP del operador móvil, bloquearía la conexión. | **MEJORA-08**: por IP solo cuentan los intentos fallidos (doc 02 RF-AUT-01), decidido por el dueño el 2026-10-17. |
| H-16 | Barrios oficiales: se comparaban con mayúsculas y tildes exactas, lo que dejaba duplicados cercanos. | doc 02 RF-LIS-07: sin distinguir mayúsculas, como el resto del catálogo. |
| H-18 | Los barrios son una sola lista para toda la campaña: al registrar se ofrecen los mismos barrios para cualquier municipio. | **MEJORA-09**: barrios por municipio y, si el municipio no tiene, escritos a mano (doc 02 RF-REF-02, RF-LIS-01), pedido por el dueño el 2026-10-19 tras las pruebas con su socio. |
| H-19 | Un líder se crea solo con nombre y teléfono opcional; la ficha (cédula, lugar, mesa, barrio) se llena aparte y puede quedar vacía. | **MEJORA-10**: el líder y el coordinador se crean con su ficha completa, la mesa es obligatoria y los incompletos se marcan "Ficha pendiente" (doc 02 RF-USU-02, RF-USU-03, RF-FIC-03), pedido por el dueño el 2026-10-19. |
| H-20 | Nada avisa si el teléfono de una persona ya está registrado con otra. | **MEJORA-11**: aviso en vivo al registrar y marca "Teléfono repetido" para la coordinación (doc 02 RF-REF-12), pedido por el dueño el 2026-10-19. |
| H-21 | Los puestos se cargan pegando nombres por municipio y las mesas se escriben una por una. | **MEJORA-12**: cargar puestos con su número de mesas desde Excel, varios municipios a la vez, con revisión previa (doc 02 RF-LIS-08), pedido por el dueño el 2026-10-19. |

---

## Anexo · Histórico: archivos del sistema anterior

Sin valor normativo; el lector no dispone de estos archivos. Se conserva solo como referencia de lo que hacía cada pieza.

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
