# 02 · Especificación funcional

Fuente de verdad: `legacy/referenciados-app/`. Los textos entre comillas son **literales** y deben copiarse tal cual (incluidas tildes y puntuación). "Sup." = supervisor = admin o coordinador.

---

## 0. Reglas de negocio transversales (RN)

| ID | Regla |
|---|---|
| RN-01 | **Una instalación por campaña.** No hay multi-tenencia; cada despliegue tiene su BD, dominio y admin. |
| RN-02 | **Alcance de referidos**: admin todo; coordinador registros cuyo `lider_id` ∈ {él} ∪ {usuarios con `coordinador_id` = él}; líder solo `lider_id` = él. |
| RN-03 | **Alcance de usuarios**: admin todos; coordinador él y sus líderes; líder solo él. |
| RN-04 | **Alcance de testigos y reportes E-14**: admin todos; coordinador los testigos con `registrado_por` = él. Cobertura de mesas: sin alcance (todos). |
| RN-05 | Un recurso fuera de alcance responde **404** con el mensaje del recurso ("Registro no encontrado.", "Testigo no encontrado.", "Ficha no encontrada.", "Reporte no encontrado."). Un rol no permitido responde **403** "No tiene permiso para esta acción.". |
| RN-06 | **Cédula** normalizada: se eliminan `espacios . , -`; obligatoria ("El campo \"Cédula\" es obligatorio."); solo dígitos, 3–11 ("La cédula debe tener solo números (entre 3 y 11 dígitos)."); se quitan ceros a la izquierda. |
| RN-07 | **Teléfono** normalizado: se eliminan `espacios ( ) . + -`; si quedan 12 dígitos que empiezan por `57`, se quita el `57`; obligatorio cuando aplique ("El campo \"Teléfono\" es obligatorio."); 7–10 dígitos ("El teléfono debe tener entre 7 y 10 dígitos."). |
| RN-08 | **Texto** normalizado: espacios consecutivos → uno, recorte. Vacío y requerido ⇒ "El campo \"{Campo}\" es obligatorio."; corto ⇒ "El campo \"{Campo}\" es demasiado corto."; largo ⇒ "El campo \"{Campo}\" es demasiado largo (máximo {n} caracteres).". |
| RN-09 | **Entero** de formulario: vacío y requerido ⇒ "El campo \"{Campo}\" es obligatorio."; no entero positivo ⇒ "El campo \"{Campo}\" no es válido.". |
| RN-10 | **Hora**: se guarda en UTC; se muestra en `America/Bogota` con formato `AAAA-MM-DD HH:MM:SS`. "Hoy" y agrupaciones por día usan la fecha local. |
| RN-11 | **Auditoría** de toda acción relevante (ver §11). Detalle máximo 2000 caracteres. IP real del cliente (detrás del proxy). |
| RN-12 | **Autorización de datos** (`AUTORIZACION_DATOS=1`, por defecto): obligatoria al registrar referidos, al importar y al guardar la ficha de un líder. |
| RN-13 | **Municipio predeterminado** (`MUNICIPIO_PREDETERMINADO`, formato `Departamento/Municipio`, por defecto `Meta/San Martín`). Si no existe, el sistema no arranca: "MUNICIPIO_PREDETERMINADO \"{valor}\" no existe. Use el formato \"Departamento/Municipio\", por ejemplo \"Meta/San Martín\"." |
| RN-14 | **Nada con registros asociados se borra**: listas, candidatos y testigos con uso se desactivan/retiran. Los referidos descartados no se borran (solo el admin elimina definitivamente). |
| RN-15 | Los **líderes** nunca ven: con quién está un duplicado, cuántos otros lo tienen, fichas, exportaciones, testigos, Día E. |
| RN-16 | Los **testigos** solo acceden a: Mis mesas, detalle de su mesa, enviar reporte, candidatos activos, Mi cuenta (cambio de clave) y salir. |
| RN-17 | Errores inesperados ⇒ 500 "Ocurrió un error inesperado. Intente de nuevo." y log en servidor. |

---

## 1. Autenticación y sesión (AUT)

### RF-AUT-01 · Iniciar sesión
- Entrada: `usuario`, `clave`. El usuario se recorta y se compara **sin distinguir mayúsculas**. Solo usuarios `activo = true`.
- Límite por IP: 30 intentos / 15 min ⇒ 429 "Demasiados intentos desde esta conexión. Espere 15 minutos.".
- Usuario inexistente o inactivo: se verifica la clave contra un hash de relleno (igualar tiempos), se audita `login_fallido` con detalle `usuario: {texto, máx 60}` y usuario nulo ⇒ 401 "Usuario o contraseña incorrectos.".
- Cuenta bloqueada (`bloqueado_hasta` > ahora) ⇒ 429 "La cuenta está bloqueada temporalmente por intentos fallidos. Intente más tarde." (se evalúa **antes** de verificar la clave).
- Clave errada: `intentos_fallidos + 1`; si llega a 5 ⇒ `bloqueado_hasta = ahora + 15 min`, `intentos_fallidos = 0`, audita `cuenta_bloqueada`, 401 "Demasiados intentos. La cuenta quedó bloqueada 15 minutos."; si no ⇒ audita `login_fallido`, 401 "Usuario o contraseña incorrectos.".
- Éxito: `intentos_fallidos = 0`, `bloqueado_hasta = null`, `ultimo_acceso = ahora`, crea sesión (regenerar ID), audita `inicio_sesion`. Respuesta indica `cambiar_clave`.
- Criterios: T-002, T-003, T-021 y login con minúsculas (`l-002`).

### RF-AUT-02 · Sesión
- Cookie `HttpOnly`, `SameSite=Strict`, `Secure` en producción, vida = `SESION_DIAS_MAXIMO` días.
- Vence por **inactividad** (`SESION_HORAS_INACTIVIDAD`, 8 h) y por **duración máxima** (`SESION_DIAS_MAXIMO`, 3 días desde el login).
- La sesión es inválida si el usuario quedó inactivo (verificación en cada petición).
- Sin sesión válida ⇒ 401 "Su sesión terminó. Ingrese de nuevo." (`codigo: sesion`); la UI vuelve al login mostrando ese mensaje si había sesión.
- Limpieza periódica de sesiones vencidas.

### RF-AUT-03 · Cerrar sesión
- Borra la sesión actual y la cookie. Audita `cierre_sesion`. Permitido aunque haya cambio de clave pendiente.

### RF-AUT-04 · Cambio de contraseña obligatorio
- Si `cambiar_clave = true`, toda ruta autenticada responde 403 "Debe cambiar su contraseña." (`codigo: cambiar_clave`) excepto: `yo`, `logout`, `cuenta/clave`. La UI muestra la pantalla "Cambiar contraseña" con el aviso "Por seguridad, cree una contraseña personal antes de continuar." y el primer campo rotulado "Contraseña temporal".

