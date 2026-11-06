# 10 · Migración de datos del sistema anterior (condicional)

Aplica **solo** si hay una campaña funcionando con la versión Node/SQLite (el "legado") y sus datos deben pasar a Laravel/PostgreSQL. Para campañas nuevas, omitir. Este es el único documento (junto con el aviso de doc 01) donde el esquema anterior importa: aquí viven las equivalencias SQLite ⇄ PostgreSQL.

## 1. Estrategia

1. Montar la app Laravel en un servidor nuevo (doc 09) **sin** abrirla a usuarios: `php artisan migrate --seed` (municipios y responsabilidades) y **sin** `campana:instalar` (el administrador viene del legado).
2. Ensayo (días antes): copiar un respaldo del legado y correr `php artisan legado:importar … --simular`. Revisa todo, imprime el informe y deshace; no copia fotos. Corregir en el legado lo que el informe pida y repetir.
3. Ventana de corte anunciada (idealmente de noche, nunca cerca del Día E).
4. En el legado: `docker compose exec app node scripts/respaldo.js` y detener la app (`docker compose stop app`) para congelar escrituras.
5. Copiar al servidor nuevo el respaldo (`datos/respaldos/referenciados-AAAAMMDD-HHMM.db`, consistente) y `datos/archivos/` (fotos).
6. Ejecutar `php artisan legado:importar /ruta/referenciados-….db /ruta/archivos`. Con la base del ensayo F17 (16.567 registros, 80 fotos) tarda unos 2 s.
7. Verificar (§5). Si todo cuadra, `php artisan campana:soporte`, respaldo inmediato (`backup:run`) y cambiar el DNS al nuevo servidor. Mantener el legado detenido (no borrado) 30 días como plan de retorno.

La copia del legado se abre en solo lectura, pero la base del legado usa WAL: SQLite crea `-shm` y `-wal` vacíos junto a ella (no cambian los datos), así que la copia debe quedar en una carpeta en la que el usuario `forge` pueda escribir. Una simulación o una importación fallida no deja datos ni fotos, pero sí deja las secuencias de IDs avanzadas (PostgreSQL no las revierte): solo produce saltos en los IDs y la importación real las vuelve a ajustar.

## 2. Comando `legado:importar` (RF-SIS-09, implementado en F17)

- `php artisan legado:importar {base} {archivos} {--simular}` (`app/Console/Commands/LegadoImportar.php` → `app/Actions/Migracion/ImportarLegado.php`).
- Lee SQLite con `pdo_sqlite` en **solo lectura**. Antes de tocar nada revisa: que sea una base SQLite, `PRAGMA user_version = 4` (ELECTUM DATA 2.0.0; si es menor, actualizar antes el legado: sus migraciones corren al arrancar), que estén todas las tablas, `PRAGMA quick_check` y `PRAGMA foreign_key_check`.
- Exige una instalación **sin datos de campaña** (usuarios, listas, referidos, testigos, candidatos, reportes, consultas y auditoría vacíos). Los municipios y las responsabilidades sembrados sí se esperan.
- Trabaja en **una transacción** PostgreSQL; ante cualquier error, revierte todo. Las fotos se copian al final, antes de confirmar.
- **Municipios por departamento y nombre** (sin tildes ni mayúsculas), no por ID: si un municipio que se usa no existe aquí, se detiene; los que nadie usa se informan y se ignoran.
- Conserva los **IDs** de usuarios, referidos, testigos, candidatos, reportes, consultas, respuestas y auditoría. Los puestos y barrios conservan el ID de su fila en `listas` (son subconjuntos disjuntos, no chocan); las responsabilidades se emparejan por nombre con las sembradas y las demás se agregan.
- Ajusta las secuencias al final: `setval(pg_get_serial_sequence(t, 'id'), max(id))` (o 1 si la tabla queda vacía) y corre `ANALYZE` de las tablas importadas.
- Al terminar imprime: conteos por tabla (legado frente a aquí), cifras del resumen sobre los registros activos (registros, personas, duplicadas, sin mesa), fotos copiadas y avisos. **Si las cifras no coinciden, se detiene y no guarda nada.** Audita `migracion_legado` con los conteos.

Orden y conversión:

