# 02 · Especificación funcional

Fuente de verdad: este documento. El sistema anterior (Node y SQLite; versión de referencia: **ELECTUM DATA 2.0.0**) solo dio origen a estas reglas; no es norma y no está en el repositorio. Los textos entre comillas son **texto sugerido** (contenido y tono): se redactan en español, tono "usted", en `lang/es/*.php`; los mensajes de validación salen de `lang/es/validation.php` con los nombres de campo de `attributes`. Los códigos HTTP que aparezcan son orientativos: la forma de responder la fija doc 03 §8 (estándar Laravel/Inertia). "Sup." = supervisor = admin o coordinador.

---

## 0. Reglas de negocio transversales (RN)

| ID | Regla |
|---|---|
| RN-01 | **Una instalación por campaña.** No hay multi-tenencia; cada despliegue tiene su BD, dominio y admin. |
| RN-02 | **Alcance de referidos**: admin todo; coordinador registros cuyo `lider_id` ∈ {él} ∪ {usuarios con `coordinador_id` = él}; líder solo `lider_id` = él. |
| RN-03 | **Alcance de usuarios**: admin todos; coordinador él y sus líderes; líder solo él. Testigos y encuestadores no están en el alcance de ningún coordinador. |
| RN-04 | **Alcance de testigos y reportes E-14**: admin todos; coordinador los testigos con `registrado_por` = él. Cobertura de mesas: sin alcance (todos). |
| RN-05 | Un recurso fuera del alcance del usuario se trata como **inexistente** (no encontrado), para no revelar que existe. Una acción no permitida para el rol se rechaza (sin permiso). Se muestran las páginas de error estándar (doc 03 §8). |
| RN-06 | **Cédula** normalizada: se eliminan espacios, puntos, comas y guiones; es obligatoria; solo dígitos, entre 3 y 11; se quitan los ceros a la izquierda. |
| RN-07 | **Teléfono** normalizado: se eliminan espacios, paréntesis, puntos, `+` y guiones; si quedan 12 dígitos que empiezan por `57`, se quita el `57`; obligatorio cuando aplique; entre 7 y 10 dígitos. |
| RN-08 | **Texto** normalizado: los espacios consecutivos se vuelven uno y se recortan los extremos. Cada campo de texto declara si es obligatorio y su largo mínimo y máximo. |
| RN-09 | **Entero** de formulario: obligatorio cuando aplique y debe ser un entero positivo. |
| RN-10 | **Hora**: se guarda en UTC; se muestra en `America/Bogota` con formato `AAAA-MM-DD HH:MM:SS`. "Hoy" y agrupaciones por día usan la fecha local. |
| RN-11 | **Auditoría** de toda acción relevante (ver §11). Detalle máximo 2000 caracteres. IP real del cliente (detrás del proxy). |
| RN-12 | **Autorización de datos** (`AUTORIZACION_DATOS=1`, por defecto): obligatoria al registrar referidos, al importar y al guardar la ficha de un líder. |
| RN-13 | **Municipio predeterminado** (`MUNICIPIO_PREDETERMINADO`, formato `Departamento/Municipio`, por defecto `Meta/San Martín`). Si el municipio configurado no existe, `campana:verificar` falla con un mensaje claro que indica el formato esperado (por ejemplo `Meta/San Martín`). |
| RN-14 | **Nada con registros asociados se borra**: listas, candidatos y testigos con uso se desactivan/retiran. Los referidos descartados no se borran (solo el admin elimina definitivamente). |
| RN-15 | Los **líderes** nunca ven: con quién está un duplicado, cuántos otros lo tienen, fichas, exportaciones, testigos, Día E, mapa, consultas ni el almacén (solo sus propios insumos, RF-ALM-09). |
| RN-16 | Los **testigos** solo acceden a: Mis mesas, detalle de su mesa, enviar reporte, candidatos activos, Mi cuenta (cambio de clave) y salir. |
| RN-18 | Los **encuestadores** solo acceden a: Mis barrios (sus consultas abiertas y su propio avance), registrar una respuesta, Mi cuenta (cambio de clave) y salir. No ven resultados, referidos, catálogos ni nada más. |
| RN-19 | **Consultas internas (incluida la intención de voto): uso interno** (Ley 2494 de 2025). Los resultados solo los ven el administrador y el candidato (RN-23, decisión del dueño del 2026-10-20); nunca se publican. La marca "USO INTERNO — NO PUBLICAR" aparece en las pantallas de resultados, en cada hoja y en el nombre de cada Excel; cada descarga queda en la auditoría. Las respuestas son **anónimas por diseño**: no existe ningún campo para nombre, cédula, teléfono, dirección ni ubicación de quien responde, y por eso las preguntas solo admiten opciones, nunca texto libre (2026-11-06). |
| RN-20 | **Usuario de soporte** (MEJORA-06). Hay como máximo **uno** por instalación: un administrador con la marca `soporte` (código `SOPORTE`, usuario `soporte`), que usa el equipo técnico para arreglar lo que haga falta. Se crea y se restablece **solo por consola** (RF-AUT-10), nunca desde la pantalla. Está **oculto**: no aparece en Usuarios ni en los selectores, y una acción de otro usuario sobre él se trata como inexistente (no encontrado); sus acciones sí quedan en la auditoría con su código. **Nunca tiene personas a su nombre**: registra o reasigna siempre a un líder (RF-REF-03, RF-REF-06), así que no aparece en informes ni exportaciones. Está **por encima de los administradores**: es el único que edita, degrada o restablece la clave de un administrador. Un administrador puede crear otro y, desde el 2026-10-20, activarlo, desactivarlo y cerrarle las sesiones (RF-USU-07, RF-USU-09), pero no modificar sus datos. **Se salta las reglas de negocio de lo editable**; cada RF dice cuáles con una línea "Soporte:". No se salta: las leyes de datos y de consultas (RN-12, RN-19), la integridad de la base de datos (unicidad, claves foráneas) ni las reglas sobre sí mismo (no se quita el rol de administrador ni se desactiva: la marca solo existe en un administrador activo). |
| RN-21 | Los **almacenistas** (decisión del dueño, 2026-10-20) solo acceden a: Almacén (existencias, entradas, entregas, devoluciones, movimientos y su Excel; RF-ALM), Ayuda, Mi cuenta (cambio de clave) y salir. No ven referidos, usuarios, informes, mapa de la campaña ni nada más; buscan personas **solo por cédula exacta**, una a la vez (RF-ALM-05). |
| RN-22 | Los **coordinadores de agenda** (decisión del dueño, 2026-10-20) solo acceden a: Agenda (calendario, crear, editar, reprogramar, cerrar y cancelar eventos; RF-AGE), Ayuda, Mi cuenta (cambio de clave, correo y recordatorios) y salir. No ven referidos, usuarios, informes ni el informe de la agenda. La agenda **no la ven** coordinadores ni líderes (ni quién tiene reuniones). |
| RN-23 | El **candidato** (decisión del dueño, 2026-10-20) tiene una cuenta de **solo consulta**, de bajo riesgo: ve la información de la campaña completa, como el administrador (sin alcance), en Inicio, Registros, Informes, Día E, Mapa, Consultas (Resultados y Mapa), Almacén (existencias, movimientos y mapa de entregas) y Agenda (con su informe), más Ayuda y Mi cuenta; descarga los Excel de esas pantallas (cada descarga queda en la auditoría). **No modifica nada**: no registra, edita, descarta, importa, anula, programa ni configura; cualquier envío que cambie datos responde sin permiso (403), salvo salir, cambiar su contraseña y su correo y recordatorios (RF-CTA-02). Desde el 2026-10-21 (decisión del dueño) también ve **Usuarios** en solo consulta: la lista como el administrador y la **ficha** de líderes y coordinadores (datos, foto y cifras) sin poder cambiarla, y descarga el Excel de fichas (RF-CAN-02). No ve Registrar, Duplicados, Testigos, Listas ni Auditoría. |
| RN-17 | Los errores inesperados muestran la página de error estándar (Inertia) sin detalles internos en producción y se registran en el log del servidor. |

---

## 1. Autenticación y sesión (AUT)

### RF-AUT-01 · Iniciar sesión
- Entrada: `usuario` y `password` (nombres de campo de Laravel). El usuario se recorta y se compara **sin distinguir mayúsculas** (`Admin` y `admin` son la misma cuenta); la contraseña nunca se recorta. Solo entran usuarios **activos**.
- Límite por conexión: 30 intentos **fallidos** cada 15 minutos por IP; un ingreso correcto no cuenta (**MEJORA-08**: el Día E muchos testigos entran desde la misma IP del operador móvil). Lo aplica el middleware de ruta `throttle:login-ip`; al superarlo se vuelve al formulario con un error bajo el campo usuario (texto sugerido: "Demasiados intentos desde esta conexión. Espere 15 minutos.").
- No se revela si el usuario existe: un usuario inexistente, un usuario inactivo y una clave errada muestran **el mismo mensaje** (texto sugerido: "Usuario o contraseña incorrectos.") y sin diferencia apreciable de tiempo de respuesta.
- Bloqueo de cuenta: 5 intentos fallidos seguidos sobre la misma cuenta la bloquean durante 15 minutos; mientras dure, **ni la clave correcta entra**. El contador por cuenta lo lleva el limitador de Laravel (`RateLimiter`) dentro de `LoginRequest`, con la clave del usuario en minúsculas; no hay columnas de bloqueo en la tabla de usuarios. El mensaje indica cuántos minutos faltan ("1 minuto" o "N minutos", redondeado hacia arriba; nunca 0).
- Auditoría: se registran `login_fallido` (si la cuenta existe, también inactiva, con el id de esa cuenta, igual que `cuenta_bloqueada`; si no existe, con usuario nulo y como detalle el texto del usuario intentado, máximo 60 caracteres), `cuenta_bloqueada` (**una sola vez por bloqueo**: los intentos posteriores mientras dura no la repiten), `inicio_sesion` y `cierre_sesion`. El cambio de contraseña registra `cambio_clave` (RF-AUT-05). La auditoría se hace por eventos (doc 03 ADR-10).
- Éxito: se limpian los contadores de la cuenta, se actualiza `ultimo_acceso`, se regenera la sesión y se guarda la hora de ingreso (para el máximo de 3 días de RF-AUT-02). Si la cuenta tiene `cambiar_clave`, se lleva a la pantalla de cambio (RF-AUT-04).
- Criterios: ingreso con mayúsculas y minúsculas mezcladas; usuario inexistente igual a clave errada; cuenta bloqueada rechaza la clave correcta; sexto intento no audita de nuevo; límite de 30 por IP; usuario inactivo no entra; 40 ingresos correctos seguidos desde la misma IP no la bloquean (MEJORA-08).

### RF-AUT-02 · Sesión
- Cookie `HttpOnly`, `SameSite=Strict`, `Secure` en producción. Driver de sesión `database`.
- Vence por **inactividad** de 8 horas (`SESSION_LIFETIME=480`, minutos) y por **duración máxima** de 3 días desde el ingreso (`SESION_DIAS_MAXIMO`).
- La sesión deja de ser válida en cuanto el usuario queda inactivo (se verifica en cada petición) o cuando su contraseña se cambia desde otro dispositivo.
- Solo el cierre por la duración máxima (o por una sesión sin hora de ingreso) audita `cierre_sesion`; el de una cuenta desactivada o una contraseña cambiada en otro dispositivo no lo audita.
- La sesión y el cambio de contraseña pendiente se revisan antes de buscar el registro de la URL: con la sesión vencida o la contraseña temporal, un registro inexistente no responde "No encontrado".
- Sin sesión válida se vuelve al ingreso. Si la persona tenía la aplicación abierta (visita Inertia), se le avisa (texto sugerido: "Su sesión terminó. Ingrese de nuevo.") y se limpia el historial del navegador; en una visita normal se vuelve al ingreso sin aviso.
- Limpieza periódica de sesiones vencidas.

### RF-AUT-03 · Cerrar sesión
- Cierra la sesión actual y borra la cookie. Audita `cierre_sesion`. Permitido aunque haya cambio de clave pendiente.

### RF-AUT-04 · Cambio de contraseña obligatorio
- Si `cambiar_clave = true`, toda pantalla o acción, salvo "Cambiar contraseña" y "Salir", lleva a la pantalla de cambio obligatorio (también a un testigo que abra una ruta de administración: primero cambia la clave). La pantalla muestra el aviso "Por seguridad, cree una contraseña personal antes de continuar." y el primer campo rotulado "Contraseña temporal". Las peticiones JSON reciben 403.

### RF-AUT-05 · Cambiar contraseña
- Entrada: `current_password`, `password`, `password_confirmation` (nombres de Laravel).
- La contraseña actual debe ser correcta.
- La nueva debe tener entre 8 y 200 caracteres, con letras (incluye tildes y ñ, mayúsculas o minúsculas) y números (dígitos del 0 al 9), y debe coincidir con su confirmación (se valida también en el servidor).
- La nueva debe ser distinta de la actual.
- Límite: 6 intentos por minuto por usuario; el siguiente se rechaza sin revisar la contraseña actual (página "Demasiadas solicitudes").
- Éxito: guarda el hash, `cambiar_clave = false`, **cierra las demás sesiones** del usuario (la actual sigue abierta), audita `cambio_clave` y avisa (texto sugerido: "Contraseña actualizada").

### RF-AUT-06 · Datos del usuario actual
- Llegan a toda página como dato compartido `auth.user` (no hay ruta aparte): id, código, nombre, usuario, rol, `cambiar_clave` y su coordinador (código, nombre) si tiene, más las capacidades del rol (`auth.can`).

### RF-AUT-07 · Contraseña temporal
- 10 caracteres del alfabeto `abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789` (sin 0/O/1/l/I), formato `xxxxx-xxxxx`, generador criptográfico.
- Se muestra **una sola vez** con el texto: "Entregue estos datos a la persona de forma privada. Deberá cambiar la contraseña en su primer ingreso." y "Esta contraseña no se volverá a mostrar.".

### RF-AUT-08 · Administrador inicial
- Al instalar, si no existe ningún admin: crea `A-001` "Administrador", usuario `admin`, clave `ADMIN_CLAVE_INICIAL` o temporal aleatoria; la imprime una sola vez en consola con el bloque "ADMINISTRADOR INICIAL CREADO"; audita `admin_inicial_creado` (detalle `usuario admin`). En Laravel: comando `campana:instalar`.

### RF-AUT-09 · Crear/restablecer administrador por consola
- `campana:crear-admin {usuario=admin} {nombre=Administrador}`. Si existe: nueva clave temporal, rol admin, activo, `cambiar_clave`, desbloqueo de la cuenta (se limpia el contador del limitador), sin coordinador, cierra sesiones, audita `admin_restablecido_consola`. Si no: crea con el siguiente código `A-###`, audita `admin_creado_consola`. Imprime la clave temporal.

### RF-AUT-10 · Usuario de soporte por consola (MEJORA-06)
- `campana:soporte {nombre=Soporte}`. Si no existe el usuario de soporte (RN-20): lo crea con código `SOPORTE`, usuario `soporte`, rol admin, marca `soporte`, activo, clave temporal y `cambiar_clave`; audita `soporte_creado_consola`. Si existe: nueva clave temporal, activo, `cambiar_clave`, desbloqueo de la cuenta, cierra sesiones, audita `soporte_restablecido_consola`. Si el código `SOPORTE` o el usuario `soporte` ya los tiene otra cuenta que no es la de soporte, falla con un mensaje claro y no cambia nada. Imprime la clave temporal una sola vez.

---

## 2. Usuarios (USU)

### RF-USU-01 · Códigos
- Prefijos: líder `L`, coordinador `C`, admin `A`, testigo `T`, encuestador `E`, almacenista `ALM` (`ALM-001`, RF-ALM-01), coordinador de agenda `AG` (`AG-001`, RF-AGE-01), candidato `CAN` (`CAN-001`, RN-23). Siguiente código = máximo sufijo numérico existente con ese prefijo + 1, con 3 dígitos (`L-001`); cuenta también los usuarios de ingreso, que conservan el código original aunque el código cambie (RF-USU-05). En cargas masivas considera también los códigos del mismo lote.
- Código o usuario ingresado: se pasa a mayúsculas y debe cumplir `^[A-Z0-9][A-Z0-9-]{0,19}$` (letras, números y guiones, máximo 20).

### RF-USU-02 · Listar usuarios (admin, coordinador, candidato)
- Alcance RN-03; el candidato ve como el administrador, sin acciones (RF-CAN-02). Nunca incluye testigos ni al usuario de soporte (RN-20). Los encuestadores, los almacenistas, los coordinadores de agenda y los candidatos solo los ve el admin.
- Cada fila indica qué acciones puede hacer quien mira (editar, restablecer contraseña, cerrar sesiones, activar o desactivar), según las reglas de RF-USU-05…07 y RF-USU-09; la interfaz solo muestra esas.
- Filtros (admin): `q` (código, nombre o usuario), `rol` (lider/coordinador/encuestador/almacenista/coordinador_agenda/candidato/admin), `coordinador` (id o `ninguno` = líderes sin coordinador), `activo=1`, `pendientes=1` (líderes y coordinadores con la ficha incompleta).
- Campos: id, código, nombre, usuario, teléfono, rol, activo, coordinador (código, nombre), último acceso (local), `cambiar_clave`, bloqueado (la cuenta está bloqueada según el limitador de la cuenta, RF-AUT-01; no es una columna), registros activos (los descartados no cuentan), líderes asignados (todos los líderes con ese coordinador, también los inactivos: siguen asignados y sus registros siguen contando, RF-USU-08), tiene ficha (cédula no nula), ficha pendiente (líder, coordinador, coordinador de agenda, almacenista o encuestador a quien le falta alguno de los datos obligatorios de la ficha: cédula, teléfono, municipio, mesa o barrio; pasa con los creados por carga masiva, con los líderes y coordinadores anteriores al 2026-10-19 y con los demás roles anteriores al 2026-10-21), tiene foto.
- Orden: admin, coordinador, líder, encuestador, almacenista, coordinador de agenda, candidato; luego código (insensible a mayúsculas).
- Para admin incluye los **siguientes códigos** sugeridos por rol (placeholder del campo Código).
- El coordinador no se ve a sí mismo en "Mis líderes" (lo excluye el servidor). Los filtros son solo del admin y del candidato; un valor de filtro que no corresponde se ignora. Vacío: "Aún no tiene líderes asignados." / admin: "No hay usuarios con estos filtros.".
- Fila UI: "{código} · {nombre}", chip de rol, chip "Inactivo" / "Bloqueado" / "Sin primer ingreso" / "Ficha pendiente"; "Usuario: {u}", "Tel. {t}", "Coord. {c} · {n}" / "Sin coordinador", "{n} líder(es) asignados", "{n} registro(s)", "Último acceso: {f|nunca}". Acciones: Editar (admin), Ficha / Completar ficha, Restablecer contraseña, Cerrar sesiones (admin).

### RF-USU-03 · Crear usuario (admin)
- Rol ∈ {lider, coordinador, encuestador, almacenista, coordinador_agenda, candidato, admin}. El encuestador, el almacenista, el coordinador de agenda y el candidato se crean solo de forma individual (no por carga masiva) y nunca tienen coordinador. El coordinador de agenda y el candidato tienen además un **correo** opcional (para los recordatorios, RF-AGE-07).
- Código opcional (vacío ⇒ automático). Usuario = código.
- Nombre 3–100. Teléfono opcional (RN-07).
- **El equipo con su ficha** (MEJORA-10, decidido por el dueño el 2026-10-19 para líder y coordinador y el 2026-10-21 también para coordinador de agenda, almacenista y encuestador: "necesitamos tener información de todo el equipo de trabajo"): al crearlos se piden también los datos de la ficha (RF-FIC-03), todos obligatorios: nombre 5–100, teléfono, cédula (única entre usuarios), lugar de votación y barrio (RF-REF-02), mesa (≤ 10) y la autorización de datos (RN-12). La foto no se pide: se agrega después desde la ficha. Si falta un dato, no se crea el usuario (errores en sus campos). Se guarda con `ficha_actualizada = ahora`. Para administrador y candidato estos campos no aplican y se ignoran.
- Coordinador solo para líder; debe ser un coordinador activo.
- Código y usuario deben ser únicos sin distinguir mayúsculas, comparando contra los códigos y los usuarios existentes (error de validación en el campo).
- Crea con clave temporal y `cambiar_clave = true`. Audita `usuario_creado` "`{código} ({rol}) {nombre}`", con la etiqueta del rol (`L-001 (Líder) Ana Pérez`). Devuelve código, usuario y clave temporal (modal "Usuario {código} creado").
- Formulario: Rol, Nombre completo, Código "(vacío = automático)" con nota "El código también será el usuario para ingresar." (al editar: "El usuario para ingresar no cambia."), Teléfono "(opcional)" (obligatorio al crear un rol con ficha), Coordinador asignado (solo líder, opción "Sin coordinador"), "Usuario activo (desmarque para bloquear el acceso)" (solo al editar). Al crear un rol con ficha, además, la sección "Datos de la ficha": Cédula, lugar de votación (RF-REF-02), Mesa, Barrio o vereda y la casilla de autorización de RF-FIC-03, con la nota "La foto se agrega después desde la ficha.".

### RF-USU-04 · Carga masiva de usuarios (admin)
- Texto pegado, una persona por línea. Columnas, en este orden: `código; nombre; teléfono; código del coordinador; rol`. Las columnas que falten al final se toman vacías.
- Líneas: se aceptan saltos de línea de Windows o de Unix; cada línea se recorta de espacios (no de tabulaciones: una tabulación al principio es una columna vacía, como una fila de Excel sin código) y las líneas en blanco, también las que solo tienen espacios o tabulaciones, se ignoran (no cuentan para los límites). "Línea {n}" en los errores es el número de línea dentro del texto pegado, contando también las líneas en blanco, para que la persona la encuentre.
- Separador, **línea por línea**: en cada línea se cuentan `;`, tabulación y `,` que estén fuera de comillas; gana el que más aparece; en empate gana `;`, luego tabulación, luego `,`. Así una línea copiada de Excel (tabulación) y otra escrita a mano con `;` pueden ir en la misma carga.
- Comillas (estilo CSV): un valor puede ir entre comillas dobles; dentro de ellas el separador es parte del valor (`"Pérez, Ana"` es un solo valor) y `""` representa una comilla. Una comilla en medio de un valor sin comillas es un carácter normal. Cada valor se recorta.
- La primera línea con contenido se ignora si es un encabezado: contiene la palabra "nombre" y la palabra "código" o "codigo" (sin distinguir mayúsculas).
- Máximo 1000 líneas con contenido, incluido el encabezado ("Máximo 1000 líneas por carga."); mínimo 1 sin contar el encabezado ("Pegue al menos una línea."; también si solo se pegó el encabezado).
- Validación de cada línea, en este orden; la línea recibe solo el **primer** error:
  1. Rol: vacío ⇒ `lider`; se compara sin distinguir mayúsculas y acepta `líder`; cualquier valor distinto de líder o coordinador es un error (texto sugerido: `el rol debe ser "lider" o "coordinador"`).
  2. Código: vacío ⇒ automático (RF-USU-01, contando los códigos ya asignados a líneas válidas anteriores de la misma carga); si viene, se pasa a mayúsculas y debe cumplir el formato de RF-USU-01 (texto sugerido: "el código {c} no es válido"). Si ya existe como código o como usuario (sin distinguir mayúsculas), o si otra línea anterior **válida** de la misma carga ya lo usa (una línea con error no ocupa su código), es un error (texto sugerido: "el código {c} ya existe").
  3. Nombre obligatorio, 3–100 (RN-08).
  4. Teléfono opcional (RN-07).
  5. Coordinador: solo se lee si el rol es líder y la columna trae algo; se busca por código, sin distinguir mayúsculas, entre los coordinadores **ya existentes y activos** (un coordinador creado en la misma carga no sirve); si no se encuentra es un error (texto sugerido: "no existe el coordinador {c}"). Para un coordinador la columna se ignora.
