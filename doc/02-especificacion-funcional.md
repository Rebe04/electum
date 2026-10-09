# 02 · Especificación funcional

Fuente de verdad: este documento. El sistema anterior (Node y SQLite) solo dio origen a estas reglas; no es norma y no está en el repositorio. Los textos entre comillas son **texto sugerido** (contenido y tono): se redactan en español, tono "usted", en `lang/es/*.php`; los mensajes de validación salen de `lang/es/validation.php` con los nombres de campo de `attributes`. Los códigos HTTP que aparezcan son orientativos: la forma de responder la fija doc 03 §8 (estándar Laravel/Inertia). "Sup." = supervisor = admin o coordinador.

---

## 0. Reglas de negocio transversales (RN)

| ID | Regla |
|---|---|
| RN-01 | **Una instalación por campaña.** No hay multi-tenencia; cada despliegue tiene su BD, dominio y admin. |
| RN-02 | **Alcance de referidos**: admin todo; coordinador registros cuyo `lider_id` ∈ {él} ∪ {usuarios con `coordinador_id` = él}; líder solo `lider_id` = él. |
| RN-03 | **Alcance de usuarios**: admin todos; coordinador él y sus líderes; líder solo él. |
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
| RN-15 | Los **líderes** nunca ven: con quién está un duplicado, cuántos otros lo tienen, fichas, exportaciones, testigos, Día E. |
| RN-16 | Los **testigos** solo acceden a: Mis mesas, detalle de su mesa, enviar reporte, candidatos activos, Mi cuenta (cambio de clave) y salir. |
| RN-17 | Los errores inesperados muestran la página de error estándar (Inertia) sin detalles internos en producción y se registran en el log del servidor. |

---

## 1. Autenticación y sesión (AUT)

### RF-AUT-01 · Iniciar sesión
- Entrada: `usuario` y `password` (nombres de campo de Laravel). El usuario se recorta y se compara **sin distinguir mayúsculas** (`Admin` y `admin` son la misma cuenta); la contraseña nunca se recorta. Solo entran usuarios **activos**.
- Límite por conexión: 30 intentos cada 15 minutos por IP. Lo aplica el middleware de ruta `throttle:login-ip`; al superarlo se vuelve al formulario con un error bajo el campo usuario (texto sugerido: "Demasiados intentos desde esta conexión. Espere 15 minutos.").
- No se revela si el usuario existe: un usuario inexistente, un usuario inactivo y una clave errada muestran **el mismo mensaje** (texto sugerido: "Usuario o contraseña incorrectos.") y sin diferencia apreciable de tiempo de respuesta.
- Bloqueo de cuenta: 5 intentos fallidos seguidos sobre la misma cuenta la bloquean durante 15 minutos; mientras dure, **ni la clave correcta entra**. El contador por cuenta lo lleva el limitador de Laravel (`RateLimiter`) dentro de `LoginRequest`, con la clave del usuario en minúsculas; no hay columnas de bloqueo en la tabla de usuarios. El mensaje indica cuántos minutos faltan ("1 minuto" o "N minutos", redondeado hacia arriba; nunca 0).
- Auditoría: se registran `login_fallido` (si la cuenta existe, con el id de esa cuenta; si no existe, con usuario nulo y como detalle el texto del usuario intentado, máximo 60 caracteres), `cuenta_bloqueada` (**una sola vez por bloqueo**: los intentos posteriores mientras dura no la repiten), `inicio_sesion` y `cierre_sesion`. El cambio de contraseña registra `cambio_clave` (RF-AUT-05). La auditoría se hace por eventos (doc 03 ADR-10).
- Éxito: se limpian los contadores de la cuenta, se actualiza `ultimo_acceso`, se regenera la sesión y se guarda la hora de ingreso (para el máximo de 3 días de RF-AUT-02). Si la cuenta tiene `cambiar_clave`, se lleva a la pantalla de cambio (RF-AUT-04).
- Criterios: ingreso con mayúsculas y minúsculas mezcladas; usuario inexistente igual a clave errada; cuenta bloqueada rechaza la clave correcta; sexto intento no audita de nuevo; límite de 30 por IP; usuario inactivo no entra.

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
- La nueva debe tener entre 8 y 200 caracteres, con letras (incluye tildes y ñ, mayúsculas o minúsculas) y números, y debe coincidir con su confirmación (se valida también en el servidor).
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

---

## 2. Usuarios (USU)

### RF-USU-01 · Códigos
- Prefijos: líder `L`, coordinador `C`, admin `A`, testigo `T`. Siguiente código = máximo sufijo numérico existente con ese prefijo + 1, con 3 dígitos (`L-001`). En cargas masivas considera también los códigos del mismo lote.
- Código o usuario ingresado: se pasa a mayúsculas y debe cumplir `^[A-Z0-9][A-Z0-9-]{0,19}$` (letras, números y guiones, máximo 20).

### RF-USU-02 · Listar usuarios (admin, coordinador)
- Alcance RN-03. Nunca incluye testigos.
- Filtros (admin): `q` (código, nombre o usuario), `rol` (lider/coordinador/admin), `coordinador` (id o `ninguno` = líderes sin coordinador), `activo=1`.
- Campos: id, código, nombre, usuario, teléfono, rol, activo, coordinador (código, nombre), último acceso (local), `cambiar_clave`, bloqueado (la cuenta está bloqueada según el limitador de la cuenta, RF-AUT-01; no es una columna), registros activos, líderes asignados, tiene ficha (cédula no nula), tiene foto.
- Orden: admin, coordinador, resto; luego código (insensible a mayúsculas).
- Para admin incluye los **siguientes códigos** sugeridos por rol (placeholder del campo Código).
- El coordinador no se ve a sí mismo en "Mis líderes" (filtro en UI). Vacío: "Aún no tiene líderes asignados." / admin: "No hay usuarios con estos filtros.".
- Fila UI: "{código} · {nombre}", chip de rol, chip "Inactivo" / "Bloqueado" / "Sin primer ingreso"; "Usuario: {u}", "Tel. {t}", "Coord. {c} · {n}" / "Sin coordinador", "{n} líder(es) asignados", "{n} registro(s)", "Último acceso: {f|nunca}". Acciones: Editar (admin), Ficha / Completar ficha, Restablecer contraseña, Cerrar sesiones (admin).