### RF-AUT-05 · Cambiar contraseña
- Entrada: `actual`, `nueva` (+ `repetir` solo en UI: "Las contraseñas nuevas no coinciden.").
- `actual` incorrecta ⇒ 400 "La contraseña actual no es correcta.".
- `nueva`: ≥ 8 ("La contraseña debe tener al menos 8 caracteres."), ≤ 200 ("La contraseña es demasiado larga."), debe tener letra (incluye áéíóúñ y mayúsculas) y dígito ("La contraseña debe combinar letras y números.").
- `nueva` = `actual` ⇒ 400 "La nueva contraseña debe ser diferente a la actual.".
- Éxito: guarda hash, `cambiar_clave = false`, **cierra todas las demás sesiones** del usuario, audita `cambio_clave`, aviso "Contraseña actualizada".

### RF-AUT-06 · Datos del usuario actual (`yo`)
- Devuelve id, código, nombre, usuario, rol, `cambiar_clave` y su coordinador (código, nombre) si tiene.

### RF-AUT-07 · Contraseña temporal
- 10 caracteres del alfabeto `abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789` (sin 0/O/1/l/I), formato `xxxxx-xxxxx`, generador criptográfico.
- Se muestra **una sola vez** con el texto: "Entregue estos datos a la persona de forma privada. Deberá cambiar la contraseña en su primer ingreso." y "Esta contraseña no se volverá a mostrar.".

### RF-AUT-08 · Administrador inicial
- Al instalar, si no existe ningún admin: crea `A-001` "Administrador", usuario `admin`, clave `ADMIN_CLAVE_INICIAL` o temporal aleatoria; la imprime una sola vez en consola con el bloque "ADMINISTRADOR INICIAL CREADO"; audita `admin_inicial_creado` (detalle `usuario admin`). En Laravel: comando `campana:instalar`.

### RF-AUT-09 · Crear/restablecer administrador por consola
- `campana:crear-admin {usuario=admin} {nombre=Administrador}`. Si existe: nueva clave temporal, rol admin, activo, `cambiar_clave`, desbloqueo, sin coordinador, cierra sesiones, audita `admin_restablecido_consola`. Si no: crea con el siguiente código `A-###`, audita `admin_creado_consola`. Imprime la clave temporal.

---

## 2. Usuarios (USU)

### RF-USU-01 · Códigos
- Prefijos: líder `L`, coordinador `C`, admin `A`, testigo `T`. Siguiente código = máximo sufijo numérico existente con ese prefijo + 1, con 3 dígitos (`L-001`). En cargas masivas considera también los códigos del mismo lote.
- Validación de código/usuario ingresado: se pasa a mayúsculas; `^[A-Z0-9][A-Z0-9-]{0,19}$` ⇒ si no "El código solo puede tener letras, números y guiones (máximo 20).".

### RF-USU-02 · Listar usuarios (admin, coordinador)
- Alcance RN-03. Nunca incluye testigos.
- Filtros (admin): `q` (código, nombre o usuario), `rol` (lider/coordinador/admin), `coordinador` (id o `ninguno` = líderes sin coordinador), `activo=1`.
- Campos: id, código, nombre, usuario, teléfono, rol, activo, coordinador (código, nombre), último acceso (local), `cambiar_clave`, bloqueado (ahora < `bloqueado_hasta`), registros activos, líderes asignados, tiene ficha (cédula no nula), tiene foto.
- Orden: admin, coordinador, resto; luego código (insensible a mayúsculas).
- Para admin incluye los **siguientes códigos** sugeridos por rol (placeholder del campo Código).
- El coordinador no se ve a sí mismo en "Mis líderes" (filtro en UI). Vacío: "Aún no tiene líderes asignados." / admin: "No hay usuarios con estos filtros.".
- Fila UI: "{código} · {nombre}", chip de rol, chip "Inactivo" / "Bloqueado" / "Sin primer ingreso"; "Usuario: {u}", "Tel. {t}", "Coord. {c} · {n}" / "Sin coordinador", "{n} líder(es) asignados", "{n} registro(s)", "Último acceso: {f|nunca}". Acciones: Editar (admin), Ficha / Completar ficha, Restablecer contraseña, Cerrar sesiones (admin).

### RF-USU-03 · Crear usuario (admin)
- Rol ∈ {lider, coordinador, admin} ⇒ si no "Seleccione un rol válido.".
- Código opcional (vacío ⇒ automático). Usuario = código.
- Nombre 3–100. Teléfono opcional (RN-07).
- Coordinador solo para líder; debe ser coordinador activo ⇒ si no "El coordinador seleccionado no es válido.".
- Código o usuario ya usados (comparación sin mayúsculas, contra código y usuario) ⇒ 409 "Ya existe un usuario con ese código o nombre de usuario.".
- Crea con clave temporal y `cambiar_clave = true`. Audita `usuario_creado` "`{código} ({rol}) {nombre}`". Devuelve código, usuario y clave temporal (modal "Usuario {código} creado").
- Formulario: Rol, Nombre completo, Código "(vacío = automático)" con nota "El código también será el usuario para ingresar." (al editar: "El usuario para ingresar no cambia."), Teléfono "(opcional)", Coordinador asignado (solo líder, opción "Sin coordinador"), "Usuario activo (desmarque para bloquear el acceso)" (solo al editar).

### RF-USU-04 · Carga masiva de usuarios (admin)
- Texto pegado, una persona por línea; separador `;`, tabulación o `,` (respetando comillas). Columnas: `código; nombre; teléfono; código del coordinador; rol`.
- Línea 1 se ignora si contiene "nombre" y "código/codigo".
- Máximo 1000 líneas ("Máximo 1000 líneas por carga."); mínimo 1 ("Pegue al menos una línea.").
- Rol por defecto `lider`; acepta `líder`; solo lider/coordinador ⇒ si no: `rol debe ser "lider" o "coordinador"`.
- Código vacío ⇒ automático; repetido ⇒ `el código {X} ya existe`; coordinador inexistente/inactivo ⇒ `no existe el coordinador {X}`.
- **Todo o nada**: si hay errores ⇒ 400 "No se creó ningún usuario. Corrija estas líneas:" + lista "Línea {n}: {motivo}".
- Éxito: crea todos en una transacción, audita `usuarios_importados` "`{n} usuarios`", devuelve lista con clave temporal. La UI muestra "{n} usuario(s) creados", advertencia "Descargue las credenciales ahora: las contraseñas temporales no se volverán a mostrar. Entréguelas de forma privada.", tabla y botón "⬇ Descargar credenciales (Excel/CSV)" (CSV `credenciales-usuarios.csv`: BOM, `;`, comillas, protección de fórmulas).

### RF-USU-05 · Editar usuario (admin)
- No aplica a testigos ⇒ 400 "Los accesos de testigos se administran desde el módulo de testigos.".
- Campos: rol, nombre (3–100), teléfono, coordinador (solo líder), código, activo.
- No puede quitarse el rol admin ni desactivarse a sí mismo ⇒ "No puede quitarse a sí mismo el rol de administrador ni desactivarse.".
- Debe quedar ≥ 1 admin activo ⇒ "Debe quedar al menos un administrador activo.".
- Un usuario no puede ser su propio coordinador ⇒ "Un usuario no puede ser su propio coordinador.".
- Cambio de código: único ⇒ 409 "Ese código ya está en uso."; **el usuario de ingreso no cambia**.
- Si un coordinador deja de serlo, sus líderes quedan sin coordinador.
- Si se desactiva ⇒ se borran todas sus sesiones (pierde acceso al instante).
- Audita `usuario_editado` "`{código anterior}: {cambios}`" (código A→B, rol A→B, coordinador A→B, activado/desactivado, nombre, teléfono; o "sin cambios"). Aviso "Usuario actualizado".

