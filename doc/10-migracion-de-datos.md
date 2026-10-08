# 10 · Migración de datos del legado (condicional)

Aplica **solo** si hay una campaña funcionando con la versión Node/SQLite y sus datos deben pasar a Laravel/PostgreSQL. Para campañas nuevas, omitir.

## 1. Estrategia

1. Montar la app Laravel en un servidor nuevo (doc 09) **sin** abrirla a usuarios.
2. Ventana de corte anunciada (idealmente de noche, nunca cerca del Día E).
3. En el legado: `docker compose exec app node scripts/respaldo.js` y detener la app (`docker compose stop app`) para congelar escrituras.
4. Copiar al servidor nuevo: `datos/referenciados.db` (el respaldo consistente) y `datos/archivos/` (fotos).
5. Ejecutar `php artisan legado:importar /ruta/referenciados.db /ruta/archivos`.
6. Verificar (§5). Si todo cuadra, cambiar el DNS al nuevo servidor. Mantener el legado detenido (no borrado) 30 días como plan de retorno.

## 2. Comando `legado:importar`

- Lee SQLite con PDO (`pdo_sqlite`, disponible en PHP de Forge) en modo solo lectura.
- Verifica `PRAGMA user_version = 3`; si es menor, pedir antes actualizar el legado (sus migraciones v2/v3 corren al arrancar).
- Trabaja en **una transacción** PostgreSQL; ante cualquier error, revierte todo.
- Requiere base vacía (`migrate:fresh` **sin** `--seed`, porque los municipios se copian con sus IDs).
- Conserva los **IDs** originales y luego ajusta secuencias: `SELECT setval(pg_get_serial_sequence('<tabla>','id'), COALESCE(MAX(id),1)) FROM <tabla>;`.

Orden y conversión:

| # | Tabla legado | Tabla nueva | Conversión |
|---|---|---|---|
| 1 | `municipios` | `municipios` | Copia directa (mismos IDs). |
| 2 | `listas` | `listas` | `activo` 0/1 → boolean. |
| 3 | `usuarios` | `usuarios` | `clave_hash` → `password` (se conserva `scrypt$…`, ver §3); booleanos; fechas TEXT UTC → `timestamptz` (`'2026-05-01 14:03:22'` + `+00`); `bloqueado_hasta` viene en ISO (`…Z`). Insertar primero sin `coordinador_id` y actualizarlo después (autorreferencia). |
| 4 | `referidos` | `referidos` | Booleanos y fechas. |
| 5 | `auditoria` | `auditoria` | Fechas. Agregar al final un evento `migracion_legado` con conteos. |
| 6 | `testigos` | `testigos` | Booleanos y fechas. |
| 7 | `candidatos` | `candidatos` | Booleanos. |
| 8 | `reportes_mesa` | `reportes_mesa` | Fechas con milisegundos (`'2026-…:22.123'`). |
| 9 | `reporte_votos` | `reporte_votos` | Directo. |
| — | `sesiones` | — | **No se migran**: todos vuelven a ingresar. |

Fotos: copiar `archivos/lideres/*` y `archivos/e14/*` a `storage/app/private/lideres` y `.../e14` con los **mismos nombres** (las rutas guardadas en `usuarios.foto` y `reportes_mesa.foto` ya son `lideres/<hex>.<ext>` y `e14/<hex>.<ext>`). Permisos `0600`, dueño `forge`. El comando verifica que cada ruta referenciada exista y reporta las faltantes.

## 3. Contraseñas (scrypt → Argon2id)

El legado guarda `scrypt$<sal base64 16 bytes>$<clave derivada base64 64 bytes>` con N = 16384, r = 8, p = 1. Opciones:

**Opción A — Verificador heredado con rehash (recomendada si hay muchos usuarios activos):**
- En el login, si `password` empieza por `scrypt$`, verificar con scrypt (RFC 7914) usando la extensión PECL `scrypt` (instalable por *recipe* de Forge) o una implementación PHP pura auditada; comparar con `hash_equals`.
- Si es correcta: guardar `Hash::make($clave)` (Argon2id) y continuar el login normal.
- Prueba unitaria con un hash generado por el propio legado (`node -e` con `crypto.scrypt`) para asegurar compatibilidad.
- Tras 60 días (o al cerrar la campaña) retirar el verificador heredado y forzar restablecimiento a quien no haya ingresado.

**Opción B — Regenerar claves:**
- Al importar, poner `cambiar_clave = true` y generar claves temporales para todos; exportar un CSV de credenciales (mismo formato que la carga masiva) para entrega privada. Más simple pero exige redistribuir accesos.

Decisión a tomar con el cliente antes de la F17 (depende del número de usuarios y de la cercanía del Día E).

## 4. Configuración

- Copiar del `.env` del legado: `APP_NOMBRE`, `MUNICIPIO_PREDETERMINADO`, `AUTORIZACION_DATOS`, `SESION_*`, `RESPALDO*`, `REGISTRADURIA_URL`.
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