| # | Tabla legado | Tabla nueva | Conversión |
|---|---|---|---|
| 1 | `municipios` | `municipios` | No se copian: se emparejan por departamento y nombre con los sembrados. |
| 2 | `listas` | `puestos`, `barrios`, `responsabilidades` | Se reparte por `listas.tipo`: `puesto` → `puestos` (con `municipio_id` y `mesas`), `barrio` → `barrios` (todos en el municipio predeterminado: el sistema anterior no tenía barrios por municipio), `responsabilidad` → `responsabilidades`. `activo` 0/1 → boolean. Puestos y barrios conservan el ID de `listas`; las responsabilidades toman el ID de la sembrada con el mismo nombre (o uno nuevo). El comando guarda la equivalencia `id de listas → id que queda` por tipo y la usa en los pasos siguientes para `puesto_id`, `barrio_id` y `responsabilidad_id`. Como los nombres nuevos son únicos sin distinguir mayúsculas, si en un mismo municipio dos puestos (o dos barrios, o dos responsabilidades) solo difieren en mayúsculas, se avisa y se conserva el primero; los referidos y testigos del descartado pasan al conservado. |
| 3 | `usuarios` | `usuarios` | `clave_hash` → `password` (se conserva `scrypt$…`, ver §3); la foto `lideres/x` pasa a `fotos/lideres/x`; `codigo` y `usuario` repetidos sin distinguir mayúsculas (también con tildes) detienen la importación; booleanos; fechas TEXT UTC → `timestamptz` (`'2026-05-01 14:03:22'` + `+00`). **Se descartan `intentos_fallidos` y `bloqueado_hasta`**: la tabla nueva no tiene columnas de bloqueo (lo lleva el limitador de Laravel; todas las cuentas arrancan desbloqueadas). Insertar primero sin `coordinador_id` y actualizarlo después (autorreferencia). |
| 4 | `referidos` | `referidos` | Booleanos y fechas. |
| 5 | `auditoria` | `auditoria` | Fechas. Agregar al final un evento `migracion_legado` con conteos. |
| 6 | `testigos` | `testigos` | Booleanos y fechas. `mesas` pasa de texto (`"1, 2, 5"`) a `jsonb` (`[1,2,5]`): se separa por comas, se convierte cada elemento a entero y se guarda ordenado y sin repetidos; texto vacío o nulo ⇒ `NULL`. Un elemento que no sea número se reporta y detiene la importación. |
| 7 | `candidatos` | `candidatos` | Booleanos. |
| 8 | `reportes_mesa` | `reportes_mesa` | Fechas con milisegundos (`'2026-…:22.123'`). |
| 9 | `reporte_votos` | `reporte_votos` | Directo. |
| 10 | `consultas` (2.0.0) | `consultas`, `consulta_preguntas`, `consulta_opciones` | Cada consulta queda con las 5 preguntas que tenía (con `clave`): `candidatos` y `problemas` de texto JSON pasan a opciones, `candidato_propio` a la opción de la campaña y la intención a la pregunta principal; fechas. |
| 11 | `consulta_asignaciones` (2.0.0) | `consulta_asignaciones` | `barrio_id` por la equivalencia del paso 2. |
| 12 | `consulta_respuestas` (2.0.0) | `consulta_respuestas`, `consulta_respuesta_valores` | `barrio_id` por la equivalencia del paso 2; `anulada` 0/1 → boolean; `capturada_en` y `recibida_en` a `timestamptz`. Las 5 respuestas pasan a valores (una opción que no esté en su lista se agrega para no perderla) y se calcula la `firma`. |
| — | `sesiones` | — | **No se migran**: todos vuelven a ingresar. |

### Equivalencias SQLite ⇄ PostgreSQL

| Sistema anterior (SQLite) | Laravel (PostgreSQL) |
|---|---|
| `usuarios.clave_hash` | `usuarios.password` |
| `COLLATE NOCASE` en `codigo`, `usuario` | índices únicos `lower()` + consultas `whereRaw('lower(usuario) = lower(?)')` |
| `sesiones(token_hash, usuario_id, creada_en, ultima_actividad, ip, agente)` | `sessions` + `login_en` en el payload de sesión |
| `usuarios.intentos_fallidos`, `bloqueado_hasta` | no existen: `RateLimiter` de Laravel |
| `listas` con `tipo` | tablas `puestos`, `barrios`, `responsabilidades` |
| `usuarios.rol = 'encuestador'` (esquema 4) | `usuarios.rol = 'encuestador'` |
| `testigos.mesas` texto `"1, 2, 5"` | `testigos.mesas` `jsonb` `[1,2,5]` |
| `INTEGER 0/1` | `boolean` |
| `TEXT datetime('now')` UTC | `timestamptz` UTC |
| `strftime('%Y-%m-%d %H:%M:%f','now')` | `timestamptz(3)` |
| `INSERT OR IGNORE` | `insertOrIgnore()` / `ON CONFLICT DO NOTHING` |
| `PRAGMA user_version` (migraciones manuales) | migraciones Laravel |
| `datos/archivos/{lideres,e14}` | `storage/app/private/{lideres,e14}` |
| `VACUUM INTO` respaldo | `spatie/laravel-backup` (`pg_dump`) + archivos |