### RF-USU-06 · Restablecer contraseña (admin; coordinador solo de sus líderes)
- Coordinador sobre alguien que no es su líder ⇒ 403 "Solo puede restablecer claves de sus líderes.".
- Sobre sí mismo ⇒ 400 "Para su propia cuenta use \"Cambiar contraseña\".".
- Nueva temporal, `cambiar_clave = true`, desbloquea, cierra sesiones, audita `clave_restablecida` (código). Confirmación previa: "Se generará una contraseña temporal para {código} · {nombre} y se cerrarán sus sesiones abiertas.". Modal "Nueva contraseña temporal".

### RF-USU-07 · Cerrar sesiones de un usuario (admin)
- Borra sus sesiones excepto la del admin actual. Audita `sesiones_cerradas`. Aviso "Sesiones cerradas".

### RF-USU-08 · Bloquear a un líder
- Se hace desmarcando "Usuario activo". Solo admin. Sus registros siguen visibles y contando.

---

## 3. Ficha del líder (FIC)

### RF-FIC-01 · Alcance de fichas
- Admin: fichas de líderes y coordinadores. Coordinador: solo de sus líderes. Otro caso ⇒ 404 "Ficha no encontrada.". Líder: 403.

### RF-FIC-02 · Ver ficha
- Datos: código, nombre, rol, teléfono, cédula, municipio (`Nombre (Departamento)`), departamento, puesto (lista o texto), mesa, barrio, tiene foto, autorización, activo, ficha actualizada, último acceso, creado, coordinador, **estadísticas**: registros activos, sin mesa, duplicados, último registro.
- `como_referido`: lista de líderes que tienen esa cédula como referido activo ⇒ aviso "Esta cédula también aparece como referido de: {L-001 · Nombre; …}.".
- UI: modal "Ficha de {rol}", foto circular 104 px, "{código} · {nombre}", rol y coordinador, botones "Tomar o subir foto"/"Cambiar foto" y "Quitar foto", cifras (registros, sin mesa, duplicados, último registro `dd/mm/aa`, último ingreso o "nunca"), formulario, "Ficha actualizada el {fecha}.", botones "Cerrar" y "Guardar ficha" (aviso "Ficha guardada").

### RF-FIC-03 · Guardar ficha
- Lugar (RF-REF-02), barrio activo (o el actual) obligatorio ⇒ "El campo \"Barrio o vereda\" es obligatorio.".
- Autorización (RN-12) ⇒ "Debe confirmar que el líder autorizó el tratamiento de sus datos y su foto." Casilla: "El líder autorizó el tratamiento de sus datos personales y su foto para fines de la campaña (Ley 1581 de 2012).".
- Nombre 5–100, teléfono obligatorio, cédula obligatoria, mesa opcional ≤ 10.
- Cédula única entre usuarios ⇒ 409 "Esa cédula ya está en la ficha de otro usuario.".
- `ficha_actualizada = ahora`. Audita `ficha_actualizada`. Devuelve la ficha.

### RF-FIC-04 · Foto
- Subir: JPG/PNG/WEBP verificados por contenido; > 100 bytes ("La foto está vacía o dañada."); ≤ 1,5 MB ("La foto es demasiado pesada.", 413); formato inválido ("La foto no es válida. Use una imagen JPG o PNG." / "El archivo enviado no es una imagen válida."). Nombre aleatorio; reemplaza y borra la anterior. Audita `foto_lider`. Aviso "Foto guardada".
- Quitar: audita `foto_lider_eliminada`. Confirmación "¿Eliminar la foto de esta ficha?".
- Ver: solo con alcance; `Cache-Control: private, no-store`; inexistente ⇒ 404 "Imagen no encontrada.".
- Cliente: cámara frontal (`capture="user"`), reduce a 720 px lado mayor, JPEG 0,82 ("Seleccione una imagen.", "No se pudo abrir la foto. Intente tomarla de nuevo."). Sin foto: iniciales (2) del nombre.

### RF-FIC-05 · Exportar fichas (admin, coordinador)
- Alcance RN-03, roles líder y coordinador, excluyendo al coordinador que exporta. Orden: rol desc, código.
- Hoja "Líderes", título "Fichas de líderes y coordinadores — {APP_NOMBRE}". Columnas: Código, Nombre, Rol, Cédula, Teléfono, Departamento, Municipio de votación, Puesto, Mesa, Barrio / vereda, Coordinador (`C-001 - Nombre`), Registros (núm.), Foto (Sí/No), Estado (Activo/Inactivo). Archivo `lideres.xlsx`. Audita `exportacion` "fichas de líderes ({n} filas)".

---

## 4. Referenciados (REF)

### RF-REF-01 · Validación del formulario
- `nombre_completo` 5–120; `cedula` (RN-06); `telefono` obligatorio (RN-07); lugar (RF-REF-02); `mesa` opcional ≤ 10; `barrio_id` obligatorio, debe ser barrio ("El campo \"Barrio o vereda\" no es válido."), activo o el actual ("El barrio o vereda seleccionado ya no está disponible.").

### RF-REF-02 · Lugar de votación (compartido con ficha)
- `municipio_id` obligatorio ("El campo \"Municipio de votación\" es obligatorio.") y existente ("El municipio seleccionado no es válido.").
- Si viene `puesto_id`: debe ser puesto del mismo municipio ("El puesto de votación no corresponde al municipio seleccionado.") y activo salvo que sea el actual ("El puesto de votación seleccionado ya no está disponible.").
- Si no viene y el municipio **tiene puestos activos** ⇒ "El campo \"Puesto de votación\" es obligatorio.".
- Si el municipio no tiene puestos ⇒ `puesto_texto` 3–120 obligatorio.
- UI: Departamento → Municipio ("Municipio donde tiene inscrita la cédula", opción "Seleccione el municipio…") → Puesto: select de la lista o input "Escriba el nombre del puesto" con nota "Este municipio no tiene puestos cargados: escriba el nombre del puesto."; sin municipio: select deshabilitado "Primero elija el municipio". Preselección: municipio predeterminado.

### RF-REF-03 · Registrar
- Autorización (RN-12) ⇒ "Debe confirmar que la persona autorizó el tratamiento de sus datos." Casilla: "La persona autorizó el tratamiento de sus datos personales para fines de la campaña (Ley 1581 de 2012).".
- `lider_id = registrado_por = usuario actual` (admin y coordinador también registran a su nombre).
- Control de duplicados: si el mismo líder ya tiene esa cédula activa ⇒ 409 `codigo: propio` "Usted ya tiene registrada a esta persona (misma cédula)."; si otro(s) líder(es) la tienen y no se confirmó ⇒ 409 `codigo: duplicado` "Esta persona ya fue registrada por otro líder. Si continúa, el registro quedará marcado como DUPLICADO para que la coordinación resuelva el cruce."; con `confirmar_duplicado = true` se guarda.
- Unicidad en BD (líder, cédula) entre activos como respaldo.
- Audita `registro` o `registro_duplicado` "`referido #{id}, cédula {cédula}`". Respuesta `duplicado: bool`.
- UI: título "Registrar persona", ayuda "Todos los campos son obligatorios, excepto la mesa.", nota mesa "Si la persona no la sabe, déjela en blanco y complétela después.", botón "Guardar registro"; aviso "✓ Persona registrada" o "Registrado (marcado como duplicado)"; el formulario se limpia y enfoca Nombre. Confirmación de duplicado: título "Persona ya registrada", botón "Registrar como duplicado".
- Si no hay barrios activos: admin ve "Antes de registrar, cargue los barrios/veredas y los puestos de votación en Listas."; otros "El administrador aún no ha cargado los barrios y puestos de votación. Intente más tarde.".