### RF-USU-03 · Crear usuario (admin)
- Rol ∈ {lider, coordinador, admin}.
- Código opcional (vacío ⇒ automático). Usuario = código.
- Nombre 3–100. Teléfono opcional (RN-07).
- Coordinador solo para líder; debe ser un coordinador activo.
- Código y usuario deben ser únicos sin distinguir mayúsculas, comparando contra los códigos y los usuarios existentes (error de validación en el campo).
- Crea con clave temporal y `cambiar_clave = true`. Audita `usuario_creado` "`{código} ({rol}) {nombre}`". Devuelve código, usuario y clave temporal (modal "Usuario {código} creado").
- Formulario: Rol, Nombre completo, Código "(vacío = automático)" con nota "El código también será el usuario para ingresar." (al editar: "El usuario para ingresar no cambia."), Teléfono "(opcional)", Coordinador asignado (solo líder, opción "Sin coordinador"), "Usuario activo (desmarque para bloquear el acceso)" (solo al editar).

### RF-USU-04 · Carga masiva de usuarios (admin)
- Texto pegado, una persona por línea. Columnas, en este orden: `código; nombre; teléfono; código del coordinador; rol`. Las columnas que falten al final se toman vacías.
- Líneas: se aceptan saltos de línea de Windows o de Unix; cada línea se recorta y las líneas en blanco se ignoran (no cuentan para los límites). "Línea {n}" en los errores es el número de línea dentro del texto pegado, contando también las líneas en blanco, para que la persona la encuentre.
- Separador, **línea por línea**: en cada línea se cuentan `;`, tabulación y `,` que estén fuera de comillas; gana el que más aparece; en empate gana `;`, luego tabulación, luego `,`. Así una línea copiada de Excel (tabulación) y otra escrita a mano con `;` pueden ir en la misma carga.
- Comillas (estilo CSV): un valor puede ir entre comillas dobles; dentro de ellas el separador es parte del valor (`"Pérez, Ana"` es un solo valor) y `""` representa una comilla. Una comilla en medio de un valor sin comillas es un carácter normal. Cada valor se recorta.
- La primera línea con contenido se ignora si es un encabezado: contiene la palabra "nombre" y la palabra "código" o "codigo" (sin distinguir mayúsculas).
- Máximo 1000 líneas con contenido, incluido el encabezado ("Máximo 1000 líneas por carga."); mínimo 1 ("Pegue al menos una línea.").
- Validación de cada línea, en este orden; la línea recibe solo el **primer** error:
  1. Rol: vacío ⇒ `lider`; se compara sin distinguir mayúsculas y acepta `líder`; cualquier valor distinto de líder o coordinador es un error (texto sugerido: `el rol debe ser "lider" o "coordinador"`).
  2. Código: vacío ⇒ automático (RF-USU-01, contando los códigos ya asignados a líneas válidas anteriores de la misma carga); si viene, se pasa a mayúsculas y debe cumplir el formato de RF-USU-01. Si ya existe como código o como usuario (sin distinguir mayúsculas), o si otra línea anterior **válida** de la misma carga ya lo usa (una línea con error no ocupa su código), es un error (texto sugerido: "el código {c} ya existe").
  3. Nombre obligatorio, 3–100 (RN-08).
  4. Teléfono opcional (RN-07).
  5. Coordinador: solo se lee si el rol es líder y la columna trae algo; se busca por código, sin distinguir mayúsculas, entre los coordinadores **ya existentes y activos** (un coordinador creado en la misma carga no sirve); si no se encuentra es un error (texto sugerido: "no existe el coordinador {c}"). Para un coordinador la columna se ignora.
- **Todo o nada**: si alguna línea tiene error no se crea ningún usuario y se muestra la lista de errores por línea (texto sugerido: "No se creó ningún usuario. Corrija estas líneas:" + "Línea {n}: {motivo}"). Los errores vuelven como errores de validación por línea.
- Éxito: crea todos en una transacción, audita `usuarios_importados` "`{n} usuarios`", devuelve lista con clave temporal. La UI muestra "{n} usuario(s) creados", advertencia "Descargue las credenciales ahora: las contraseñas temporales no se volverán a mostrar. Entréguelas de forma privada.", tabla y botón "⬇ Descargar credenciales (Excel/CSV)" (CSV `credenciales-usuarios.csv`: BOM, `;`, comillas, protección de fórmulas).

### RF-USU-05 · Editar usuario (admin)
- No aplica a testigos: sus accesos se administran desde el módulo de testigos.
- Campos: rol, nombre (3–100), teléfono, coordinador (solo líder), código, activo.
- No puede quitarse a sí mismo el rol de admin ni desactivarse.
- Debe quedar al menos un administrador activo.
- Un usuario no puede ser su propio coordinador.
- Cambio de código: debe ser único; **el usuario de ingreso no cambia**.
- Si un coordinador deja de serlo, sus líderes quedan sin coordinador.
- Si se desactiva ⇒ pierde el acceso en su siguiente petición y sus sesiones dejan de ser válidas.
- Audita `usuario_editado` con el detalle "`{código anterior}: {cambios}`". Cada cambio se escribe `campo: antes → después` y los cambios se separan con `; `, en este orden: `código`, `rol` (etiqueta: Líder, Coordinador, Administrador), `coordinador` (código del coordinador), `estado` (`activo`/`inactivo`), `nombre`, `teléfono`. Un valor vacío se escribe `—`. Si nada cambió: "`{código}: sin cambios`". Ejemplo: `L-004: rol: Líder → Coordinador; coordinador: C-001 → —; teléfono: — → 3001234567`. Aviso "Usuario actualizado".

### RF-USU-06 · Restablecer contraseña (admin; coordinador solo de sus líderes)
- Un coordinador solo puede restablecer claves de sus propios líderes (Policy).
- Nadie restablece la propia: se usa "Cambiar contraseña".
- Nueva temporal, `cambiar_clave = true`, **desbloquea la cuenta** (limpia el contador del limitador), cierra sus sesiones, audita `clave_restablecida` (código). Confirmación previa: "Se generará una contraseña temporal para {código} · {nombre} y se cerrarán sus sesiones abiertas.". Las credenciales se muestran una sola vez (dato flash en la página).

