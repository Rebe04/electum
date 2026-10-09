# 04 · Modelo de datos (PostgreSQL)

Esquema PostgreSQL del sistema. Fechas en UTC (`timestamptz`). Nombres en español (ADR-04).

## 1. Diagrama entidad-relación

```
municipios 1─┬─< puestos.municipio_id              usuarios ─┐ coordinador_id (self, SET NULL)
             ├─< referidos.municipio_id                 │    └─< usuarios (líderes)
             └─< usuarios.municipio_id (ficha)          │
puestos ──┬─< referidos.puesto_id                       ├─< referidos.lider_id / registrado_por / actualizado_por
          ├─< usuarios.puesto_id (ficha)                ├─< testigos.registrado_por / actualizado_por
          ├─< testigos.puesto_id                        ├── testigos.usuario_id (1:1, rol testigo)
          └─< reportes_mesa.puesto_id                   ├─< reportes_mesa.enviado_por
barrios ──┬─< referidos.barrio_id                       ├─< auditoria.usuario_id (SET NULL)
          └─< usuarios.barrio_id (ficha)                └─< sessions.user_id
responsabilidades ─< testigos.responsabilidad_id
testigos ─< reportes_mesa ─< reporte_votos >─ candidatos
```

## 2. Tablas

### 2.1 `municipios`
| Columna | Tipo | Notas |
|---|---|---|
| id | `integer` PK (identity) | |
| departamento | `varchar(60)` not null | |
| nombre | `varchar(80)` not null | |
| | unique `(departamento, nombre)` | |

Semilla: `database/data/municipios.json` (formato `[["Departamento", ["Municipio", …]], …]`, 33 departamentos, 1.105 municipios, incluye Bogotá D.C., Barrancominas y Belén de Bajirá). Licencia MIT (colombia-json, Marco Vega) — conservar el crédito en el seeder.

### 2.2 `usuarios`
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| codigo | `varchar(20)` not null | unique `lower(codigo)` |
| nombre | `varchar(100)` not null | |
| usuario | `varchar(60)` not null | unique `lower(usuario)`; login insensible a mayúsculas |
| telefono | `varchar(10)` null | |
| password | `varchar(255)` not null | Argon2id |
| rol | `varchar(12)` not null | check in (`admin`,`coordinador`,`lider`,`testigo`) — enum PHP `Rol` |
| coordinador_id | `bigint` null FK `usuarios.id` ON DELETE SET NULL | index |
| activo | `boolean` not null default true | |
| cambiar_clave | `boolean` not null default true | |
| ultimo_acceso | `timestamptz` null | |
| cedula | `varchar(11)` null | **ficha**; unique (PostgreSQL admite múltiples NULL) |
| municipio_id | `integer` null FK `municipios` | ficha |
| puesto_id | `bigint` null FK `puestos` | ficha |
| puesto_texto | `varchar(120)` null | ficha |
| mesa | `varchar(10)` null | ficha |
| barrio_id | `bigint` null FK `barrios` | ficha |
| foto | `varchar(80)` null | ruta relativa `lideres/<32hex>.<ext>` |
| autorizacion_datos | `boolean` not null default false | ficha |
| ficha_actualizada | `timestamptz` null | |
| creado_en | `timestamptz` not null default now() | `const CREATED_AT = 'creado_en'`, `UPDATED_AT = null` |

Modelo `Usuario extends Authenticatable`: `$table = 'usuarios'`, sin `remember_token` (no hay "recordarme"), `getAuthIdentifierName() = 'id'`, `casts` (`rol` → `Rol`, booleanos, fechas). Configurar `config/auth.php` provider `usuarios` → `App\Models\Usuario`, con `withQuery(activo = true)` (doc 03 ADR-08).

El bloqueo de cuenta por intentos fallidos **no se guarda en esta tabla**: lo lleva el limitador de Laravel (`RateLimiter`, caché/Redis) con la clave del usuario en minúsculas: 5 intentos en 900 s (doc 03 ADR-10, RF-AUT-01). Un `FLUSHALL` de Redis desbloquea las cuentas; se acepta.