- Soporte: no se salta ninguna regla de la carga; todas son de formato e integridad (RN-20).
- **Todo o nada**: si alguna línea tiene error no se crea ningún usuario y se muestra la lista de errores por línea (texto sugerido: "No se creó ningún usuario. Corrija estas líneas:" + "Línea {n}: {motivo}"). Los errores vuelven como errores de validación por línea.
- Éxito: crea todos en una transacción, audita `usuarios_importados` "`{n} usuarios`", devuelve lista con clave temporal. La UI muestra "{n} usuario(s) creados", advertencia "Descargue las credenciales ahora: las contraseñas temporales no se volverán a mostrar. Entréguelas de forma privada.", tabla y botón "⬇ Descargar credenciales (Excel/CSV)" (CSV `credenciales-usuarios.csv`: BOM, `;`, comillas, protección de fórmulas). Si se cierra sin haber descargado, se pide confirmación: "¿Cerrar sin descargar las credenciales? Las contraseñas temporales no se volverán a mostrar.".

### RF-USU-05 · Editar usuario (admin)
- No aplica a testigos: sus accesos se administran desde el módulo de testigos.
- Campos: rol, nombre (3–100), teléfono, coordinador (solo líder), código, activo.
- No puede quitarse a sí mismo el rol de admin ni desactivarse.
- Un admin no edita a otro admin (sin permiso); solo el soporte edita o degrada administradores (RN-20). Activar o desactivar a otro admin es una acción aparte (RF-USU-09). Un admin sí puede pasar a administrador a un líder, coordinador o encuestador (equivale a crear un admin); desde ese momento ya no lo modifica.
- El soporte no aparece y ninguna acción de esta pantalla (editar, restablecer contraseña, cerrar sesiones) se le aplica, tampoco por él mismo (no encontrado): su nombre y su clave se gestionan con `campana:soporte` (RF-AUT-10).
- Debe quedar al menos un administrador activo (el soporte cuenta como administrador activo).
- Un usuario no puede ser su propio coordinador.
- Coordinador: al asignarlo o cambiarlo debe ser un coordinador activo; si se deja el que ya tenía, se conserva aunque esté inactivo (RF-USU-08). "Sin coordinador" lo quita.
- Cambio de código: es obligatorio (no se deja vacío) y debe ser único; **el usuario de ingreso no cambia**.
- Si un coordinador deja de serlo, sus líderes quedan sin coordinador.
- Rol encuestador: un usuario que tiene referidos a su nombre no puede pasar a encuestador (un encuestador nunca es líder responsable de un referido; error en el campo rol). Un coordinador que pasa a encuestador libera a sus líderes, como cualquier coordinador degradado. Un encuestador nunca tiene coordinador. Un encuestador con respuestas de consultas (incluidas las anuladas) no puede dejar de ser encuestador, tampoco por el soporte: las respuestas quedan siempre a nombre de un encuestador (error en el campo rol). Uno sin respuestas que cambia de rol deja sus barrios asignados en las consultas (RF-CON-05).
- Rol almacenista (RF-ALM-01), coordinador de agenda (RF-AGE-01) y candidato (RN-23): las mismas reglas que el encuestador para quien tiene referidos (no puede pasar a almacenista; el soporte sí) y para el coordinador (libera a sus líderes); nunca tiene coordinador. Los movimientos que registró siguen a su nombre aunque cambie de rol.
- Soporte: puede editar, degradar y desactivar administradores, y puede pasar a encuestador a un usuario con referidos (sus referidos siguen a su nombre). Sigue validando formato y unicidad del código, nombre, teléfono, que el coordinador asignado o cambiado sea un coordinador activo y que nadie sea su propio coordinador.
- Si se desactiva ⇒ pierde el acceso en su siguiente petición y sus sesiones dejan de ser válidas.
- Audita `usuario_editado` con el detalle "`{código anterior}: {cambios}`". Cada cambio se escribe `campo: antes → después` y los cambios se separan con `; `, en este orden: `código`, `rol` (etiqueta: Líder, Coordinador, Encuestador, Almacenista, Coordinador de agenda, Candidato, Administrador), `correo`, `coordinador` (código del coordinador), `estado` (`activo`/`inactivo`), `nombre`, `teléfono`. Un valor vacío se escribe `—`. Si nada cambió: "`{código}: sin cambios`". Ejemplo: `L-004: rol: Líder → Coordinador; coordinador: C-001 → —; teléfono: — → 3001234567`. Aviso "Usuario actualizado".

### RF-USU-06 · Restablecer contraseña (admin; coordinador solo de sus líderes)
- Un coordinador solo puede restablecer claves de sus propios líderes (Policy). Un líder de otro coordinador, un coordinador, un administrador, un encuestador o un testigo están fuera de su alcance (RN-03) y se tratan como inexistentes (RN-05: no encontrado).
- Nadie restablece la propia: se usa "Cambiar contraseña".
- La contraseña de un administrador solo la restablece el soporte (RN-20); un admin que lo intente recibe sin permiso.
- Nueva temporal, `cambiar_clave = true`, **desbloquea la cuenta** (limpia el contador del limitador), cierra sus sesiones, audita `clave_restablecida` (código). Confirmación previa: "Se generará una contraseña temporal para {código} · {nombre} y se cerrarán sus sesiones abiertas.". Las credenciales se muestran una sola vez (dato flash en la página).

### RF-USU-07 · Cerrar sesiones de un usuario (admin)
- Borra sus sesiones excepto la del admin actual (acción inyectable que borra las filas de `sessions` del usuario). Audita `sesiones_cerradas` (código). Aviso "Sesiones cerradas".
- Un admin puede cerrar sus propias sesiones de otros dispositivos y las de otro administrador (decisión del dueño, 2026-10-20). Los testigos y el soporte no existen aquí (no encontrado).

### RF-USU-08 · Bloquear a un líder
- Se hace desmarcando "Usuario activo". Solo admin. Sus registros siguen visibles y contando.

### RF-USU-09 · Activar o desactivar a otro administrador (admin)
- Decisión del dueño (2026-10-20): un administrador puede **desactivar** a otro administrador (por ejemplo, alguien que salió de la campaña) y volver a **activarlo**, sin poder editar sus datos ni restablecer su clave (eso sigue siendo del soporte, RN-20).
- Es una acción aparte de Editar, solo sobre administradores: a los demás roles se los desactiva desde Editar (sobre otro rol, sin permiso). Nadie se desactiva a sí mismo (sin permiso). Testigos y soporte: no encontrado.
- Solo cambia el estado. Desactivar cierra sus sesiones y pierde el acceso en su siguiente petición; debe quedar al menos un administrador activo (RF-USU-05). Audita `usuario_editado` como la edición ("`A-002: estado: activo → inactivo`").
- Confirmación: "Desactivar administrador" — "{código} · {nombre} ya no podrá ingresar y se cerrarán sus sesiones abiertas."; "Activar administrador" — "{código} · {nombre} podrá volver a ingresar con su contraseña.". Avisos "Usuario desactivado" / "Usuario activado".
- Soporte: también puede (además de editarlo).

---

## 3. Ficha del líder (FIC)

### RF-FIC-01 · Alcance de fichas
- Roles con ficha (RF-USU-03): líder, coordinador, coordinador de agenda, almacenista y encuestador; el administrador y el candidato no tienen ficha.
- Admin y candidato (solo lectura, RF-CAN-02): todas las fichas. Coordinador: solo de sus líderes. Fuera de ese alcance la ficha se trata como inexistente. El líder no tiene acceso a fichas.

### RF-FIC-02 · Ver ficha
- Datos: código, nombre, rol, teléfono, cédula, municipio (`Nombre (Departamento)`), departamento, puesto (lista o texto), mesa, barrio, tiene foto, autorización, activo, ficha actualizada, último acceso, creado, coordinador, **estadísticas**: registros activos, sin mesa, duplicados, último registro.
- `como_referido`: lista de líderes que tienen esa cédula como referido activo ⇒ aviso "Esta cédula también aparece como referido de: {L-001 · Nombre; …}.".
- UI: modal "Ficha de {rol}", foto circular 104 px, "{código} · {nombre}", rol y coordinador, botones "Tomar o subir foto"/"Cambiar foto" y "Quitar foto", cifras (registros, sin mesa, duplicados, último registro `dd/mm/aa`, último ingreso o "nunca"; los roles que no registran personas —coordinador de agenda, almacenista y encuestador— solo muestran el último ingreso), formulario, "Ficha actualizada el {fecha}.", botones "Cerrar" y "Guardar ficha" (aviso "Ficha guardada"). Para el candidato la ficha es de solo lectura: los datos como texto (cédula, teléfono, municipio, puesto, mesa, barrio y autorización), la foto o las iniciales y las cifras, sin botones de foto ni "Guardar ficha". La ficha se abre con una recarga parcial de la página de usuarios (`?ficha={id}`).

### RF-FIC-03 · Guardar ficha
- Lugar y barrio (RF-REF-02: de la lista del municipio, activo o el actual, o escrito a mano si el municipio no tiene barrios) obligatorios.
- Autorización (RN-12) obligatoria (texto sugerido: "Debe confirmar que la persona autorizó el tratamiento de sus datos y su foto."). Casilla: "La persona autorizó el tratamiento de sus datos personales y su foto para fines de la campaña (Ley 1581 de 2012).".
- Nombre 5–100, teléfono obligatorio, cédula obligatoria, mesa obligatoria ≤ 10 (2026-10-19: el líder debe tener su mesa de votación).
- La cédula debe ser única entre usuarios (error de validación en el campo cédula).
- `ficha_actualizada = ahora`. Audita `ficha_actualizada`. Devuelve la ficha.

### RF-FIC-04 · Foto
- Subir: JPG, PNG o WEBP verificados por contenido, de más de 100 bytes y de hasta 1,5 MB; si no cumple, error de validación en el campo foto. Nombre aleatorio; reemplaza y borra la anterior. Audita `foto_lider`. Aviso "Foto guardada".
- Quitar: audita `foto_lider_eliminada`. Confirmación "¿Eliminar la foto de esta ficha?".
- Ver: solo con alcance (fuera de alcance ⇒ inexistente); respuesta con `Cache-Control: private, no-store`; la foto nunca es pública.
- Cliente: cámara frontal (`capture="user"`), reduce a 720 px lado mayor, JPEG 0,82 ("Seleccione una imagen.", "No se pudo abrir la foto. Intente tomarla de nuevo."). Sin foto: iniciales (2) del nombre.
- Servidor: la foto se vuelve a codificar como JPEG de hasta 720 px de lado mayor (sin agrandar): no guarda metadatos (EXIF, que puede traer la ubicación GPS) ni contenido escondido en el archivo. Ver la foto no cambia la página a la que vuelve la aplicación.
- Soporte (RF-FIC-01…05): ve, edita y exporta fichas como el administrador; no se salta la autorización (RN-12) ni la cédula única entre usuarios.

### RF-FIC-05 · Exportar fichas (admin, coordinador, candidato)
- Alcance RN-03, los roles con ficha (RF-FIC-01), excluyendo al coordinador que exporta. Orden: líder, coordinador, coordinador de agenda, almacenista, encuestador; luego código.
- Hoja "Equipo", título "Fichas del equipo — {APP_NAME}". Columnas: Código, Nombre, Rol, Cédula, Teléfono, Departamento, Municipio de votación, Puesto, Mesa, Barrio / vereda, Coordinador (`C-001 - Nombre`), Registros (núm.), Foto (Sí/No), Estado (Activo/Inactivo). Archivo `equipo.xlsx`. Audita `exportacion` "fichas del equipo ({n} filas)".

---

## 4. Referenciados (REF)

### RF-REF-01 · Validación del formulario
- `nombre_completo` 5–120; `cedula` (RN-06); `telefono` obligatorio (RN-07); lugar (RF-REF-02); `mesa` opcional ≤ 10; barrio (RF-REF-02).

### RF-REF-02 · Lugar de votación (compartido con ficha)
- `municipio_id` obligatorio y existente.
- Si viene `puesto_id`: debe ser un puesto del mismo municipio y estar activo (salvo que sea el actual).
- Si no viene y el municipio **tiene puestos activos** ⇒ el puesto es obligatorio.
- Si el municipio no tiene puestos activos ⇒ `puesto_texto` 3–120 obligatorio. Con un puesto de la lista, el texto escrito se descarta.
- **Barrio o vereda** (MEJORA-09, decidido por el dueño el 2026-10-19): cada barrio de la lista pertenece a un municipio (RF-LIS-01) y se elige entre los del municipio de votación, igual que el puesto. Si el municipio **tiene barrios activos** ⇒ `barrio_id` obligatorio: un barrio de ese municipio, activo o el actual. Si no tiene ⇒ `barrio_texto` 3–100 obligatorio (se escribe a mano). Con un barrio de la lista, el texto escrito se descarta. Un barrio escrito a mano no entra en la lista ni en los filtros por barrio; los informes y el mapa lo cuentan por su nombre (RF-INF-03, RF-MAP-02).
- UI: Departamento → Municipio ("Municipio donde tiene inscrita la cédula", opción "Seleccione el municipio…") → Puesto: select de la lista o input "Escriba el nombre del puesto" con nota "Este municipio no tiene puestos cargados: escriba el nombre del puesto."; sin municipio: select deshabilitado "Primero elija el municipio". Preselección: municipio predeterminado. Barrio: select "Barrio o vereda" con los del municipio elegido (opción "Seleccione el barrio o vereda…") o input "Escriba el barrio o vereda" con nota "Este municipio no tiene barrios cargados: escriba el nombre del barrio o vereda."; sin municipio, deshabilitado "Primero elija el municipio". Al cambiar de municipio se limpian el puesto y el barrio.

### RF-REF-03 · Registrar
- Autorización (RN-12) ⇒ "Debe confirmar que la persona autorizó el tratamiento de sus datos." Casilla: "La persona autorizó el tratamiento de sus datos personales para fines de la campaña (Ley 1581 de 2012).".
- `lider_id = registrado_por = usuario actual` (admin y coordinador también registran a su nombre).
- Control de duplicados: si el mismo líder ya tiene esa cédula activa ⇒ se rechaza con error en el campo cédula (texto sugerido: "Usted ya tiene registrada a esta persona (misma cédula)."). Si la tienen otros líderes y no se confirmó ⇒ se pide confirmación explícita con un error en `confirmar_duplicado` (texto sugerido: "Esta persona ya fue registrada por otro líder. Si continúa, el registro quedará marcado como DUPLICADO para que la coordinación resuelva el cruce."); la página abre el diálogo de confirmación y reenvía con `confirmar_duplicado = true`. El mensaje **nunca** revela quién la tiene.
- Respaldo en base de datos: índice único parcial (líder, cédula) entre activos; ante una carrera se captura la violación y se vuelve a mostrar como error en la cédula.
- Audita `registro` o `registro_duplicado` "`referido #{id}, cédula {cédula}`".
- UI: título "Registrar persona", ayuda "Todos los campos son obligatorios, excepto la mesa.", nota mesa "Si la persona no la sabe, déjela en blanco y complétela después.", botón "Guardar registro"; aviso "✓ Persona registrada" o "Registrado (marcado como duplicado)"; el formulario se limpia por completo, también el lugar (el municipio vuelve al predeterminado, para no arrastrar el puesto de una persona a la siguiente), y enfoca Nombre. Confirmación de duplicado: título "Persona ya registrada", botón "Registrar como duplicado".
- Si no hay barrios activos: admin ve "Antes de registrar, cargue los barrios/veredas y los puestos de votación en Listas."; otros "El administrador aún no ha cargado los barrios y puestos de votación. Intente más tarde.".
- Soporte: nunca tiene personas a su nombre (RN-20). Su formulario pide "Líder responsable" (obligatorio; usuarios activos con rol líder, coordinador o administrador, nunca el soporte; nota "La persona queda a nombre de este líder.") y el registro queda con `lider_id` = ese usuario y `registrado_por` = soporte. El duplicado propio se revisa contra el líder elegido (error en la cédula: "El líder responsable ya tiene registrada a esta persona (misma cédula)."). La verificación en vivo (RF-REF-04) no conoce el líder elegido: dice nuevo o duplicado y al guardar se revisa contra él. Para los demás usuarios `lider_id` se ignora. No se salta ninguna regla de RF-REF-01 a RF-REF-03 (autorización RN-12, duplicado propio respaldado por el índice único, confirmación del duplicado).

### RF-REF-04 · Verificar cédula (en vivo)
- Al salir del campo (≥ 3 dígitos, distinto del último verificado). Límite 120 consultas por minuto por usuario (respuesta estándar de *throttle*). Es una de las rutas JSON de doc 05 §2.
- Respuesta solo `estado` ∈ {nuevo, duplicado, propio} (sin datos de otros). En edición se excluye el registro y se evalúa contra su líder.
- Textos UI: "✓ Cédula nueva" (verde), "⚠ Esta persona ya fue registrada por otro líder. Puede continuar, pero quedará marcada como duplicada." (ámbar), "✕ Usted ya tiene registrada esta cédula." (rojo). Al escribir se limpia el estado.
- Soporte: solo consulta; responde igual que a un administrador.