Diferencias de SQL al reescribir consultas: `SUM(condición)` de SQLite → `COUNT(*) FILTER (WHERE …)` o `SUM(CASE WHEN … THEN 1 ELSE 0 END)`; `GROUP_CONCAT` → `STRING_AGG`; `ORDER BY … COLLATE NOCASE` → `ORDER BY lower(x)`; `CAST('12A' AS INTEGER)` falla en PostgreSQL (usar `NULLIF(regexp_replace(x, '\D', '', 'g'), '')::int`); `LIKE` distingue mayúsculas en PostgreSQL (usar `ILIKE`; el sistema anterior era insensible en ASCII); `GROUP BY` exige todas las columnas no agregadas.

Fotos: copiar `archivos/lideres/*` y `archivos/e14/*` a `storage/app/private/lideres` y `.../e14` con los **mismos nombres** (las rutas guardadas en `usuarios.foto` y `reportes_mesa.foto` ya son `lideres/<hex>.<ext>` y `e14/<hex>.<ext>`). Permisos `0600`, dueño `forge`. El comando verifica que cada ruta referenciada exista y reporta las faltantes.

### Lo que el sistema anterior permitía y aquí no (implementado en F17)

Todo queda en el informe del comando; nada se pierde en silencio y todo corre en una sola transacción.

1. **Listas y candidatos que solo difieren en mayúsculas.** El original los distingue (su API acepta "Centro" y "CENTRO"); aquí son únicos con `lower()`. Se comparan con `mb_strtolower` (el NOCASE de SQLite solo cubre ASCII; las tildes distintas siguen siendo nombres distintos, igual que en los índices de aquí). Queda el de menor ID y se reapunta todo lo que usaba el otro:
   - referidos, testigos y fichas (`usuarios.puesto_id`, `usuarios.barrio_id`);
   - `reportes_mesa.puesto_id`: si el mismo testigo reportó la misma mesa en los dos puestos, queda el reporte más reciente y el otro (con sus votos) va al informe;
   - `consulta_asignaciones`: si chocan, se **suman** las metas (tope 5.000);
   - `consulta_respuestas.barrio_id`;
   - el puesto que queda toma el mayor número de mesas y queda activo si alguno lo estaba;
   - candidatos: se **suman** sus `reporte_votos`.
   - **Efecto en el Día E:** dos puestos unidos eran el mismo puesto físico, así que su mesa 1 es una sola mesa. En el ensayo F17 (§6) eso bajó el tablero de 165 a 155 mesas y de 36 a 33 reportadas frente al sistema anterior, que los contaba por separado. Es lo correcto, pero hay que contarlo al socio.
2. **Textos libres** más largos que el máximo de aquí: se recortan con aviso. Los caracteres NUL (`\u0000`), que PostgreSQL rechaza, se quitan con aviso. `auditoria.ip` se corta a 45.
3. **Datos que identifican a alguien** (código, usuario, cédula, teléfono, `cliente_id` de las respuestas) más largos que el máximo: **se detiene** (recortarlos podría juntar dos personas). Se corrige en el legado y se vuelve a respaldar.
4. **Mesas vacías** (`''` o espacios) pasan a NULL (check `referidos_mesa_no_vacia`).
5. **Respuestas anuladas sin motivo** quedan con "Anulada en el sistema anterior (sin motivo registrado)" (check `consulta_respuestas_anulada_check`).
6. **Mesas de testigo** que no se entienden (`"1, dos"`): se detiene. Rangos como `"1-3"` se aceptan.
7. **Fechas** que no tengan la forma `AAAA-MM-DD HH:MM:SS[.fff]` (UTC): se detiene. Las columnas sin fracción la cortan (como la app) en vez de redondearla.
8. **Fotos:** la ruta debe ser exactamente `lideres|e14/<32 hex>.jpg|png|webp`; cualquier otra (p. ej. con `..`) detiene la importación. Se copian solo las que usa la base, comprobando que el archivo empiece como JPG, PNG o WebP. Una foto de ficha que falta o no es imagen deja la ficha sin foto; una del E-14 que falta conserva la ruta (el reporte la exige) y va al informe. Se escriben con permisos `0600`. Las de esta versión se entregan con su tipo (`image/png`, `image/webp`).

## 3. Contraseñas (scrypt → Argon2id)

El legado guarda `scrypt$<sal base64 16 bytes>$<clave derivada base64 64 bytes>` con N = 16384, r = 8, p = 1.