### 2.3 `sessions` (estándar Laravel)
`id varchar PK, user_id bigint null index, ip_address varchar(45), user_agent text, payload longtext, last_activity int index`. `user_agent` se guarda completo.

### 2.4 `puestos`, `barrios` y `responsabilidades`

Tres catálogos separados, cada uno con su modelo (`Puesto`, `Barrio`, `Responsabilidad`) y claves foráneas reales (RF-LIS).

**`puestos`**
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| nombre | `varchar(100)` not null | |
| municipio_id | `integer` null FK `municipios` | |
| mesas | `smallint` null | check `mesas between 1 and 500` |
| activo | `boolean` not null default true | |
| | unique `(municipio_id, lower(nombre))` `NULLS NOT DISTINCT` | `ux_puestos`; índice por expresión: la migración lo crea con SQL directo (`DB::statement`) |

**`barrios`**
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| nombre | `varchar(100)` not null | unique `lower(nombre)` (`ux_barrios`, SQL directo en la migración) |
| activo | `boolean` not null default true | |

**`responsabilidades`**
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| nombre | `varchar(100)` not null | unique `lower(nombre)` (`ux_responsabilidades`, SQL directo en la migración) |
| activo | `boolean` not null default true | |

Los nombres de los tres catálogos son únicos **sin distinguir mayúsculas** ("Centro" y "centro" son el mismo puesto).

Semilla de responsabilidades (RF-LIS-05).

### 2.5 `referidos`
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| nombre_completo | `varchar(120)` not null | |
| cedula | `varchar(11)` not null | normalizada |
| telefono | `varchar(10)` not null | normalizado |
| municipio_id | `integer` not null FK `municipios` | |
| puesto_id | `bigint` null FK `puestos` | |
| puesto_texto | `varchar(120)` null | |
| mesa | `varchar(10)` null | texto (puede venir "12A") |
| barrio_id | `bigint` not null FK `barrios` | |
| lider_id | `bigint` not null FK `usuarios` | |
| registrado_por | `bigint` not null FK `usuarios` | |
| autorizacion_datos | `boolean` not null default false | |
| estado | `varchar(12)` not null default `'activo'` | check in (`activo`,`descartado`) — enum `EstadoReferido` |
| motivo_descarte | `varchar(200)` null | |
| creado_en | `timestamptz` not null default now() | |
| actualizado_en | `timestamptz` null | |
| actualizado_por | `bigint` null FK `usuarios` | |
| | check `(puesto_id IS NOT NULL OR puesto_texto IS NOT NULL)` | |

Índices:
- `ix_referidos_cedula (cedula, estado)`
- `ix_referidos_lider (lider_id, estado)`
- `ix_referidos_barrio (barrio_id)`, `ix_referidos_puesto (puesto_id)`, `ix_referidos_municipio (municipio_id)`
- `ix_referidos_creado (creado_en)` (nuevo: resumen por día)
- **`ux_referidos_lider_cedula` UNIQUE `(lider_id, cedula) WHERE estado = 'activo'`**
- Opcional (rendimiento de búsqueda): `pg_trgm` GIN sobre `nombre_completo` si se supera ~100k filas.

### 2.6 `auditoria`
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| fecha | `timestamptz` not null default now() | index |
| usuario_id | `bigint` null FK `usuarios` ON DELETE SET NULL | index |
| accion | `varchar(40)` not null | index |
| detalle | `varchar(2000)` null | |
| ip | `varchar(45)` null | IPv6 |

Solo inserción (sin `updated_at`). Modelo `Auditoria` con `public $timestamps = false`.