### RF-USU-07 · Cerrar sesiones de un usuario (admin)
- Borra sus sesiones excepto la del admin actual (acción inyectable que borra las filas de `sessions` del usuario). Audita `sesiones_cerradas`. Aviso "Sesiones cerradas".

### RF-USU-08 · Bloquear a un líder
- Se hace desmarcando "Usuario activo". Solo admin. Sus registros siguen visibles y contando.

---

## 3. Ficha del líder (FIC)

### RF-FIC-01 · Alcance de fichas
- Admin: fichas de líderes y coordinadores. Coordinador: solo de sus líderes. Fuera de ese alcance la ficha se trata como inexistente. El líder no tiene acceso a fichas.

### RF-FIC-02 · Ver ficha
- Datos: código, nombre, rol, teléfono, cédula, municipio (`Nombre (Departamento)`), departamento, puesto (lista o texto), mesa, barrio, tiene foto, autorización, activo, ficha actualizada, último acceso, creado, coordinador, **estadísticas**: registros activos, sin mesa, duplicados, último registro.
- `como_referido`: lista de líderes que tienen esa cédula como referido activo ⇒ aviso "Esta cédula también aparece como referido de: {L-001 · Nombre; …}.".
- UI: modal "Ficha de {rol}", foto circular 104 px, "{código} · {nombre}", rol y coordinador, botones "Tomar o subir foto"/"Cambiar foto" y "Quitar foto", cifras (registros, sin mesa, duplicados, último registro `dd/mm/aa`, último ingreso o "nunca"), formulario, "Ficha actualizada el {fecha}.", botones "Cerrar" y "Guardar ficha" (aviso "Ficha guardada"). La ficha se abre con una recarga parcial de la página de usuarios (`?ficha={id}`).

### RF-FIC-03 · Guardar ficha
- Lugar (RF-REF-02) y barrio (activo o el actual) obligatorios.
- Autorización (RN-12) obligatoria (texto sugerido: "Debe confirmar que el líder autorizó el tratamiento de sus datos y su foto."). Casilla: "El líder autorizó el tratamiento de sus datos personales y su foto para fines de la campaña (Ley 1581 de 2012).".
- Nombre 5–100, teléfono obligatorio, cédula obligatoria, mesa opcional ≤ 10.
- La cédula debe ser única entre usuarios (error de validación en el campo cédula).
- `ficha_actualizada = ahora`. Audita `ficha_actualizada`. Devuelve la ficha.

### RF-FIC-04 · Foto
- Subir: JPG, PNG o WEBP verificados por contenido, de más de 100 bytes y de hasta 1,5 MB; si no cumple, error de validación en el campo foto. Nombre aleatorio; reemplaza y borra la anterior. Audita `foto_lider`. Aviso "Foto guardada".
- Quitar: audita `foto_lider_eliminada`. Confirmación "¿Eliminar la foto de esta ficha?".
- Ver: solo con alcance (fuera de alcance ⇒ inexistente); respuesta con `Cache-Control: private, no-store`; la foto nunca es pública.
- Cliente: cámara frontal (`capture="user"`), reduce a 720 px lado mayor, JPEG 0,82 ("Seleccione una imagen.", "No se pudo abrir la foto. Intente tomarla de nuevo."). Sin foto: iniciales (2) del nombre.

### RF-FIC-05 · Exportar fichas (admin, coordinador)
- Alcance RN-03, roles líder y coordinador, excluyendo al coordinador que exporta. Orden: rol desc, código.
- Hoja "Líderes", título "Fichas de líderes y coordinadores — {APP_NAME}". Columnas: Código, Nombre, Rol, Cédula, Teléfono, Departamento, Municipio de votación, Puesto, Mesa, Barrio / vereda, Coordinador (`C-001 - Nombre`), Registros (núm.), Foto (Sí/No), Estado (Activo/Inactivo). Archivo `lideres.xlsx`. Audita `exportacion` "fichas de líderes ({n} filas)".

---

## 4. Referenciados (REF)

### RF-REF-01 · Validación del formulario
- `nombre_completo` 5–120; `cedula` (RN-06); `telefono` obligatorio (RN-07); lugar (RF-REF-02); `mesa` opcional ≤ 10; `barrio_id` obligatorio, debe ser un barrio existente, activo o el actual.

### RF-REF-02 · Lugar de votación (compartido con ficha)
- `municipio_id` obligatorio y existente.
- Si viene `puesto_id`: debe ser un puesto del mismo municipio y estar activo (salvo que sea el actual).
- Si no viene y el municipio **tiene puestos activos** ⇒ el puesto es obligatorio.
- Si el municipio no tiene puestos ⇒ `puesto_texto` 3–120 obligatorio.
- UI: Departamento → Municipio ("Municipio donde tiene inscrita la cédula", opción "Seleccione el municipio…") → Puesto: select de la lista o input "Escriba el nombre del puesto" con nota "Este municipio no tiene puestos cargados: escriba el nombre del puesto."; sin municipio: select deshabilitado "Primero elija el municipio". Preselección: municipio predeterminado.

