# 01 · Descripción del sistema anterior (informativo)

> **Documento informativo, sin valor normativo.** Describe el sistema anterior (Node.js + SQLite) para dar contexto. Las reglas que se implementan están en `doc/02-especificacion-funcional.md`; si hay diferencia, **manda doc 02**. El sistema anterior no está en el repositorio. Este es el único documento (junto con `doc/10`) donde se nombra.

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
11. **Día E**: testigo reporta E-14 (foto cámara trasera + votos por candidato, blanco, nulos, no marcados, sufragantes, urna), validación de cuadre, cola offline con reintento, corrección; tablero con avance por puesto, consolidado, alertas, detalle con foto, exportación; refresco cada 30 s.
12. **Auditoría**: listado paginado (100) con filtro por acción y usuario.
13. **Mi cuenta**: datos propios, cambiar contraseña, cerrar sesión.
14. **Sistema**: admin inicial, respaldos, salud (`/up`), cabeceras de seguridad, `robots.txt`.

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
| Consultar la auditoría | ✓ | | | | RF-AUD |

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
| `usuarios` — Usuarios / **Mis líderes** | ✓ (Usuarios) | ✓ (Mis líderes) | | |
| `listas` — Listas | ✓ | | | |
| `auditoria` — Auditoría | ✓ | | | |
| `mesas` — Mis mesas | | | | ✓ |
| `cuenta` — Mi cuenta | ✓ | ✓ | ✓ | ✓ |

- Vista por defecto: la primera del menú (`registrar`; para testigo `mesas`).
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
| Las fotos se reducen en el cliente (ficha 720 px, E-14 1800 px) y se validan por contenido | doc 02, RF-FIC-04 y RF-DIA-04 |
| CSV de credenciales: BOM, `;`, protección contra fórmulas | doc 02, RF-USU-04 |
| Formato de los Excel generados | doc 02, RF-INF-05 |
| Hora local = UTC − 5 | doc 02, RN-10 |

## 8. Defectos y huecos detectados en el sistema anterior

| ID | Hallazgo | Destino |
|---|---|---|
| H-1 | La auditoría no tiene etiqueta legible para varias acciones nuevas. | **MEJORA-01**: completar el diccionario de etiquetas (doc 02, RF-AUD-02). |
| H-2 | Sin *service worker*: si el testigo recarga la página sin señal, la app no abre. | **MEJORA-02**: PWA con caché del *shell*. |
| H-3 | Las fotos se enviaban en base64 dentro de JSON (+33 % de peso). | Ya no es una mejora de la spec: Laravel recibe archivos con `multipart/form-data` de forma estándar; se conserva la reducción en el cliente. |
| H-4 | El limitador de intentos era en memoria (se perdía al reiniciar). | Ya no es una mejora de la spec: se usa el `RateLimiter` estándar de Laravel sobre Redis. |
| H-5 | Respaldos solo locales. | **MEJORA-05**: `spatie/laravel-backup` directo a DigitalOcean Spaces. |
| H-6 | El listado de usuarios aceptaba `rol=testigo` pero siempre excluía testigos. | Se mantiene (testigos solo en su módulo). |
| H-7 | El cambio de código de un usuario no cambia su `usuario` de ingreso. | Se mantiene. |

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