### 2.7 `testigos`
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| nombre_completo | `varchar(120)` not null | |
| cedula | `varchar(11)` not null **unique** | |
| telefono | `varchar(10)` not null | |
| correo | `varchar(120)` null | minúsculas |
| puesto_id | `bigint` not null FK `puestos` | index |
| mesas | `jsonb` null | lista de números ordenada y sin repetidos, p. ej. `[1,2,5]` (máx. 60). Cast `array` (`list<int>`); "1, 2, 5" es solo la forma de mostrarlas |
| responsabilidad_id | `bigint` not null FK `responsabilidades` | |
| observaciones | `varchar(300)` null | |
| registrado_por | `bigint` not null FK `usuarios` | index |
| activo | `boolean` not null default true | |
| usuario_id | `bigint` null FK `usuarios` | unique (1:1) |
| creado_en | `timestamptz` not null default now() | |
| actualizado_en | `timestamptz` null | |
| actualizado_por | `bigint` null FK `usuarios` | |

### 2.8 `candidatos`
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| nombre | `varchar(100)` not null | unique `lower(nombre)` (`ux_candidatos`, SQL directo en la migración; RF-LIS-06) |
| orden | `integer` not null default 0 | |
| activo | `boolean` not null default true | |

### 2.9 `reportes_mesa`
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| testigo_id | `bigint` not null FK `testigos` | |
| puesto_id | `bigint` not null FK `puestos` | |
| mesa | `smallint` not null | |
| sufragantes | `integer` null | |
| votos_urna | `integer` not null | |
| blanco | `integer` not null default 0 | |
| nulos | `integer` not null default 0 | |
| no_marcados | `integer` not null default 0 | |
| observaciones | `varchar(500)` null | |
| foto | `varchar(80)` not null | `e14/<32hex>.<ext>` |
| cliente_id | `varchar(64)` null | idempotencia |
| enviado_por | `bigint` not null FK `usuarios` | |
| creado_en | `timestamptz(3)` not null default now() | precisión ms (orden de "principal") |
| actualizado_en | `timestamptz(3)` null | |
| | unique `(testigo_id, puesto_id, mesa)` | |
| | index `(puesto_id, mesa)` | |

### 2.10 `reporte_votos`
| Columna | Tipo | Notas |
|---|---|---|
| reporte_id | `bigint` FK `reportes_mesa` ON DELETE CASCADE | PK compuesta |
| candidato_id | `bigint` FK `candidatos` | PK compuesta |
| votos | `integer` not null | 0–5000 |

### 2.11 Tablas de plataforma
`migrations`, `cache`/`cache_locks` (si `CACHE_STORE=database`), `jobs`/`failed_jobs` (si se usa cola `database`). Con Redis no se requieren las de caché.

## 3. Enums PHP

```php
enum Rol: string { case Admin = 'admin'; case Coordinador = 'coordinador'; case Lider = 'lider'; case Testigo = 'testigo';
  public function prefijo(): string { return match($this) { self::Lider => 'L', self::Coordinador => 'C', self::Admin => 'A', self::Testigo => 'T' }; }
  public function etiqueta(): string { return match($this) { self::Admin => 'Administrador', self::Coordinador => 'Coordinador', self::Lider => 'Líder', self::Testigo => 'Testigo' }; }
  public function esSupervisor(): bool { return $this === self::Admin || $this === self::Coordinador; } }
enum EstadoReferido: string { case Activo = 'activo'; case Descartado = 'descartado'; }
```

## 4. Modelos y relaciones (resumen)