### RF-REF-03 · Registrar
- Autorización (RN-12) ⇒ "Debe confirmar que la persona autorizó el tratamiento de sus datos." Casilla: "La persona autorizó el tratamiento de sus datos personales para fines de la campaña (Ley 1581 de 2012).".
- `lider_id = registrado_por = usuario actual` (admin y coordinador también registran a su nombre).
- Control de duplicados: si el mismo líder ya tiene esa cédula activa ⇒ se rechaza con error en el campo cédula (texto sugerido: "Usted ya tiene registrada a esta persona (misma cédula)."). Si la tienen otros líderes y no se confirmó ⇒ se pide confirmación explícita con un error en `confirmar_duplicado` (texto sugerido: "Esta persona ya fue registrada por otro líder. Si continúa, el registro quedará marcado como DUPLICADO para que la coordinación resuelva el cruce."); la página abre el diálogo de confirmación y reenvía con `confirmar_duplicado = true`. El mensaje **nunca** revela quién la tiene.
- Respaldo en base de datos: índice único parcial (líder, cédula) entre activos; ante una carrera se captura la violación y se vuelve a mostrar como error en la cédula.
- Audita `registro` o `registro_duplicado` "`referido #{id}, cédula {cédula}`".
- UI: título "Registrar persona", ayuda "Todos los campos son obligatorios, excepto la mesa.", nota mesa "Si la persona no la sabe, déjela en blanco y complétela después.", botón "Guardar registro"; aviso "✓ Persona registrada" o "Registrado (marcado como duplicado)"; el formulario se limpia y enfoca Nombre. Confirmación de duplicado: título "Persona ya registrada", botón "Registrar como duplicado".
- Si no hay barrios activos: admin ve "Antes de registrar, cargue los barrios/veredas y los puestos de votación en Listas."; otros "El administrador aún no ha cargado los barrios y puestos de votación. Intente más tarde.".

### RF-REF-04 · Verificar cédula (en vivo)
- Al salir del campo (≥ 3 dígitos, distinto del último verificado). Límite 120 consultas por minuto por usuario (respuesta estándar de *throttle*). Es una de las cuatro rutas JSON (doc 05).
- Respuesta solo `estado` ∈ {nuevo, duplicado, propio} (sin datos de otros). En edición se excluye el registro y se evalúa contra su líder.
- Textos UI: "✓ Cédula nueva" (verde), "⚠ Esta persona ya fue registrada por otro líder. Puede continuar, pero quedará marcada como duplicada." (ámbar), "✕ Usted ya tiene registrada esta cédula." (rojo). Al escribir se limpia el estado.

