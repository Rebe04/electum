# 10 · Migración de datos del sistema anterior (condicional)

Aplica **solo** si hay una campaña funcionando con la versión Node/SQLite (el "legado") y sus datos deben pasar a Laravel/PostgreSQL. Para campañas nuevas, omitir. Este es el único documento (junto con el aviso de doc 01) donde el esquema anterior importa: aquí viven las equivalencias SQLite ⇄ PostgreSQL.

## 1. Estrategia

1. Montar la app Laravel en un servidor nuevo (doc 09) **sin** abrirla a usuarios.
2. Ventana de corte anunciada (idealmente de noche, nunca cerca del Día E).
3. En el legado: `docker compose exec app node scripts/respaldo.js` y detener la app (`docker compose stop app`) para congelar escrituras.
4. Copiar al servidor nuevo: `datos/referenciados.db` (el respaldo consistente) y `datos/archivos/` (fotos).
5. Ejecutar `php artisan legado:importar /ruta/referenciados.db /ruta/archivos`.
6. Verificar (§5). Si todo cuadra, cambiar el DNS al nuevo servidor. Mantener el legado detenido (no borrado) 30 días como plan de retorno.

## 2. Comando `legado:importar`

- Lee SQLite con PDO (`pdo_sqlite`, disponible en PHP de Forge) en modo solo lectura.
- Verifica `PRAGMA user_version = 4` (ELECTUM DATA 2.0.0); si es menor, pedir antes actualizar el legado (sus migraciones corren al arrancar).
- Trabaja en **una transacción** PostgreSQL; ante cualquier error, revierte todo.
- Requiere base vacía (`migrate:fresh` **sin** `--seed`, porque los municipios se copian con sus IDs).
- Conserva los **IDs** originales y luego ajusta secuencias: `SELECT setval(pg_get_serial_sequence('<tabla>','id'), COALESCE(MAX(id),1)) FROM <tabla>;`.

Orden y conversión:

| # | Tabla legado | Tabla nueva | Conversión |
|---|---|---|---|
| 1 | `municipios` | `municipios` | Copia directa (mismos IDs). |
| 2 | `listas` | `puestos`, `barrios`, `responsabilidades` | Se reparte por `listas.tipo`: `puesto` → `puestos` (con `municipio_id` y `mesas`), `barrio` → `barrios`, `responsabilidad` → `responsabilidades`. `activo` 0/1 → boolean. **Los IDs cambian de tabla**: el comando guarda una equivalencia `id de listas → id nuevo` por tipo y la usa en los pasos 3, 4, 6 y 8 para reescribir `puesto_id`, `barrio_id` y `responsabilidad_id`. Como los nombres nuevos son únicos sin distinguir mayúsculas, si en un mismo municipio dos puestos (o dos barrios, o dos responsabilidades) solo difieren en mayúsculas, se avisa y se conserva el primero; los referidos y testigos del descartado pasan al conservado. |
| 3 | `usuarios` | `usuarios` | `clave_hash` → `password` (se conserva `scrypt$…`, ver §3); booleanos; fechas TEXT UTC → `timestamptz` (`'2026-05-01 14:03:22'` + `+00`). **Se descartan `intentos_fallidos` y `bloqueado_hasta`**: la tabla nueva no tiene columnas de bloqueo (lo lleva el limitador de Laravel; todas las cuentas arrancan desbloqueadas). Insertar primero sin `coordinador_id` y actualizarlo después (autorreferencia). |
| 4 | `referidos` | `referidos` | Booleanos y fechas. |
| 5 | `auditoria` | `auditoria` | Fechas. Agregar al final un evento `migracion_legado` con conteos. |
| 6 | `testigos` | `testigos` | Booleanos y fechas. `mesas` pasa de texto (`"1, 2, 5"`) a `jsonb` (`[1,2,5]`): se separa por comas, se convierte cada elemento a entero y se guarda ordenado y sin repetidos; texto vacío o nulo ⇒ `NULL`. Un elemento que no sea número se reporta y detiene la importación. |
| 7 | `candidatos` | `candidatos` | Booleanos. |
| 8 | `reportes_mesa` | `reportes_mesa` | Fechas con milisegundos (`'2026-…:22.123'`). |
| 9 | `reporte_votos` | `reporte_votos` | Directo. |
| 10 | `consultas` (2.0.0) | `consultas` | `candidatos` y `problemas` de texto JSON a `jsonb`; fechas. |
| 11 | `consulta_asignaciones` (2.0.0) | `consulta_asignaciones` | `barrio_id` por la equivalencia del paso 2. |
| 12 | `consulta_respuestas` (2.0.0) | `consulta_respuestas` | `barrio_id` por la equivalencia del paso 2; `anulada` 0/1 → boolean; `capturada_en` y `recibida_en` a `timestamptz`. |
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