| Modelo | Relaciones | Scopes / accessors clave |
|---|---|---|
| `Usuario` | `coordinador()` belongsTo self; `lideres()` hasMany; `referidos()` (lider_id); `testigo()` hasOne (usuario_id); `municipio()`, `puesto()`, `barrio()` (ficha) | `visiblePara(Usuario)` (RN-03), `enAlcanceDe(Usuario)`, `deRol(Rol)`, `activos()`, `porUsuario(string)` (lower) |
| `Referido` | `lider()`, `registradoPor()`, `actualizadoPor()`, `municipio()`, `puesto()`, `barrio()` | `visiblePara(Usuario)` (RN-02), `activos()`, `sinMesa()`, `duplicados()` (EXISTS otra activa misma cédula), accessor `puesto_nombre = puesto?->nombre ?? puesto_texto`, `municipio_nombre = "{nombre} ({departamento})"` |
| `Puesto` | `municipio()`, `referidos()`, `testigos()`, `usuarios()` (fichas), `reportes()` | `activos()`, `paraListas()` (usos), `enUso()`; unicidad `(municipio_id, lower(nombre))` |
| `Barrio` | `referidos()`, `usuarios()` (fichas) | `activos()`, `paraListas()` (usos), `enUso()` |
| `Responsabilidad` | `testigos()` | `activos()`, `paraListas()` (testigos activos), `enUso()` |
| `Municipio` | `puestos()` | `etiqueta = "{nombre} ({departamento})"` |
| `Testigo` | `puesto()`, `responsabilidad()`, `registradoPor()`, `usuario()`, `reportes()` | `visiblePara(Usuario)` (RN-04), `activos()`, cast `mesas` → `array` (lista de enteros) |
| `Candidato` | `votos()` | `activos()->orderBy('orden')->orderBy('id')`, `paraListas()` (usos = votos registrados), `enUso()` |
| `ReporteMesa` | `testigo()`, `puesto()`, `votos()`, `enviadoPor()` | `visiblePara(Usuario)` vía testigo |
| `ReporteVoto` | `reporte()`, `candidato()` | PK compuesta (sin `id`, `$incrementing = false`) |
| `Auditoria` | `usuario()` | `registrar(?Usuario, string, ?string, ?string)` |

## 5. SQL de referencia para scopes

```sql
-- RN-02 Referido::visiblePara(coordinador $u)
r.lider_id IN (SELECT id FROM usuarios WHERE id = :u OR coordinador_id = :u)
-- "duplicado" (por fila)
EXISTS (SELECT 1 FROM referidos r2 WHERE r2.cedula = r.cedula AND r2.estado = 'activo' AND r2.id <> r.id)
-- "hoy" en Colombia
(r.creado_en AT TIME ZONE 'America/Bogota')::date = (now() AT TIME ZONE 'America/Bogota')::date
-- agrupar textos de varias filas
STRING_AGG(l.codigo || ' ' || l.nombre || COALESCE(' (coord. ' || c.codigo || ')', ''), ' | ')
-- contar con condición: COUNT(*) FILTER (WHERE …)
-- ordenar sin distinguir mayúsculas: ORDER BY lower(x)
-- mesa de texto con letras (p. ej. "12A") como número: NULLIF(regexp_replace(r.mesa, '\D', '', 'g'), '')::int
-- búsquedas sin distinguir mayúsculas: ILIKE
```

## 6. Orden de migraciones

1. `create_municipios_table`
2. `create_puestos_table` (+ unique por expresión `lower(nombre)` `NULLS NOT DISTINCT` con SQL directo, check de mesas), `create_barrios_table` y `create_responsabilidades_table`
3. `create_usuarios_table` (+ índices `lower()`; FKs de ficha a `puestos`, `barrios` y `municipios`)
4. `create_sessions_table` (reemplaza la de `users` del starter kit; eliminar migración/tabla `users`, `password_reset_tokens`)
5. `create_referidos_table` (+ índice único parcial vía `DB::statement`)
6. `create_auditoria_table`
7. `create_testigos_table`
8. `create_candidatos_table`
9. `create_reportes_mesa_table`
10. `create_reporte_votos_table`
11. `candidatos_nombre_sin_mayusculas` (cambia el `unique (nombre)` de 8 por `ux_candidatos` sobre `lower(nombre)`, RF-LIS-06)
12. Seeders: `MunicipioSeeder`, `ResponsabilidadSeeder` (idempotentes, `insertOrIgnore`)

Los índices parciales/por expresión se crean con `DB::statement(...)` dentro de la migración y se prueban en una prueba de esquema.

Las equivalencias con el esquema del sistema anterior (SQLite) están en `doc/10-migracion-de-datos.md`.