### RF-REF-05 · Listar registros
- Alcance RN-02. Paginado de 50, orden id descendente. Respuesta: total, página, por página, filas.
- Filtros: `q` (nombre, cédula o teléfono, con escape de `% _ \`), `municipio`, `barrio`, `puesto`, `sin_mesa`, `duplicados`; solo sup.: `lider`, `estado` (activo [def.] / descartado / todos); solo admin: `coordinador` (él y sus líderes). Líder: siempre activos.
- Fila: datos + municipio, puesto (lista o texto), barrio, líder (código, nombre), estado, motivo, creado (local), `duplicado` (existe otra fila activa con la cédula). `otros` (cantidad) **solo para sup.**
- UI: título "Registros" / "Mis registros", botones "Importar desde Excel" y "+ Registrar"; búsqueda "Buscar por nombre, cédula o teléfono" (espera 350 ms); selects "Todos los municipios", "Todos los barrios", "Todos los puestos", [sup.] "Todos los líderes", [sup.] Activos/Descartados/Todos; casillas "Sin mesa" y "Duplicados". Chip "Duplicado" (tooltip sup.: "Registrada también por {n} líder(es) más"; líder: "Otro líder también registró a esta persona"), chip "Descartado", chip "Sin mesa", "C.C. {c}", "Tel. {t}", "Mesa {m}", "Líder: {código} · {nombre}" (sup.), "Registrado: {fecha}", "Motivo: …". Paginación "‹ Anterior · {desde}–{hasta} de {total} · Siguiente ›". Vacío: "No hay registros con estos filtros.". Los filtros se conservan al navegar entre vistas.

### RF-REF-06 · Editar
- Alcance (fuera de alcance ⇒ inexistente). Un registro descartado no se edita: debe restaurarse antes.
- Sup. puede reasignar `lider_id` a un usuario activo dentro de su alcance; otro destino es un error de validación. En la UI el selector "Líder responsable" excluye admins salvo el actual/él mismo; nota "Cambie el líder para reasignar esta persona.".
- Si cambia cédula o líder: control de duplicados (error en la cédula si el mismo líder ya la tiene o si el líder destino ya tiene a esa persona) y confirmación de duplicado como en RF-REF-03.
- `actualizado_en`, `actualizado_por`. Audita `edicion` con el detalle "`referido #{id}: {cambios}`". Cada cambio se escribe `campo: antes → después` y los cambios se separan con `; `, en este orden: `nombre`, `cédula`, `teléfono`, `municipio` ("Nombre (Departamento)"), `puesto` (nombre de la lista o texto escrito), `mesa`, `barrio`, `líder` (código del líder). Un valor vacío se escribe `—`. Si nada cambió: "`referido #{id}: sin cambios`". Ejemplo: `referido #12: mesa: — → 4; líder: L-001 → L-002`. Aviso "Cambios guardados". Modal "Editar registro" con "Cancelar" / "Guardar cambios".
- La autorización de datos no se pide al editar.

### RF-REF-07 · Descartar (sup.)
- Un registro ya descartado no se descarta de nuevo. Motivo opcional ≤ 200, por defecto "Descartado manualmente". Audita `descarte`. UI: modal "Descartar registro": "El registro de {nombre} dejará de contar en informes. Podrá restaurarlo después." placeholder "Ej.: número equivocado, persona no existe…". Aviso "Registro descartado".

### RF-REF-08 · Restaurar (sup.)
- Un registro ya activo no se restaura. Si el mismo líder ya tiene otro registro activo con esa cédula, no se puede restaurar (error de validación). Audita `restauracion`. Aviso "Registro restaurado".

### RF-REF-09 · Eliminar definitivamente (admin)
- Confirmación "Eliminar definitivamente": "Se borrará para siempre el registro de {nombre}. Esta acción no se puede deshacer." Audita `eliminacion_definitiva` "`referido #{id}, cédula {c}`". Aviso "Registro eliminado".

### RF-REF-10 · Botón Registraduría
- "Consultar puesto y mesa en la Registraduría ↗" abre `REGISTRADURIA_URL` en pestaña nueva (`noopener noreferrer`) y copia la cédula (solo dígitos) al portapapeles: aviso "Cédula copiada: péguela en la página de la Registraduría". Nota: "Abre la consulta oficial en otra pestaña. Copie allí la cédula de la persona y anote el puesto y la mesa." La app no consulta ni guarda nada de esa página.

### RF-REF-11 · Catálogos (datos de formulario)
- Los formularios reciben como *props* de su página (no hay rutas JSON aparte): nombre de la app, URL Registraduría, autorización requerida, puestos (id, nombre, activo, municipio, mesas), barrios, responsabilidades, municipio predeterminado, municipios usados (en referidos o puestos), líderes (sup.: usuarios no testigo de su alcance) y coordinadores (admin). El testigo no accede a estas páginas.
- Municipios: lista completa agrupada por departamento, ordenada alfabéticamente con colación española.

---

## 5. Duplicados (DUP)

### RF-DUP-01 · Listar cruces (sup.)
- Grupos de cédulas con > 1 registro activo. Se muestran grupos con al menos un registro en el alcance. Cada registro: datos, puesto, municipio, mesa, barrio, creado, líder (código, nombre, rol), coordinador del líder, `en_alcance`. `puede_resolver` = todos en alcance.
- UI: título "Cruces de duplicados", ayuda "Personas registradas por más de un líder. Elija con cuál líder se queda cada persona; los demás registros se descartan."; "{n} persona(s) con cruce."; vacío "✓ No hay cruces pendientes."; chip "C.C. {c}" y "{n} líderes"; "Coord. {c} · {n}" o "Sin coordinador"; botón "Asignar a este líder"; si no puede resolver: "Este cruce involucra líderes de otro coordinador. Lo resuelve el administrador.".

### RF-DUP-02 · Resolver cruce (sup.)
- Entrada: cédula, `conservar_id`. El registro elegido debe seguir activo entre los de esa cédula y el cruce debe tener ≥ 2 registros activos; si no, error de validación (texto sugerido: "El cruce ya no existe o el registro elegido no es válido.").
- Si algún registro está fuera del alcance del coordinador, no puede resolverlo (Policy; texto sugerido: "Este cruce involucra líderes de otro coordinador. Debe resolverlo el administrador.").
- Descarta los demás con motivo "Duplicado resuelto a favor de {código} - {nombre}" en transacción. Audita `cruce_resuelto` "`cédula {c}: {motivo}`". Confirmación "Resolver cruce": "{nombre} quedará asignada a {código} · {nombre líder}. Los otros registros se descartarán." Aviso "Cruce resuelto".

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
- UI: KPIs "Personas únicas", "Registros", "Registrados hoy", "Últimos 7 días", "Personas duplicadas" (ámbar si > 0), "Sin mesa", sup.: "Líderes con registros" (`x / y`), "Líderes activos (24 h)"; gráfica de barras "Registros por día (últimos 30 días)" (hoy en color acento, etiqueta cada 5 días `dd/mm`, valor en máximos/último, tooltip `AAAA-MM-DD: n`).

### RF-INF-03 · Informes tabulares

| Tipo | Título | Permiso | Columnas |
|---|---|---|---|
| `municipios` | Personas por municipio de votación | todos | Departamento, Municipio, Personas, Registros, Sin mesa |
| `barrios` | Personas por barrio o vereda | todos | Barrio / vereda, Personas, Registros, Sin mesa |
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
2. `barrios`: una fila por barrio con al menos un registro contado. Orden: Personas de mayor a menor; empate por nombre del barrio.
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

### RF-INF-04 · Exportar a Excel (sup.)
- `exportar/{tipo}` un informe o `completo`: hojas Base, Por municipio, Por barrio, Por puesto, Por mesa, Por líder, [Por coordinador (admin)], Duplicados, Sin mesa.
- Título de hoja: "{título} — {APP_NAME} — generado {AAAA-MM-DD HH:MM} por {código}". Archivo `referenciados-{tipo}-{AAAA-MM-DD}.xlsx`.
- Cada hoja usa las mismas filas y el mismo orden que el informe en pantalla (RF-INF-03), con los filtros aplicados. Para `completo`, todas las hojas comparten los filtros.
- El líder no exporta (Gate `supervisar`). Audita `exportacion` con el detalle "`{tipo}: {n} filas; filtros: {lista}`", donde `{n}` es la suma de filas de todas las hojas y `{lista}` son los filtros aplicados, separados por coma, con valores legibles: `municipio=Nombre (Departamento)`, `barrio=Nombre`, `puesto=Nombre`, `líder=Código`, `coordinador=Código`. Sin filtros: "`{tipo}: {n} filas; sin filtros`". Ejemplo: `completo: 57 filas; filtros: municipio=Granada (Meta), líder=L-003`.
- UI: "⬇ Este informe (Excel)" (no en resumen) y "⬇ Todo en Excel"; respetan los filtros.

### RF-INF-05 · Formato Excel (común a todas las exportaciones)
- Fila 1 título (negrita 14) si hay título; fila 3 encabezados (blanco negrita, fondo `#1F4E79`); datos desde la fila siguiente; panel congelado bajo encabezado; autofiltro sobre el rango; anchos por columna; columnas numéricas como número; celdas vacías omitidas; caracteres de control eliminados; nombres de hoja ≤ 31 sin `\ / ? * [ ] :`.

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
     5. "Barrio o vereda: escríbalo igual que en la hoja "Barrios"."
     6. "Escriba la cédula sin puntos. Si una cédula ya está registrada, la aplicación se lo indicará antes de guardar."
  3. **Puestos**: los puestos **activos**, ordenados por municipio y luego por nombre del puesto. Columnas: Puesto de votación, Municipio (nombre), Departamento, Mesas (número; vacío si no está definido).
  4. **Barrios**: los barrios **activos**, en orden alfabético. Columna: Barrio o vereda.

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
- Nombre 5–120, cédula (RN-06), teléfono (RN-07), municipio (por nombre normalizado como en RF-IMP-03; con departamento si viene; si hay homónimos sin departamento, se prefiere el predeterminado; si no ⇒ `hay varios municipios llamados "{x}"; agregue la columna Departamento`; inexistente ⇒ `el municipio "{x}" no existe` / `el municipio "{x}" no existe en el departamento "{d}"`).
- Puesto 2–120: si el municipio tiene puestos activos debe coincidir (normalizado) ⇒ `el puesto "{x}" no está en la lista de puestos de {municipio}`; si no, texto libre.
- Mesa opcional ≤ 10 (se guarda como texto, RN-08). Barrio obligatorio ≤ 120, debe existir activo (comparado normalizado) ⇒ `el barrio o vereda "{x}" no está en la lista de la campaña`.
- Cédula repetida en el archivo ⇒ `la cédula {c} está repetida en el archivo (fila {n})`, donde `{n}` es la primera fila **válida** con esa cédula, que se conserva; las siguientes son errores. Una fila con otro error no "ocupa" la cédula.
- La comparación con lo ya registrado (nuevos / duplicados / ya registrados) usa los registros **activos** y la regla de RF-REF-03 frente al líder destino (RF-IMP-05).
- Clasificación: **nuevos**, **duplicados** (la tiene otro líder), **ya_registrados** (la tiene el líder destino), **errores** {fila, cédula, nombre, mensaje}, con la cédula y el nombre tal como venían en el archivo. Cada error indica fila y motivo. Las filas aparecen en el orden del archivo.

### RF-IMP-05 · Líder destino
- Líder: siempre él mismo. Sup.: `lider_id` del selector "Cargar a nombre de" (activos de su alcance; por defecto él mismo); otro destino es un error de validación.

### RF-IMP-06 · Vista previa y guardado
- Vista previa (sin `guardar`): vuelve como *prop* de la misma página (formulario Inertia multipart): total, nuevos, duplicados, ya_registrados, errores (máx. 300) + total_errores, `a_guardar` = nuevos + (duplicados si "marcar"), muestra (8 nuevos), listas de duplicados y ya registrados (máx. 100).
- Guardar: autorización (RN-12) obligatoria; sin filas válidas no se guarda; inserta nuevos (+ duplicados si "marcar") ignorando conflictos, en transacción; `registrado_por` = usuario actual. Audita `importacion` "`{n} registros desde {archivo} a nombre de {código} ({e} con error, {d} duplicados marcados|omitidos)`".
- UI: modal "Importar referidos desde Excel", nota "Descargue la plantilla, llénela con una persona por fila y súbala aquí. Antes de guardar, la app revisa todo y le muestra los errores.", "⬇ Descargar plantilla de Excel", "Archivo (.xlsx o .csv)", radio "Si alguien ya está registrado por otro líder": "No cargarlo" (def.) / "Cargarlo marcado como duplicado", casilla "Las personas del archivo autorizaron el tratamiento de sus datos (Ley 1581 de 2012).", botón "Revisar archivo" ("Revisando el archivo…"). Resultado: KPIs "filas en el archivo", "nuevos", "ya están con otro líder", "con errores"; nota "{n} persona(s) ya estaban registradas por este mismo líder y no se repetirán."; nota de duplicados según opción; tablas "Filas con errores[ (primeras n)]: corríjalas en el Excel y vuelva a revisar" y "Muestra de lo que se va a cargar"; botón "Guardar {n} registro(s)" / "No hay registros para guardar"; al terminar "Listo: se guardaron {n} registros." y aviso "{n} registros cargados". Repetir el mismo archivo no duplica.

---

## 8. Listas (LIS) — solo admin

### RF-LIS-01 · Listar
- Tres catálogos independientes —`puestos`, `barrios` y `responsabilidades`— más los candidatos (RF-LIS-06). Cada elemento: nombre, activo; los puestos además municipio y mesas. Con `usos` (referidos activos que lo usan como puesto o barrio) y `testigos` (testigos activos que lo usan como puesto o responsabilidad). Orden por catálogo, municipio, nombre.
- UI: ayuda "Estas listas alimentan los formularios. Un elemento en uso no se puede borrar, pero sí desactivar para que no aparezca más." Tarjetas: "Puestos de votación ({n})" (ayuda "Elija el municipio y pegue sus puestos. Luego use \"Mesas\" para indicar cuántas mesas tiene cada puesto."; selector Departamento/Municipio), "Barrios y veredas ({n})", "Responsabilidades de testigos ({n})" ("Funciones que se pueden asignar a cada testigo electoral."), "Candidatos del E-14 ({n})". Fila: nombre, chip Activo/Inactivo, municipio y "{n} mesas"/"Mesas sin definir" (puestos), "{n} registro(s)[ · {t} testigo(s)]" o "{t} testigo(s)"; acciones Mesas (puestos), Renombrar, Desactivar/Activar, Eliminar.

### RF-LIS-02 · Agregar (en bloque)
- Se agrega en el catálogo elegido (puestos, barrios o responsabilidades). Nombres uno por línea, normalizados, ≤ 100, sin repetidos (sin distinguir mayúsculas); al menos uno.
- Los puestos llevan municipio (por defecto el predeterminado), que debe existir.
- Las líneas en blanco se ignoran. Los nombres repetidos dentro del mismo texto (sin distinguir mayúsculas, tras normalizar) se toman una sola vez, con la escritura de la primera aparición, y no se cuentan como repetidos. Ignora los que ya existen en ese catálogo (y municipio, en los puestos). Respuesta `creados` (nombres nuevos guardados) y `repetidos` (nombres distintos del texto que ya existían); aviso "{n} agregado(s)[, {r} ya existían]". Audita `lista_agregada` "`{catálogo}: {n} nuevos`".

### RF-LIS-03 · Editar
- Nombre (≤ 100), activo, mesas (solo puestos: vacío o 1–500). El nombre no puede repetirse dentro del mismo catálogo (y municipio, en los puestos), **sin distinguir mayúsculas** ("Centro" y "centro" son el mismo puesto): error de validación. Un elemento inexistente es un 404 estándar. Audita `lista_editada` "`{catálogo} "{nombre}"[ → "{nuevo}"][ activado|desactivado][ mesas: {antes} → {después}]`" (mesas vacías se escriben `—`; ejemplo `puestos "Colegio Central" mesas: — → 6`).
- Modal mesas "Mesas de {puesto}": "Número total de mesas del puesto. Sirve para calcular la cobertura de testigos.".

### RF-LIS-04 · Eliminar
- Si algún registro lo usa, no se elimina y no cambia nada: la respuesta es un error de validación que aconseja desactivarlo (texto sugerido: "\"{nombre}\" está en uso: desactívelo para que no aparezca más."). Cuentan los registros en cualquier estado: referidos y testigos (activos, descartados o retirados), fichas de líderes (puesto y barrio) y reportes E-14 (puesto). Audita `lista_eliminada` "`{catálogo} "{nombre}"`". Confirmación "¿Eliminar \"{nombre}\"?". Las claves foráneas reales de doc 04 respaldan la regla.

### RF-LIS-05 · Responsabilidades precargadas
- "Testigo de mesa", "Testigo de puesto (coordinador de puesto)", "Testigo ante comisión escrutadora", "Testigo suplente".

### RF-LIS-06 · Candidatos del E-14
- Listar: admin ve todos con `usos` (votos registrados); otros roles (incluye testigo) solo activos (id, nombre) por orden.
- Los nombres son únicos **sin distinguir mayúsculas** ("Lista A" y "lista a" son el mismo candidato), como en los catálogos.
- Agregar en bloque (uno por línea, ≤ 100, sin repetidos; mismas reglas de líneas en blanco y repetidos que RF-LIS-02) ⇒ "Escriba al menos un candidato o lista (uno por línea)."; `orden` consecutivo al final; ignora existentes; audita `candidatos_agregados` "`{n} nuevos`". Placeholder "Uno por línea, en el orden del tarjetón"; nota "Candidatos o listas que los testigos digitan al reportar cada mesa. Los votos en blanco, nulos y no marcados ya vienen incluidos.".
- Editar nombre (único: error de validación), activo, mover `arriba`/`abajo` (intercambia orden con el vecino; botones ↑ ↓ deshabilitados en extremos). Audita `candidato_editado` "`"{nombre}"[ → "{nuevo}"][ activado|desactivado][ subido|bajado]`" (una sola fila por movimiento, aunque cambie también el orden del vecino).
- Eliminar: si ya tiene votos reportados no se elimina y no cambia nada: error de validación que aconseja desactivarlo; audita `candidato_eliminado` "`"{nombre}"`". Un candidato inexistente es un 404 estándar.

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
- Observaciones ≤ 500. Primera vez exige foto; foto ≤ 4,5 MB (error de validación en el campo foto).
- Inserta o reemplaza (único por testigo+puesto+mesa), reemplaza los votos, actualiza `actualizado_en` (precisión de milisegundos), borra la foto anterior si se cambió (y la nueva si falla la transacción). Audita `e14_reportado` / `e14_corregido` "`{puesto} mesa {n}`".
- Respuesta `alertas` (RF-DIA-06 a y b).
- UI: encabezado "Mesa {n}" con "‹ Volver"; pasos "1. Foto del formulario E-14" (cámara trasera `capture="environment"`, reducción 1800 px JPEG 0,8; "Aún no ha tomado la foto"; botón "Tomar foto del E-14"/"Tomar otra foto"; "Que se vea completo, derecho y legible, con las firmas. Solo el formulario E-14: no fotografíe tarjetones.") y "2. Votos según el E-14" (Total sufragantes (formulario E-11) opcional, Total votos en la urna, un campo por candidato, Votos en blanco, Votos nulos, Votos no marcados, Observaciones con placeholder "Reclamaciones, novedades en la mesa…"). Indicador de cuadre en vivo: "Suma de votos: {s}" / "✓ La suma ({s}) coincide con los votos en la urna." / "✕ La suma ({s}) no coincide con los votos en la urna ({u}). Revise antes de enviar.". Validación previa en cliente: foto ("Tome la foto del formulario E-14.") y "Escriba {campo} (si no hubo, escriba 0).". Botón "Enviar reporte" / "Enviar corrección"; aviso de ya enviada "Esta mesa ya fue enviada a las HH:MM. Si corrige algo, se reemplaza el reporte anterior."; foto previa: "Ya hay una foto enviada. Tome otra solo si necesita reemplazarla.". Éxito: "✓ Mesa {n} enviada" o "Mesa {n} enviada. Atención: {alertas}" y vuelve a Mis mesas.

### RF-DIA-05 · Cola offline (cliente)
- Si el envío falla por red: se guarda en IndexedDB (BD `referenciados`, almacén `pendientes`, clave `cliente_id`, con `usuario` y `guardado_en`; si IndexedDB no está disponible, en memoria) y se avisa "Sin señal: el reporte quedó guardado en este celular y se enviará solo cuando vuelva la conexión."; si tampoco carga Mis mesas: "Sin señal. Sus reportes guardados se enviarán cuando vuelva la conexión." + "Volver a mis mesas".
- Sincroniza al evento `online`, cada 20 s y al iniciar sesión como testigo; solo los del usuario actual; sin concurrencia; se detiene ante falta de red o cuando la sesión terminó; ante otro error descarta y avisa "No se pudo enviar la mesa {n}: {error} Vuelva a llenar ese reporte."; al terminar "{n} reporte(s) pendiente(s) enviado(s)" y refresca Mis mesas.
- Al abrir una mesa con reporte en cola, se precarga desde la cola ("Este reporte está guardado en el celular esperando señal.").
- **MEJORA-02**: *service worker* que cachea el *shell* para abrir la app sin señal.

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
- Hojas: **Consolidado** ("Consolidado E-14 — {r} de {t|?} mesas — {fecha}": Candidato o lista, Votos, % de votos válidos + filas Votos en blanco, Votos nulos, No marcados, Total votos en la urna); **Mesas** ("Reportes por mesa — {fecha}": Municipio, Puesto, Mesa, Testigo, Teléfono, Hora, Sufragantes E-11, Votos en la urna, una columna por candidato, Blanco, Nulos, No marcados, Cuenta en consolidado "Sí"/"No (hay un reporte más reciente)", Alertas, Observaciones); **Avance por puesto** (Municipio, Puesto, Mesas, Reportadas, Mesas pendientes). La hoja Mesas trae **todos** los reportes visibles (sin el límite de 400), en el orden del tablero. Archivo `dia-e-{AAAA-MM-DD}.xlsx`. Audita `exportacion` "`día E ({n} reportes)`".

---

## 11. Auditoría (AUD) — admin

### RF-AUD-01 · Consultar
- Filtros: usuario ("Todos los usuarios"), acción ("Todas las acciones"). 100 por página, orden id desc. Columnas: Fecha (local), Usuario (`código · nombre` o "—"), Acción (etiqueta), Detalle, IP. Lista de acciones existentes para el filtro. Paginación "‹ Más recientes · {n} eventos · Anteriores ›". Ayuda "Todo lo que se hace en la aplicación queda registrado: quién, qué, cuándo y desde qué conexión.".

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

---

## 12. Mi cuenta (CTA)

### RF-CTA-01
- Muestra nombre, "{Rol} · Código {c} · Usuario {u}", "Coordinador: {código} · {nombre}" si tiene; botón "Cerrar sesión"; tarjeta "Cambiar contraseña" (RF-AUT-05) con campos "Contraseña actual", "Nueva contraseña" (nota "Mínimo 8 caracteres, con letras y números."), "Repita la nueva contraseña" y botón "Guardar contraseña".

---

## 13. Sistema (SIS)

| ID | Requisito |
|---|---|
| RF-SIS-01 | Endpoint de salud público estándar `/up` de Laravel (lo usa el monitor de Forge). No existe `/salud`. |
| RF-SIS-02 | Nombre de la campaña (`APP_NAME`) público para el título del login y del documento. |
| RF-SIS-03 | `robots.txt` `Disallow: /`, meta y cabecera `noindex, nofollow`. |
| RF-SIS-04 | Manifest PWA: nombre "Referenciados" (o APP_NAME), `display: standalone`, `start_url: /`, `background_color #f4f6f9`, `theme_color #16324f`, icono SVG (cuadro `#16324f` redondeado con check `#f2b544`). |
| RF-SIS-05 | Respaldos automáticos cada `RESPALDO_CADA_HORAS` (24) conservando `RESPALDOS_CONSERVAR` (30), incluyendo fotos; respaldo manual por comando. **MEJORA-05**: copia fuera del servidor (Spaces). |
| RF-SIS-06 | Al cambiar de pantalla se cierran los modales abiertos y se detienen temporizadores (Día E). |

### RF-SIS-07 · Menú por rol

El menú principal muestra, **en este orden**, solo las pantallas del rol:

| Pantalla (rótulo) | Admin | Coordinador | Líder | Testigo | Requisitos |
|---|---|---|---|---|---|
| Registrar | ✓ | ✓ | ✓ | | RF-REF-01 a RF-REF-04, RF-REF-10 |
| Registros (líder: **Mis registros**) | ✓ | ✓ | ✓ | | RF-REF-05 a RF-REF-09, RF-IMP |
| Duplicados | ✓ | ✓ | | | RF-DUP |
| Testigos | ✓ | ✓ | | | RF-TES |
| Día E | ✓ | ✓ | | | RF-DIA-07 a RF-DIA-09 |
| Informes (líder: **Mi resumen**) | ✓ | ✓ | ✓ | | RF-INF |
| Usuarios (coordinador: **Mis líderes**) | ✓ | ✓ | | | RF-USU, RF-FIC |
| Listas | ✓ | | | | RF-LIS |
| Auditoría | ✓ | | | | RF-AUD |
| Mis mesas | | | | ✓ | RF-DIA-01 a RF-DIA-05 |
| Mi cuenta | ✓ | ✓ | ✓ | ✓ | RF-CTA |

- Pantalla de inicio tras ingresar: la primera del menú del rol (Registrar; para el testigo, Mis mesas).
- La pantalla actual se marca en el menú. Arriba se ven el nombre de la campaña (`APP_NAME`), "{código} · {nombre}" del usuario y la etiqueta de su rol.
- Fuera del marco con menú: el ingreso (RF-AUT-01) y el cambio de contraseña obligatorio (RF-AUT-04).
- Abrir la dirección de una pantalla que no está en el menú del rol se rechaza por permisos (403, página de error estándar; doc 03 §8), no con una redirección silenciosa. Con clave temporal pendiente, primero se lleva a cambiarla (RF-AUT-04).
- Cada capacidad por rol del inventario de doc 01 §5 tiene su requisito en este documento; la columna "Requisitos" indica dónde.

---

## 14. Requisitos no funcionales (RNF)

| ID | Requisito |
|---|---|
| RNF-01 | **Mobile first**: usable a 360 px de ancho con una mano; objetivos táctiles ≥ 44 px; inputs ≥ 46 px y 16 px de fuente (evita zoom de iOS); `inputmode` numérico/teléfono; respeta `safe-area-inset`; modales como *bottom sheet* en móvil. |
| RNF-02 | **Rendimiento**: listado de registros < 300 ms con 100.000 referidos; tablero Día E < 1 s con 2.000 reportes; exportaciones en *streaming*. |
| RNF-03 | **Carga Día E**: soportar cientos de testigos enviando fotos (≤ 4,5 MB) en minutos; subir el servidor a 4 GB ese día. |
| RNF-04 | **Seguridad**: CSRF, cabeceras (CSP sin `unsafe-inline`, HSTS, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy: no-referrer`, `Permissions-Policy` sin micrófono/geolocalización/pago, COOP/CORP `same-origin`), contraseñas Argon2id, permisos verificados en servidor, fotos privadas, límites de tamaño. |
| RNF-05 | **Privacidad** (Ley 1581 de 2012): autorización registrada por referido; datos mínimos; borrado al cerrar campaña. |
| RNF-06 | **Accesibilidad** WCAG 2.2 AA: etiquetas asociadas, `aria-live` en avisos y estado de cédula, foco en primer campo de modales, `Escape` y clic fuera cierran modales, contraste AA. |
| RNF-07 | **Disponibilidad**: respaldos diarios verificados; restauración documentada; despliegues sin caída. |
| RNF-08 | **Calidad**: todas las pruebas de *feature* de cada RF en verde; cobertura ≥ 80 % en acciones y servicios; PHPStan nivel 7 (incluye `tests/`); sin errores de TypeScript. |
| RNF-09 | **Idioma**: es-CO; números con separador de miles colombiano (`toLocaleString('es-CO')`). |
| RNF-10 | **Impresión**: al imprimir se ocultan barra, acciones, filtros, pestañas y avisos; fondo blanco. |