### Casos que la comparación F20 encontró (2026-10-18)

La comparación detallada con el sistema base (doc 12) encontró estos casos que el importador debe resolver; sin ellos la importación fallaría o perdería votos y metas. Corre en una sola transacción, así que nunca hay pérdida silenciosa.

1. **Candidatos que solo difieren en mayúsculas o tildes.** En el original `candidatos.nombre` distingue mayúsculas; aquí no. Se unen en uno y se **suman** sus `reporte_votos`, porque la clave `(reporte_id, candidato_id)` chocaría. La unión queda en el informe de la importación.
2. **Listas que se unen (puestos y barrios que solo difieren en mayúsculas o tildes).** La comparación se hace con `mb_strtolower`, porque el NOCASE de SQLite solo cubre ASCII. Además de referidos y testigos, hay que reapuntar:
   - `usuarios.puesto_id` y `usuarios.barrio_id` (fichas);
   - `reportes_mesa.puesto_id`: si choca con el único testigo+puesto+mesa, se conserva el reporte más reciente y el otro va al informe;
   - `consulta_asignaciones`: si chocan, se **suman** las metas;
   - `consulta_respuestas.barrio_id`;
   - si los dos puestos unidos tenían `mesas` distinto, se conserva el mayor.
3. **Textos:**
   - se quitan los caracteres NUL (`\u0000`), que PostgreSQL rechaza;
   - `auditoria.ip` se corta a 45 caracteres;
   - `referidos.mesa = ''` pasa a NULL (check `referidos_mesa_no_vacia`).
4. **Auditoría:** `migracion_legado` debe estar en el catálogo `lang/es/auditoria.php` antes de importar.

## 3. Contraseñas (scrypt → Argon2id)

El legado guarda `scrypt$<sal base64 16 bytes>$<clave derivada base64 64 bytes>` con N = 16384, r = 8, p = 1. Opciones:

**Opción A — Verificador heredado con rehash (recomendada si hay muchos usuarios activos):**
- Un *user provider* propio que extiende `EloquentUserProvider` (`validateCredentials()`), sin tocar el flujo de ingreso estándar: si `password` empieza por `scrypt$`, verificar con scrypt (RFC 7914) usando la extensión PECL `scrypt` (instalable por *recipe* de Forge) o una implementación PHP pura auditada; comparar con `hash_equals`.
- Si es correcta: guardar `Hash::make($clave)` (Argon2id) y continuar el login normal.
- Prueba unitaria con un hash generado por el propio legado (`node -e` con `crypto.scrypt`) para asegurar compatibilidad.
- Tras 60 días (o al cerrar la campaña) retirar el verificador heredado y forzar restablecimiento a quien no haya ingresado.

**Opción B — Regenerar claves:**
- Al importar, poner `cambiar_clave = true` y generar claves temporales para todos; exportar un CSV de credenciales (mismo formato que la carga masiva) para entrega privada. Más simple pero exige redistribuir accesos.

Decisión a tomar con el cliente antes de la F17 (depende del número de usuarios y de la cercanía del Día E).

## 4. Configuración

- Copiar del `.env` del sistema anterior: `APP_NOMBRE` → `APP_NAME`, `MUNICIPIO_PREDETERMINADO`, `AUTORIZACION_DATOS`, `SESION_DIAS_MAXIMO`, `SESION_HORAS_INACTIVIDAD` → `SESSION_LIFETIME` (en minutos: horas × 60), `RESPALDO*`, `REGISTRADURIA_URL`.
- `DESFASE_HORAS` se reemplaza por `ZONA_HORARIA_LOCAL=America/Bogota`.

## 5. Verificación posterior

- [ ] Conteo de filas idéntico por tabla (el comando imprime legado vs nuevo).
- [ ] `informes/resumen` como admin: registros, personas, duplicadas, sin mesa iguales a los del legado (capturar antes del corte).
- [ ] Informes por barrio, puesto, líder y coordinador con las mismas cifras.
- [ ] Muestra de 20 referidos al azar con todos sus campos iguales.
- [ ] Fotos de 5 fichas y 5 E-14 visibles con los permisos correctos.
- [ ] Login de un usuario de cada rol con su contraseña anterior (opción A) o con temporal (opción B).
- [ ] Cruces de duplicados: mismo número de grupos.
- [ ] Auditoría: el último evento del legado presente y el evento `migracion_legado` registrado.
- [ ] Respaldo inmediato del sistema nuevo a Spaces.