### RF-REF-04 · Verificar cédula (en vivo)
- Al salir del campo (≥ 3 dígitos, distinto del último verificado). Límite 120/min por usuario ⇒ 429 "Demasiadas consultas. Espere un momento.".
- Respuesta solo `estado` ∈ {nuevo, duplicado, propio} (sin datos de otros). En edición se excluye el registro y se evalúa contra su líder.
- Textos UI: "✓ Cédula nueva" (verde), "⚠ Esta persona ya fue registrada por otro líder. Puede continuar, pero quedará marcada como duplicada." (ámbar), "✕ Usted ya tiene registrada esta cédula." (rojo). Al escribir se limpia el estado.

### RF-REF-05 · Listar registros
- Alcance RN-02. Paginado de 50, orden id descendente. Respuesta: total, página, por página, filas.
- Filtros: `q` (nombre, cédula o teléfono, con escape de `% _ \`), `municipio`, `barrio`, `puesto`, `sin_mesa`, `duplicados`; solo sup.: `lider`, `estado` (activo [def.] / descartado / todos); solo admin: `coordinador` (él y sus líderes). Líder: siempre activos.
- Fila: datos + municipio, puesto (lista o texto), barrio, líder (código, nombre), estado, motivo, creado (local), `duplicado` (existe otra fila activa con la cédula). `otros` (cantidad) **solo para sup.**
- UI: título "Registros" / "Mis registros", botones "Importar desde Excel" y "+ Registrar"; búsqueda "Buscar por nombre, cédula o teléfono" (espera 350 ms); selects "Todos los municipios", "Todos los barrios", "Todos los puestos", [sup.] "Todos los líderes", [sup.] Activos/Descartados/Todos; casillas "Sin mesa" y "Duplicados". Chip "Duplicado" (tooltip sup.: "Registrada también por {n} líder(es) más"; líder: "Otro líder también registró a esta persona"), chip "Descartado", chip "Sin mesa", "C.C. {c}", "Tel. {t}", "Mesa {m}", "Líder: {código} · {nombre}" (sup.), "Registrado: {fecha}", "Motivo: …". Paginación "‹ Anterior · {desde}–{hasta} de {total} · Siguiente ›". Vacío: "No hay registros con estos filtros.". Los filtros se conservan al navegar entre vistas.

### RF-REF-06 · Editar
- Alcance (404 "Registro no encontrado."). Descartado ⇒ 400 "El registro está descartado. Restáurelo antes de editarlo.".
- Sup. puede reasignar `lider_id` a un usuario activo dentro de su alcance ⇒ si no "No puede asignar el registro a ese líder.". En la UI el selector "Líder responsable" excluye admins salvo el actual/él mismo; nota "Cambie el líder para reasignar esta persona.".
- Si cambia cédula o líder: control de duplicados con mensajes "Ya existe otro registro suyo con esa cédula." (mismo líder) o "Ese líder ya tiene registrada a esta persona." (reasignado), y confirmación de duplicado.
- `actualizado_en`, `actualizado_por`. Audita `edicion` "`referido #{id}: {campos cambiados}[, líder A→B]`" o "sin cambios". Aviso "Cambios guardados". Modal "Editar registro" con "Cancelar" / "Guardar cambios".
- La autorización de datos no se pide al editar.

### RF-REF-07 · Descartar (sup.)
- Ya descartado ⇒ "El registro ya está descartado.". Motivo opcional ≤ 200, por defecto "Descartado manualmente". Audita `descarte`. UI: modal "Descartar registro": "El registro de {nombre} dejará de contar en informes. Podrá restaurarlo después." placeholder "Ej.: número equivocado, persona no existe…". Aviso "Registro descartado".

### RF-REF-08 · Restaurar (sup.)
- Ya activo ⇒ "El registro ya está activo.". Conflicto de unicidad ⇒ 409 "El mismo líder ya tiene un registro activo con esta cédula.". Audita `restauracion`. Aviso "Registro restaurado".

### RF-REF-09 · Eliminar definitivamente (admin)
- Confirmación "Eliminar definitivamente": "Se borrará para siempre el registro de {nombre}. Esta acción no se puede deshacer." Audita `eliminacion_definitiva` "`referido #{id}, cédula {c}`". Aviso "Registro eliminado".

### RF-REF-10 · Botón Registraduría
- "Consultar puesto y mesa en la Registraduría ↗" abre `REGISTRADURIA_URL` en pestaña nueva (`noopener noreferrer`) y copia la cédula (solo dígitos) al portapapeles: aviso "Cédula copiada: péguela en la página de la Registraduría". Nota: "Abre la consulta oficial en otra pestaña. Copie allí la cédula de la persona y anote el puesto y la mesa." La app no consulta ni guarda nada de esa página.

### RF-REF-11 · Catálogos (datos de formulario)
- App, URL Registraduría, autorización requerida, puestos (id, nombre, activo, municipio, mesas), barrios, responsabilidades, municipio predeterminado, municipios usados (en referidos o puestos), líderes (sup.: usuarios no testigo de su alcance) y coordinadores (admin). Testigo ⇒ 403.
- Municipios: lista completa agrupada por departamento, ordenada alfabéticamente con colación española.

---

## 5. Duplicados (DUP)

### RF-DUP-01 · Listar cruces (sup.)
- Grupos de cédulas con > 1 registro activo. Se muestran grupos con al menos un registro en el alcance. Cada registro: datos, puesto, municipio, mesa, barrio, creado, líder (código, nombre, rol), coordinador del líder, `en_alcance`. `puede_resolver` = todos en alcance.
- UI: título "Cruces de duplicados", ayuda "Personas registradas por más de un líder. Elija con cuál líder se queda cada persona; los demás registros se descartan."; "{n} persona(s) con cruce."; vacío "✓ No hay cruces pendientes."; chip "C.C. {c}" y "{n} líderes"; "Coord. {c} · {n}" o "Sin coordinador"; botón "Asignar a este líder"; si no puede resolver: "Este cruce involucra líderes de otro coordinador. Lo resuelve el administrador.".

### RF-DUP-02 · Resolver cruce (sup.)
- Entrada: cédula, `conservar_id`. Debe existir entre los activos de esa cédula y haber ≥ 2 ⇒ si no 400 "El cruce ya no existe o el registro elegido no es válido.".
- Algún registro fuera de alcance ⇒ 403 "Este cruce involucra líderes de otro coordinador. Debe resolverlo el administrador.".
- Descarta los demás con motivo "Duplicado resuelto a favor de {código} - {nombre}" en transacción. Audita `cruce_resuelto` "`cédula {c}: {motivo}`". Confirmación "Resolver cruce": "{nombre} quedará asignada a {código} · {nombre líder}. Los otros registros se descartarán." Aviso "Cruce resuelto".

---

## 6. Informes y exportación (INF)

### RF-INF-01 · Filtros comunes
- Alcance RN-02; siempre `estado = activo`; ignora `q`. Filtros: municipio, barrio, puesto; sup.: líder; admin: coordinador. Selects: "Todos los coordinadores", "Todos los líderes", "Todos los municipios", "Todos los barrios", "Todos los puestos".

### RF-INF-02 · Resumen ("Mi resumen" para líder)
- `registros`, `personas` (cédulas distintas), `personas_duplicadas`, `sin_mesa`, `hoy` (fecha local), `ultimos_7_dias`; sup.: `equipo` {total de líderes+coordinadores activos en alcance, con registros, activos en 24 h}; `por_dia`: 30 días hasta hoy (local), con ceros.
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

- Ordenamientos y agrupaciones exactamente como `server/routes/informes.js` (p. ej. puestos agrupados por municipio + nombre de puesto sin mayúsculas; mesas ordenadas numéricamente con "Sin mesa" al final; resto por personas/registros desc). Informe "Por líder": líderes y coordinadores del alcance + admins con registros; filtros líder/coordinador aplicados a los usuarios.
- Tipo no permitido o inexistente ⇒ 404 "Informe no disponible.".
- UI: pestañas Resumen, Por municipio, Por barrio, Por puesto, Por mesa, [Por líder], [Por coordinador], [Duplicados], Sin mesa. Tabla con columna-barra (Personas o Registros), fila **Total** en municipios/barrios/puestos/coordinadores/líderes (sin total de "Personas"). Encabezado "{título} · {n} fila(s)". Vacío "No hay datos para este informe.".

### RF-INF-04 · Exportar a Excel (sup.)
- `exportar/{tipo}` un informe o `completo`: hojas Base, Por municipio, Por barrio, Por puesto, Por mesa, Por líder, [Por coordinador (admin)], Duplicados, Sin mesa.
- Título de hoja: "{título} — {APP_NOMBRE} — generado {AAAA-MM-DD HH:MM} por {código}". Archivo `referenciados-{tipo}-{AAAA-MM-DD}.xlsx`.
- Líder ⇒ 403. Audita `exportacion` "`{tipo} ({total filas} filas) {querystring}`".
- UI: "⬇ Este informe (Excel)" (no en resumen) y "⬇ Todo en Excel"; respetan los filtros.

### RF-INF-05 · Formato Excel (común a todas las exportaciones)
- Fila 1 título (negrita 14) si hay título; fila 3 encabezados (blanco negrita, fondo `#1F4E79`); datos desde la fila siguiente; panel congelado bajo encabezado; autofiltro sobre el rango; anchos por columna; columnas numéricas como número; celdas vacías omitidas; caracteres de control eliminados; nombres de hoja ≤ 31 sin `\ / ? * [ ] :`.

---

## 7. Importación desde Excel/CSV (IMP)

### RF-IMP-01 · Plantilla
- `plantilla-referidos.xlsx` con hojas: **Referidos** (encabezados: Nombre completo, Cédula, Teléfono, Departamento, Municipio, Puesto de votación, Mesa, Barrio o vereda), **Instrucciones** (6 instrucciones numeradas, texto literal en `importar.js:140-147`, con el municipio predeterminado), **Puestos** (puestos activos: Puesto de votación, Municipio, Departamento, Mesas), **Barrios** (activos). Disponible para todos los roles excepto testigo.

### RF-IMP-02 · Lectura de archivo
- Admite .xlsx (primera hoja según `workbook.xml`, cadenas compartidas, `inlineStr`, números `1.0`→`1`, notación científica entera) y CSV (UTF-8 o Latin-1, BOM, separador detectado entre `;`, tabulación y `,` según la primera línea, comillas dobles).
- `.xls` antiguo ⇒ "Ese es un Excel antiguo (.xls). Ábralo y guárdelo como \"Libro de Excel (.xlsx)\" o como CSV.". Otros errores: "Adjunte un archivo.", "El archivo está vacío.", "El archivo no es un Excel válido (.xlsx).", "El archivo de Excel está dañado.", "Formato de Excel no compatible.", "No se encontró la hoja de datos en el archivo.", "El archivo es demasiado grande." (límite descomprimido 60 MB).
- Tamaño en UI ≤ 6 MB ("El archivo pesa más de 6 MB. Divídalo en varios."); sin archivo: "Seleccione el archivo de Excel.".

### RF-IMP-03 · Mapeo de encabezados
- Encabezado = primera fila no vacía. Normalización: NFD sin tildes, minúsculas, no alfanumérico (salvo ñ) → espacio, colapsar.
- Alias: nombre {nombre, nombres, nombre completo, nombres y apellidos, nombre y apellidos}; cédula {cedula, documento, cc, c c, numero de documento, numero de cedula, identificacion}; teléfono {telefono, celular, tel, movil, numero de telefono, numero de celular}; departamento {departamento, depto}; municipio {municipio, municipio de votacion, municipio donde vota, municipio donde tiene inscrita la cedula, ciudad}; puesto {puesto, puesto de votacion, lugar de votacion}; mesa {mesa, mesa de votacion, numero de mesa}; barrio {barrio, vereda, barrio o vereda, barrio vereda, sector}.
- Obligatorias: nombre, cédula, teléfono, municipio, puesto, barrio ⇒ "Faltan columnas en el archivo: {lista}. Use la plantilla.".
- Sin filas de datos ⇒ "El archivo no tiene filas con datos debajo del encabezado."; sin datos ⇒ "El archivo no tiene datos."; > 5000 filas ⇒ "Máximo 5000 filas por archivo. Divídalo en varios.". Filas vacías se ignoran; el número de fila reportado es el de Excel.

### RF-IMP-04 · Validación por fila
- Nombre 5–120, cédula, teléfono, municipio (por nombre normalizado; con departamento si viene; si hay homónimos sin departamento, se prefiere el predeterminado; si no ⇒ `hay varios municipios llamados "{x}"; agregue la columna Departamento`; inexistente ⇒ `el municipio "{x}" no existe` / `el municipio "{x}" no existe en el departamento "{d}"`).
- Puesto 2–120: si el municipio tiene puestos activos debe coincidir (normalizado) ⇒ `el puesto "{x}" no está en la lista de puestos de {municipio}`; si no, texto libre.
- Mesa opcional ≤ 10. Barrio debe existir activo (normalizado) ⇒ `el barrio o vereda "{x}" no está en la lista de la campaña`.
- Cédula repetida en el archivo ⇒ `la cédula {c} está repetida en el archivo (fila {n})`.
- Mensaje "El campo "X" es obligatorio." se reescribe como `falta X`.
- Clasificación: **nuevos**, **duplicados** (la tiene otro líder), **ya_registrados** (la tiene el líder destino), **errores** {fila, cédula, nombre, mensaje}.

### RF-IMP-05 · Líder destino
- Líder: siempre él mismo. Sup.: `lider_id` del selector "Cargar a nombre de" (activos de su alcance; por defecto él mismo) ⇒ si no válido "No puede cargar registros a nombre de ese usuario.".

### RF-IMP-06 · Vista previa y guardado
- Vista previa (sin `guardar`): total, nuevos, duplicados, ya_registrados, errores (máx. 300) + total_errores, `a_guardar` = nuevos + (duplicados si "marcar"), muestra (8 nuevos), listas de duplicados y ya registrados (máx. 100).
- Guardar: autorización (RN-12) ⇒ "Debe confirmar que las personas del archivo autorizaron el tratamiento de sus datos."; sin filas ⇒ "No hay registros válidos para guardar."; inserta nuevos (+ duplicados si "marcar") ignorando conflictos, en transacción; `registrado_por` = usuario actual. Audita `importacion` "`{n} registros desde {archivo} a nombre de {código} ({e} con error, {d} duplicados marcados|omitidos)`".
- UI: modal "Importar referidos desde Excel", nota "Descargue la plantilla, llénela con una persona por fila y súbala aquí. Antes de guardar, la app revisa todo y le muestra los errores.", "⬇ Descargar plantilla de Excel", "Archivo (.xlsx o .csv)", radio "Si alguien ya está registrado por otro líder": "No cargarlo" (def.) / "Cargarlo marcado como duplicado", casilla "Las personas del archivo autorizaron el tratamiento de sus datos (Ley 1581 de 2012).", botón "Revisar archivo" ("Revisando el archivo…"). Resultado: KPIs "filas en el archivo", "nuevos", "ya están con otro líder", "con errores"; nota "{n} persona(s) ya estaban registradas por este mismo líder y no se repetirán."; nota de duplicados según opción; tablas "Filas con errores[ (primeras n)]: corríjalas en el Excel y vuelva a revisar" y "Muestra de lo que se va a cargar"; botón "Guardar {n} registro(s)" / "No hay registros para guardar"; al terminar "Listo: se guardaron {n} registros." y aviso "{n} registros cargados". Repetir el mismo archivo no duplica.

---

## 8. Listas (LIS) — solo admin

### RF-LIS-01 · Listar
- Todas las listas con: tipo, nombre, activo, municipio, mesas, `usos` (referidos activos que la usan como puesto o barrio), `testigos` (testigos activos que la usan como puesto o responsabilidad). Orden tipo, municipio, nombre.
- UI: ayuda "Estas listas alimentan los formularios. Un elemento en uso no se puede borrar, pero sí desactivar para que no aparezca más." Tarjetas: "Puestos de votación ({n})" (ayuda "Elija el municipio y pegue sus puestos. Luego use \"Mesas\" para indicar cuántas mesas tiene cada puesto."; selector Departamento/Municipio), "Barrios y veredas ({n})", "Responsabilidades de testigos ({n})" ("Funciones que se pueden asignar a cada testigo electoral."), "Candidatos del E-14 ({n})". Fila: nombre, chip Activo/Inactivo, municipio y "{n} mesas"/"Mesas sin definir" (puestos), "{n} registro(s)[ · {t} testigo(s)]" o "{t} testigo(s)"; acciones Mesas (puestos), Renombrar, Desactivar/Activar, Eliminar.

### RF-LIS-02 · Agregar (en bloque)
- Tipo ∈ {puesto, barrio, responsabilidad} ⇒ "Tipo de lista no válido.". Nombres uno por línea, normalizados, ≤ 100, sin repetidos ⇒ vacío: "Escriba al menos un nombre (uno por línea).".
- Puestos llevan municipio (por defecto el predeterminado) ⇒ "Municipio no válido.".
- Ignora existentes. Respuesta `creados`, `repetidos`; aviso "{n} agregado(s)[, {r} ya existían]". Audita `lista_agregada` "`{tipo}: {n} nuevos`".

### RF-LIS-03 · Editar
- Nombre (≤ 100), activo, mesas (solo puesto: vacío o 1–500 ⇒ "El número de mesas debe estar entre 1 y 500."). Nombre repetido en mismo tipo y municipio ⇒ 409 "Ya existe un elemento con ese nombre.". Inexistente ⇒ 404 "Elemento no encontrado.". Audita `lista_editada` "`{tipo} "{nombre}"[ → "{nuevo}"][ activado|desactivado]`".
- Modal mesas "Mesas de {puesto}": "Número total de mesas del puesto. Sirve para calcular la cobertura de testigos.".

### RF-LIS-04 · Eliminar
- Si algún referido o testigo (cualquier estado) la usa ⇒ 400 "Este elemento tiene registros asociados. Desactívelo en lugar de eliminarlo.". Audita `lista_eliminada`. Confirmación "¿Eliminar \"{nombre}\"?".

### RF-LIS-05 · Responsabilidades precargadas
- "Testigo de mesa", "Testigo de puesto (coordinador de puesto)", "Testigo ante comisión escrutadora", "Testigo suplente".

### RF-LIS-06 · Candidatos del E-14
- Listar: admin ve todos con `usos` (votos registrados); otros roles (incluye testigo) solo activos (id, nombre) por orden.
- Agregar en bloque (uno por línea, ≤ 100, sin repetidos) ⇒ "Escriba al menos un candidato o lista (uno por línea)."; `orden` consecutivo al final; ignora existentes; audita `candidatos_agregados` "`{n} nuevos`". Placeholder "Uno por línea, en el orden del tarjetón"; nota "Candidatos o listas que los testigos digitan al reportar cada mesa. Los votos en blanco, nulos y no marcados ya vienen incluidos.".
- Editar nombre (único ⇒ 409 "Ya existe un candidato con ese nombre."), activo, mover `arriba`/`abajo` (intercambia orden con el vecino; botones ↑ ↓ deshabilitados en extremos). Audita `candidato_editado`.
- Eliminar: con votos ⇒ 400 "Ya hay votos reportados para este candidato. Desactívelo en lugar de eliminarlo."; audita `candidato_eliminado`. Inexistente ⇒ 404 "Candidato no encontrado.".

---

## 9. Testigos electorales (TES) — admin y coordinador

### RF-TES-01 · Validación
- Puesto obligatorio, puesto válido activo o el actual ⇒ "El puesto de votación no es válido.".
- Responsabilidad obligatoria, válida activa o la actual ⇒ "La responsabilidad no es válida.".
- Correo opcional ≤ 120, formato básico ⇒ "El correo no es válido."; se guarda en minúsculas.
- Mesas (RF-TES-02). Nombre 5–120, cédula (RN-06), teléfono obligatorio, observaciones ≤ 300.
- Cédula única entre testigos ⇒ 409 "Ya existe un testigo registrado con esa cédula.".

### RF-TES-02 · Mesas
- Separadores `,` `;` espacios; elementos `n` o `a-b` (1–3 dígitos) ⇒ si no `Mesas: "{x}" no es válido. Use números separados por coma, por ejemplo 1, 2, 5-7.`; `a ≥ 1`, `b ≥ a`, `b − a ≤ 60` ⇒ `Mesas: el rango "{x}" no es válido.`; total ≤ 60 ⇒ "Demasiadas mesas para un solo testigo."; si el puesto tiene mesas definidas, ninguna mayor ⇒ "Este puesto tiene {n} mesas. Revise los números de mesa.". Se guarda ordenado y sin repetidos como `"1, 2, 5"`; vacío ⇒ nulo.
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
- Testigo retirado ⇒ 400 "El testigo está retirado. Reactívelo primero.".
- Sin usuario: crea usuario rol testigo con siguiente `T-###` (usuario = código), nombre y teléfono del testigo, clave temporal; enlaza. Audita `acceso_testigo_creado` "`{código} para testigo #{id}`".
- Con usuario: nueva clave temporal, `cambiar_clave`, activo, desbloqueo, sincroniza nombre y teléfono, cierra sesiones. Audita `clave_restablecida` "`testigo {usuario}`".
- Confirmaciones "Dar acceso a la app": "Se creará un usuario para que {nombre} reporte el E-14 de sus mesas desde el celular." / "Restablecer acceso": "Se generará una contraseña temporal nueva para {nombre} y se cerrarán sus sesiones." Botón "Continuar". Modal "Acceso del testigo".

### RF-TES-07 · Eliminar (admin)
- Con reportes ⇒ 400 "Este testigo ya envió reportes del E-14. Retírelo en lugar de eliminarlo.". Borra el testigo; su usuario queda inactivo y sin sesiones. Audita `testigo_eliminado` "`testigo #{id}, cédula {c}`". Confirmación "Se borrará definitivamente a {nombre}.". Aviso "Testigo eliminado".

### RF-TES-08 · Cobertura de mesas
- Por cada puesto activo (orden municipio, nombre), con **todos** los testigos activos: municipio, puesto, mesas, testigos, mesas cubiertas, mesas sin testigo, cobertura % (redondeada), lista sin testigo ("—" si ninguna; "Defina el número de mesas del puesto" si no hay mesas), mesas repetidas (con > 1 testigo). Sin mesas definidas: cubiertas = mesas distintas asignadas.
- UI: KPIs "Testigos activos", "Mesas definidas", "Mesas con testigo", "Cobertura" (ámbar si < 100 %); tabla Puesto/Mesas/Testigos/Cobertura/Mesas sin testigo/Mesas repetidas; vacío "No hay puestos de votación cargados."; nota "Para calcular la cobertura, el administrador define cuántas mesas tiene cada puesto en Listas → Puestos de votación → Mesas.".

### RF-TES-09 · Exportar testigos
- Libro con hojas "Testigos" (columnas: Nombre completo, Cédula, Teléfono, Correo, Municipio, Puesto de votación, Mesa(s), Responsabilidad, Observaciones, Registrado por, Estado Activo/Retirado; respeta el alcance) y "Cobertura de mesas" (Municipio, Puesto de votación, Mesas del puesto, Testigos, Mesas cubiertas, Mesas sin testigo, Cobertura %, Mesas sin testigo (números), Mesas con más de un testigo). Títulos "Testigos electorales — {APP} — generado {fecha} por {código}" y "Cobertura de mesas — …". Archivo `testigos-{AAAA-MM-DD}.xlsx`. Audita `exportacion` "`testigos ({n} filas)`".

---

## 10. Día de la elección (DIA)

### RF-DIA-01 · Contexto del testigo
- El usuario testigo debe tener un testigo **activo** enlazado ⇒ si no 403 "Su usuario de testigo no está activo. Comuníquese con la coordinación.".
- Mesas permitidas: las asignadas; si no tiene, 1..mesas del puesto; si el puesto no tiene mesas, sin límite (entrada libre "Mesa a reportar" / "Número de mesa", botón "Reportar esta mesa", máx. 500).

### RF-DIA-02 · Mis mesas
- Datos: testigo (nombre, puesto, municipio, responsabilidad, mesas asignadas), mesas permitidas, reportes propios (id, mesa, urna, hora local, cliente_id), candidatos activos.
- UI: tarjeta con puesto, municipio y responsabilidad; botón por mesa "Mesa {n}": "Sin reportar" / "Enviada HH:MM" (verde) / "Pendiente de envío" (ámbar). Avisos: "{n} reporte(s) guardado(s) en este celular esperando señal. Se enviarán solos; no cierre la app." + "Reintentar ahora"; sin candidatos "La coordinación aún no ha cargado los candidatos del E-14. Podrá reportar cuando estén listos."; ayuda "Cuando el jurado termine el conteo y firme el formulario E-14, tome la foto y digite los votos de cada mesa.". Sin señal muestra la última información descargada con aviso "Sin señal: está viendo la última información descargada.".

### RF-DIA-03 · Detalle de mi mesa
- Reporte propio de (testigo, puesto, mesa) sin foto ni ids internos, con hora local y votos por candidato; o `null`.

### RF-DIA-04 · Enviar reporte E-14
- Mesa entera; si hay permitidas debe estar ⇒ "La mesa {n} no está asignada a usted."; sin límite y > 500 ⇒ "Número de mesa no válido.".
- `cliente_id` válido `^[a-z0-9-]{8,64}$` (insensible a mayúsculas). Si existe reporte previo con el mismo `cliente_id` ⇒ OK `repetido: true` sin cambios (idempotencia).
- Sin candidatos activos ⇒ "La coordinación aún no ha cargado los candidatos del E-14.".
- Votos de **cada** candidato activo, `votos_urna`, `blanco`, `nulos`, `no_marcados` obligatorios (enteros 0–5000) ⇒ "Escriba {campo}." / "{Campo}: número no válido."; `sufragantes` opcional (mismo rango). Nombres de campo: "los votos de {candidato}", "el total de sufragantes (E-11)", "el total de votos en la urna", "los votos en blanco", "los votos nulos", "los votos no marcados".
- Observaciones ≤ 500. Primera vez exige foto ⇒ "Tome la foto del formulario E-14."; foto ≤ 4,5 MB.
- Inserta o reemplaza (único por testigo+puesto+mesa), reemplaza los votos, actualiza `actualizado_en` (precisión de milisegundos), borra la foto anterior si se cambió (y la nueva si falla la transacción). Audita `e14_reportado` / `e14_corregido` "`{puesto} mesa {n}`".
- Respuesta `alertas` (RF-DIA-06 a y b).
- UI: encabezado "Mesa {n}" con "‹ Volver"; pasos "1. Foto del formulario E-14" (cámara trasera `capture="environment"`, reducción 1800 px JPEG 0,8; "Aún no ha tomado la foto"; botón "Tomar foto del E-14"/"Tomar otra foto"; "Que se vea completo, derecho y legible, con las firmas. Solo el formulario E-14: no fotografíe tarjetones.") y "2. Votos según el E-14" (Total sufragantes (formulario E-11) opcional, Total votos en la urna, un campo por candidato, Votos en blanco, Votos nulos, Votos no marcados, Observaciones con placeholder "Reclamaciones, novedades en la mesa…"). Indicador de cuadre en vivo: "Suma de votos: {s}" / "✓ La suma ({s}) coincide con los votos en la urna." / "✕ La suma ({s}) no coincide con los votos en la urna ({u}). Revise antes de enviar.". Validación previa en cliente: foto ("Tome la foto del formulario E-14.") y "Escriba {campo} (si no hubo, escriba 0).". Botón "Enviar reporte" / "Enviar corrección"; aviso de ya enviada "Esta mesa ya fue enviada a las HH:MM. Si corrige algo, se reemplaza el reporte anterior."; foto previa: "Ya hay una foto enviada. Tome otra solo si necesita reemplazarla.". Éxito: "✓ Mesa {n} enviada" o "Mesa {n} enviada. Atención: {alertas}" y vuelve a Mis mesas.

### RF-DIA-05 · Cola offline (cliente)
- Si el envío falla por red: se guarda en IndexedDB (BD `referenciados`, almacén `pendientes`, clave `cliente_id`, con `usuario` y `guardado_en`; si IndexedDB no está disponible, en memoria) y se avisa "Sin señal: el reporte quedó guardado en este celular y se enviará solo cuando vuelva la conexión."; si tampoco carga Mis mesas: "Sin señal. Sus reportes guardados se enviarán cuando vuelva la conexión." + "Volver a mis mesas".
- Sincroniza al evento `online`, cada 20 s y al iniciar sesión como testigo; solo los del usuario actual; sin concurrencia; se detiene ante falta de red o 401; ante otro error descarta y avisa "No se pudo enviar la mesa {n}: {error} Vuelva a llenar ese reporte."; al terminar "{n} reporte(s) pendiente(s) enviado(s)" y refresca Mis mesas.
- Al abrir una mesa con reporte en cola, se precarga desde la cola ("Este reporte está guardado en el celular esperando señal.").
- **MEJORA-02**: *service worker* que cachea el *shell* para abrir la app sin señal.

### RF-DIA-06 · Alertas
- (a) "La suma de votos ({s}) no coincide con los votos en la urna ({u})." — suma = candidatos + blanco + nulos + no marcados.
- (b) "Hay más votos en la urna ({u}) que sufragantes ({s})." — solo si hay sufragantes.
- (c) Varios reportes de la misma (puesto, mesa) con cifras distintas (urna, blanco, nulos, no marcados y votos por candidato) ⇒ en todos "Otro testigo reportó cifras distintas para esta misma mesa.".

### RF-DIA-07 · Tablero Día E (sup.)
- Alcance RN-04. Reportes con puesto, municipio, mesa, sufragantes, urna, blanco, nulos, no marcados, observaciones, hora local, testigo y teléfono, votos, alertas, `principal`, total candidatos. Orden hora desc. Máx. 400 en la respuesta.
- **Principal**: el más reciente por (puesto, mesa). Consolidado = suma de principales por candidato (incluye inactivos con votos), blanco, nulos, no marcados, urna; porcentaje sobre (candidatos + blanco) con 1 decimal; orden por votos desc.
- **Avance por puesto**: admin todos los puestos activos; coordinador los puestos donde tiene testigos. Por puesto: mesas, reportadas (mesas distintas con principal), pendientes ("—" o "Defina las mesas del puesto"). `mesas_total` = suma de mesas definidas; `mesas_reportadas` = número de principales; `candidatos` activos; `alertas` = reportes con alertas.
- UI: título "Día de la elección", botones "Actualizar" y "⬇ Excel"; ayuda "Reportes del E-14 enviados por los testigos desde las mesas. Se actualiza solo cada 30 segundos."; KPIs "Mesas reportadas[ (p %)]" (`x / y`), "Votos en la urna", "Votos en blanco", "Reportes con alerta"; tarjeta "Conteo consolidado" con nota "Suma de los E-14 reportados. Es un conteo de la campaña, no un resultado oficial.", barras por candidato "{votos} · {p} %", "Nulos: …", "No marcados: …", vacío "Aún no hay reportes."; tabla "Avance por puesto"; lista "Reportes recibidos ({n})" con "{puesto} · Mesa {n}", chips "Cuadra"/"Revisar"/"Reemplazado", testigo, "Hora HH:MM", "Urna {n}", alertas en rojo y botón "Ver E-14"; vacío "Todavía no han llegado reportes.". Sin candidatos: "Cargue los candidatos del E-14 en Listas para que los testigos puedan reportar." (admin) o "El administrador aún no ha cargado los candidatos del E-14.". **Refresco automático cada 30 s** mientras la vista está abierta (se detiene al salir).

### RF-DIA-08 · Detalle y foto del reporte (sup.)
- Detalle con votos por nombre de candidato y alertas; foto con alcance ("Reporte no encontrado."). Modal "{puesto} · Mesa {n}" con municipio, "Testigo: {n}", "Tel. {t}", hora, alertas, foto (enlace a tamaño completo, "Toque la foto para verla en tamaño completo."), tabla Sufragantes (E-11), Votos en la urna, candidatos, En blanco, Nulos, No marcados ("—" si nulo), observaciones.

### RF-DIA-09 · Exportar Día E (sup.)
- Hojas: **Consolidado** ("Consolidado E-14 — {r} de {t|?} mesas — {fecha}": Candidato o lista, Votos, % de votos válidos + filas Votos en blanco, Votos nulos, No marcados, Total votos en la urna); **Mesas** ("Reportes por mesa — {fecha}": Municipio, Puesto, Mesa, Testigo, Teléfono, Hora, Sufragantes E-11, Votos en la urna, una columna por candidato, Blanco, Nulos, No marcados, Cuenta en consolidado "Sí"/"No (hay un reporte más reciente)", Alertas, Observaciones); **Avance por puesto** (Municipio, Puesto, Mesas, Reportadas, Mesas pendientes). Archivo `dia-e-{AAAA-MM-DD}.xlsx`. Audita `exportacion` "`día E ({n} reportes)`".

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
| RF-SIS-01 | Endpoint de salud público (`/up` de Laravel y alias `/salud` que responde `ok`). |
| RF-SIS-02 | Nombre de la app (`APP_NOMBRE`) público para el título del login y del documento. |
| RF-SIS-03 | `robots.txt` `Disallow: /`, meta y cabecera `noindex, nofollow`. |
| RF-SIS-04 | Manifest PWA: nombre "Referenciados" (o APP_NOMBRE), `display: standalone`, `start_url: /`, `background_color #f4f6f9`, `theme_color #16324f`, icono SVG (cuadro `#16324f` redondeado con check `#f2b544`). |
| RF-SIS-05 | Respaldos automáticos cada `RESPALDO_CADA_HORAS` (24) conservando `RESPALDOS_CONSERVAR` (30), incluyendo fotos; respaldo manual por comando. **MEJORA-05**: copia fuera del servidor (Spaces). |
| RF-SIS-06 | Al cambiar de pantalla se cierran los modales abiertos y se detienen temporizadores (Día E). |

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
| RNF-08 | **Calidad**: cobertura ≥ 80 % en servicios; las 105 verificaciones de paridad en verde; PHPStan nivel 6+; sin errores de TypeScript. |
| RNF-09 | **Idioma**: es-CO; números con separador de miles colombiano (`toLocaleString('es-CO')`). |
| RNF-10 | **Impresión**: al imprimir se ocultan barra, acciones, filtros, pestañas y avisos; fondo blanco. |