**Decisión (2026-10-18): opción A, implementada en F17 (RF-SIS-10).**
- `App\Auth\UsuariosActivosProvider` extiende `EloquentUserProvider` (`validateCredentials()`): si el hash empieza por `scrypt$`, lo verifica `App\Support\ClaveHeredada` con `hash_equals`; si no, Laravel como siempre. Los parámetros son fijos (no se leen del hash) y un hash mal formado nunca entra.
- `rehash_on_login` de Laravel guarda la clave con Argon2id en ese mismo ingreso: el formato anterior se usa **una sola vez** por cuenta.
- `App\Support\Scrypt` es una implementación en PHP (sin extensiones), comprobada con los vectores de la RFC 7914 y con hashes hechos por el legado (`crypto.scrypt`). En PHP tarda ≈ 2 s por ingreso sin JIT y ≈ 0,5 s con `opcache.jit` (doc 09); solo el primer ingreso de cada cuenta.
- Ensayo F17: las cuentas del socio (admin, coordinador, líder, testigo y encuestador) entraron por HTTP con su clave de siempre; una clave errada y una cuenta desactivada no entraron.
- Cuentas pendientes: `SELECT codigo FROM usuarios WHERE password LIKE 'scrypt$%'`. Tras 60 días (o al cerrar la campaña), restablecer la clave de esas cuentas (RF-USU-06) y retirar el verificador.

**Opción B (descartada):** claves temporales para todos al importar; exigía redistribuir accesos.

## 4. Configuración

- Copiar del `.env` del sistema anterior: `APP_NOMBRE` → `APP_NAME`, `MUNICIPIO_PREDETERMINADO`, `AUTORIZACION_DATOS`, `SESION_DIAS_MAXIMO`, `SESION_HORAS_INACTIVIDAD` → `SESSION_LIFETIME` (en minutos: horas × 60), `RESPALDO*`, `REGISTRADURIA_URL`.
- `DESFASE_HORAS` se reemplaza por `ZONA_HORARIA_LOCAL=America/Bogota`.

## 5. Verificación posterior

El comando ya verifica y muestra los conteos por tabla y las cifras del resumen (y no guarda nada si las cifras no cuadran). Además:

- [ ] Informes por barrio, puesto, líder y coordinador con las mismas cifras (salvo las uniones del informe).
- [ ] Muestra de 20 referidos al azar con todos sus campos iguales.
- [ ] Fotos de 5 fichas y 5 E-14 visibles con los permisos correctos.
- [ ] Ingreso de un usuario de cada rol con su contraseña anterior.
- [ ] Cruces de duplicados: mismo número de grupos.
- [ ] Auditoría: el último evento del legado presente y el evento `migracion_legado` registrado.
- [ ] Respaldo inmediato del sistema nuevo a Spaces.

## 6. Ensayo F17 con datos del sistema del socio (2026-10-18)

No había copia de una base real, así que se generaron con el **propio sistema anterior** (su servidor y su API, sin tocar su código):

1. **Base A:** la prueba de punta a punta del sistema anterior (`npm test`, 148 verificaciones), que recorre todas sus funciones y deja su base (10 usuarios, 10 referidos, cruces, carga desde Excel, fichas con foto, testigos, E-14 con corrección, 73 barrios oficiales, consulta con 42 respuestas y anulaciones).
2. **Base B:** sobre la A, una campaña grande cargada por su API como lo haría la campaña: 121 barrios y 15 puestos (con "CENTRO", "centro", "El bosque" y "COLISEO MUNICIPAL"), 4 coordinadores, 60 líderes por carga masiva, 16.557 registros por carga de CSV con 861 cruces, 150 descartes, 40 testigos y 75 E-14 con foto, el candidato "CANDIDATO AZUL" junto a "Candidato Azul", y una consulta con 20 encuestadores y 1.000 respuestas. Respaldo con su `scripts/respaldo.js`.

Resultados:
- Base A: importación sin avisos, conteos y cifras idénticos, y **20 de 21 informes idénticos** al sistema anterior (resumen, municipios, barrios, puestos, mesas, coordinadores, duplicados, sin mesa, Día E y todos los resultados de la consulta). En "Líderes" solo cambian la etiqueta del rol y el último acceso de las cuentas con las que se probó el ingreso.
- Base B: 2,2 s y 89 MB. Cifras del resumen idénticas. Las diferencias en barrios, Día E y consulta por barrio son exactamente las uniones informadas; "Sin mesa" es idéntico aplicando las uniones; Duplicados trae las mismas 841 cédulas (el empate se ordena por cédula numérica, RF-INF-03).
- El ensayo destapó un problema de rendimiento de la app (no de la migración): con los 1.105 municipios reales, los filtros de Informes y Registros tardaban 1,4 s con 16.500 registros y 9,6 s con 100.000. Corregido en F17 (ver doc 12 §6).