### RF-REF-05 · Listar registros
- Alcance RN-02. Paginado de 50, orden id descendente. Respuesta: total, página, por página, filas.
- Filtros: `q` (nombre, cédula o teléfono, con escape de `% _ \`; si lo escrito, sin espacios, puntos, comas, guiones, paréntesis ni `+`, son solo dígitos, se busca también como cédula y teléfono normalizados (RN-06, RN-07): "1.234.567" encuentra la cédula 1234567 y "+57 300 123 4567" el teléfono 3001234567), `municipio`, `barrio`, `puesto`, `sin_mesa`, `duplicados`; solo sup.: `lider`, `estado` (activo [def.] / descartado / todos); solo admin: `coordinador` (él y sus líderes). Líder: siempre activos.
- Fila: datos + municipio, puesto (lista o texto), barrio, líder (código, nombre), estado, motivo, creado (local), `duplicado` (otro líder tiene una fila activa con la cédula; la fila activa del mismo líder no cuenta, p. ej. para un descartado que se volvió a registrar). `otros` (cantidad) **solo para sup.**
- UI: título "Registros" / "Mis registros", botones "Importar desde Excel" y "+ Registrar"; búsqueda "Buscar por nombre, cédula o teléfono" (espera 350 ms; se corta a 60 caracteres); selects "Todos los municipios", "Todos los barrios", "Todos los puestos", [sup.] "Todos los líderes", [sup.] Activos/Descartados/Todos; casillas "Sin mesa" y "Duplicados". Chip "Duplicado", solo en registros activos (tooltip sup.: "Registrada también por {n} líder(es) más"; líder: "Otro líder también registró a esta persona"), chip "Descartado", chip "Sin mesa", "C.C. {c}", "Tel. {t}", "Mesa {m}", "Líder: {código} · {nombre}" (sup.), "Registrado: {fecha}", "Motivo: …". Paginación "‹ Anterior · {desde}–{hasta} de {total} · Siguiente ›". Vacío: "No hay registros con estos filtros.". Los filtros se conservan al navegar entre vistas.
- Filtros conservados: viven en la URL y el servidor recuerda los últimos en la sesión (nunca en el navegador, porque la búsqueda puede llevar nombres o cédulas); abrir Registros sin filtros lleva al último listado filtrado y "Limpiar filtros" (`limpiar=1`) lo olvida. Al salir de la sesión se pierden. Si la página guardada o pedida ya no existe (p. ej. tras descartar), se va a la última que sí existe.
- Soporte: lista como un administrador (solo consulta).

### RF-REF-06 · Editar
- Alcance (fuera de alcance ⇒ inexistente). Un registro descartado no se edita: debe restaurarse antes.
- Sup. puede reasignar `lider_id` a un usuario activo dentro de su alcance con rol líder, coordinador o admin (nunca testigo, encuestador ni el usuario de soporte); otro destino es un error de validación. Dejar el líder actual siempre es válido, aunque esté inactivo. El líder no reasigna: si envía `lider_id`, se ignora. En la UI el selector "Líder responsable" excluye admins salvo el actual/él mismo; nota "Cambie el líder para reasignar esta persona.".
- Si cambia cédula o líder: control de duplicados (error en la cédula si el mismo líder ya la tiene o si el líder destino ya tiene a esa persona; texto sugerido para el destino: "El líder responsable ya tiene registrada a esta persona (misma cédula).") y confirmación de duplicado como en RF-REF-03, con el mismo respaldo del índice único ante una carrera. Si no cambian, no se revisa.
- `actualizado_en`, `actualizado_por`. Audita `edicion` con el detalle "`referido #{id}: {cambios}`". Cada cambio se escribe `campo: antes → después` y los cambios se separan con `; `, en este orden: `nombre`, `cédula`, `teléfono`, `municipio` ("Nombre (Departamento)"), `puesto` (nombre de la lista o texto escrito), `mesa`, `barrio`, `líder` (código del líder). Un valor vacío se escribe `—`. Si nada cambió: "`referido #{id}: sin cambios`". Ejemplo: `referido #12: mesa: — → 4; líder: L-001 → L-002`. Aviso "Cambios guardados". Modal "Editar registro" con "Cancelar" / "Guardar cambios".
- La autorización de datos no se pide al editar.
- Soporte: puede editar un registro descartado sin restaurarlo y reasignar a un usuario inactivo. No se salta: el duplicado del mismo líder (índice único), la confirmación del duplicado, ni el rol del destino (nunca testigo, encuestador ni él mismo).

### RF-REF-07 · Descartar (sup.)
- Un registro ya descartado no se descarta de nuevo. Motivo opcional ≤ 200, por defecto "Descartado manualmente". Audita `descarte` "`referido #{id}, cédula {c}: {motivo}`". UI: modal "Descartar registro": "El registro de {nombre} dejará de contar en informes. Podrá restaurarlo después." placeholder "Ej.: número equivocado, persona no existe…". Aviso "Registro descartado".

### RF-REF-08 · Restaurar (sup.)
- Un registro ya activo no se restaura. Si el mismo líder ya tiene otro registro activo con esa cédula, no se puede restaurar (error de validación). Audita `restauracion` "`referido #{id}, cédula {c}`". UI: confirmación "Restaurar registro": "El registro de {nombre} volverá a contar en informes." con botón "Restaurar". Aviso "Registro restaurado". Restaurar borra el motivo del descarte.
- Soporte (RF-REF-07 y RF-REF-08): no se salta ninguna regla (descartar un descartado, restaurar un activo, conflicto al restaurar respaldado por el índice único).

### RF-REF-09 · Eliminar definitivamente (admin)
- Confirmación "Eliminar definitivamente": "Se borrará para siempre el registro de {nombre}. Esta acción no se puede deshacer." Audita `eliminacion_definitiva` "`referido #{id}, cédula {c}`". Aviso "Registro eliminado". Se puede eliminar un registro activo o descartado.
- Soporte: elimina como cualquier administrador.

### RF-REF-10 · Botón Registraduría
- "Consultar puesto y mesa en la Registraduría ↗" abre `REGISTRADURIA_URL` en pestaña nueva (`noopener noreferrer`) y copia la cédula (solo dígitos) al portapapeles: aviso "Cédula copiada: péguela en la página de la Registraduría". Nota: "Abre la consulta oficial en otra pestaña. Copie allí la cédula de la persona y anote el puesto y la mesa." La app no consulta ni guarda nada de esa página.

### RF-REF-11 · Catálogos (datos de formulario)
- Los formularios reciben como *props* de su página (no hay rutas JSON aparte): nombre de la app, URL Registraduría, autorización requerida, puestos (id, nombre, activo, municipio, mesas), barrios (id, nombre, activo, municipio), responsabilidades, municipio predeterminado, municipios usados (en referidos o puestos), líderes (sup.: usuarios de su alcance que no son testigos ni encuestadores) y coordinadores (admin). El testigo no accede a estas páginas.
- Municipios: lista completa agrupada por departamento, ordenada alfabéticamente con colación española (Á junto a A, Ñ después de N).

### RF-REF-12 · Teléfono repetido (MEJORA-11)
Decidido por el dueño el 2026-10-19: avisar cuando el teléfono de una persona ya está registrado con otra, sin impedir el registro (una familia puede compartir el número; también sirve para notar registros inflados).
- **Repetido** = hay otro registro **activo** (de cualquier líder) con el mismo teléfono normalizado (RN-07) y una cédula distinta. La misma persona con otro líder es un duplicado (RF-REF-03), no un teléfono repetido. Al editar se excluye el registro que se edita.
- **En el formulario** (registrar y editar): al salir del campo teléfono con 7 dígitos o más, se consulta en vivo (ruta JSON, como RF-REF-04, 120 consultas por minuto por usuario; envía también la cédula escrita). La respuesta es solo `repetido` (sí/no): **nunca** dice con quién ni cuántos. Aviso ámbar: "⚠ Este teléfono ya está registrado con otra persona. Puede continuar.". Al escribir se borra. Se puede guardar igual; al guardar no se revisa.
- **En Registros** (solo sup., RN-15): chip "Teléfono repetido" en el registro activo cuyo teléfono está repetido, y filtro `telefono_repetido=1` (casilla "Teléfono repetido"; pill "Teléfono repetido"). El líder ve el aviso al registrar, pero no el chip ni el filtro.
- Soporte: como un administrador.

---

## 5. Duplicados (DUP)

### RF-DUP-01 · Listar cruces (sup.)
- Grupos de cédulas con > 1 registro activo (un líder no puede tener dos registros activos con la misma cédula, así que cada cruce involucra al menos dos líderes). Se muestran grupos con al menos un registro en el alcance. Cada registro: datos, puesto, municipio, mesa, barrio, creado, líder (código, nombre, rol), coordinador del líder, `en_alcance`. `puede_resolver` = todos en alcance.
- Orden y páginas: primero el cruce cuyo registro más reciente es el más nuevo; dentro de cada cruce, los registros del más antiguo al más reciente. 50 cruces por página (`pagina`); una página que ya no existe lleva a la última. "{n} persona(s) con cruce" cuenta todos los cruces visibles, no solo los de la página.
- Coordinador del líder: el coordinador asignado al líder; si el líder es un coordinador, él mismo; si no hay (líder sin coordinador o administrador), "Sin coordinador".
- UI: título "Cruces de duplicados", ayuda "Personas registradas por más de un líder. Elija con cuál líder se queda cada persona; los demás registros se descartan."; "{n} persona(s) con cruce."; vacío "✓ No hay cruces pendientes."; chip "C.C. {c}" y "{n} líderes"; "Coord. {c} · {n}" o "Sin coordinador"; botón "Asignar a este líder"; si no puede resolver: "Este cruce involucra líderes de otro coordinador. Lo resuelve el administrador.".
- Soporte: ve y resuelve todos los cruces, como el administrador.

### RF-DUP-02 · Resolver cruce (sup.)
- Entrada: cédula, `conservar_id`. El registro elegido debe seguir activo entre los de esa cédula y el cruce debe tener ≥ 2 registros activos; si no, error de validación (texto sugerido: "El cruce ya no existe o el registro elegido no es válido.").
- Si algún registro está fuera del alcance del coordinador, no puede resolverlo (Policy; texto sugerido: "Este cruce involucra líderes de otro coordinador. Debe resolverlo el administrador.").
- La cédula se normaliza como al registrar (sin separadores ni ceros a la izquierda).
- Descarta los demás registros activos de esa cédula con motivo "Duplicado resuelto a favor de {código} - {nombre}" (código y nombre del líder del registro elegido) en una transacción que bloquea los registros de la cédula: si dos usuarios resuelven a la vez, el segundo recibe el error de validación de arriba. Audita una sola entrada `cruce_resuelto` "`cédula {c}: {motivo}; descartados: referido #{id}, referido #{id}`" (ids de menor a mayor); los registros descartados no generan además una entrada `descarte` cada uno. Se pueden restaurar después como cualquier descarte (RF-REF-08). Confirmación "Resolver cruce": "{nombre} quedará asignada a {código} · {nombre líder}. Los otros registros se descartarán." Aviso "Cruce resuelto".
- Soporte: resuelve como el administrador; no se salta ninguna regla (cruce con ≥ 2 activos, registro elegido activo).

---

## 6. Informes y exportación (INF)

### RF-INF-01 · Filtros comunes
- Alcance RN-02; siempre `estado = activo` (los descartados nunca cuentan); solo admite los filtros de esta lista (la búsqueda `q` y las casillas del listado de registros no aplican). Filtros: municipio, barrio, puesto; sup.: líder; admin: coordinador. Selects: "Todos los coordinadores", "Todos los líderes", "Todos los municipios", "Todos los barrios", "Todos los puestos".
- El servidor **aplica** los filtros municipio, barrio y puesto para **todos** los roles, incluido el líder (siempre dentro de su alcance). El filtro líder solo lo aplica a supervisores y el filtro coordinador solo al admin; para otros roles se ignoran. La pantalla del líder no ofrece los selects de líder ni de coordinador.
- Qué hace cada filtro sobre los registros contados: `municipio` = municipio de votación del registro; `barrio` = barrio del registro; `puesto` = puesto de la lista elegido (los puestos escritos a mano no se filtran por este select); `lider` = registros cuyo líder responsable es ese usuario; `coordinador` = registros del coordinador y de los líderes que hoy tiene asignados. Los filtros se combinan (todos deben cumplirse). Un valor que no sea un número entero positivo se ignora.

### RF-INF-02 · Resumen ("Mi resumen" para líder)
- Cifras sobre los registros contados (RF-INF-01, con alcance y filtros):
  - `registros`: número de registros.
  - `personas`: cédulas distintas.
  - `personas_duplicadas`: cédulas distintas, entre las contadas, que tienen otro registro activo en **toda la campaña** (aunque ese otro esté fuera del alcance o de los filtros). Así un líder ve cuántas de sus personas también registró otro líder, sin saber quién.
  - `sin_mesa`: registros sin mesa.
  - `hoy`: registros creados en la fecha local de hoy (RN-10).
  - `ultimos_7_dias`: registros creados en las últimas 7 × 24 horas, contadas hacia atrás desde este momento.
  - `por_dia`: 30 entradas, de la más antigua a la más reciente: hoy (fecha local) y los 29 días anteriores; cada una con la fecha `AAAA-MM-DD` y los registros creados ese día local; los días sin registros van con 0.
- `equipo` (solo sup.): se calcula sobre los usuarios del alcance RN-03 que están **activos** y tienen rol líder o coordinador (el coordinador se cuenta a sí mismo; el admin cuenta a todos los líderes y coordinadores; los admins y testigos no cuentan). **No** aplica los filtros del informe.
  - `total`: número de esos usuarios.
  - `con_registros`: de ellos, cuántos tienen al menos un registro activo.
  - `activos_24h`: de ellos, cuántos **iniciaron sesión** (su `ultimo_acceso`) en las últimas 24 horas. No depende de cuándo registraron.
- UI: KPIs "Personas únicas", "Registros", "Registrados hoy", "Últimos 7 días", "Personas duplicadas" (ámbar si > 0), "Sin mesa", sup.: "Líderes con registros" (`x / y`), "Líderes activos (24 h)"; gráfica de barras "Registros por día (últimos 30 días)" (barras en azul y hoy en índigo, etiqueta cada 5 días `dd/mm`, valor en máximos/último, tooltip `AAAA-MM-DD: n`).

### RF-INF-03 · Informes tabulares

| Tipo | Título | Permiso | Columnas |
|---|---|---|---|
| `municipios` | Personas por municipio de votación | todos | Departamento, Municipio, Personas, Registros, Sin mesa |
| `barrios` | Personas por barrio o vereda | todos | Barrio / vereda, Municipio, Personas, Registros, Sin mesa |
| `puestos` | Personas por puesto de votación | todos | Municipio, Puesto de votación, Personas, Registros, Con mesa, Sin mesa |
| `mesas` | Personas por puesto y mesa | todos | Municipio, Puesto de votación, Mesa ("Sin mesa" al final), Personas |
| `lideres` | Referenciados por líder | sup. | Código, Nombre, Rol, Coordinador, Registros, Duplicados, Sin mesa, Último registro, Último acceso, Estado |
| `coordinadores` | Referenciados por coordinador (incluye a sus líderes) | admin | Código, Coordinador, Líderes (activos), Registros, Personas, Duplicados, Sin mesa |
| `duplicados` | Cruces de duplicados (misma cédula con varios líderes) | sup. | Cédula, Nombre, Veces, Registrado por (`L-001 Nombre (coord. C-001) \| …`) |
| `sin_mesa` | Personas sin mesa de votación | todos | Nombre completo, Cédula, Teléfono, Municipio, Puesto de votación, Barrio / vereda, Líder |
| `base` | Base de referenciados | solo exportar, sup. | Nombre completo, Cédula, Teléfono, Departamento, Municipio de votación, Puesto de votación, Mesa, Barrio / vereda, Código líder, Líder, Coordinador, Duplicado (Sí/vacío), Fecha de registro |

**Definiciones comunes** (todas sobre los "registros contados" de RF-INF-01):
- **Registros** = número de registros. **Personas** = cédulas distintas. **Sin mesa** = registros con la mesa vacía. **Con mesa** = registros con mesa.
- Un registro es **duplicado** si existe **otro registro activo con la misma cédula en toda la campaña**, sin importar el alcance ni los filtros. **Duplicados** = registros duplicados (no personas).
- **Municipio** se muestra "Nombre (Departamento)", salvo en `municipios`, que lo separa en dos columnas. **Puesto** = nombre del puesto de la lista o, si se escribió a mano, ese texto. **Líder** o **Coordinador** como texto = "`{código} - {nombre}`" (vacío si no hay). **Rol** = etiqueta (Líder, Coordinador, Administrador). Fechas en hora local `AAAA-MM-DD HH:MM:SS` (RN-10), vacías si no hay.
- Los textos se ordenan alfabéticamente sin distinguir mayúsculas; los empates que no se mencionan se resuelven por el identificador (el más antiguo primero), para que el orden sea estable.

**Cada informe:**
1. `municipios`: una fila por municipio con al menos un registro contado (no salen municipios en cero). Orden: Personas de mayor a menor; empate por nombre del municipio y luego por departamento.
2. `barrios`: una fila por barrio con al menos un registro contado: los de la lista por barrio (con su municipio) y los escritos a mano agrupados por municipio y nombre sin distinguir mayúsculas, como los puestos (se muestra la escritura del primer registro). Orden: Personas de mayor a menor; empate por nombre del barrio y luego del municipio.
3. `puestos`: una fila por **municipio + nombre de puesto sin distinguir mayúsculas**; un puesto de la lista y un puesto escrito a mano con el mismo nombre en el mismo municipio son la misma fila (`Escuela Rural` y `escuela rural` también). Se muestra la escritura del registro más antiguo del grupo. Solo filas con registros. Orden: Personas de mayor a menor; empate por nombre del puesto y luego por municipio.
4. `mesas`: una fila por municipio + puesto (agrupado como en `puestos`) + mesa (el texto de la mesa tal como quedó guardado; vacía ⇒ "Sin mesa"). Personas = cédulas distintas de la fila. Orden: municipio, luego puesto, luego mesa, en tres grupos: (1) las mesas que **empiezan por dígitos**, ordenadas por el número que forman esos dígitos iniciales, de menor a mayor (`2` antes que `10`; `12A` → 12, va justo después de `12`; a igual número, por el texto); (2) las mesas que no empiezan por un dígito (por ejemplo `A1B2` o `B`), en orden alfabético; (3) al final "Sin mesa".
5. `lideres`: una fila por usuario del alcance RN-03 con rol **líder o coordinador** (activos e inactivos, **incluso con cero registros**), más los **administradores que tengan al menos un registro contado**. Nunca testigos. Columnas calculadas sobre los registros contados cuyo líder responsable es ese usuario: Registros, Duplicados, Sin mesa, Último registro (fecha de creación más reciente entre ellos). Coordinador = el coordinador asignado al usuario. Último acceso = último inicio de sesión. Estado = Activo / Inactivo. Filtros: municipio, barrio y puesto solo cambian lo que se cuenta (las filas en cero siguen apareciendo); `lider` deja solo la fila de ese usuario; `coordinador` (admin) deja solo las filas del coordinador y de sus líderes. Orden: Registros de mayor a menor; empate por código.
6. `coordinadores` (admin): una fila por cada usuario con rol coordinador (activo o inactivo, **incluso con cero**). Líderes (activos) = líderes activos que hoy tienen a ese coordinador (no depende de los filtros). Registros, Personas, Duplicados y Sin mesa se calculan sobre los registros contados cuyo líder responsable es el coordinador o uno de sus líderes actuales. Filtros: municipio, barrio y puesto solo cambian lo que se cuenta; `coordinador` deja solo la fila de ese coordinador; `lider` deja solo la fila del coordinador de ese usuario (o la del propio usuario si es coordinador), contando solo los registros de ese usuario; si el usuario no tiene coordinador, el informe sale vacío. Orden: Registros de mayor a menor; empate por código.
7. `duplicados` (sup.): una fila por cédula que tiene al menos un registro contado (alcance y filtros) y que tiene **dos o más registros activos en toda la campaña**. Nombre = nombre del registro contado más antiguo de esa cédula. Veces = registros activos de esa cédula en toda la campaña. Registrado por = todos esos registros activos, del más antiguo al más reciente, cada uno como "`{código líder} {nombre líder}`" más " (coord. `{código coordinador}`)" si el líder tiene coordinador, separados por " | ". Orden: Veces de mayor a menor; empate por cédula de menor a mayor (valor numérico).
8. `sin_mesa`: una fila por registro contado sin mesa; el puesto es el del propio registro, tal como se guardó (sin agrupar). Orden: puesto (sin distinguir mayúsculas) y luego nombre completo.
9. `base` (solo exportación): una fila por registro contado. Coordinador = el del líder responsable. Duplicado = "Sí" o vacío. Fecha de registro = fecha de creación local. Orden: código del líder y luego nombre completo.

- La fila **Total** (solo en la tabla de la pantalla, no en el Excel) suma cada columna numérica de las filas mostradas, excepto Personas, que queda vacía porque una persona puede estar en varias filas.
- La columna con barra es Personas si el informe la tiene; si no, Registros. El largo de cada barra es proporcional al mayor valor de la tabla.
- Un informe no permitido para el rol (o un tipo inexistente) se trata como inexistente.
- UI: pestañas Resumen, Por municipio, Por barrio, Por puesto, Por mesa, [Por líder], [Por coordinador], [Duplicados], Sin mesa. Tabla con columna-barra (Personas o Registros), fila **Total** en municipios/barrios/puestos/coordinadores/líderes (sin total de "Personas"). Encabezado "{título} · {n} fila(s)". Vacío "No hay datos para este informe.".
- En pantalla se muestran a lo más **500 filas** (el Excel trae todas); el encabezado cuenta todas y la fila Total suma todas. Si hay más: "Se muestran las primeras 500 de {n} filas." y, para quien exporta, " Descargue el Excel para verlas todas.".
- Soporte: ve y exporta como el administrador. Nunca aparece en los informes ni en la Base: no tiene personas a su nombre (RN-20).

### RF-INF-04 · Exportar a Excel (sup.)
- `exportar/{tipo}` un informe o `completo`: hojas Base, Por municipio, Por barrio, Por puesto, Por mesa, Por líder, [Por coordinador (admin)], Duplicados, Sin mesa.
- Título de hoja: "{título} — {APP_NAME} — generado {AAAA-MM-DD HH:MM} por {código}". Archivo `referenciados-{tipo}-{AAAA-MM-DD}.xlsx`.
- Cada hoja usa las mismas filas y el mismo orden que el informe en pantalla (RF-INF-03), con los filtros aplicados. Para `completo`, todas las hojas comparten los filtros.
- El líder no exporta (Gate `supervisar`). Audita `exportacion` con el detalle "`{tipo}: {n} filas; filtros: {lista}`", donde `{n}` es la suma de filas de todas las hojas y `{lista}` son los filtros aplicados, separados por coma, con valores legibles: `municipio=Nombre (Departamento)`, `barrio=Nombre`, `puesto=Nombre`, `líder=Código`, `coordinador=Código`. Sin filtros: "`{tipo}: {n} filas; sin filtros`". Ejemplo: `completo: 57 filas; filtros: municipio=Granada (Meta), líder=L-003`.
- UI: "⬇ Este informe (Excel)" (no en resumen) y "⬇ Todo en Excel"; respetan los filtros. Mientras se genera el archivo, el botón muestra "Generando el Excel…" y no se puede volver a pulsar (doc 06, Descargas de Excel).
- A lo más **10 descargas por minuto** por usuario (cada una puede leer toda la base); la siguiente responde 429.
- **Una descarga a la vez** por usuario (confirmado por el dueño el 2026-10-20): mientras se genera una, otra del mismo usuario responde 429 con "Ya tiene una descarga en curso. Espere a que termine.". El candado se libera al terminar el archivo o, si algo falla, a los 5 minutos.
- Seguridad: todo texto se escribe como texto, nunca como fórmula (un nombre que empieza por "=" queda tal cual), y sin caracteres de control.

### RF-INF-05 · Formato Excel (común a todas las exportaciones)
- Fila 1 título (negrita 14) si hay título; fila 3 encabezados (blanco negrita, fondo `#0A0F2C`, el azul noche de la marca); datos desde la fila siguiente; panel congelado bajo encabezado; autofiltro sobre el rango; anchos por columna; columnas numéricas como número; celdas vacías omitidas; caracteres de control eliminados; nombres de hoja ≤ 31 sin `\ / ? * [ ] :`.

### RF-INF-06 · Inicio (tablero) (MEJORA-07)
- Pantalla **Inicio** (`/inicio`) para administrador, coordinador y líder: el estado de la campaña de un vistazo. Es la pantalla de entrada del administrador y del coordinador; el líder entra a Registrar y tiene Inicio en su menú (RF-SIS-07).
- Todas las cifras salen de los **registros contados** de RF-INF-01 (activos y del alcance RN-02), **sin filtros**, con las mismas definiciones de RF-INF-02 y RF-INF-03: el tablero y los informes nunca dan cifras distintas.
- Encabezado: "Resumen de la campaña" (admin), "Resumen de mi equipo" (coordinador) o "Mis referidos" (líder), y "Actualizado a las {h:mm a. m.}" (hora local en que se armó la página) con el botón "Actualizar", que vuelve a pedir las cifras.
- **Supervisores** (admin y coordinador):
  - Cifra **Referidos activos** = `registros`, con "+{ultimos_7_dias} en los últimos 7 días" y "{personas} personas únicas" (RF-INF-02).
  - Cifra **Líderes activos** = `equipo.total`, con "{equipo.activos_24h} ingresaron en las últimas 24 h" (RF-INF-02).
  - Cifra **Duplicados por resolver** = personas con cruce que el usuario ve (el mismo número de "{n} persona(s) con cruce" de RF-DUP-01), con el enlace "Revisar" a Duplicados; en ámbar si es mayor que cero; en cero, "Sin cruces pendientes".
  - Cifra **Mesas con testigo** = "{mesas con testigo} / {mesas definidas}" de toda la campaña, con su barra (los totales de la cobertura de RF-TES-08, sin alcance, RN-04) y el enlace a Testigos; sin mesas definidas, "Sin mesas definidas".
  - Botón **Exportar a Excel** = la exportación completa de RF-INF-04 (con su límite y su auditoría).
  - Tabla **Líderes con más referidos**: las 5 primeras filas del informe `lideres` (RF-INF-03, mismo orden), con Código, Líder, Coordinador (solo admin; vacío si no tiene), Referidos (= Registros), Duplicados, Último registro y Estado (Activo / Inactivo); encabezado "{5} de {n}" (n = filas del informe) y enlace "Ver todos" a Informes › Por líder. Último registro se muestra relativo a hoy en hora local: "hoy, {h:mm a. m.}", "ayer, {h:mm a. m.}", "hace {n} días" y "—" si no hay.
- **Líder**: cifras "Personas únicas", "Registrados hoy", "Últimos 7 días", "Personas duplicadas" (ámbar si es mayor que cero) y "Sin mesa" (RF-INF-02), y el botón "Registrar persona". Nunca recibe cruces, cobertura, la tabla de líderes ni la exportación (RN-02, regla 7 de CLAUDE.md: un líder no ve otros líderes).
- **Todos**:
  - Gráfica **Registros por día** con el selector "Últimos 7 días", "Últimos 14 días" (por defecto) y "Últimos 30 días" (los mismos `por_dia` de RF-INF-02: cambiar el período no vuelve a pedir datos). Barras en azul y hoy en índigo; línea punteada del promedio del período, "Promedio: {n} por día" (registros del período ÷ días, redondeado al entero).
  - **Personas por barrio o vereda**: las 6 primeras filas del informe `barrios` (RF-INF-03, mismo orden) con su barra proporcional a la primera; "Sin barrio" no aparece porque el informe solo trae barrios con registros; vacío "Aún no hay personas con barrio."; enlace "Ver informe" a Informes › Por barrio.
  - **Mapa del municipio** (solo admin y coordinador; decidido por el dueño el 2026-10-17): en esa misma tarjeta, encima de la lista, el mapa del municipio predeterminado de la pantalla Mapa (RF-MAP-03: escala de color, rótulos, ficha de la zona tocada, zoom, leyenda y fuente) con dos pestañas, "Casco urbano" (barrios; primera) y "Veredas", cada una solo si el archivo del municipio trae ese nivel (RF-MAP-04). Cuenta los referidos activos del alcance como RF-MAP-02 (registros, no personas), sin filtros, y el casco suma los barrios. Enlace "Ver mapa" a Mapa. La lista de los 6 primeros sigue debajo como alternativa textual. Si el municipio no tiene mapa de barrios ni de veredas, la tarjeta queda solo con la lista. El mapa llega diferido, como la lista. El líder no recibe el mapa (RF-MAP-01): conserva solo la lista.
- La tabla de líderes y los barrios llegan después de la página (props diferidas), para que las cifras se vean enseguida.
- Rendimiento (RNF-02): con 100.000 referidos, la página y cada carga diferida responden en menos de 300 ms. Comparte el límite de Informes: 60 peticiones por minuto y usuario entre las dos pantallas (cada carga de Inicio son hasta tres: la página y sus dos cargas diferidas); al pasarlo, 429.
- Soporte: ve el tablero del administrador. Nunca aparece en la tabla de líderes (RN-20).

---

## 7. Importación desde Excel/CSV (IMP)

### RF-IMP-01 · Plantilla
- `plantilla-referidos.xlsx`, disponible para todos los roles excepto testigo. Ninguna hoja de la plantilla lleva título: el encabezado va en la fila 1 (resto del formato según RF-INF-05). Cuatro hojas, en este orden:
  1. **Referidos**: solo el encabezado, sin filas: Nombre completo, Cédula, Teléfono, Departamento, Municipio, Puesto de votación, Mesa, Barrio o vereda.
  2. **Instrucciones**: columnas `#` (número) e `Instrucción`, con estas seis filas (texto sugerido; `{municipio}` y `{departamento}` son los del municipio predeterminado, RN-13):
     1. "Escriba una persona por fila en la hoja "Referidos", debajo del encabezado. No cambie los nombres de las columnas."
     2. "Son obligatorios: nombre completo, cédula, teléfono, municipio, puesto de votación y barrio o vereda. La mesa es opcional."
     3. "Departamento: solo hace falta si el municipio no es {municipio} ({departamento}) y su nombre se repite en otro departamento."
     4. "Puesto de votación: si el municipio tiene puestos cargados en la aplicación, escríbalo igual que en la hoja "Puestos". Si no, escriba el nombre del puesto."
     5. "Barrio o vereda: si el municipio tiene barrios cargados en la aplicación, escríbalo igual que en la hoja "Barrios". Si no, escriba el nombre del barrio o vereda."
     6. "Escriba la cédula sin puntos. Si una cédula ya está registrada, la aplicación se lo indicará antes de guardar."
  3. **Puestos**: los puestos **activos**, ordenados por municipio y luego por nombre del puesto. Columnas: Puesto de votación, Municipio (nombre), Departamento, Mesas (número; vacío si no está definido).
  4. **Barrios**: los barrios **activos**, ordenados por municipio y luego por nombre. Columnas: Barrio o vereda, Municipio (nombre), Departamento.

### RF-IMP-02 · Lectura de archivo
- Admite .xlsx y CSV. La lectura la hace OpenSpout en *streaming*. El tipo se reconoce por el **contenido**, no por la extensión: un archivo .xlsx (ZIP) se lee como Excel; un Excel antiguo (.xls, por su contenido o por su extensión) se rechaza (ver abajo); cualquier otro archivo se lee como CSV.
- **Excel (.xlsx)**:
  - Se lee la **primera hoja según el orden de las pestañas** del libro (no la hoja activa ni una por nombre).
  - Cada celda se toma como texto recortado. Un texto se toma tal cual. Una fórmula se toma por su valor calculado guardado.
  - Un número cuyo valor es entero se toma **sin decimales ni notación científica**: `1.0` ⇒ `1`, `25.00` ⇒ `25`, `1.012345678E+9` ⇒ `1012345678`. Así una cédula o un teléfono que Excel guardó como número llega con todos sus dígitos. Un número con decimales reales se deja como está (`1.0123456789E+9` vale 1012345678,9 y no se convierte en entero).
  - El número de fila de cada fila es el número de fila de Excel (las filas vacías intermedias cuentan).
- **CSV**:
  - Codificación: si el contenido es UTF-8 válido se lee como UTF-8; si no, se lee como Windows-1252 (el "ANSI" con que Excel en español guarda los CSV, que incluye Latin-1). La marca BOM de UTF-8 al inicio se ignora.
  - Separador: se toma la **primera línea con contenido**; se cuenta cuántas veces aparecen `;`, tabulación y `,` fuera de comillas; gana el que más aparece; en empate gana `;`, luego tabulación, luego `,`; si no aparece ninguno se usa `;` (el archivo tiene una sola columna). Ese separador vale para todo el archivo.
  - Comillas (estilo CSV estándar): un valor puede ir entre comillas dobles; dentro de ellas el separador y los saltos de línea son parte del valor y `""` representa una comilla. Una comilla en medio de un valor sin comillas es un carácter normal.
  - Saltos de línea de Windows, Unix o Mac antiguo (`\r\n`, `\n`, `\r`). Cada valor se recorta. El número de fila es la posición de la fila en el archivo (la primera es la 1; una fila con un valor de varias líneas cuenta como una sola).
- Un `.xls` antiguo se rechaza indicando que se guarde como "Libro de Excel (.xlsx)" o como CSV. También se rechazan con mensaje claro: sin archivo, archivo vacío, archivo no válido, archivo dañado, formato no compatible, sin hoja de datos y archivo demasiado grande (límite descomprimido 60 MB).
- Tamaño máximo 6 MB en la interfaz (texto sugerido: "El archivo pesa más de 6 MB. Divídalo en varios."); el servidor acepta hasta 9 MB por la solicitud completa.

### RF-IMP-03 · Mapeo de encabezados
- Encabezado = primera fila con alguna celda no vacía. Normalización: NFD sin tildes, minúsculas, no alfanumérico (salvo ñ) → espacio, colapsar. Si dos columnas corresponden al mismo campo, se usa la primera (la de más a la izquierda); las columnas que no corresponden a ningún campo se ignoran.
- Alias: nombre {nombre, nombres, nombre completo, nombres y apellidos, nombre y apellidos}; cédula {cedula, documento, cc, c c, numero de documento, numero de cedula, identificacion}; teléfono {telefono, celular, tel, movil, numero de telefono, numero de celular}; departamento {departamento, depto}; municipio {municipio, municipio de votacion, municipio donde vota, municipio donde tiene inscrita la cedula, ciudad}; puesto {puesto, puesto de votacion, lugar de votacion}; mesa {mesa, mesa de votacion, numero de mesa}; barrio {barrio, vereda, barrio o vereda, barrio vereda, sector}.
- Obligatorias: nombre, cédula, teléfono, municipio, puesto, barrio; si falta alguna, se lista cuáles faltan y se indica usar la plantilla.
- Sin filas debajo del encabezado, o sin datos ⇒ se rechaza con mensaje claro; más de 5000 filas ⇒ se rechaza pidiendo dividirlo. Las filas vacías se ignoran; el número de fila reportado es el de Excel.

### RF-IMP-04 · Validación por fila
- Cada fila se valida en este orden y recibe solo el **primer** error: nombre, cédula, teléfono, municipio, puesto, mesa, barrio y, al final, cédula repetida en el archivo. Un campo obligatorio vacío da el motivo "falta {campo}" (por ejemplo `falta Teléfono`); los demás motivos son los de RN-06 a RN-08 y los de esta lista.
- Nombre 5–120, cédula (RN-06), teléfono (RN-07), municipio (por nombre normalizado como en RF-IMP-03, o por uno de los **nombres alternos** conocidos —"San Martín de los Llanos" ⇒ San Martín (Meta), "Uribe" ⇒ La Uribe (Meta)—, lista que se amplía cuando aparezcan otros (decidido por el dueño el 2026-10-19); con departamento si viene; si hay homónimos sin departamento, se prefiere el predeterminado; si no ⇒ `hay varios municipios llamados "{x}"; agregue la columna Departamento`; inexistente ⇒ `el municipio "{x}" no existe` / `el municipio "{x}" no existe en el departamento "{d}"`).
- Puesto 2–120: si el municipio tiene puestos activos debe coincidir (normalizado) ⇒ `el puesto "{x}" no está en la lista de puestos de {municipio}`; si no, texto libre.
- Mesa opcional ≤ 10 (se guarda como texto, RN-08). Barrio obligatorio: si el municipio tiene barrios activos debe coincidir (normalizado) con uno de ellos ⇒ `el barrio o vereda "{x}" no está en la lista de barrios de {municipio}`; si no, texto libre de 3 a 100 caracteres.
- Cédula repetida en el archivo ⇒ `la cédula {c} está repetida en el archivo (fila {n})`, donde `{n}` es la primera fila **válida** con esa cédula, que se conserva; las siguientes son errores. Una fila con otro error no "ocupa" la cédula.
- La comparación con lo ya registrado (nuevos / duplicados / ya registrados) usa los registros **activos** y la regla de RF-REF-03 frente al líder destino (RF-IMP-05).
- Clasificación: **nuevos**, **duplicados** (la tiene otro líder), **ya_registrados** (la tiene el líder destino), **errores** {fila, cédula, nombre, mensaje}, con la cédula y el nombre tal como venían en el archivo. Cada error indica fila y motivo. Las filas aparecen en el orden del archivo.

### RF-IMP-05 · Líder destino
- Líder: siempre él mismo. Sup.: `lider_id` del selector "Cargar a nombre de" (activos de su alcance que no son testigos ni encuestadores; por defecto él mismo); otro destino es un error de validación.
- Soporte: nunca carga a su nombre (RN-20): debe elegir el líder (el selector empieza vacío) y el destino nunca puede ser él. No se salta ninguna regla de la carga; todas son de formato e integridad.

### RF-IMP-06 · Vista previa y guardado
- Vista previa (sin `guardar`): vuelve como *prop* de la misma página (formulario Inertia multipart): total, nuevos, duplicados, ya_registrados, errores (máx. 300) + total_errores, `a_guardar` = nuevos + (duplicados si "marcar"), muestra (8 nuevos), listas de duplicados y ya registrados (máx. 100).
- Guardar: autorización (RN-12) obligatoria; sin filas válidas no se guarda; inserta nuevos (+ duplicados si "marcar") ignorando conflictos, en transacción; `registrado_por` = usuario actual. Audita `importacion` "`{n} registros desde {archivo} a nombre de {código} ({e} con error, {d} duplicados marcados|omitidos)`".
- La vista previa y el guardado leen el archivo cada vez: nada del archivo (datos personales) queda guardado en el servidor entre los dos pasos. A lo más 10 revisiones o guardados por minuto por usuario (cada uno lee hasta 5.000 filas).
- Una fórmula del Excel se toma por su resultado guardado, nunca por su texto. Los textos se comparan normalizados (RF-IMP-03): dos nombres que solo difieren en mayúsculas, tildes o signos son el mismo municipio, puesto o barrio.
- UI: modal "Importar referidos desde Excel", nota "Descargue la plantilla, llénela con una persona por fila y súbala aquí. Antes de guardar, la app revisa todo y le muestra los errores.", "⬇ Descargar plantilla de Excel", "Archivo (.xlsx o .csv)", radio "Si alguien ya está registrado por otro líder": "No cargarlo" (def.) / "Cargarlo marcado como duplicado", casilla "Las personas del archivo autorizaron el tratamiento de sus datos (Ley 1581 de 2012).", botón "Revisar archivo" ("Revisando el archivo…"). Resultado: KPIs "filas en el archivo", "nuevos", "ya están con otro líder", "con errores"; nota "{n} persona(s) ya estaban registradas por este mismo líder y no se repetirán."; nota de duplicados según opción; tablas "Filas con errores[ (primeras n)]: corríjalas en el Excel y vuelva a revisar" y "Muestra de lo que se va a cargar"; botón "Guardar {n} registro(s)" / "No hay registros para guardar"; al terminar "Listo: se guardaron {n} registros." y aviso "{n} registros cargados". Repetir el mismo archivo no duplica.

---

## 8. Listas (LIS) — solo admin

### RF-LIS-01 · Listar
- Tres catálogos independientes —`puestos`, `barrios` y `responsabilidades`— más los candidatos (RF-LIS-06). Cada elemento: nombre, activo; los puestos y los barrios además municipio, y los puestos mesas. Con `usos` (referidos activos que lo usan como puesto o barrio) y `testigos` (testigos activos que lo usan como puesto o responsabilidad). Orden por catálogo, municipio, nombre.
- UI: ayuda "Estas listas alimentan los formularios. Un elemento en uso no se puede borrar, pero sí desactivar para que no aparezca más." Tarjetas: "Puestos de votación ({n})" (ayuda "Elija el municipio y pegue sus puestos. Luego use \"Mesas\" para indicar cuántas mesas tiene cada puesto."; selector Departamento/Municipio), "Barrios y veredas ({n})" (ayuda "Elija el municipio y pegue sus barrios y veredas."; selector Departamento/Municipio, como en puestos), "Responsabilidades de testigos ({n})" ("Funciones que se pueden asignar a cada testigo electoral."), "Candidatos del E-14 ({n})". Fila: nombre, chip Activo/Inactivo, municipio (puestos y barrios) y "{n} mesas"/"Mesas sin definir" (puestos), "{n} registro(s)[ · {t} testigo(s)]" o "{t} testigo(s)"; acciones Mesas (puestos), Renombrar, Desactivar/Activar, Eliminar.

### RF-LIS-02 · Agregar (en bloque)
- Se agrega en el catálogo elegido (puestos, barrios o responsabilidades). Nombres uno por línea, normalizados, ≤ 100, sin repetidos (sin distinguir mayúsculas); al menos uno.
- Los puestos y los barrios llevan municipio (por defecto el predeterminado), que debe existir.
- Las líneas en blanco se ignoran. Los nombres repetidos dentro del mismo texto (sin distinguir mayúsculas, tras normalizar) se toman una sola vez, con la escritura de la primera aparición, y no se cuentan como repetidos. Ignora los que ya existen en ese catálogo (y municipio, en los puestos y los barrios). Respuesta `creados` (nombres nuevos guardados) y `repetidos` (nombres distintos del texto que ya existían); aviso "{n} agregado(s)[, {r} ya existían]". Audita `lista_agregada` "`{catálogo}: {n} nuevos`".

### RF-LIS-03 · Editar
- Nombre (≤ 100), activo, mesas (solo puestos: vacío o 1–500). El nombre no puede repetirse dentro del mismo catálogo (y municipio, en los puestos y los barrios), **sin distinguir mayúsculas** ("Centro" y "centro" son el mismo puesto): error de validación. Un elemento inexistente es un 404 estándar. Audita `lista_editada` "`{catálogo} "{nombre}"[ → "{nuevo}"][ activado|desactivado][ mesas: {antes} → {después}]`" (mesas vacías se escriben `—`; ejemplo `puestos "Colegio Central" mesas: — → 6`).
- Modal mesas "Mesas de {puesto}": "Número total de mesas del puesto. Sirve para calcular la cobertura de testigos.".

### RF-LIS-04 · Eliminar
- Si algún registro lo usa, no se elimina y no cambia nada: la respuesta es un error de validación que aconseja desactivarlo (texto sugerido: "\"{nombre}\" está en uso: desactívelo para que no aparezca más."). Cuentan los registros en cualquier estado: referidos y testigos (activos, descartados o retirados), fichas de líderes (puesto y barrio), reportes E-14 (puesto) y, para los barrios, asignaciones, respuestas y respuestas por revisar de consultas (RF-CON). Audita `lista_eliminada` "`{catálogo} "{nombre}"`". Confirmación "¿Eliminar \"{nombre}\"?". Las claves foráneas reales de doc 04 respaldan la regla.

### RF-LIS-07 · Barrios y veredas oficiales del municipio
- Para cada municipio que tenga mapa de barrios y veredas (RF-MAP-04; hoy solo Meta/San Martín), la tarjeta "Barrios y veredas" muestra la ayuda "Use los nombres del mapa para que cada registro aparezca en su barrio o vereda." y un botón "Cargar los oficiales de {municipio}". Solo admin.
- Confirmación "Cargar barrios y veredas oficiales": "Se agregarán los {b} barrios y las {v} veredas de {municipio} con los mismos nombres del mapa. Los que ya existan no se repiten.".
- Agrega al catálogo de barrios **de ese municipio** los nombres del mapa: los barrios sin prefijo y las veredas como "Vereda {nombre}" (San Martín: 45 barrios y 28 veredas, 73 en total, lista literal en doc 04 §2.4). Activos. Los que ya existen en ese municipio (sin distinguir mayúsculas, como en RF-LIS-02) no se repiten ni cambian de estado (un inactivo sigue inactivo).
- Aviso "{n} agregado(s) de {total}". Audita `lista_agregada` "`barrios y veredas oficiales de {Departamento/Municipio}: {n} nuevos`". Un municipio sin mapa es un error de validación ("No hay mapa oficial para ese municipio.").

### RF-LIS-05 · Responsabilidades precargadas
- "Testigo de mesa", "Testigo de puesto (coordinador de puesto)", "Testigo ante comisión escrutadora", "Testigo suplente".

### RF-LIS-06 · Candidatos del E-14
- Listar: admin ve todos con `usos` (votos registrados); otros roles (incluye testigo) solo activos (id, nombre) por orden.
- Los nombres son únicos **sin distinguir mayúsculas** ("Lista A" y "lista a" son el mismo candidato), como en los catálogos.
- Agregar en bloque (uno por línea, ≤ 100, sin repetidos; mismas reglas de líneas en blanco y repetidos que RF-LIS-02) ⇒ "Escriba al menos un candidato o lista (uno por línea)."; `orden` consecutivo al final; ignora existentes; audita `candidatos_agregados` "`{n} nuevos`". Placeholder "Uno por línea, en el orden del tarjetón"; nota "Candidatos o listas que los testigos digitan al reportar cada mesa. Los votos en blanco, nulos y no marcados ya vienen incluidos.".
- Editar nombre (único: error de validación), activo, mover `arriba`/`abajo` (intercambia orden con el vecino; botones ↑ ↓ deshabilitados en extremos). Audita `candidato_editado` "`"{nombre}"[ → "{nuevo}"][ activado|desactivado][ subido|bajado]`" (una sola fila por movimiento, aunque cambie también el orden del vecino).
- Eliminar: si ya tiene votos reportados no se elimina y no cambia nada: error de validación que aconseja desactivarlo; audita `candidato_eliminado` "`"{nombre}"`". Un candidato inexistente es un 404 estándar.

### RF-LIS-08 · Cargar puestos desde Excel (MEJORA-12)
Decidido por el dueño el 2026-10-19. Solo admin (y soporte, igual que el admin). Sirve para cargar de una vez los puestos de uno o varios municipios con su número de mesas, por ejemplo desde el archivo de la Registraduría.
- **Archivo:** .xlsx o CSV con la misma lectura, límites y rechazos de RF-IMP-02 (incluidos 6 MB en la interfaz y 9 MB en el servidor), salvo la hoja: se lee la **primera hoja, por el orden de las pestañas, cuyo encabezado tenga las columnas obligatorias** (un libro puede traer antes un resumen u otras hojas); si ninguna las tiene, el error es el de la primera hoja con datos. Encabezado, normalización de encabezados, filas vacías, "sin filas" y el máximo de 5000 filas como en RF-IMP-03. Las filas **sin municipio ni puesto** (totales, notas al pie) se ignoran como las vacías y no cuentan en el total (decidido por el dueño el 2026-10-19).
- **Columnas** (alias normalizados): departamento {departamento, depto}; municipio {municipio, ciudad}; puesto {puesto de votacion, nombre del puesto, nombre puesto, lugar de votacion, puesto}; mesas {numero de mesas, mesas, total mesas, total de mesas, cantidad de mesas, no mesas, n mesas, nro mesas}. Si varias columnas corresponden al mismo campo, gana la del alias que va primero en esa lista (así "Nombre puesto" gana sobre "Puesto", que en los archivos de la Registraduría suele ser el código) y, con el mismo alias, la de más a la izquierda. Obligatorias: municipio y puesto; si falta alguna, se listan las que faltan. Departamento y mesas son opcionales.
- **Validación por fila** (solo el primer error, en este orden): municipio ("falta Municipio"; búsqueda, departamento y homónimos como en RF-IMP-04), puesto ("falta Puesto de votación"; hasta 100 caracteres tras colapsar espacios ⇒ "el puesto debe tener hasta 100 caracteres"), mesas (vacía, o un entero de 1 a 500 ⇒ "las mesas deben ser un número entero de 1 a 500") y, al final, el mismo puesto del mismo municipio repetido en el archivo ⇒ "el puesto \"{x}\" de {municipio} está repetido en el archivo (fila {n})", donde `{n}` es la primera fila **válida** con ese puesto, que se conserva.
- **Comparación** con los puestos ya cargados de ese municipio, activos e inactivos, por nombre normalizado (RF-IMP-03: sin distinguir mayúsculas, tildes ni signos). Clasificación: **nuevos** (no existe); **mesas a actualizar** (existe y la fila trae un número de mesas distinto del guardado); **sin cambios** (existe y la fila trae las mismas mesas o la celda vacía); **errores** {fila, municipio, puesto, mensaje} con los valores como venían en el archivo.
- **Vista previa** (sin `guardar`): total de filas, nuevos, mesas a actualizar, sin cambios, errores (máx. 300) + total de errores, `a_guardar` = nuevos + mesas a actualizar, los nuevos (máx. 100: fila, puesto, municipio, mesas) y las mesas a actualizar (máx. 100: fila, puesto, municipio, antes, después).
- **Guardar:** sin nada que guardar ⇒ error de validación ("No hay puestos para guardar."). En una transacción: crea los nuevos, activos, con el nombre como viene escrito (espacios colapsados) y sus mesas (vacías si la celda está vacía); a los existentes les cambia **solo** las mesas (el nombre y el estado no cambian; un inactivo sigue inactivo). Un puesto que otro envío creó mientras tanto se salta sin error (índice único de doc 04). Audita una sola entrada `puestos_importados` "`{n} nuevos y {m} con mesas actualizadas desde {archivo} ({e} con error)`". Aviso "{n} puesto(s) nuevo(s) y {m} con mesas actualizadas". Repetir el mismo archivo no duplica ni cambia nada.
- La vista previa y el guardado leen el archivo cada vez; nada del archivo queda guardado entre los dos pasos. Mismo límite que RF-IMP-06: 10 revisiones o guardados por minuto por usuario.
- **Plantilla** `plantilla-puestos.xlsx` (formato de RF-IMP-01, encabezado en la fila 1): hoja **Puestos** con Departamento, Municipio, Puesto de votación y Número de mesas, y los puestos **activos** ya cargados (ordenados por municipio y nombre; mesas vacías si no están definidas), para corregir mesas y volver a subirla; hoja **Instrucciones** (`#`, `Instrucción`) con: "Escriba un puesto por fila en la hoja "Puestos", debajo del encabezado."; "Son obligatorios el municipio y el puesto de votación. El número de mesas es opcional (de 1 a 500)."; "Departamento: solo hace falta si el municipio no es {municipio} ({departamento}) y su nombre se repite en otro departamento."; "Si el puesto ya está cargado, se actualiza su número de mesas. No se cambia su nombre ni se borra ningún puesto.".
- **UI:** en la tarjeta "Puestos de votación", botón "Cargar desde Excel". Modal "Cargar puestos desde Excel", nota "Use la plantilla o su propio archivo con las columnas Departamento, Municipio, Puesto de votación y Número de mesas. Antes de guardar, la app revisa todo y le muestra los errores.", "⬇ Descargar plantilla de Excel", "Archivo (.xlsx o .csv)", botón "Revisar archivo" ("Revisando el archivo…"). Resultado: KPIs "filas en el archivo", "puestos nuevos", "mesas a actualizar", "con errores"; nota "{s} puesto(s) ya estaban cargados y no cambian."; tablas "Filas con errores[ (primeras n)]: corríjalas en el Excel y vuelva a revisar", "Puestos nuevos" y "Mesas que cambian"; botón "Guardar {n} cambio(s)" / "No hay cambios para guardar"; al terminar "Listo: {n} puesto(s) nuevo(s) y {m} con mesas actualizadas.". Cambiar el archivo obliga a revisar de nuevo.

---

## 9. Testigos electorales (TES) — admin y coordinador

### RF-TES-01 · Validación
- Puesto obligatorio, puesto válido activo o el actual ⇒ "El puesto de votación no es válido.".
- Responsabilidad obligatoria, válida activa o la actual ⇒ "La responsabilidad no es válida.".
- Correo opcional ≤ 120, formato básico ⇒ "El correo no es válido."; se guarda en minúsculas.
- Mesas (RF-TES-02). Nombre 5–120, cédula (RN-06), teléfono obligatorio, observaciones ≤ 300.
- Cédula única entre testigos (error de validación en el campo cédula).

### RF-TES-02 · Mesas
- Entrada: texto con separadores `,` `;` o espacios; cada elemento es un número `n` o un rango `a-b` (1–3 dígitos). Rango válido: `a ≥ 1`, `b ≥ a`, `b − a ≤ 60`; total ≤ 60 mesas por testigo; si el puesto tiene mesas definidas, ninguna puede ser mayor. Cualquier elemento no válido es un error de validación en el campo mesas (texto sugerido: `Mesas: "{x}" no es válido. Use números separados por coma, por ejemplo 1, 2, 5-7.`).
- Las mesas son una **lista de números** (`testigos.mesas`, `jsonb` con cast `array`): se guarda ordenada y sin repetidos, p. ej. `[1, 2, 5]`; vacío ⇒ nulo. El texto "1, 2, 5" es solo la forma de mostrarlas.
- **Avisos no bloqueantes**: por cada otro testigo activo del mismo puesto con mesas en común: "Mesa(s) {lista} también asignada(s) a {nombre}." UI: "Guardado. Atención: {avisos}" (si no, "Testigo guardado").

### RF-TES-03 · Listar
- Alcance RN-04. Filtros: `q` (nombre, cédula, teléfono), puesto, responsabilidad, estado (activos [def.] / inactivos / todos), sin mesa. Orden puesto, primera mesa, nombre.
- Fila: datos, puesto, municipio, mesas, responsabilidad, observaciones, activo, creado, registrado por (código, nombre — visible solo para admin), acceso (usuario, activo, pendiente, último ingreso), reportes enviados.
- UI: título "Testigos electorales", botones "+ Nuevo testigo" y "⬇ Excel"; pestañas "Listado de testigos" / "Cobertura de mesas"; filtros (solo en listado) "Buscar por nombre, cédula o teléfono", "Todos los puestos", "Todas las responsabilidades", Activos/Retirados/Todos, "Sin mesa asignada". Chips responsabilidad, "Retirado", "Sin mesa", "Con acceso"/"Sin acceso a la app", "Usuario {x}", "Último ingreso {f}"/"Aún no ha ingresado", "{n} mesa(s) reportada(s)", "Mesa(s) {m}", "Registrado por {código} · {nombre}" (admin). Acciones: Editar, Dar acceso/Restablecer acceso (si activo), Retirar/Reactivar, Eliminar (admin). Vacío "No hay testigos con estos filtros.". Coordinador ve la ayuda "Usted ve los testigos que ha registrado. La cobertura de mesas muestra a todos los testigos de la campaña.".

### RF-TES-04 · Crear / editar
- Crear: `registrado_por` = usuario actual. Audita `testigo_registrado` "`testigo #{id}, cédula {c}`". Editar: alcance, audita `testigo_editado`. Ambos devuelven `avisos`.
- Formulario: Nombre completo, Cédula, Teléfono, Correo (opcional), Responsabilidad asignada, Puesto de votación (los de otro municipio distinto del predeterminado se muestran "{puesto} — {municipio}"), Mesa(s) asignada(s), Observaciones (opcional). Modal "Nuevo testigo"/"Editar testigo".
- Si no hay puestos activos: modal "Faltan puestos" con "Primero cargue los puestos de votación en Listas." (admin) / "El administrador aún no ha cargado los puestos de votación." (coordinador).
- Nota del campo mesas: "Ej.: 3  ·  1, 2  ·  1-4. Déjelo vacío si la función no es de mesa.[ Este puesto tiene {n} mesas.]".

### RF-TES-05 · Retirar / reactivar
- Cambia `activo`; si tiene usuario: lo activa/desactiva y, al retirar, cierra sus sesiones. Audita `testigo_retirado` / `testigo_activado`. Aviso "Testigo retirado" / "Testigo reactivado".

### RF-TES-06 · Dar / restablecer acceso
- Un testigo retirado no puede recibir acceso: se reactiva primero.
- Sin usuario: crea usuario rol testigo con siguiente `T-###` (usuario = código), nombre y teléfono del testigo, clave temporal; enlaza. Audita `acceso_testigo_creado` "`{código} para testigo #{id}`".
- Con usuario: nueva clave temporal, `cambiar_clave`, activo, **desbloquea la cuenta** (limpia el contador del limitador), sincroniza nombre y teléfono, cierra sesiones. Audita `clave_restablecida` "`testigo {usuario}`".
- Confirmaciones "Dar acceso a la app": "Se creará un usuario para que {nombre} reporte el E-14 de sus mesas desde el celular." / "Restablecer acceso": "Se generará una contraseña temporal nueva para {nombre} y se cerrarán sus sesiones." Botón "Continuar". Modal "Acceso del testigo".

### RF-TES-07 · Eliminar (admin)
- Un testigo con reportes no se elimina: se retira. Borra el testigo; su usuario queda inactivo y sin sesiones. Audita `testigo_eliminado` "`testigo #{id}, cédula {c}`". Confirmación "Se borrará definitivamente a {nombre}.". Aviso "Testigo eliminado".

### RF-TES-08 · Cobertura de mesas
- Por cada puesto activo (orden municipio, nombre), con **todos** los testigos activos (los retirados no cuentan): municipio, puesto, mesas, testigos (testigos activos del puesto, tengan o no mesas), mesas cubiertas (números de mesa entre 1 y las mesas del puesto asignados a al menos un testigo), mesas sin testigo, cobertura % (cubiertas ÷ mesas × 100, redondeada al entero), lista sin testigo (números ascendentes separados por coma; "—" si ninguna; "Defina el número de mesas del puesto" si no hay mesas), mesas repetidas (asignadas a más de un testigo, números ascendentes separados por coma; "—" si ninguna). Sin mesas definidas: cubiertas = mesas distintas asignadas; mesas sin testigo y cobertura quedan vacías ("—").
- KPIs: "Testigos activos" = suma de la columna testigos; "Mesas definidas" = suma de las mesas de los puestos que las tienen definidas; "Mesas con testigo" = suma de las cubiertas **solo** de esos puestos; "Cobertura" = mesas con testigo ÷ mesas definidas × 100, redondeada al entero ("—" si no hay mesas definidas). La cobertura es una *prop* de la página de testigos (`?vista=cobertura`), calculada en PostgreSQL.
- UI: KPIs "Testigos activos", "Mesas definidas", "Mesas con testigo", "Cobertura" (ámbar si < 100 %); tabla Puesto/Mesas/Testigos/Cobertura/Mesas sin testigo/Mesas repetidas; vacío "No hay puestos de votación cargados."; nota "Para calcular la cobertura, el administrador define cuántas mesas tiene cada puesto en Listas → Puestos de votación → Mesas.".

- Soporte (RF-TES-01…09): gestiona los testigos como el administrador; no se salta ninguna regla (mesas, cédula única, un retirado no recibe acceso, con reportes no se elimina).

### RF-TES-09 · Exportar testigos
- Libro con hojas "Testigos" (columnas: Nombre completo, Cédula, Teléfono, Correo, Municipio, Puesto de votación, Mesa(s), Responsabilidad, Observaciones, Registrado por, Estado Activo/Retirado; respeta el alcance) y "Cobertura de mesas" (Municipio, Puesto de votación, Mesas del puesto, Testigos, Mesas cubiertas, Mesas sin testigo, Cobertura %, Mesas sin testigo (números), Mesas con más de un testigo). Títulos "Testigos electorales — {APP} — generado {fecha} por {código}" y "Cobertura de mesas — …". Archivo `testigos-{AAAA-MM-DD}.xlsx`. Audita `exportacion` "`testigos ({n} filas)`".

---

## 10. Día de la elección (DIA)

### RF-DIA-01 · Contexto del testigo
- El usuario testigo debe tener un testigo **activo** enlazado (Gate `reportar-e14`); si no, se rechaza con la indicación de comunicarse con la coordinación.
- Mesas permitidas: las asignadas; si no tiene, 1..mesas del puesto; si el puesto no tiene mesas, sin límite (entrada libre "Mesa a reportar" / "Número de mesa", botón "Reportar esta mesa", máx. 500).

### RF-DIA-02 · Mis mesas
- Datos: testigo (nombre, puesto, municipio, responsabilidad, mesas asignadas), mesas permitidas, reportes propios (id, mesa, urna, hora local, cliente_id), candidatos activos.
- UI: tarjeta con puesto, municipio y responsabilidad; botón por mesa "Mesa {n}": "Sin reportar" / "Enviada HH:MM" (verde) / "Pendiente de envío" (ámbar). Avisos: "{n} reporte(s) guardado(s) en este celular esperando señal. Se enviarán solos; no cierre la app." + "Reintentar ahora"; sin candidatos "La coordinación aún no ha cargado los candidatos del E-14. Podrá reportar cuando estén listos."; ayuda "Cuando el jurado termine el conteo y firme el formulario E-14, tome la foto y digite los votos de cada mesa.". Sin señal muestra la última información descargada con aviso "Sin señal: está viendo la última información descargada.".

### RF-DIA-03 · Detalle de mi mesa
- Reporte propio de (testigo, puesto, mesa) sin foto ni ids internos, con hora local y votos por candidato; o `null`.

### RF-DIA-04 · Enviar reporte E-14
- La mesa debe ser un entero; si hay mesas permitidas debe estar entre ellas; sin límite, máximo 500.
- `cliente_id` válido `^[a-z0-9-]{8,64}$` (insensible a mayúsculas). Si existe un reporte previo con el mismo `cliente_id` ⇒ responde OK con `repetido: true` y sin cambios (idempotencia). Esta ruta es JSON (doc 05).
- Sin candidatos activos no se puede reportar (texto sugerido: "La coordinación aún no ha cargado los candidatos del E-14.").
- Votos de **cada** candidato activo, `votos_urna`, `blanco`, `nulos`, `no_marcados` obligatorios, enteros entre 0 y 5000; `sufragantes` opcional (mismo rango). Se validan con reglas estándar (`required|integer|between:0,5000`) y nombres de campo dinámicos por candidato (`attributes`): "los votos de {candidato}", "el total de sufragantes (E-11)", "el total de votos en la urna", "los votos en blanco", "los votos nulos", "los votos no marcados".
- Observaciones ≤ 500. Primera vez exige foto; foto JPG, PNG o WEBP verificada por contenido, de hasta **1,5 MB** (error de validación en el campo foto). La foto se guarda **tal como llega** (el celular ya la redujo y le quitó los metadatos): el servidor no la vuelve a codificar, para no gastar CPU en el pico del Día E; se entrega siempre con su tipo verificado, `nosniff` y sin caché.
- Límite: 30 envíos por minuto y usuario (limitador con nombre `reportes`); alcanza para vaciar una cola de varias mesas. Al superarlo responde 429 y la cola se detiene conservando los reportes (RF-DIA-05).
- Inserta o reemplaza (único por testigo+puesto+mesa), reemplaza los votos, actualiza `actualizado_en` (precisión de milisegundos), borra la foto anterior si se cambió (y la nueva si falla la transacción). Audita `e14_reportado` / `e14_corregido` "`{puesto} mesa {n}`".
- Respuesta `alertas` (RF-DIA-06 a y b).
- UI: encabezado "Mesa {n}" con "‹ Volver"; pasos "1. Foto del formulario E-14" (dos botones: "Tomar foto del E-14"/"Tomar otra foto" con la cámara trasera `capture="environment"`, y "Subir desde la galería" para una foto tomada antes, JPG/PNG/WEBP/HEIC; "Aún no ha tomado la foto"; ver **foto del E-14** abajo; "Que se vea completo, derecho y legible, con las firmas. Solo el formulario E-14: no fotografíe tarjetones.") y "2. Votos según el E-14" (Total sufragantes (formulario E-11) opcional, Total votos en la urna, un campo por candidato, Votos en blanco, Votos nulos, Votos no marcados, Observaciones con placeholder "Reclamaciones, novedades en la mesa…"). Indicador de cuadre en vivo: "Suma de votos: {s}" / "✓ La suma ({s}) coincide con los votos en la urna." / "✕ La suma ({s}) no coincide con los votos en la urna ({u}). Revise antes de enviar.". Validación previa en cliente: foto ("Tome la foto del formulario E-14.") y "Escriba {campo} (si no hubo, escriba 0).". Botón "Enviar reporte" / "Enviar corrección"; aviso de ya enviada "Esta mesa ya fue enviada a las HH:MM. Si corrige algo, se reemplaza el reporte anterior."; foto previa: "Ya hay una foto enviada. Tome otra solo si necesita reemplazarla.". Éxito: "✓ Mesa {n} enviada" o "Mesa {n} enviada. Atención: {alertas}" y vuelve a Mis mesas.

- **Foto del E-14** (cliente): se reduce antes de enviarla a **2.000 px** en el lado largo, **JPEG al 80 %**, a color (peso esperado 300–500 KB). Si pasa de 1,5 MB se reintenta al 70 % y al 60 %; si aún pesa más: "La foto quedó demasiado pesada. Tómela de nuevo, más cerca del formulario.". Al pasar por el lienzo se eliminan los metadatos (ubicación GPS, modelo del celular). Antes de enviar se ve la foto con la nota "Revise que se lean los números y las firmas. Si sale borrosa, tómela de nuevo. ({n} KB)". Espacio estimado: 1.000 mesas ≈ 400 MB.

### RF-DIA-05 · Cola offline (cliente)
- **Primero se guarda, después se envía** (decisión del dueño, 2026-11-06): al enviar, el reporte se escribe en IndexedDB (BD `referenciados`, almacén `pendientes`, clave `cliente_id`, con `usuario` y `guardado_en`; si IndexedDB no está disponible, en memoria) y sale de allí cuando el servidor lo confirma o lo rechaza; una respuesta que no sea del servidor (portal cautivo de un wifi) no confirma nada. Así, cerrar la app o apagar el celular durante el envío no lo pierde. Si el envío falla por red se avisa "Sin señal: el reporte quedó guardado en este celular y se enviará solo cuando vuelva la conexión."; si tampoco carga Mis mesas: "Sin señal. Sus reportes guardados se enviarán cuando vuelva la conexión." + "Volver a mis mesas".
- Sincroniza al evento `online`, cada 20 s y al iniciar sesión como testigo, **en cualquier pantalla de la app** (Mis mesas, Mi cuenta…; decisión del 2026-10-20); solo los del usuario actual; sin concurrencia; se detiene ante falta de red, cuando la sesión terminó, ante el límite de envíos (429) o ante una falla del servidor (5xx: servidor saturado el Día E), y conserva el resto; si el servidor **rechaza** el reporte (validación, permiso) lo descarta y avisa "No se pudo enviar la mesa {n}: {error} Vuelva a llenar ese reporte." (confirmado el 2026-10-20: no se guarda como borrador; el rechazo viene de un dato inválido y el testigo lo vuelve a llenar); al terminar "{n} reporte(s) pendiente(s) enviado(s)" y refresca Mis mesas.
- Como en las consultas (D-2), si al enviar la sesión terminó (o se pasó el límite de envíos) el reporte también se guarda en la cola, con el aviso "Su sesión terminó: el reporte quedó guardado en este celular. Ingrese de nuevo para enviarlo." (o el de sin señal), y se envía al volver a ingresar.
- Al abrir una mesa con reporte en cola, se precarga desde la cola ("Este reporte está guardado en el celular esperando señal.").
- La app se abre sin señal gracias al *service worker* (RF-SIS-08).

### RF-DIA-06 · Alertas
- (a) "La suma de votos ({s}) no coincide con los votos en la urna ({u})." — suma = candidatos + blanco + nulos + no marcados.
- (b) "Hay más votos en la urna ({u}) que sufragantes ({s})." — solo si hay sufragantes.
- (c) Varios reportes de la misma (puesto, mesa) con cifras distintas (urna, blanco, nulos, no marcados y votos por candidato) ⇒ en todos "Otro testigo reportó cifras distintas para esta misma mesa.".

### RF-DIA-07 · Tablero Día E (sup.)
- Alcance RN-04: todo el tablero (lista, principal, alertas, consolidado y avance) se calcula **solo con los reportes que el usuario puede ver**; por eso el tablero de un coordinador puede diferir del del administrador.
- Reportes con puesto, municipio, mesa, sufragantes, urna, blanco, nulos, no marcados, observaciones, hora local, testigo y teléfono, votos, alertas, `principal`, total candidatos (suma de sus votos por candidato). La **hora** de un reporte es su última modificación: la de la última corrección o, si nunca se corrigió, la del envío. Orden: hora de la más reciente a la más antigua; empate por id descendente. Máx. 400 en la respuesta (los más recientes).
- **Principal**: para cada (puesto, mesa), entre los reportes visibles, es principal el de **hora más reciente**, comparada con precisión de milisegundos; si dos tienen exactamente la misma hora, gana el de **id mayor** (el creado después). Solo los principales cuentan en el consolidado, en las mesas reportadas y en el avance. Los demás se muestran con el chip "Reemplazado" y en el Excel con "No (hay un reporte más reciente)".
- **Consolidado** = suma de los principales por candidato, más blanco, nulos, no marcados y urna. Lista los candidatos activos (aunque sumen 0) y los inactivos que tengan votos (> 0) en algún principal. Porcentaje de cada candidato = sus votos ÷ (votos de todos los candidatos + votos en blanco) × 100, redondeado a 1 decimal (0 si el divisor es 0). Orden: votos de mayor a menor; empate por el orden del tarjetón.
- **Avance por puesto**: admin, todos los puestos activos; coordinador, los puestos activos donde está asignado alguno de los testigos que él registró (activo o retirado). Orden: municipio y luego puesto. Por puesto: mesas (definidas o vacío), reportadas (mesas distintas del puesto con un principal), pendientes (números de 1 a las mesas del puesto sin principal, ascendentes y separados por coma; "—" si no falta ninguna; "Defina las mesas del puesto" si no tiene mesas definidas).
- Cifras: `mesas_total` = suma de las mesas definidas de los puestos del avance; `mesas_reportadas` = número de principales; KPI "Mesas reportadas (p %)" con p = mesas_reportadas ÷ mesas_total × 100 redondeado al entero (sin porcentaje ni "/ total" si `mesas_total` es 0); `votos_urna`, `blanco`, `nulos`, `no_marcados` = sumas de los principales; `candidatos` = número de candidatos activos; `alertas` = número de reportes visibles (principales o no) con al menos una alerta.
- La alerta (c) de RF-DIA-06 compara solo reportes visibles para el usuario.
- UI: título "Día de la elección", botones "Actualizar" y "⬇ Excel"; ayuda "Reportes del E-14 enviados por los testigos desde las mesas. Se actualiza solo cada 30 segundos."; KPIs "Mesas reportadas[ (p %)]" (`x / y`), "Votos en la urna", "Votos en blanco", "Reportes con alerta"; tarjeta "Conteo consolidado" con nota "Suma de los E-14 reportados. Es un conteo de la campaña, no un resultado oficial.", barras por candidato "{votos} · {p} %", "Nulos: …", "No marcados: …", vacío "Aún no hay reportes."; tabla "Avance por puesto"; lista "Reportes recibidos ({n})" con "{puesto} · Mesa {n}", chips "Cuadra"/"Revisar"/"Reemplazado", testigo, "Hora HH:MM", "Urna {n}", alertas en rojo y botón "Ver E-14"; vacío "Todavía no han llegado reportes.". Sin candidatos: "Cargue los candidatos del E-14 en Listas para que los testigos puedan reportar." (admin) o "El administrador aún no ha cargado los candidatos del E-14.". **Refresco automático cada 30 s** (`usePoll`, recarga de la página) mientras la vista está abierta (se detiene al salir).

### RF-DIA-08 · Detalle y foto del reporte (sup.)
- Detalle con votos por nombre de candidato y alertas (recarga parcial de la página del tablero, `?reporte={id}`); foto con alcance (fuera de alcance ⇒ inexistente). Modal "{puesto} · Mesa {n}" con municipio, "Testigo: {n}", "Tel. {t}", hora, alertas, foto (enlace a tamaño completo, "Toque la foto para verla en tamaño completo."), tabla Sufragantes (E-11), Votos en la urna, candidatos, En blanco, Nulos, No marcados ("—" si nulo), observaciones.

### RF-DIA-09 · Exportar Día E (sup.)
- Hojas: **Consolidado** ("Consolidado E-14 — {r} de {t|?} mesas — {fecha}": Candidato o lista, Votos, % de votos válidos + filas Votos en blanco, Votos nulos, No marcados, Total votos en la urna); **Mesas** ("Reportes por mesa — {fecha}": Municipio, Puesto, Mesa, Testigo, Teléfono, Hora, Sufragantes E-11, Votos en la urna, una columna por candidato, Blanco, Nulos, No marcados, Cuenta en consolidado "Sí"/"No (hay un reporte más reciente)", Alertas, Observaciones); **Avance por puesto** ("Avance por puesto — {fecha}": Municipio, Puesto, Mesas, Reportadas, Mesas pendientes). La hoja Mesas trae **todos** los reportes visibles (sin el límite de 400), en el orden del tablero. Archivo `dia-e-{AAAA-MM-DD}.xlsx`. Audita `exportacion` "`día E ({n} reportes)`".

---

## 11. Auditoría (AUD) — admin

### RF-AUD-01 · Consultar
- Filtros: usuario ("Todos los usuarios"), acción ("Todas las acciones"). 100 por página, orden id desc. Columnas: Fecha (local), Usuario (`código · nombre` o "—"), Acción (etiqueta), Detalle, IP. Lista de acciones existentes para el filtro. Paginación "‹ Más recientes · {n} eventos · Anteriores ›". Ayuda "Todo lo que se hace en la aplicación queda registrado: quién, qué, cuándo y desde qué conexión.".

- Las listas de los filtros traen solo lo que existe en la auditoría; el usuario de soporte no aparece en el selector (RN-20), pero sus acciones sí se ven con su código. Una página que ya no existe lleva a la última.
- Soporte: consulta la auditoría como el administrador (solo lectura; la auditoría no se edita).

### RF-AUD-02 · Acciones y etiquetas
| Acción | Etiqueta | Acción | Etiqueta |
|---|---|---|---|
| inicio_sesion | Inicio de sesión | usuario_creado | Usuario creado |
| cierre_sesion | Cierre de sesión | usuarios_importados | Carga masiva |
| login_fallido | Intento fallido | usuario_editado | Usuario editado |
| cuenta_bloqueada | Cuenta bloqueada | clave_restablecida | Contraseña restablecida |
| cambio_clave | Cambio de contraseña | sesiones_cerradas | Sesiones cerradas |
| registro | Registro | lista_agregada | Lista: agregar |
| registro_duplicado | Registro duplicado | lista_editada | Lista: editar |
| edicion | Edición | lista_eliminada | Lista: eliminar |
| descarte | Descarte | admin_inicial_creado | Admin inicial |
| restauracion | Restauración | testigo_registrado | Testigo registrado |
| eliminacion_definitiva | Eliminación | testigo_editado | Testigo editado |
| cruce_resuelto | Cruce resuelto | testigo_retirado | Testigo retirado |
| exportacion | Exportación a Excel | testigo_activado | Testigo reactivado |
| | | testigo_eliminado | Testigo eliminado |

**MEJORA-01** (nuevas etiquetas): ficha_actualizada "Ficha actualizada", foto_lider "Foto de líder", foto_lider_eliminada "Foto de líder eliminada", importacion "Importación de Excel", acceso_testigo_creado "Acceso de testigo creado", candidatos_agregados "Candidatos: agregar", candidato_editado "Candidato editado", candidato_eliminado "Candidato eliminado", e14_reportado "E-14 reportado", e14_corregido "E-14 corregido", admin_restablecido_consola "Admin restablecido (consola)", admin_creado_consola "Admin creado (consola)".

**MEJORA-06** (usuario de soporte, RN-20): soporte_creado_consola "Soporte creado (consola)", soporte_restablecido_consola "Soporte restablecido (consola)".

**Consultas** (RF-CON): consulta_creada "Consulta: crear", consulta_editada "Consulta: editar", consulta_cerrada "Consulta: cerrar", consulta_reabierta "Consulta: reabrir", consulta_eliminada "Consulta: eliminar", consulta_restaurada "Consulta: restaurar", consulta_asignaciones "Consulta: asignar barrios", consulta_resultados_vistos "Consulta: ver resultados", consulta_respuesta_anulada "Consulta: anular respuesta", consulta_respuesta_restaurada "Consulta: restaurar respuesta", consulta_revision_aceptada "Consulta: aceptar respuesta por revisar", consulta_revision_descartada "Consulta: descartar respuesta por revisar", consulta_exportada "Consulta: descarga en Excel".

**Migración** (RF-SIS-09): migracion_legado "Migración del sistema anterior".

**MEJORA-12** (RF-LIS-08): puestos_importados "Puestos: cargar Excel".

**Agenda** (RF-AGE): agenda_creado "Agenda: crear evento", agenda_editado "Agenda: editar evento", agenda_reprogramado "Agenda: reprogramar", agenda_realizado "Agenda: evento realizado", agenda_cancelado "Agenda: cancelar evento", agenda_recordatorio "Agenda: recordatorio enviado", agenda_ajustes "Agenda: ajustes", agenda_exportada "Agenda: descarga en Excel".

**Almacén** (RF-ALM): insumo_creado "Insumo: crear", insumo_editado "Insumo: editar", almacen_entrada "Almacén: entrada", almacen_entrega "Almacén: entrega", almacen_devolucion "Almacén: devolución", almacen_anulacion "Almacén: anular movimiento", almacen_cedula "Almacén: buscar cédula", almacen_recibido "Almacén: recibido confirmado", almacen_exportado "Almacén: descarga en Excel".

---

## 12. Mi cuenta (CTA)

### RF-CTA-01
- Muestra nombre, "{Rol} · Código {c} · Usuario {u}", "Coordinador: {código} · {nombre}" si tiene; botón "Cerrar sesión"; tarjeta "Cambiar contraseña" (RF-AUT-05) con campos "Contraseña actual", "Nueva contraseña" (nota "Mínimo 8 caracteres, con letras y números."), "Repita la nueva contraseña" y botón "Guardar contraseña".

### RF-CTA-02 · Correo y recordatorios (coordinador de agenda y candidato)
- Tarjeta "Recordatorios de la agenda" para quien los recibe (RF-AGE-07): campo **Correo** (opcional, formato de correo, ≤ 120, se guarda en minúsculas) y la casilla "Recibir los recordatorios de la agenda en mi correo" (marcada por defecto; desmarcarla es salirse). Botón "Guardar". Aviso "Datos guardados". No se audita (son datos propios).

---

## 13. Sistema (SIS)

| ID | Requisito |
|---|---|
| RF-SIS-01 | Endpoint de salud público estándar `/up` de Laravel (lo usa el monitor de Forge). No existe `/salud`. |
| RF-SIS-02 | Nombre de la aplicación (`APP_NAME`, por defecto **ELECTUM DATA**) público para el título del login y del documento. |
| RF-SIS-03 | `robots.txt` `Disallow: /`, meta y cabecera `noindex, nofollow`. |
| RF-SIS-04 | Manifest PWA: nombre y nombre corto `APP_NAME` (por defecto "ELECTUM DATA"), `display: standalone`, `start_url: /`, `background_color #0A0F2C`, `theme_color #0A0F2C`, icono SVG de la marca ELECTUM DATA (cuadro redondeado `#0A0F2C` con la "E" en degradado azul y tres barras en degradado azul–violeta; archivo de la marca en `public/`). La interfaz usa la identidad visual que sale de ese ícono (D-9): colores, fuentes y navegación en doc 06 §1–3. |
| RF-SIS-05 | Respaldos automáticos cada `RESPALDO_CADA_HORAS` (24) conservando en cada destino los `RESPALDOS_CONSERVAR` (30) más recientes, salvo en el disco del propio servidor, que conserva `RESPALDOS_CONSERVAR_LOCAL` (7): cada respaldo trae todas las fotos y con miles de E-14 el disco se llenaría (el más reciente nunca se borra); respaldo manual por comando (`backup:run`). Con menos de 24 horas se respalda a la hora en punto cada tantas horas; con 24 o más, a las 02:00 hora Colombia cada tantos días completos (máximo 28). Un respaldo interrumpido no bloquea más de un turno. Cada respaldo es un zip verificado (se abre y trae todos los archivos) con la base de datos completa (las tablas de sesiones y caché van sin su contenido) y los archivos privados (fotos de fichas y E-14), cifrado con `BACKUP_ARCHIVE_PASSWORD`; mientras se arma, sus temporales solo los lee el usuario del servidor. Revisión diaria: un fallo (también no poder borrar un respaldo viejo), o un último respaldo más viejo que el período más un día, se avisa por correo a `BACKUP_CORREO` si está definido (sin él no se envía nada). `campana:verificar` falla si los respaldos salen del servidor sin contraseña y advierte en producción si los del servidor no se cifran. **MEJORA-05**: copia fuera del servidor (Spaces, privado) cuando `AWS_BUCKET` está configurado. Soporte: no aplica (los respaldos no tienen pantalla; se manejan por consola). |
| RF-SIS-06 | Al cambiar de pantalla se cierran los modales abiertos y se detienen temporizadores (Día E). |
| RF-SIS-08 | **App sin señal**: un *service worker* guarda los archivos de la app (HTML, CSS, JS, iconos y datos geográficos estáticos) para que testigos y encuestadores la abran sin señal, si la abrieron antes con conexión y por HTTPS. Estrategia: primero la red; si falla, tarda más de 5 s o responde con error del servidor, la copia. **No guarda respuestas de datos** (JSON ni envíos). Excepción (decisión del 2026-10-18, F14): guarda la página de Mis mesas, de Mis barrios, de Ayuda (testigos y encuestadores, RF-SIS-11) y del ingreso **del usuario actual**, que incluye lo que esa persona ve en ellas. Esas copias se borran al salir, cuando la sesión termina por cualquier motivo o cuando ingresa otra persona en el mismo celular. |
| RF-SIS-09 | **Migración desde el sistema anterior** (condicional, F17, doc 10): `php artisan legado:importar {base} {archivos}` pasa a esta versión los datos de una campaña que usaba el sistema anterior (base SQLite de la versión 2.0.0, esquema 4). Solo corre sobre una instalación sin datos de campaña (después de `migrate --seed` y antes de `campana:instalar`), lee la base anterior sin modificarla y trabaja en **una transacción**: ante cualquier error no queda nada a medias. Conserva los IDs de usuarios, registros, testigos, reportes, consultas, respuestas y auditoría; los municipios se emparejan por departamento y nombre. Lo que el sistema anterior permitía y este no (nombres de listas o candidatos que solo difieren en mayúsculas, textos más largos que el máximo, mesas vacías…) se resuelve según doc 10 §2 y queda en el informe. Copia las fotos al disco privado con permisos de solo el dueño. Al final imprime los conteos (antes y después) y las cifras del resumen (registros, personas, duplicadas, sin mesa) para compararlas, y audita `migracion_legado` con los conteos. `--simular` hace todo y deshace al final (sin copiar fotos), para revisar el informe antes del corte. Soporte: no aplica (consola). |
| RF-SIS-10 | **Claves del sistema anterior** (opción A de doc 10 §3): una cuenta importada conserva su contraseña. Al ingresar con ella, se verifica con el formato anterior (scrypt) y se guarda de inmediato con Argon2id, así que el formato anterior se usa una sola vez por cuenta. Una clave heredada mal formada nunca entra. Todo lo demás del ingreso (bloqueo, auditoría, clave temporal) es igual que en RF-AUT-01. |

### RF-SIS-07 · Menú por rol

El menú principal muestra, **en este orden**, solo las pantallas del rol:

| Pantalla (rótulo) | Admin | Coordinador | Líder | Testigo | Encuestador | Almacenista | Coord. de agenda | Candidato | Requisitos |
|---|---|---|---|---|---|---|---|---|---|
| Inicio | ✓ | ✓ | ✓ | | | | | ✓ | RF-INF-06 (MEJORA-07) |
| Registrar | ✓ | ✓ | ✓ | | | | | | RF-REF-01 a RF-REF-04, RF-REF-10 |
| Registros (líder: **Mis registros**) | ✓ | ✓ | ✓ | | | | | ✓ | RF-REF-05 a RF-REF-09, RF-IMP |
| Duplicados | ✓ | ✓ | | | | | | | RF-DUP |
| Testigos | ✓ | ✓ | | | | | | | RF-TES |
| Día E | ✓ | ✓ | | | | | | ✓ | RF-DIA-07 a RF-DIA-09 |
| Informes (líder: **Mi resumen**) | ✓ | ✓ | ✓ | | | | | ✓ | RF-INF |
| Mapa | ✓ | ✓ | | | | | | ✓ | RF-MAP |
| Almacén | ✓ | | | | | ✓ | | ✓ | RF-ALM-02 a RF-ALM-08, RF-ALM-10 |
| Mis insumos | | ✓\* | ✓\* | | | | | | RF-ALM-09 |
| Agenda | ✓ | | | | | | ✓ | ✓ | RF-AGE-02 a RF-AGE-08 |
| Consultas | ✓ | | | | | | | ✓ | RF-CON-01 a RF-CON-10, RF-CON-13 |
| Usuarios (coordinador: **Mis líderes**) | ✓ | ✓ | | | | | | ✓ (solo lectura, 2026-10-21) | RF-USU, RF-FIC |
| Listas | ✓ | | | | | | | | RF-LIS |
| Auditoría | ✓ | | | | | | | | RF-AUD |
| Mis mesas | | | | ✓ | | | | | RF-DIA-01 a RF-DIA-05 |
| Mis barrios | | | | | ✓ | | | | RF-CON-11, RF-CON-12 |
| Ayuda | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | RF-SIS-11 |
| Mi cuenta | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | RF-CTA |

- Pantalla de entrada tras ingresar (`/`): la primera del menú del rol (Inicio para el administrador y el coordinador; para el testigo, Mis mesas; para el encuestador, Mis barrios; para el almacenista, Almacén; para el coordinador de agenda, Agenda; para el candidato, Inicio), salvo el **líder, que entra a Registrar** aunque Inicio esté primero en su menú (MEJORA-07). Ayuda nunca es la pantalla de entrada (un testigo sin testigo activo enlazado sigue entrando a Mi cuenta).
- \* **Mis insumos** aparece solo cuando la persona tiene al menos una entrega del almacén a su nombre (RF-ALM-09).
- La pantalla actual se marca en el menú. Siempre se ven el nombre de la campaña (`APP_NAME`), "{código} · {nombre}" del usuario y la etiqueta de su rol.
- Presentación (D-9, doc 06 §3): en el celular, el menú es una barra inferior con hasta cuatro destinos; si el rol tiene más, van las tres primeras pantallas y "Menú", que muestra todas. Desde 1024 px es un menú lateral agrupado (Operación, Equipo, Inteligencia, Sistema; "Mi cuenta" al final) que conserva este orden dentro de cada grupo.
- Fuera del marco con menú: el ingreso (RF-AUT-01) y el cambio de contraseña obligatorio (RF-AUT-04).
- Abrir la dirección de una pantalla que no está en el menú del rol se rechaza por permisos (403, página de error estándar; doc 03 §8), no con una redirección silenciosa. Con clave temporal pendiente, primero se lleva a cambiarla (RF-AUT-04).
- Cada capacidad por rol del inventario de doc 01 §5 tiene su requisito en este documento; la columna "Requisitos" indica dónde.

### RF-SIS-11 · Ayuda por rol
- Decisión del dueño (2026-10-20): una pantalla **Ayuda** (`/ayuda`) en el menú de todos los roles, antes de "Mi cuenta", con la guía de uso **solo del rol de quien la abre** (el soporte ve la del administrador) y, al final, lo común a todos (Mi cuenta y contraseña, datos personales).
- Encabezado "Ayuda" y la introducción "Lo que puede hacer con su usuario de {rol}, paso a paso. Si algo no funciona como dice aquí, avísele a la coordinación de la campaña.".
- Una sección por tarea, con título, un texto corto y, si hace falta, pasos numerados. Las secciones se abren al tocarlas; la primera viene abierta. Los textos viven en `lang/es/ayuda.php` y nombran los botones tal como aparecen en la app; el dueño y su socio los revisan.
- Todo rol tiene su guía: un rol nuevo (almacén, agenda, candidato) se agrega con la suya. El almacenista tiene la suya (RF-ALM); la del administrador explica el almacén y la del coordinador y el líder, Mis insumos. El coordinador de agenda tiene la suya (RF-AGE) y la del administrador explica la agenda.
- Testigos y encuestadores la pueden abrir sin señal (RF-SIS-08): la página guarda su copia sola para ellos. Si otra persona la abre cargando la dirección completa, el *service worker* también guarda la copia; es solo texto de ayuda y se borra al salir como las demás. No se audita.
- El texto de "A otro administrador…" de la guía del admin supone RF-USU-09.

---

## 14. Requisitos no funcionales (RNF)

| ID | Requisito |
|---|---|
| RNF-01 | **Mobile first**: usable a 360 px de ancho con una mano; objetivos táctiles ≥ 44 px; inputs ≥ 46 px y 16 px de fuente (evita zoom de iOS); `inputmode` numérico/teléfono; respeta `safe-area-inset`; modales como *bottom sheet* en móvil. |
| RNF-02 | **Rendimiento**: listado de registros < 300 ms con 100.000 referidos; tablero Día E < 1 s con 2.000 reportes; exportaciones en *streaming*. |
| RNF-03 | **Carga Día E**: soportar cientos de testigos enviando fotos (300–500 KB, máximo 1,5 MB) en minutos; subir el servidor a 4 GB ese día. |
| RNF-04 | **Seguridad**: CSRF, cabeceras (CSP sin `unsafe-inline`, HSTS, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy: no-referrer`, `Permissions-Policy` sin cámara/micrófono/geolocalización/pago (la foto del E-14 y de la ficha usa `<input capture>`, que abre la cámara del celular y no necesita ese permiso), COOP/CORP `same-origin`), contraseñas Argon2id, permisos verificados en servidor, fotos privadas, límites de tamaño. |
| RNF-05 | **Privacidad** (Ley 1581 de 2012): autorización registrada por referido; datos mínimos; borrado al cerrar campaña. Fotos del E-14 sin metadatos. Consultas anónimas y de uso interno (RN-19). El mapa solo muestra totales por zona: no se guardan direcciones ni coordenadas de personas. |
| RNF-06 | **Accesibilidad** WCAG 2.2 AA: etiquetas asociadas, `aria-live` en avisos y estado de cédula, foco en primer campo de modales, `Escape` y clic fuera cierran modales, contraste AA. |
| RNF-07 | **Disponibilidad**: respaldos diarios verificados; restauración documentada; despliegues sin caída. |
| RNF-08 | **Calidad**: todas las pruebas de *feature* de cada RF en verde; cobertura ≥ 80 % en acciones y servicios; PHPStan nivel 7 (incluye `tests/`); sin errores de TypeScript. |
| RNF-09 | **Idioma**: es-CO; números con separador de miles colombiano (`toLocaleString('es-CO')`). |
| RNF-10 | **Impresión**: al imprimir se ocultan barra, acciones, filtros, pestañas y avisos; fondo blanco. |
| RNF-11 | **Monitoreo de errores**: los errores inesperados del servidor y del navegador se reportan a un servicio externo (Sentry) solo si la instalación lo configura (DSN); sin DSN no se envía nada ni se carga código de monitoreo. Nunca se envían datos personales: ni usuario, ni cookies, ni cabeceras, ni contenido de formularios, ni parámetros de la URL, ni valores de las consultas SQL; los números de 5 o más cifras (cédulas, teléfonos) y los correos se enmascaran en los mensajes. No se reportan los errores esperados (validación, 403, 404, sesión vencida, límite de envíos). Sin grabación de sesiones ni medición de rendimiento. La CSP solo admite el servidor de Sentry del DSN configurado. |
| RNF-12 | **IP real detrás de un proxy**: la IP del usuario (límites de ingreso, auditoría) se toma de `X-Forwarded-For` solo cuando la petición llega desde un proxy de confianza: el Nginx local siempre y, si la instalación está detrás de Cloudflare (`DETRAS_DE_CLOUDFLARE`), los rangos de IP que publica Cloudflare. Desde cualquier otra dirección la cabecera se ignora. |

---

## 15. Mapa de la campaña (MAP) — admin y coordinador

### RF-MAP-01 · Acceso, alcance y filtros
- Lo ven admin y coordinador (Gate `supervisar`); el líder, el testigo y el encuestador no (403). Ver el mapa no se audita.
- Cuenta **referidos activos** del alcance RN-02 (registros, no personas: una cédula con dos líderes cuenta dos veces). Los descartados no cuentan.
- Filtros (se combinan): `coordinador` (solo admin; "Todos los coordinadores"; cualquier coordinador, activo o no; cuenta los registros del coordinador y de sus líderes) y `lider` ("Todos los líderes"; líderes de su alcance, activos o no; si hay coordinador elegido, solo los suyos). Al cambiar de coordinador se limpia el líder. Un valor fuera del alcance responde como inexistente (RN-05); un valor que no sea entero positivo se ignora.
- Encabezado "Mapa de la campaña" y ayuda "Cada zona se colorea según cuántos referidos tiene. Toque una zona para ver el detalle. Solo se muestran totales: la app no guarda direcciones.".

### RF-MAP-02 · Datos
- **Por municipio** de votación (todo el país): departamento, municipio y cantidad, de mayor a menor. **Total** = suma.
- **Por barrio o vereda** (barrios del municipio predeterminado: de la lista, activos o no, o escritos a mano en registros de ese municipio; con al menos un registro): nombre, cantidad y número de **líderes distintos** responsables en esa zona del plano (D-7): si varias entradas de la lista caen en la misma zona (p. ej. "El Prado" y "Barrio El Prado"), sus registros se suman y un líder con registros en ambas cuenta una sola vez. Por eso la coincidencia de nombres con las zonas la hace el servidor.
- **Puestos donde más votan** del municipio predeterminado: los 10 primeros (nombre de la lista o texto escrito), de mayor a menor, comparando el municipio por id (no por nombre).

### RF-MAP-03 · Niveles y presentación
- Pestañas (el nivel y los filtros se recuerdan mientras la página esté abierta; si el nivel guardado ya no existe, vuelve al primero):
  1. **"{Departamento} por municipios"** (departamento del municipio predeterminado; hoy solo hay geometría del Meta: 29 municipios, DANE). Color por municipio. Ficha al tocar: nombre y "{n} referidos votan aquí" / "Sin referidos". Cifras: "Referidos" y "Municipios con gente" (todos los municipios con referidos, también los de otro departamento). Ranking "Dónde votan (municipio)" (10 primeros; los de otro departamento como "Nombre (Departamento)") con barra proporcional al primero. Nota "{n} referido(s) votan fuera del {Departamento}." si hay. Leyenda "Referidos por municipio". Fuente: "Límites municipales: DANE (Marco Geoestadístico Nacional)".
  2. **"{Municipio} por veredas"** (solo si el municipio predeterminado tiene mapa, RF-MAP-04): veredas + zona "Casco urbano" + borde del municipio. Ficha: "Vereda {nombre}" con "{n} referidos" y "{n} líder(es)", o "Sin referidos"; casco: "Casco urbano", "{n} referidos en barrios", "Vea el detalle en la pestaña del casco urbano". Cifras "Referidos en {Municipio}" y "Veredas con gente". Ranking "Casco urbano y veredas" (10 primeros, siempre incluye el casco). Leyenda "Referidos por vereda". Fuente del plano.
  3. **"{Municipio}: casco urbano"**: barrios sobre el plano oficial en gris. Ficha "Barrio {nombre}" con "{n} referidos" y "{n} líder(es)", o "Sin referidos". Cifras "Referidos en el casco" y "Barrios con gente". Rankings "Barrios" (10) y "Puestos donde más votan ({Municipio})" (10; se oculta si no hay). Leyenda "Referidos por barrio". Fuente del plano.
- **Escala de color** (los tres niveles): sin dato o 0 ⇒ gris `#E6EAF2`; con n > 0, intensidad = 0,08 + 0,92 × (n / máximo)^0,55 (tope 1; máximo ≥ 1), interpolada en azules de la marca (D-9) entre `#DCE7FF` (0), `#A9C6FF` (0,25), `#6E9EFF` (0,50), `#3D6BF0` (0,75) y `#2B2FB8` (1). Leyenda con degradado y extremos "1" y el máximo (es-CO). En el nivel 2 la escala llega hasta el mayor entre el total del casco y la vereda más alta; el casco se colorea con su total (sin referidos, gris) y se dibuja encima de las veredas.
- **Rótulos**: el nombre de la zona solo si cabe y no se encima con otro; prioridad a las zonas con más referidos (el casco siempre primero); en zonas con varias formas, en la más grande; tamaño constante en pantalla con cualquier zoom.
- **Interacción**: botones "+" ("Acercar", 60 %), "−" ("Alejar") y "Todo" ("Ver todo el mapa"); rueda centrada en el puntero; arrastre con ratón o un dedo (umbral ~3 px; soltar tras arrastrar no abre la ficha); **pellizco con dos dedos** para acercar/alejar (D-5). Zoom máximo 8×, nunca más lejos que la vista inicial. Tocar una zona la resalta y abre la ficha; tocar fuera la cierra.
- **Accesibilidad**: el mapa tiene texto alternativo descriptivo; los rankings son la alternativa textual completa; los controles tienen etiqueta accesible.
- **Diseño**: < 960 px una columna (mapa y debajo el panel); ≥ 960 px mapa + columna lateral de 320 px. Altura del mapa fija (casco urbano más alto).
- Errores: "No se pudo cargar el mapa. Revise la conexión.".
- **Coincidencia de nombres** barrio ↔ zona del plano (niveles 2 y 3): se normalizan ambos (1) sin tildes ni diacríticos ("ñ" → "n"), (2) minúsculas, (3) todo lo que no sea letra o número pasa a espacio, espacios colapsados y recortados, (4) se quita **un** prefijo inicial: barrio, vereda, urbanizacion, urb, conjunto, b, br, vda; (5) se quita **un** artículo inicial: el, la, los, las; (6) equivalencias: los alias que declara cada zona en su archivo de mapa (doc 04 §7; San Martín: "Cuarto Centenario" y "4 Centenario" = "IV Centenario", "11 de Noviembre" = "Once de Noviembre"). Si el nombre de la lista empieza por "Vereda " o "Vda"/"Vda." + espacio se busca primero entre las veredas y luego entre los barrios; si no, al revés. Varias entradas de la lista que caen en la misma zona se suman. Aviso de no ubicados (solo zonas con referidos): "{n} barrio(s) o vereda(s) de la lista no se encontraron en el plano: {hasta 12 nombres}{…}. Revise que el nombre en Listas sea igual al del mapa.".
- **Privacidad**: solo totales por zona; no hay capa de testigos ni de puestos (no tienen coordenadas).

### RF-MAP-04 · Datos geográficos
- Recursos estáticos de la aplicación (no datos de la campaña), en el **formato de mapas de doc 04 §7**, tomado de San Martín: un archivo por departamento (límites municipales) y un archivo por municipio (veredas con casco urbano y borde; barrios del casco con plano de fondo opcional). Se sirven como archivos estáticos (cacheables, RF-SIS-08).
- **Todo depende del municipio predeterminado** (RN-13) y de los archivos presentes, nunca de nombres fijos en el código (D-6): el nivel 1 existe si hay archivo de su departamento; los niveles 2 y 3 si hay archivo del municipio (el 3 solo si trae barrios). Sin ningún archivo, la página muestra solo los rankings y el aviso "No hay mapa cargado para {Municipio}.".
- **Agregar un municipio** = agregar sus archivos en ese formato, sin cambiar código. Los archivos se producen con `php artisan mapas:importar` a partir de datos geográficos (GeoJSON) o vectorizando el plano oficial en PDF (doc 04 §7.5–7.7). Antes de publicarlos se validan con `php artisan mapas:validar` (doc 04 §7.4); una prueba automática valida todos los archivos del repositorio.
- Hoy hay: Meta (29 municipios, DANE, lienzo 900 × 900) y San Martín (28 veredas más casco y borde; 45 barrios sobre el plano oficial).
- Fuentes y limitaciones (texto de ayuda): Meta — DANE, Marco Geoestadístico Nacional; veredas — "División Político Administrativa", Secretaría de Planeación Municipal de San Martín; barrios — "Mapa de barrios y urbanizaciones" de San Martín. Barrios muy pequeños sin forma propia (p. ej. Julio Díaz, Villa Natalia, Genezaret II); San Nicolás quedó dentro de Camoa; los límites de veredas no son exactos al metro.

---

## 16. Consultas internas (CON) — admin; encuestador en campo

Reglas generales: RN-18 y RN-19. Una consulta es un sondeo interno con **las preguntas y opciones que define el administrador** (decisión del dueño y su socio, 2026-11-06; reemplaza las 5 preguntas fijas). Todas las pantallas de administración llevan el sello "USO INTERNO — NO PUBLICAR", con ese mismo texto en pantalla y en el Excel (D-4).

### RF-CON-01 · Preguntas y opciones
- Cada consulta tiene **de 1 a 50 preguntas**, en el orden que define el administrador. Cada pregunta tiene un texto de 1 a 200 caracteres y **de 2 a 50 opciones** de hasta 120 caracteres cada una.
- El encuestador toca **exactamente una opción** por pregunta. Todas las preguntas son obligatorias y siempre se hacen en el mismo orden, sin saltos condicionales. "No sabe / No responde" es una opción más, si el administrador la escribe. No hay respuestas de texto libre ni de varias opciones: alguien podría dictar un dato que lo identifique, y eso rompería RN-19.
- **Pregunta principal** (opcional, como máximo una): de ella salen "Va adelante", "Para reforzar", el cruce (RF-CON-08) y el color del mapa (RF-CON-09). Sin pregunta principal, los resultados son los porcentajes de cada pregunta.
- **Opción de la campaña** (opcional, solo una opción de la pregunta principal): reemplaza al "candidato de la campaña" y sirve para calcular dónde reforzar.
- **Plantilla al crear**: el formulario viene lleno con estas preguntas, que se pueden editar o quitar: (1) "Si las elecciones fueran hoy, ¿por quién votaría?", principal, con los candidatos activos del E-14 (en su orden) + "En blanco" + "No sabe / No responde"; (2) "¿Y su segunda opción?", con los mismos candidatos + "En blanco" + "Ninguna"; (3) "¿Qué tan decidido está?": Totalmente decidido, Puede cambiar, No ha decidido; (4) "¿Cuál es el problema más importante del municipio?": Empleo, Vías, Seguridad, Salud, Educación, Servicios públicos, Otro; (5) "Rango de edad": 18–29, 30–44, 45–59, 60 o más.

### RF-CON-02 · Listar (admin)
- Título "Consultas internas", botón "+ Nueva consulta". Aviso: "Consultas internas de la campaña: anónimas (sin nombre, cédula, teléfono ni GPS). Solo el administrador y el candidato ven los resultados. Uso interno: no se publican.". Sin encuestadores: "Aún no hay encuestadores. Créelos en Usuarios con el rol \"Encuestador\".".
- Fila: nombre, chip "Abierta"/"Cerrada", "{recibidas} de {meta} consultas", "{n} encuestador(es)", "{n} pregunta(s)", "Creada AAAA-MM-DD", botón "Abrir" y, si hay, "{n} por revisar" (RF-CON-13). Orden: la más nueva primero. Vacío: "Todavía no hay consultas.". Las consultas eliminadas no aparecen, salvo el aviso de RF-CON-04.
- Detalle: enlace "‹ Todas las consultas", sello, pestañas **Trabajo de campo · Resultados · Mapa · Barrios y metas · Configuración** (la pestaña se recuerda al cambiar de consulta; los filtros se reinician).

### RF-CON-03 · Crear y editar (admin)
- Campos: **nombre** 1–80 (RN-08; ejemplo "Ej.: Sondeo octubre — San Martín") y la lista de **preguntas**. Cada pregunta: texto, opciones (una por línea), "Pregunta principal" (al marcar una se desmarca la anterior) y los botones subir, bajar y quitar; "+ Agregar pregunta". En la pregunta principal, **opción de la campaña** (opcional, "Sin definir"; nota "Sirve para calcular los barrios para reforzar."). Nota del formulario: "Las respuestas son anónimas: no pregunte datos que identifiquen a la persona.".
- Las líneas vacías no cuentan como opciones; dos opciones de la misma pregunta, o dos preguntas de la misma consulta, que solo difieren en mayúsculas son repetidas ("La opción \"{x}\" está repetida en la pregunta {n}.", "La pregunta {n} está repetida.").
- Errores (de validación, en el campo de la pregunta afectada): "Escriba al menos una pregunta.", "Máximo 50 preguntas.", "Escriba el texto de la pregunta {n}.", "Escriba al menos 2 opciones en la pregunta {n}.", "Máximo 50 opciones en la pregunta {n}.", "Una opción de la pregunta {n} supera los 120 caracteres.", "La opción de la campaña debe estar en la pregunta principal.".
- Si la consulta **tiene respuestas** (incluidas las anuladas y las por revisar): se pueden agregar opciones y reordenar preguntas y opciones; **no** se pueden quitar ni renombrar opciones, ni agregar, quitar o cambiar el texto de las preguntas, porque los porcentajes dejarían de ser comparables: "La consulta ya tiene respuestas: puede agregar opciones y reordenar, pero no cambiar ni quitar lo existente, ni agregar preguntas." (también como aviso sobre el formulario). La pregunta principal y la opción de la campaña se pueden cambiar siempre (recalculan los resultados).
- Crear: modal "Nueva consulta" ("Cancelar"/"Crear"); al crear abre la pestaña "Barrios y metas". Audita `consulta_creada` (detalle: nombre). Editar: pestaña Configuración, "Guardar cambios", aviso "Consulta guardada", audita `consulta_editada` (nombre nuevo).

### RF-CON-04 · Cerrar, reabrir y eliminar (admin)
- Cerrar: confirmación "Cerrar consulta" / "Los encuestadores ya no podrán enviar respuestas. Las que tengan guardadas sin enviar llegarán como \"por revisar\". Los resultados se conservan."; fija `cerrada_en` (conserva la primera). Reabrir: "Reabrir consulta" / "Los encuestadores podrán volver a enviar respuestas."; borra `cerrada_en`. Auditan `consulta_cerrada` / `consulta_reabierta` (nombre). Una consulta cerrada se puede editar y reasignar.
- Eliminar: solo sin respuestas ni respuestas por revisar (el botón no aparece si hay); si no, error "La consulta ya tiene respuestas. Ciérrela en lugar de eliminarla.". Confirmación "¿Eliminar \"{nombre}\"?". Borra sus asignaciones y la marca como eliminada (`eliminada_en`): deja de aparecer, pero se conservan sus preguntas, porque un celular puede traer respuestas guardadas sin señal. Audita `consulta_eliminada` (nombre).
- Si llegan respuestas de una consulta eliminada quedan por revisar (RF-CON-13) y la lista muestra "Llegaron {n} respuesta(s) de la consulta eliminada \"{nombre}\"." con "Restaurar consulta": la consulta vuelve cerrada y sin asignaciones, y sus respuestas se revisan en su Trabajo de campo. Audita `consulta_restaurada` (nombre).

### RF-CON-05 · Barrios y metas (admin)
- Ayuda: "Cada encuestador solo puede consultar en los barrios que tenga asignados, y ve su propio avance frente a la meta.". Sin barrios: "No hay barrios ni veredas en Listas. Cárguelos en Listas.".
- Tabla editable: Encuestador · Barrio o vereda · Meta (entero 0–5.000; fila nueva con 30) · Quitar. "+ Agregar fila"; "+ Varios barrios a un encuestador" (modal "Asignar varios barrios": encuestador, "Meta por barrio" 30, casillas de barrios activos). "Meta total: {n} consultas". Botón "Guardar asignaciones".
- Guardar **reemplaza** todas las asignaciones de la consulta; un par encuestador–barrio repetido queda una vez (gana el último). Solo encuestadores (activos en la pantalla) y barrios existentes (activos en la pantalla). Máximo 2.000 filas. Errores: "Complete el encuestador y el barrio de cada fila, o quite las filas vacías.", "Uno de los usuarios asignados no es encuestador.", "Uno de los barrios no existe.", "La meta debe ser un número entre 0 y 5.000.".
- Aviso "{n} asignaciones guardadas". Audita `consulta_asignaciones` "`{nombre}: {n} asignaciones`". Quitar una asignación no borra sus respuestas (siguen contando en resultados).

### RF-CON-06 · Trabajo de campo (admin)
- KPIs: "Consultas recibidas" (no anuladas, de todos los barrios), "Meta total", "Avance" (recibidas ÷ meta × 100, entero; "—" si meta 0), "Encuestadores con alertas". Nota "{n} respuesta(s) anulada(s) no cuentan.".
- "Avance por barrio frente a la meta": por barrio asignado, meta = suma de sus metas; hechas = no anuladas de los pares encuestador–barrio asignados; porcentaje con 1 decimal; barra verde ≥ 100, ámbar ≥ 60, roja < 60. Vacío "Asigne barrios en \"Barrios y metas\".".
- "Encuestadores": Encuestador (código · nombre y sus barrios), Hoy, Total, Meta, Alerta ("⚠ {motivos}" o "Normal"; un motivo por tipo: "6 o más consultas en 10 minutos" y "respuestas idénticas seguidas (4 o más)"). "Hoy" = capturadas en la fecha local de hoy (RN-10). No usa los filtros de Resultados. No se audita.
- **Respuestas por revisar** (RF-CON-13), **Alertas de calidad** (RF-CON-07) y tabla "Respuestas anuladas" con Hora, Barrio, Encuestador, Motivo y botón "Restaurar" (D-1).
- RN-19 (decisiones del 2026-10-20 y del 2026-11-06): esta pestaña no se audita, y como cualquier pregunta puede ser delicada, sus tablas **no muestran respuestas sueltas**. Cada respuesta solo se ve en el Excel (auditado), y lo agregado en Resultados (auditado).

### RF-CON-07 · Alertas de calidad y anulación (admin)
- Se calculan al consultar (no se guardan), por encuestador, en toda la consulta, solo con respuestas no anuladas, ordenadas por hora de captura e id. Usan la **hora del celular** (`capturada_en`), no la de llegada: con la de llegada, una cola que se vacía al volver la señal daría falsas alarmas (confirmado el 2026-10-20). La comparación de "idénticas" usa todas las respuestas, aunque la tabla no las muestre:
  - **Muchas en poco tiempo**: si en [hora − 10 min, hora] (ambos incluidos) hay 6 o más respuestas, se marcan todas las de la ventana: "6 o más consultas en 10 minutos".
  - **Idénticas seguidas**: 4 o más respuestas consecutivas con igual barrio y todas las respuestas iguales, sin límite de tiempo: "{k} respuestas idénticas seguidas".
- A la pantalla llegan hasta 200 respuestas marcadas por encuestador ("Se muestran las primeras {n} de {total}"; al anularlas aparecen las siguientes) y las 200 anuladas más recientes; los KPIs y el Excel cuentan todas.
- Tarjeta "Alertas de calidad para revisar" (nota "Se marcan 6 o más consultas en 10 minutos, o 4 o más respuestas idénticas seguidas del mismo encuestador. Revise y anule si no son reales."), agrupada por encuestador con "Anular las marcadas"; columnas Hora (MM-DD HH:MM) · Barrio · Motivo · "Anular". Vacío "Sin alertas. ✓".
- **Anular** (una o varias respuestas no anuladas de esa consulta): motivo obligatorio ≤ 200 (ejemplo "Ej.: consultas inventadas, se repiten las respuestas"); texto "Las respuestas anuladas no cuentan en los resultados. Se pueden restaurar."; aviso "Respuestas anuladas". Audita `consulta_respuesta_anulada` "`{nombre}: {n} respuestas. {motivo}`". **Restaurar** borra motivo y quién anuló; audita `consulta_respuesta_restaurada` "`{nombre}: respuesta {id}`".

### RF-CON-08 · Resultados (admin)
- Excluyen siempre las anuladas. Filtros: barrio ("Todos los barrios", incluidos inactivos) y fechas "Desde"/"Hasta" (AAAA-MM-DD, ambas incluidas, sobre la fecha local de captura). Un valor inválido es un error de validación. Si "Hasta" es anterior a "Desde" no se filtra: error en el campo Hasta "La fecha final no puede ser anterior a la inicial." (2026-10-21).
- Ver resultados (o el mapa) audita `consulta_resultados_vistos` "`{nombre} ({filtros})`": cada consulta de resultados queda auditada con sus filtros (D-8) y con la pregunta del cruce, si se eligió.
- Fórmulas: porcentaje = a ÷ b × 100 redondeado a 1 decimal (0 si b = 0); **margen de error** (95 %) = 1,96 × √(0,25 ÷ n) × 100, en puntos, 1 decimal (vacío si n = 0; n = 42 ⇒ 15,1).
- KPIs: "Consultas válidas", "Margen de error (puntos)", "Nivel de confianza" (95 %), "Barrios para reforzar". Si 0 < n < 100: "Con menos de 100 consultas el margen de error es muy alto. Tome los resultados como una señal, no como una medición.". Aviso: "USO INTERNO — NO PUBLICAR. Resultados para uso interno de la campaña. No se publican ni se comparten fuera del equipo (Ley 2494 de 2025). Cada descarga queda registrada en Auditoría.".
- **Distribución de cada pregunta**, en el orden de las preguntas (porcentaje sobre n, de mayor a menor; empate en el orden de las opciones), con todas las opciones, incluso las de 0. La principal lleva la marca "Principal".
- **Cruce** (solo con pregunta principal; si no: "Marque una pregunta principal en Configuración para ver el cruce."): el administrador elige cualquier otra pregunta (por defecto, la primera) y por cada opción de la principal con respuestas ve cuántas tiene y cómo se reparten entre las opciones de la pregunta elegida (cantidad y porcentaje sobre esa opción). Reemplaza al voto blando y a la segunda opción del voto blando: "¿Qué tan decidido está?" cruzada con "¿por quién votaría?" da la misma información. Con una sola pregunta no se muestra.
- **Por barrio** (solo con respuestas, de mayor a menor): n y margen. Con pregunta principal, además: "Va adelante" solo si n ≥ 30 (si no: "Pocas consultas"), ventaja = % del primero − % del segundo (1 decimal, "{x} pts") y, con opción de la campaña, su %. Nota "Quién va adelante solo se muestra en barrios con 30 consultas o más.".
- **Para reforzar** (solo con opción de la campaña): barrios con n ≥ 30 donde la campaña no va adelante ("{líder} adelante por {x} puntos") o va adelante con ventaja ≤ margen ("empate técnico (ventaja dentro del margen)"). Si la campaña empata en el primer lugar con otra opción, también es "empate técnico". Sin opción de la campaña: "Defina la opción de la campaña en Configuración para ver dónde reforzar."; vacío: "Ningún barrio con datos suficientes requiere refuerzo.".
- Cifras con coma decimal (es-CO), "n · p %".

### RF-CON-09 · Mapa de resultados (admin)
- Usa el mapa del municipio predeterminado (RF-MAP-04) y la coincidencia de nombres de RF-MAP-03; si no hay: "El municipio de la campaña aún no tiene mapa de barrios y veredas.". Sin pregunta principal: "Marque una pregunta principal en Configuración para ver el mapa.". Mismos filtros que Resultados.
- Color por zona: sin respuestas `#E6EAF2` ("Sin consultas"); menos de 30 `#C3CCDB` ("{n} consultas (mínimo 30)"); si no, el color fijo de la opción de la pregunta principal que va adelante (paleta por posición en la lista, doc 06 §1: `#1E5BFF`, `#E0582B`, `#0E9F8E`, `#8A4DFF`, `#D69A00`, `#D63C8A`, `#2F8F3A`, y vuelve a empezar; "Ninguno" y "No sabe / No responde" en `#8A94AA`) mezclado con gris claro, intensidad 0,35 + 0,65 × mín(1, ventaja ÷ 25). Ficha: "Adelante: {x} ({p} %)", "Ventaja: {v} pts · margen ± {m}", "{n} consultas". El casco urbano en el mapa de veredas se titula "Casco urbano".
- Leyenda "Quién va adelante" (solo opciones que lideran algún barrio) + "Menos de 30 consultas"; nota "Entre más fuerte el color, mayor la ventaja.". Barrios: siempre; veredas: solo si alguna tiene consultas. Tarjeta "Para reforzar" y lista "No están en el plano: …".

### RF-CON-10 · Exportar a Excel (admin)
- Archivo `USO-INTERNO-NO-PUBLICAR-consulta-{id}-{AAAA-MM-DD}.xlsx` (fecha local). Cada hoja: fila 1 "USO INTERNO — NO PUBLICAR · {título} · {consulta} ({filtros}) · {APP_NAME} · generado {AAAA-MM-DD HH:MM} por {código}" ({filtros} = "barrio: X" o "todos los barrios", más ", desde …", ", hasta …"); encabezado en la fila 3, fijo y con autofiltro (RF-INF-05).
- **Respuestas** ("Respuestas (anónimas)"; con filtros, **incluye anuladas**): N.º · Fecha y hora · Barrio / vereda · Encuestador (código · nombre) · una columna por pregunta ("{i}. {texto}") · Anulada (Sí/No) · Motivo de anulación · Alerta de calidad (motivos separados por "; ").
- **Resumen** ("Resumen (sin anuladas)"): Pregunta · Opción · Cantidad · Porcentaje · Quién va adelante. Filas "Consultas válidas", "Margen de error (95 % de confianza)" ("± x,x puntos" o "—"), un bloque por pregunta separado por una fila vacía y, con pregunta principal, "Por barrio" ("{líder} (ventaja v pts, margen ± m)" o "Pocas consultas (mínimo 30)").
- **Avance** ("Avance del trabajo de campo", sin filtros): Tipo · Nombre · Barrios asignados · Meta · Hechas · Avance % · Alertas; filas por encuestador, una vacía y filas por barrio.
- **Por revisar** ("Respuestas por revisar", sin filtros; solo si hay, RF-CON-13): N.º · Fecha y hora · Barrio / vereda · Encuestador · Motivo · Estado · Respuestas ("{pregunta}: {opción}" separadas por "; ").
- Audita `consulta_exportada` "`{nombre} ({filtros}): {n} filas`" (n = filas de la hoja Respuestas).

### RF-CON-11 · Mis barrios (encuestador)
- Por cada consulta **abierta** con asignaciones suyas: "Consulta: {nombre}" y, por barrio, "Mi avance: {x} de {meta}" (x = sus respuestas no anuladas + las que tiene en cola) con " ({n} sin enviar)" y barra; botón "+ Nueva consulta". Vacío: "No tiene consultas abiertas asignadas. Comuníquese con el administrador.". Nota "Usted solo ve su propio avance. Los resultados los ve el administrador.".
- Cola pendiente: "{n} consulta(s) guardada(s) en este celular esperando señal. Se enviarán solas." + "Reintentar ahora". Sin señal muestra la última información descargada con "Sin señal: está viendo la última información descargada.".
- **Flujo** (pantalla completa, botones grandes de un toque): (1) "Antes de preguntar" — "Lea esto a la persona: Es una consulta anónima: no le pedimos nombre, cédula ni teléfono. Sus respuestas son solo para uso interno de la campaña." (botón "Cancelar"); (2) "Barrio de la consulta" (preseleccionado si tiene uno solo; "Iniciar consulta" se habilita al elegir); (3) "Pregunta {i} de {n}" con barra de progreso, tocar una opción avanza, "‹ Pregunta anterior" ("‹ Cambiar barrio" en la primera); (4) "Revise y guarde" (barrio y todas las respuestas) con "Guardar consulta" y "‹ Corregir". Éxito: "✓ Consulta guardada · {barrio}" y vuelve a Mis barrios.
- **Borrador** (2026-11-06): cada toque guarda el avance en el celular. Si la app se cierra o se apaga a mitad de la consulta, Mis barrios muestra "Tiene una consulta sin terminar en {barrio}." con "Continuar" y "Descartar". Si esa consulta ya no está disponible, el aviso dice "La consulta sin terminar ya no está disponible." y solo ofrece "Descartar". Hay un borrador por usuario; cancelar o guardar la consulta lo borra.
- **Sin enviar por mucho tiempo** (2026-11-06): si alguna lleva más de 24 horas sin enviarse: "Tiene {n} consulta(s) sin enviar desde hace más de un día. Conéctese a internet con la app abierta para enviarlas." (aviso en rojo).

### RF-CON-12 · Registrar respuesta (encuestador) y cola sin señal
- **Regla de oro (decisión del dueño, 2026-11-06): una respuesta terminada solo se borra del celular cuando el servidor confirma que la tiene.** Una respuesta que no sea del servidor (por ejemplo, la página de un wifi con portal cautivo) no confirma nada. El servidor tampoco bota nada: lo que no puede contar lo deja por revisar (RF-CON-13).
- Validación, en este orden: límite **40 envíos por minuto por usuario** (limitador con nombre; "Demasiados envíos seguidos. Espere un momento.", 429); `cliente_id` obligatorio (`^[a-z0-9-]{8,64}$`); si ya existe entre las respuestas o las por revisar ⇒ OK con `repetida: true` sin más validaciones (idempotencia); un `cliente_id` que ya usó otro encuestador es un error de validación (no se toma como reintento); la consulta existe, aunque esté eliminada, y el envío tiene la forma esperada (`respuestas`: hasta 50 pares de id de pregunta e id de opción, o las 5 claves anteriores con su texto de hasta 60 caracteres; nunca texto libre, RN-19), si no, error de validación.
- Después, si la consulta está cerrada o eliminada ("Esta consulta ya fue cerrada por el administrador."), si el barrio no está asignado a él en esa consulta ("Ese barrio no está asignado a usted en esta consulta.") o si las respuestas no son exactamente una opción válida por cada pregunta actual ('Respuesta no válida en "{pregunta}"', o "Las respuestas no coinciden con las preguntas actuales." si sobran), la respuesta **queda por revisar** y responde OK con `por_revisar: true` y ese motivo.
- El barrio asignado cuenta aunque esté inactivo: desactivar un barrio solo lo saca de los selectores nuevos; para que el encuestador deje de consultar allí, el administrador quita la asignación (decisión del 2026-10-18). El reintento responde también cuántas lleva en ese barrio.
- `capturada_en` = hora del celular; si es inválida, más de 10 minutos en el futuro o de hace más de 15 días, se usa la hora del servidor. `recibida_en` = hora del servidor. Responde el número de sus respuestas válidas en ese barrio. No se audita. Ruta JSON (como el E-14).
- **Celulares con la versión anterior**: el servidor sigue aceptando las respuestas con el formato de las 5 preguntas fijas (`intencion`, `segunda`, `decision`, `problema`, `edad`, con el texto de la opción), guardadas en el celular antes de actualizar la app. Se relacionan con las preguntas de las consultas que venían de esa versión; lo que no coincida queda por revisar.
- **Guardar** (cliente): al tocar "Guardar consulta" la respuesta se escribe **primero** en el celular (IndexedDB, por usuario, como RF-DIA-05) con `cliente_id` UUID, se avisa "✓ Consulta guardada · {barrio}", se vuelve a Mis barrios y se envía por la cola. Así, cerrar la app, apagar el celular o perder la señal mientras se envía no pierde nada. Si no se pudo enviar se avisa el motivo: "Sin señal: la consulta quedó guardada en este celular y se enviará sola." (o el de sesión terminada, límite de envíos o servidor caído).
- **Si el celular no puede guardar** (modo privado, sin espacio): "+ Nueva consulta" y "Continuar" revisan primero que se pueda escribir; si no: "Este celular no puede guardar consultas (modo privado o sin espacio). Abra la app normalmente o libere espacio." y no se abre el flujo. Si la escritura falla justo al guardar, el aviso en rojo dice "No se pudo guardar en este celular. No cierre la app hasta que se envíe." y nunca dice que quedó guardada.
- **Cola sin señal** (cliente): reintenta al iniciar, al volver la conexión, cada 60 s con conexión y con "Reintentar ahora", **en cualquier pantalla de la app** (decisión del 2026-10-20); en orden; se detiene ante falta de red, sesión terminada, acceso negado por ahora (403, p. ej. contraseña temporal sin cambiar), 429 o falla del servidor (5xx) (conserva el resto). Éxito: "✓ {n} consulta(s) guardada(s) enviada(s)". Si el servidor la dejó por revisar se quita de la cola y avisa "Una consulta no se contó todavía: {motivo} Quedó guardada para que el administrador la revise.". Si el servidor responde otro error de validación, **se conserva** en el celular, se sigue con las demás y Mis barrios avisa "{n} consulta(s) no se pudieron enviar. Quedan guardadas en este celular; comuníquese con el administrador.". **Si la sesión terminó, la respuesta sigue en la cola** y se envía tras volver a ingresar (D-2).
- **Límites que el software no resuelve** (van en Ayuda): lo que no se ha enviado solo existe en ese equipo: si se daña, se pierde o se borran los datos del navegador, se pierde. Por eso cada encuestador sincroniza al terminar el día y antes de que lo desactiven (una cuenta desactivada ya no puede enviar). Para trabajar sin señal, el equipo necesita internet al empezar (ingresar y descargar la consulta) y al terminar (enviar, con la app abierta); en iPhone y iPad, la app debe estar instalada en la pantalla de inicio.

### RF-CON-13 · Respuestas por revisar (admin)
- Una respuesta que el servidor no puede contar (RF-CON-12) se guarda tal como llegó, con su motivo, en estado **por revisar**. No cuenta en resultados, avance, metas ni alertas.
- **Trabajo de campo**: tarjeta "Respuestas por revisar" (solo si hay) con la nota "Llegaron de celulares que las tenían guardadas sin señal, o no se pudieron contar. No se incluyen en los resultados hasta que las acepte."; columnas Hora (de captura) · Barrio · Encuestador · Motivo y botones "Aceptar" y "Descartar". No muestra las respuestas (RN-19): se ven en la hoja "Por revisar" del Excel.
- **Aceptar**: la respuesta pasa a contar, con su hora de captura, aunque la consulta esté cerrada o el barrio ya no esté asignado. Solo si coincide con las preguntas actuales y el barrio existe; si no: "Esta respuesta no coincide con las preguntas actuales: no se puede aceptar.". Aviso "Respuesta aceptada". Audita `consulta_revision_aceptada` "`{nombre}: respuesta {id}`".
- **Descartar**: motivo obligatorio ≤ 200. No se borra: queda como descartada y sigue en el Excel. Aviso "Respuesta descartada". Audita `consulta_revision_descartada` "`{nombre}: respuesta {id}. {motivo}`".
- Soporte: como el administrador. El candidato no las ve.

---

## 17. Almacén (ALM) — admin y almacenista; coordinador y líder en "Mis insumos"

Propuesta del socio y decisiones del dueño (2026-10-20). El almacén lleva **solo cantidades, nunca dinero**: qué insumos de campaña (afiches, pendones, gorras…) entran a la bodega, a quién se entregan y quién los devuelve. Reglas generales: RN-21 y RN-14 (nada se borra: un movimiento equivocado se **anula** con un motivo, RF-ALM-07).

### RF-ALM-01 · Rol almacenista
- Rol `almacenista` (RN-21), con código `ALM-###` (RF-USU-01). Lo crea el administrador de forma individual (RF-USU-03); no tiene coordinador ni ficha. Su pantalla de entrada es Almacén (RF-SIS-07).
- Gate `operar-almacen`: administrador y almacenista. El administrador además maneja los insumos (RF-ALM-03) y ve el mapa de entregas (RF-ALM-10). Cualquier otro rol que abra una pantalla del almacén recibe sin permiso (403).
- Soporte: opera el almacén como el administrador. No se salta ninguna regla de existencias ni de devoluciones: son de integridad.

### RF-ALM-02 · Existencias (Almacén)
- Encabezado "Almacén" y ayuda "Insumos de la campaña en bodega. Solo cantidades, sin dinero.".
- Cifras: "Insumos" (activos), "Unidades en bodega" (suma de existencias de los activos) y "Por agotarse" (activos con existencia ≤ mínimo de alerta, incluidos los agotados).
- Una tarjeta por insumo activo (orden alfabético): nombre, "{existencia} {unidad}" y, si aplica, chip "Agotado" (existencia 0) o "Quedan pocas" (0 < existencia ≤ mínimo). Debajo, "Entregadas: {n}" (entregas menos devoluciones, sin anuladas). Los insumos inactivos con existencia van al final, con chip "Inactivo".
- Acciones: "Registrar entrada", "Entregar", "Recibir devolución", "Movimientos"; solo el administrador: "Insumos" y "Mapa de entregas".
- Vacío: "Aún no hay insumos." y, para el administrador, "Créelos en Insumos."; para el almacenista, "Pida al administrador que los cree.".
- La existencia de cada insumo se guarda en el insumo y la cambian solo los movimientos, dentro de la misma transacción (con el insumo bloqueado para que dos entregas a la vez no dejen menos de 0). Siempre coincide con entradas + devoluciones − entregas, sin anuladas. Ver existencias no se audita.

### RF-ALM-03 · Insumos (admin)
- Lista: nombre, unidad, existencia, mínimo de alerta, estado ("Activo"/"Inactivo"); orden alfabético. Botón "+ Nuevo insumo".
- Campos: **nombre** 2–60 (RN-08), único sin distinguir mayúsculas ("Ya existe un insumo con ese nombre."); **unidad** 2–20, por defecto "unidades" (ej. "unidades", "cajas", "rollos"); **mínimo de alerta** entero 0–100.000, por defecto 0 (nota "Cuando queden esta cantidad o menos, el insumo se marca \"Quedan pocas\"."); **activo** (solo al editar).
- La existencia no se escribe a mano: solo cambia con entradas, entregas y devoluciones.
- Un insumo **no se borra**; se desactiva. Inactivo: no aparece para entradas ni entregas nuevas; sí para devoluciones de quien lo tenga, y sus movimientos se conservan.
- Auditan `insumo_creado` ("{nombre}") e `insumo_editado` ("{nombre}: {cambios}", con el formato de RF-USU-05: `nombre`, `unidad`, `mínimo`, `estado`). Avisos "Insumo creado" / "Insumo actualizado".

### RF-ALM-04 · Registrar entrada
- Lo que llega a la bodega. Campos: **fecha** (por defecto hoy, fecha local; no puede ser futura), **acta o soporte** opcional ≤ 40, **nota** opcional ≤ 300 (ej. "Donación de la sede, factura 123") y **líneas**: insumo activo + cantidad entera 1–100.000; de 1 a 30 líneas, sin repetir insumo ("El insumo {x} está repetido.").
- Guarda un movimiento con sus líneas y suma cada cantidad a la existencia. Audita `almacen_entrada` "{n} insumo(s): {cantidad} {insumo}, …{; acta X}". Aviso "Entrada registrada".

### RF-ALM-05 · Buscar a la persona por cédula
- Entregas y devoluciones empiezan por la cédula de quien recibe o devuelve (RN-06). La búsqueda es **exacta y de una cédula a la vez**: no hay listas ni búsquedas por nombre, y no se navega ni se exporta el padrón de referidos (Ley 1581).
- Orden de búsqueda: (1) **usuario** activo con esa cédula en su ficha (líder o coordinador, RF-FIC); (2) **referido** activo (si varios líderes lo tienen, es la misma persona: se toma el registro más antiguo); (3) una persona que **ya tuvo movimientos** con esa cédula: se reutilizan nombre, teléfono y lugar de su último movimiento, como persona externa (así una persona externa puede devolver lo que recibió); (4) si no aparece, se escribe a mano (**persona externa**). Al guardar, el servidor vuelve a buscar la cédula (sin auditar de nuevo): lo escrito a mano solo cuenta en el caso (4).
- Lo que se muestra de la persona encontrada: nombre, "Usuario · {rol}" o "Referido", y su barrio o vereda y municipio de votación. Nunca el líder del referido, su teléfono ni otros datos. También lo que **tiene en su poder** (entregado menos devuelto, sin anuladas) por insumo.
- Cada búsqueda audita `almacen_cedula` "cédula {c}: usuario {código} | referido | no encontrada". Límite: 30 búsquedas por minuto por usuario ("Demasiadas búsquedas seguidas. Espere un momento.", en el campo). La búsqueda vale solo para la pantalla que la hizo: el servidor la guarda en la sesión con una marca al azar que viaja en la dirección de esa pantalla (nunca la cédula). Recargar la pantalla o un error del formulario no la pierden ni vuelven a auditar; volver a entrar a la pantalla desde el menú o los botones la muestra vacía (no queda la persona anterior precargada), y guardar el movimiento la olvida.
- Externa: **nombre** 5–120, **teléfono** (RN-07) y lugar opcional: municipio y, si se elige, su barrio o vereda como en RF-REF-02 (de la lista del municipio o escrito si no tiene lista). Sin lugar, la entrega cuenta en el total pero no se pinta en el mapa.

### RF-ALM-06 · Entregar y recibir devoluciones
- **Entrega**: persona (RF-ALM-05), fecha (como en RF-ALM-04), acta opcional, nota opcional y líneas (insumo activo + cantidad, 1–30 líneas sin repetir insumo). Cada cantidad debe ser ≤ la existencia en ese momento ("Solo quedan {n} {unidad} de {insumo}."). Resta de la existencia. Audita `almacen_entrega` "{nombre} (C.C. {cédula}): {cantidad} {insumo}, …".
- **Devolución**: la misma persona devuelve lo que recibió. Solo se ofrecen los insumos que tiene en su poder (también inactivos), y cada cantidad debe ser ≤ lo que tiene de ese insumo ("{nombre} solo tiene {n} {unidad} de {insumo}."). Suma a la existencia. Audita `almacen_devolucion` con el mismo formato. Sin nada en su poder: "Esta persona no tiene insumos por devolver.".
- La persona queda guardada en el movimiento con su tipo (usuario, referido o externa), cédula, nombre y lugar (municipio y barrio o barrio escrito) **del momento**: si después cambian sus datos, el movimiento no cambia. Lo que tiene una persona se cuenta por su cédula.
- Avisos "Entrega registrada" / "Devolución registrada".

### RF-ALM-07 · Movimientos y anulación
- Lista de movimientos, el más reciente primero (fecha y luego id), 50 por página. Filtros: tipo ("Todos", Entrada, Entrega, Devolución), insumo, fechas "Desde"/"Hasta" (sobre la fecha del movimiento, ambas incluidas) y cédula exacta. Un valor inválido se ignora. Si "Hasta" es anterior a "Desde" no se filtra: error en el campo Hasta "La fecha final no puede ser anterior a la inicial." (2026-10-21).
- Cada fila: fecha, chip del tipo, las líneas ("{cantidad} {insumo}"), la persona ("{nombre} · C.C. {cédula}" y su tipo; las entradas no tienen persona), el lugar, acta y nota, "Registró: {código} · {nombre}", y chip "Anulado" (con el motivo) o "Recibido el {fecha}" (entregas confirmadas, RF-ALM-09).
- **Anular** (admin y almacenista): motivo obligatorio 5–200 ("Ej.: cantidad mal escrita, se registra de nuevo"); confirmación "Anular movimiento" / "Se devuelve la existencia y el movimiento queda tachado con su motivo. No se puede deshacer.". Un movimiento anulado no cuenta en existencias, en lo que tiene cada persona ni en el mapa; nunca se borra ni se restaura (para corregir, se registra de nuevo). Revierte la existencia; no se puede anular si deja una existencia negativa (una entrada o una devolución cuyas unidades ya se entregaron: "No se puede anular: la bodega ya no tiene esas unidades.") ni si la persona quedaría con más devuelto que recibido ("Primero anule las devoluciones de esta persona."). Audita `almacen_anulacion` "{tipo} {id}: {motivo}". Aviso "Movimiento anulado".
- Soporte: anula como el administrador, con las mismas reglas.

### RF-ALM-08 · Excel de movimientos (admin y almacenista)
- El almacenista sí descarga (decisión del dueño: rinde informes al equipo base). Botón "Descargar Excel" con los filtros de la lista.
- Archivo `almacen-movimientos-{AAAA-MM-DD}.xlsx` (fecha local), formato común (RF-INF-05). Hoja **Movimientos** (una fila por línea, incluye anulados): Fecha · Tipo · Insumo · Cantidad · Unidad · Persona · Cédula · Tipo de persona · Teléfono (solo externas) · Municipio · Barrio o vereda · Acta · Nota · Registró · Anulado (Sí/No) · Motivo de anulación · Recibido (fecha de confirmación). Hoja **Existencias**: Insumo · Unidad · Existencia · Mínimo · Entregadas · Estado.
- Audita `almacen_exportado` "{filtros}: {n} filas". Una descarga a la vez (RF-INF-04).

### RF-ALM-09 · Mis insumos (coordinador y líder)
- Pantalla "Mis insumos" para el coordinador o líder que tiene **al menos una entrega a su nombre** (persona encontrada como usuario, RF-ALM-05); a los demás no les aparece en el menú y la dirección responde sin permiso (403). Los referidos y las personas externas no tienen cuenta: no confirman.
- Ayuda "Lo que el almacén le ha entregado. Confirme cada entrega cuando la tenga en sus manos.". Cifra "En su poder" por insumo (entregado − devuelto, sin anuladas).
- Lista de sus entregas y devoluciones (la más reciente primero): fecha, tipo, líneas, quién la registró y estado: "Por confirmar" con el botón **"Confirmar que recibí"**, "Recibido el {fecha}" o "Anulada" (con el motivo).
- Confirmar: solo entregas suyas, no anuladas y sin confirmar (otra cosa: no encontrado). Guarda la fecha; no se deshace. Audita `almacen_recibido` "{tipo} {id}". Aviso "Entrega confirmada". El almacén ve la confirmación en Movimientos.

### RF-ALM-10 · Mapa de entregas (admin)
- Usa los mapas del municipio predeterminado (RF-MAP-03, RF-MAP-04) y su coincidencia de nombres; el color es por **unidades entregadas** (entregas − devoluciones, sin anuladas) según el lugar guardado en cada movimiento. Filtro por insumo ("Todos los insumos"). No se audita.
- Niveles y textos como el mapa de la campaña, con "unidades" en lugar de "referidos": ficha "{n} unidades" y "{n} persona(s)" (cédulas distintas), leyendas "Unidades por municipio / vereda / barrio". Cifras: "Unidades entregadas" y "Sin lugar" (entregas sin municipio, que no se pintan; las que tienen municipio pero no barrio cuentan solo en el nivel de municipios). Una zona cuyo neto no es positivo (por ejemplo, una devolución con el lugar nuevo de la persona) no se pinta.
- Encabezado "Mapa de entregas" y ayuda "Dónde quedaron los insumos entregados, según el lugar de quien los recibió.".

### RF-ALM-11 · Datos y privacidad
- Ver doc 04 §2.15–2.17. La persona externa guarda solo nombre, cédula, teléfono y lugar (datos mínimos, RNF-05). Los teléfonos solo salen en el Excel de movimientos.

---

## 18. Agenda del candidato (AGE) — admin y coordinador de agenda

Propuesta del socio y decisiones del dueño (2026-10-20). La agenda lleva las reuniones y eventos del candidato: **simple y a mano**. Todo lo diligencia el coordinador de agenda (o el administrador); los invitados no usan la app. Reglas generales: RN-22, RN-14 (un evento no se borra: se cancela con motivo). Sin mapa: el lugar es texto.

### RF-AGE-01 · Rol coordinador de agenda
- Rol `coordinador_agenda` (RN-22), con código `AG-###` (RF-USU-01) y correo opcional. Lo crea el administrador de forma individual (RF-USU-03); no tiene coordinador ni ficha. Su pantalla de entrada es Agenda (RF-SIS-07).
- Gates: `ver-agenda` (administrador, coordinador de agenda y candidato), `gestionar-agenda` (administrador y coordinador de agenda) e `informe-agenda` (administrador y candidato). Otro rol ⇒ sin permiso (403).
- Soporte: como el administrador; no se salta ninguna regla de estados.

### RF-AGE-02 · Calendario
- Encabezado "Agenda" y ayuda "Reuniones y eventos del candidato. Lo que se programa aquí solo lo ven la coordinación de agenda y el administrador.".
- Vista por **semana** (lunes a domingo, fecha local): "‹ Anterior", "Esta semana", "Siguiente ›" (con las etiquetas accesibles "Semana anterior" y "Semana siguiente") y el rango "{d} al {d} de {mes} de {año}". En el celular, una lista por día (los días sin eventos dicen "Sin eventos"); desde 1024 px, siete columnas.
- Cada evento: hora de inicio (y de fin si tiene), título, chip del tipo (color por tipo: reunión azul, recorrido verde, evento público ámbar, medios morado, institucional azul noche), lugar, responsable, chip del estado ("Reprogramada ×{n}", "Realizada · {n} asistentes", "Cancelada") y prioridad alta como chip "Prioridad alta". Tocarlo abre el detalle con sus acciones.
- **Vista por mes** (decisión del dueño, 2026-10-21). El mes se pide con `?mes=AAAA-MM`; sin él (o inválido) es el mes del día pedido en `?semana=` o el de hoy. La pantalla recibe los eventos de las semanas completas que cubren el mes (de lunes a domingo, hora local).
  - **Desde 1024 px**: botones "Semana" y "Mes" (`?vista=mes`). El mes es una cuadrícula de lunes a domingo con el encabezado "{Mes} de {año}", "‹ Anterior", "Este mes", "Siguiente ›" (etiquetas accesibles "Mes anterior" y "Mes siguiente"); cada día muestra su número y hasta 3 eventos (hora y título, con el color del tipo; los cancelados tachados) y "+{n} más". Tocar el número del día o "+{n} más" abre la semana de ese día; tocar un evento abre su detalle. Los días de otros meses salen atenuados y hoy resaltado.
  - **En el celular** (como el calendario del teléfono): sobre la lista de la semana, el botón "{Mes} de {año}" con una flecha despliega y pliega el mes; cada día lleva **un punto por evento** (máximo 3; los cancelados no cuentan), hoy resaltado y la semana que se ve marcada. Con "‹" y "›" se cambia de mes sin plegarlo. Tocar un día abre su semana y pliega el mes. La etiqueta accesible de cada día dice la fecha y cuántos eventos tiene.
- Botón "+ Nuevo evento" (quien gestiona). Ver la agenda no se audita.

### RF-AGE-03 · Crear y editar
- Campos: **título** 3–120; **tipo** (Reunión, Recorrido, Evento público, Medios, Institucional); **inicio** (fecha y hora local) y **fin** opcional (posterior al inicio y el mismo día); **lugar** 3–200 (texto, ej. "Salón comunal, barrio El Prado"); **objetivo** opcional ≤ 500; **solicitante** opcional: nombre ≤ 120, teléfono (RN-07) y organización ≤ 120; **responsable** opcional: un líder o coordinador activo de la lista ("código · nombre"); **asistentes estimados** opcional 0–100.000; **prioridad** (Baja, Normal, Alta; por defecto Normal); **recordatorio** (RF-AGE-07): "Sin recordatorio", 15 minutos, 30 minutos (por defecto), 1 hora, 2 horas o 1 día antes; **nota** opcional ≤ 500.
- Al crear, el inicio no puede estar en el pasado ("El evento no puede empezar en el pasado.").
- **Cruce de horario** (aviso, no bloqueo): si otro evento programado o reprogramado se cruza con su horario (sin fin se toma una hora), se pide confirmar con el error en `confirmar_cruce` ("Se cruza con \"{título}\" ({hora}–{hora}). ¿Guardar de todos modos?"); al confirmar se guarda.
- **Editar** cambia todo salvo la fecha y hora (para moverlas se reprograma, RF-AGE-04); solo eventos programados o reprogramados. Auditan `agenda_creado` "{título} ({AAAA-MM-DD HH:MM})" y `agenda_editado` "{título}". Avisos "Evento creado" / "Evento actualizado".

### RF-AGE-04 · Reprogramar
- Cambia el inicio y el fin de un evento programado o reprogramado; la nueva fecha no puede estar en el pasado. Revisa el cruce como RF-AGE-03.
- El evento pasa a **reprogramada** y suma 1 a sus **reprogramaciones** (decisión del dueño: historial de "seriedad" que sale en el informe). El recordatorio se vuelve a enviar con la hora nueva.
- Audita `agenda_reprogramado` "{título}: {antes} → {después}". Aviso "Evento reprogramado".

### RF-AGE-05 · Cerrar (realizada) y cancelar
- **Realizada**: solo un evento programado o reprogramado que ya empezó ("El evento aún no ha empezado."); pide los **asistentes reales** 0–100.000, escritos a mano. Audita `agenda_realizado` "{título}: {n} asistentes". Aviso "Evento cerrado".
- **Cancelar**: un evento programado o reprogramado, con motivo 5–200. Audita `agenda_cancelado` "{título}: {motivo}". Aviso "Evento cancelado". Un evento cancelado no envía recordatorio.
- Realizada y cancelada son finales: no se editan, reprograman ni borran.

### RF-AGE-06 · Avisar por WhatsApp
- En el detalle de un evento con responsable que tiene teléfono, el botón **"Avisar por WhatsApp"** abre `https://wa.me/57{teléfono}` con el mensaje escrito: "Hola {nombre}, le recordamos: {título}, {día} {fecha} a las {hora}, en {lugar}." La persona revisa y envía; la app no envía nada por WhatsApp (decisión del dueño: una integración pagada con la API de WhatsApp queda como posible adicional).

### RF-AGE-07 · Recordatorios por correo
- Decisión del dueño (2026-10-20): un correo **antes de cada evento** a los **coordinadores de agenda y al candidato** activos con correo. El tiempo lo elige quien programa el evento (RF-AGE-03; por defecto 30 minutos).
- Se apaga en dos niveles: el administrador tiene el interruptor de la campaña ("Enviar recordatorios por correo", RF-AGE-08; encendido por defecto) y cada persona puede salirse en Mi cuenta (RF-CTA-02).
- Lo envía una tarea programada cada minuto: eventos programados o reprogramados con recordatorio, aún sin enviar, cuya hora de aviso ya llegó y que todavía no empezaron (un evento creado dentro de la ventana avisa en el siguiente minuto). Cada evento avisa **una sola vez** por horario (reprogramar lo vuelve a habilitar): el evento se marca antes de enviar, así dos ejecuciones o una caída no duplican correos; si no sale ningún correo se vuelve a intentar el minuto siguiente, y quienes reciban el aviso se toman en ese momento (quien agregue su correo después no recibe los avisos ya enviados). Audita `agenda_recordatorio` "{título}: {n} correo(s)" (sin usuario).
- El correo: asunto "Recordatorio: {título} a las {hora}"; el tipo, la fecha y hora, el lugar, el responsable (con su teléfono) y el solicitante; el recordatorio "Avise al responsable antes de que empiece." y, si el responsable tiene teléfono, el botón "Avisar por WhatsApp" (RF-AGE-06). Sale con el nombre de la campaña (`APP_NAME`). Diseño con la línea gráfica de Electum (decisión del dueño, 2026-10-21): encabezado azul noche con el logo de ELECTUM DATA y el nombre de la campaña, una tarjeta blanca con "Recordatorio de la agenda", el título, el chip del tipo (con su color, y "Prioridad alta" si la tiene), un bloque destacado con el día, la hora y "Empieza en {tiempo}" (el tiempo del recordatorio), los datos del evento (lugar, objetivo si lo tiene, responsable y solicitante), el botón de WhatsApp en verde y el pie "ELECTUM DATA · inteligencia electoral basada en datos" con la nota de cómo dejar de recibirlos. Lleva también una versión en texto. Lo que escriben las personas se muestra tal cual (sin enlaces ni formato).
- Requisito de instalación: el dominio de la campaña verificado en Resend (doc 09); sin correo configurado no sale nada (y la tarea no falla).

### RF-AGE-08 · Ajustes de la agenda (admin)
- En la Agenda, el administrador ve el interruptor "Enviar recordatorios por correo" con la nota "Llegan a los coordinadores de agenda y al candidato, si tienen correo y no se salieron en Mi cuenta.". Audita `agenda_ajustes` "recordatorios: activados|desactivados".

### RF-AGE-09 · Informe de la agenda (admin y candidato)
- Filtros: fechas "Desde"/"Hasta" (sobre la fecha local del inicio). Un valor inválido se ignora. Si "Hasta" es anterior a "Desde" no se filtra: error en el campo Hasta "La fecha final no puede ser anterior a la inicial." (2026-10-21).
- **Por responsable** (de más a menos eventos): responsable ("código · nombre", rol), eventos, realizadas, canceladas, pendientes, reprogramaciones (suma), asistentes reales (suma de las realizadas), último evento. Los eventos sin responsable van en una fila "Sin responsable".
- **Sin programar**: líderes y coordinadores activos que no son responsables de ningún evento en el rango.
- Cifras: eventos, realizadas, canceladas, asistentes reales.
- **Excel** `agenda-{AAAA-MM-DD}.xlsx` (RF-INF-05) con hojas Detalle (un evento por fila: fecha, hora, tipo, título, lugar, responsable, rol, solicitante, estado, reprogramaciones, estimados, reales, prioridad, motivo de cancelación), Resumen (por responsable) y Sin programar. Audita `agenda_exportada` "{filtros}: {n} eventos". Ver el informe no se audita.

### RF-AGE-10 · Datos
- Ver doc 04 §2.18–2.19. El teléfono del solicitante y del responsable solo sale en el detalle, en el correo y en el Excel.

---

## 19. Candidato (CAN) — solo consulta

Decisión del dueño (2026-10-20): una cuenta para el candidato, de solo consulta y bajo riesgo (RN-23).

### RF-CAN-01 · Rol candidato
- Rol `candidato` (código `CAN-###`, RF-USU-01), con correo opcional para los recordatorios de la agenda (RF-AGE-07). Lo crea el administrador de forma individual; no tiene coordinador ni ficha. Puede haber más de uno (normalmente uno). Su pantalla de entrada es Inicio.

### RF-CAN-02 · Lo que ve
- Ve como el administrador, sin alcance: **Inicio** (tablero de toda la campaña), **Registros** (con los filtros del administrador; sin Registrar, Importar, Editar, Descartar, Restaurar ni Eliminar), **Informes** y su Excel, **Día E** (tablero, detalle, foto del E-14 y Excel), **Mapa**, **Consultas** (lista y, de cada consulta, las pestañas **Resultados** y **Mapa** con la marca de uso interno y su Excel; sin crear, editar, cerrar, eliminar, asignar ni anular), **Almacén** (existencias, movimientos, su Excel y el mapa de entregas; sin entradas, entregas, devoluciones, anulaciones ni insumos), **Agenda** (calendario sin acciones de cambio, informe y su Excel), **Usuarios** (2026-10-21: la lista completa con los filtros del administrador, nunca el usuario de soporte; la ficha del equipo en solo lectura, con su foto, sin guardar, cambiar ni quitar la foto; y el Excel de fichas; sin crear, editar, carga masiva, restablecer contraseñas, cerrar sesiones ni activar o desactivar), **Ayuda** y **Mi cuenta**.
- Las mismas auditorías que el administrador: ver resultados de consultas (RN-19) y cada descarga.

### RF-CAN-03 · Solo lectura
- Gates de lectura: `ver-campana` (Inicio, Registros, Informes: admin, coordinador, líder y candidato), `ver-supervision` (Día E, Mapa y las exportaciones de informes: admin, coordinador y candidato), `ver-consultas` (admin y candidato), `ver-almacen` (admin, almacenista y candidato) y `ver-mapa-entregas` (admin y candidato) y `ver-usuarios` (Usuarios, la foto de la ficha y el Excel de fichas: admin, coordinador y candidato). Las acciones conservan sus gates de escritura (`registrar`, `supervisar`, `administrar`, `operar-almacen`, `gestionar-agenda`), que el candidato no tiene.
- Además, el middleware `solo.lectura` rechaza (403) cualquier petición del candidato que no sea de lectura (GET), salvo salir, cambiar su contraseña y su correo y recordatorios. La interfaz no le muestra botones de cambio.
