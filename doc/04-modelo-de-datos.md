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
consultas ─┬─< consulta_asignaciones >─ usuarios (encuestador), barrios
          ├─< consulta_preguntas ─< consulta_opciones
          ├─< consulta_respuestas  >─ usuarios (encuestador), barrios   (sin datos personales)
          │     └─< consulta_respuesta_valores >─ consulta_preguntas, consulta_opciones
          └─< consulta_revisiones  >─ usuarios (encuestador), barrios   (por revisar, sin datos personales)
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
| rol | `varchar(12)` not null | check in (`admin`,`coordinador`,`lider`,`testigo`,`encuestador`,`almacenista`,`coordinador_agenda`,`candidato`) — enum PHP `Rol` |
| correo | `varchar(120)` null | en minúsculas; recordatorios de la agenda (RF-AGE-07) |
| recibir_recordatorios | `boolean` not null default true | salirse de los recordatorios (RF-CTA-02) |
| coordinador_id | `bigint` null FK `usuarios.id` ON DELETE SET NULL | index |
| activo | `boolean` not null default true | |
| cambiar_clave | `boolean` not null default true | |
| soporte | `boolean` not null default false | usuario de soporte (RN-20, MEJORA-06): a lo sumo uno (`ux_usuarios_soporte` único parcial `WHERE soporte`); check `NOT soporte OR (rol = 'admin' AND activo)` |
| ultimo_acceso | `timestamptz` null | |
| cedula | `varchar(11)` null | **ficha**; unique (PostgreSQL admite múltiples NULL) |
| municipio_id | `integer` null FK `municipios` | ficha |
| puesto_id | `bigint` null FK `puestos` | ficha |
| puesto_texto | `varchar(120)` null | ficha |
| mesa | `varchar(10)` null | ficha |
| barrio_id | `bigint` null FK `barrios` | ficha |
| barrio_texto | `varchar(100)` null | ficha (municipio sin barrios en la lista) |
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
| nombre | `varchar(100)` not null | |
| municipio_id | `integer` not null FK `municipios` | index; los barrios que existían antes del 2026-10-19 quedaron en el municipio predeterminado |
| activo | `boolean` not null default true | |
| | unique `(municipio_id, lower(nombre))` | `ux_barrios` (SQL directo en la migración) |

**`responsabilidades`**
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| nombre | `varchar(100)` not null | unique `lower(nombre)` (`ux_responsabilidades`, SQL directo en la migración) |
| activo | `boolean` not null default true | |

Los nombres de los tres catálogos son únicos **sin distinguir mayúsculas** ("Centro" y "centro" son el mismo puesto); los puestos y los barrios, dentro de su municipio.

Semilla de responsabilidades (RF-LIS-05).

**Barrios y veredas oficiales** (RF-LIS-07): salen de los archivos de mapa (RF-MAP-04), no de una semilla. Para Meta/San Martín son 73:
- 45 barrios (sin prefijo): Once de Noviembre, El Libertador, Fundadores, Polo Club, Camoa, El Prado, Félix María Durán, El Caney, Girasoles, Portales del Caney, Genezaret I, Genezaret III, Genezaret IV, La Martina, San José, Los Andes, San José II, Algarrobo, El Edén, Manantial, Multifamiliares Portales del Llano, Olímpico, Las Ferias, Maiporé, La Campiña, Ciudadela San Martín, La Primavera, Los Cafuches, Los Molinos, San Jorge I, Pedro Daza, San Jorge II, La Floresta, Canaima I, Madrigal, Club Norte, Villa Luz, Multifamiliares Torres del Polo, Canaima, Villa del Pilar, Medina de las Torres, Multifamiliares la Morena, Marbachare, IV Centenario, La Ceiba.
- 28 veredas (se guardan como "Vereda {nombre}"): Altamira, Alto Iraca, Alto Rubiano, Aribas, Bajo Camoa, Brisas del Manacacías, Cumaralito, El Carmen, El Gran Chaparral, El Merey, Fundo Nuevo, Gabanes, Gualas-Bajo Humadea, La Bañadera, La Camachera, La Castañeda, La Cristalina, La Guardiana, La Pascualera, La Reforma, La Unión, Llano Grande, Puerto Castro, Rincón de Bolívar, Santa Helena, Santa Teresa del Camoa, Siberia, Viso Colorado.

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
| barrio_id | `bigint` null FK `barrios` | |
| barrio_texto | `varchar(100)` null | barrio escrito a mano (municipio sin barrios en la lista) |
| lider_id | `bigint` not null FK `usuarios` | |
| registrado_por | `bigint` not null FK `usuarios` | |
| autorizacion_datos | `boolean` not null default false | |
| estado | `varchar(12)` not null default `'activo'` | check in (`activo`,`descartado`) — enum `EstadoReferido` |
| motivo_descarte | `varchar(200)` null | |
| creado_en | `timestamptz` not null default now() | |
| actualizado_en | `timestamptz` null | |
| actualizado_por | `bigint` null FK `usuarios` | |
| | check `(puesto_id IS NOT NULL OR puesto_texto IS NOT NULL)` | |
| | check `(barrio_id IS NOT NULL OR barrio_texto IS NOT NULL)` | `referidos_barrio_check` |

Índices:
- `ix_referidos_cedula (cedula, estado)`
- `ix_referidos_lider (lider_id, estado)`
- `ix_referidos_barrio (barrio_id)`, `ix_referidos_puesto (puesto_id)`, `ix_referidos_municipio (municipio_id)`
- `ix_referidos_creado (creado_en)` (nuevo: resumen por día)
- **`ux_referidos_lider_cedula` UNIQUE `(lider_id, cedula) WHERE estado = 'activo'`**
- `ix_referidos_nombre_trgm`, `ix_referidos_cedula_trgm`, `ix_referidos_telefono_trgm`: GIN `gin_trgm_ops` (extensión `pg_trgm`) para la búsqueda "contiene" del listado (RF-REF-05). Un texto con algo distinto de dígitos solo se busca en el nombre (cédula y teléfono solo guardan dígitos); uno de solo dígitos une una subconsulta por columna, porque con un `OR` PostgreSQL recorre la tabla.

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

### 2.12 `consultas` (RF-CON)
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| nombre | `varchar(80)` not null | |
| estado | `varchar(10)` not null default `abierta` | check in (`abierta`,`cerrada`) — enum PHP `EstadoConsulta` |
| creada_por | `bigint` not null FK `usuarios` | |
| creada_en | `timestamptz` not null | |
| cerrada_en | `timestamptz` null | |
| eliminada_en | `timestamptz` null | `SoftDeletes`: conserva las preguntas por si un celular trae respuestas guardadas (RF-CON-04) |

### 2.13 `consulta_asignaciones`
| Columna | Tipo | Notas |
|---|---|---|
| consulta_id | `bigint` FK `consultas` cascade on delete | PK compuesta |
| encuestador_id | `bigint` FK `usuarios` | PK compuesta; usuario con rol encuestador |
| barrio_id | `bigint` FK `barrios` | PK compuesta |
| meta | `integer` not null default 0 | check 0–5000 |
| | index `(encuestador_id)`, `(barrio_id)` | las claves foráneas que no encabezan la PK |

### 2.14 `consulta_respuestas` (anónimas: **sin** nombre, cédula, teléfono, dirección ni ubicación de quien responde)
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| consulta_id | `bigint` not null FK `consultas` | la consulta con respuestas no se borra (RF-CON-04) |
| encuestador_id | `bigint` not null FK `usuarios` | |
| barrio_id | `bigint` not null FK `barrios` | |
| firma | `varchar(32)` not null | md5 de las opciones en orden de pregunta: compara respuestas "idénticas" (RF-CON-07) sin leer los valores |
| cliente_id | `varchar(64)` not null unique | idempotencia de la cola sin señal |
| capturada_en | `timestamptz` not null | hora del celular (RF-CON-12) |
| recibida_en | `timestamptz` not null | hora del servidor |
| anulada | `boolean` not null default false | |
| motivo_anulacion | `varchar(200)` null | check: obligatorio si `anulada` |
| anulada_por | `bigint` null FK `usuarios` | |
| | index `(consulta_id, anulada)`, `(encuestador_id, capturada_en)`, `(barrio_id)`; parcial `ix_consulta_respuestas_validas (consulta_id, encuestador_id, barrio_id) WHERE NOT anulada` (conteos de cada envío, Mis barrios y Trabajo de campo) | |

### 2.14a `consulta_preguntas` (RF-CON-01)
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| consulta_id | `bigint` not null FK `consultas` cascade on delete | |
| orden | `integer` not null | index `(consulta_id, orden)` |
| texto | `varchar(200)` not null | |
| principal | `boolean` not null default false | índice único parcial: una por consulta |
| clave | `varchar(10)` null | solo las que vienen de las 5 preguntas fijas (`intencion`, `segunda`, `decision`, `problema`, `edad`): reconoce a los celulares con la versión anterior (RF-CON-12) |

### 2.14b `consulta_opciones` (RF-CON-01)
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| pregunta_id | `bigint` not null FK `consulta_preguntas` cascade on delete | |
| orden | `integer` not null | index `(pregunta_id, orden)` |
| texto | `varchar(120)` not null | |
| de_la_campana | `boolean` not null default false | índice único parcial: una por pregunta; solo en la principal |

### 2.14c `consulta_respuesta_valores`
| Columna | Tipo | Notas |
|---|---|---|
| respuesta_id | `bigint` FK `consulta_respuestas` cascade on delete | PK compuesta |
| pregunta_id | `bigint` FK `consulta_preguntas` | PK compuesta; una opción respondida no se puede borrar |
| opcion_id | `bigint` FK `consulta_opciones` | |
| | index `(opcion_id)`, `(pregunta_id)` | |

### 2.14d `consulta_revisiones` (RF-CON-13; anónimas, como las respuestas)
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| consulta_id | `bigint` not null FK `consultas` | |
| encuestador_id | `bigint` not null FK `usuarios` | |
| barrio_id | `bigint` null FK `barrios` | vacío si el barrio enviado no existe |
| respuestas | `jsonb` not null | el envío tal como llegó: `{id de pregunta: id de opción}` o, de la versión anterior, `{clave: texto}` |
| motivo | `varchar(300)` not null | por qué no se pudo contar |
| cliente_id | `varchar(64)` not null unique | idempotencia |
| capturada_en, recibida_en | `timestamptz` not null | |
| estado | `varchar(12)` not null default `por_revisar` | check in (`por_revisar`,`aceptada`,`descartada`) — enum PHP `EstadoRevision` |
| motivo_descarte | `varchar(200)` null | |
| revisada_por | `bigint` null FK `usuarios` | |
| revisada_en | `timestamptz` null | |
| respuesta_id | `bigint` null FK `consulta_respuestas` | la que se creó al aceptarla |
| | index `(consulta_id, estado)`, `(encuestador_id)`, `(barrio_id)` | |

### 2.15 `insumos` (RF-ALM-03)
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| nombre | `varchar(60)` not null | unique `lower(nombre)` |
| unidad | `varchar(20)` not null default `unidades` | |
| existencia | `integer` not null default 0 | check `>= 0`; la cambian solo los movimientos (RF-ALM-02) |
| minimo_alerta | `integer` not null default 0 | check 0–100.000 |
| activo | `boolean` not null default true | |
| creado_en | `timestamptz` not null | `UPDATED_AT = null` |

### 2.16 `movimientos_almacen` (RF-ALM-04…09)
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| tipo | `varchar(10)` not null | check in (`entrada`,`entrega`,`devolucion`) — enum PHP `TipoMovimiento` |
| fecha | `date` not null | fecha local del movimiento (no futura) |
| acta | `varchar(40)` null | |
| nota | `varchar(300)` null | |
| persona_tipo | `varchar(10)` null | check in (`usuario`,`referido`,`externa`); null solo en entradas (check) |
| usuario_id | `bigint` null FK `usuarios` ON DELETE SET NULL | si la persona es un usuario (RF-ALM-09: Mis insumos); el movimiento conserva cédula y nombre |
| referido_id | `bigint` null FK `referidos` ON DELETE SET NULL | si la persona es un referido (RF-REF-09 lo puede eliminar; el movimiento se conserva) |
| cedula | `varchar(11)` null | de la persona, al momento (RN-06) |
| nombre | `varchar(120)` null | de la persona, al momento |
| telefono | `varchar(10)` null | solo personas externas (RN-07) |
| municipio_id | `integer` null FK `municipios` | lugar de la persona, al momento |
| barrio_id | `bigint` null FK `barrios` | |
| barrio_texto | `varchar(100)` null | barrio escrito (municipio sin lista) |
| registrado_por | `bigint` not null FK `usuarios` | |
| creado_en | `timestamptz` not null | |
| confirmado_en | `timestamptz` null | entrega confirmada por quien recibió (RF-ALM-09) |
| anulado_en | `timestamptz` null | RF-ALM-07 |
| anulado_por | `bigint` null FK `usuarios` | |
| motivo_anulacion | `varchar(200)` null | check: obligatorio si `anulado_en` |
| | index `(fecha, id)`, `(cedula)`, `(usuario_id)`; check: persona completa (cédula y nombre) en entregas y devoluciones | |

### 2.17 `movimiento_lineas`
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| movimiento_id | `bigint` not null FK `movimientos_almacen` | index |
| insumo_id | `bigint` not null FK `insumos` | index |
| cantidad | `integer` not null | check 1–100.000 |
| | unique `(movimiento_id, insumo_id)` | un insumo por movimiento |

### 2.18 `agenda_eventos` (RF-AGE)
| Columna | Tipo | Notas |
|---|---|---|
| id | `bigint` PK | |
| titulo | `varchar(120)` not null | |
| tipo | `varchar(20)` not null | check in (`reunion`,`recorrido`,`evento_publico`,`medios`,`institucional`) — enum PHP `TipoEvento` |
| inicio | `timestamptz` not null | index |
| fin | `timestamptz` null | check `fin > inicio` |
| lugar | `varchar(200)` not null | texto (sin mapa) |
| objetivo, nota | `varchar(500)` null | |
| solicitante_nombre, solicitante_organizacion | `varchar(120)` null | |
| solicitante_telefono | `varchar(10)` null | RN-07 |
| responsable_id | `bigint` null FK `usuarios` ON DELETE SET NULL | líder o coordinador; index |
| asistentes_estimados, asistentes_reales | `integer` null | 0–100.000 |
| estado | `varchar(15)` not null default `programada` | check in (`programada`,`reprogramada`,`realizada`,`cancelada`) — enum PHP `EstadoEvento` |
| reprogramaciones | `integer` not null default 0 | historial de "seriedad" (RF-AGE-04) |
| prioridad | `varchar(10)` not null default `normal` | check in (`baja`,`normal`,`alta`) |
| recordatorio_minutos | `integer` not null default 30 | check in (0, 15, 30, 60, 120, 1440); 0 = sin recordatorio |
| recordatorio_enviado_en | `timestamptz` null | se borra al reprogramar |
| motivo_cancelacion | `varchar(200)` null | check: obligatorio si `cancelada` |
| creado_por | `bigint` not null FK `usuarios` | |
| creado_en, actualizado_en | `timestamptz` | |

### 2.19 `ajustes` (clave–valor de la campaña)
| Columna | Tipo | Notas |
|---|---|---|
| clave | `varchar(60)` PK | p. ej. `agenda.recordatorios` (RF-AGE-08) |
| valor | `jsonb` not null | |
| actualizado_en | `timestamptz` not null | |

### 2.11 Tablas de plataforma
`migrations`, `cache`/`cache_locks` (si `CACHE_STORE=database`), `jobs`/`failed_jobs` (si se usa cola `database`). Con Redis no se requieren las de caché.

## 3. Enums PHP

```php
enum Rol: string { case Admin = 'admin'; case Coordinador = 'coordinador'; case Lider = 'lider'; case Testigo = 'testigo'; case Encuestador = 'encuestador'; case Almacenista = 'almacenista'; case CoordinadorAgenda = 'coordinador_agenda'; case Candidato = 'candidato';
  public function prefijo(): string { return match($this) { self::Lider => 'L', self::Coordinador => 'C', self::Admin => 'A', self::Testigo => 'T', self::Encuestador => 'E', self::Almacenista => 'ALM', self::CoordinadorAgenda => 'AG', self::Candidato => 'CAN' }; }
  public function etiqueta(): string { return match($this) { self::Admin => 'Administrador', self::Coordinador => 'Coordinador', self::Lider => 'Líder', self::Testigo => 'Testigo', self::Encuestador => 'Encuestador', self::Almacenista => 'Almacenista', self::CoordinadorAgenda => 'Coordinador de agenda', self::Candidato => 'Candidato' }; }
  public function esSupervisor(): bool { return $this === self::Admin || $this === self::Coordinador; } }
enum EstadoReferido: string { case Activo = 'activo'; case Descartado = 'descartado'; }
enum TipoMovimiento: string { case Entrada = 'entrada'; case Entrega = 'entrega'; case Devolucion = 'devolucion'; } // RF-ALM
enum PersonaAlmacen: string { case Usuario = 'usuario'; case Referido = 'referido'; case Externa = 'externa'; }
enum TipoEvento: string { case Reunion = 'reunion'; case Recorrido = 'recorrido'; case EventoPublico = 'evento_publico'; case Medios = 'medios'; case Institucional = 'institucional'; } // RF-AGE
enum EstadoEvento: string { case Programada = 'programada'; case Reprogramada = 'reprogramada'; case Realizada = 'realizada'; case Cancelada = 'cancelada'; }
enum EstadoConsulta: string { case Abierta = 'abierta'; case Cerrada = 'cerrada'; }
enum EstadoRevision: string { case PorRevisar = 'por_revisar'; case Aceptada = 'aceptada'; case Descartada = 'descartada'; } // RF-CON-13
```

## 4. Modelos y relaciones (resumen)

| Modelo | Relaciones | Scopes / accessors clave |
|---|---|---|
| `Usuario` | `coordinador()` belongsTo self; `lideres()` hasMany; `referidos()` (lider_id); `testigo()` hasOne (usuario_id); `municipio()`, `puesto()`, `barrio()` (ficha); `asignacionesConsulta()`, `respuestasConsulta()` (encuestador_id) | `visiblePara(Usuario)` (RN-03), `enAlcanceDe(Usuario)`, `deRol(Rol)`, `activos()`, `porUsuario(string)` (lower) |
| `Referido` | `lider()`, `registradoPor()`, `actualizadoPor()`, `municipio()`, `puesto()`, `barrio()` | `visiblePara(Usuario)` (RN-02), `activos()`, `sinMesa()`, `duplicados()` (EXISTS activa de otro líder con la misma cédula), accessors `puesto_nombre = puesto?->nombre ?? puesto_texto` y `barrio_nombre = barrio?->nombre ?? barrio_texto`, `municipio_nombre = "{nombre} ({departamento})"` |
| `Puesto` | `municipio()`, `referidos()`, `testigos()`, `usuarios()` (fichas), `reportes()` | `activos()`, `paraListas()` (usos), `enUso()`; unicidad `(municipio_id, lower(nombre))` |
| `Barrio` | `referidos()`, `usuarios()` (fichas), `asignaciones()`, `respuestas()` (consultas), `movimientosAlmacen()` | `activos()`, `paraListas()` (usos), `enUso()` (incluye consultas y almacén) |
| `Responsabilidad` | `testigos()` | `activos()`, `paraListas()` (testigos activos), `enUso()` |
| `Municipio` | `puestos()` | `etiqueta = "{nombre} ({departamento})"` |
| `Testigo` | `puesto()`, `responsabilidad()`, `registradoPor()`, `usuario()`, `reportes()` | `visiblePara(Usuario)` (RN-04), `activos()`, cast `mesas` → `array` (lista de enteros) |
| `Candidato` | `votos()` | `activos()->orderBy('orden')->orderBy('id')`, `paraListas()` (usos = votos registrados), `enUso()` |
| `Insumo` | `lineas()` | `activos()`, accessors de alerta (`agotado`, `por_agotarse`) |
| `MovimientoAlmacen` | `lineas()`, `usuario()`, `referido()`, `municipio()`, `barrio()`, `registradoPor()`, `anuladoPor()` | `vigentes()` (sin anular), `dePersona(cedula)`, `filtrar(FiltrosMovimientos)` |
| `MovimientoLinea` | `movimiento()`, `insumo()` | |
| `ReporteMesa` | `testigo()`, `puesto()`, `votos()`, `enviadoPor()` | `visiblePara(Usuario)` vía testigo |
| `ReporteVoto` | `reporte()`, `candidato()` | PK compuesta (sin `id`, `$incrementing = false`) |
| `Auditoria` | `usuario()` | `registrar(?Usuario, string, ?string, ?string)` |
| `Consulta` | `creadaPor()`, `asignaciones()`, `respuestas()` | casts `candidatos`/`problemas` → `array`, `estado` → `EstadoConsulta`; `abiertas()`, `tieneRespuestas()` |
| `ConsultaAsignacion` | `consulta()`, `encuestador()`, `barrio()` | PK compuesta (sin `id`): guardar o borrar una fila la identifica por las tres columnas |
| `Consulta` | `preguntas()` (en orden), `respuestas()`, `revisiones()`, `asignaciones()`, `creadaPor()` | `SoftDeletes` (`eliminada_en`); `abiertas()`, `paraListado()`; `tieneRespuestas()` (incluidas anuladas y por revisar), `preguntaPrincipal()`, `opcionCampana()` |
| `ConsultaPregunta` / `ConsultaOpcion` | `consulta()`, `opciones()` / `pregunta()` | casts `principal`, `de_la_campana` |
| `ConsultaRespuesta` | `consulta()`, `encuestador()`, `barrio()`, `anuladaPor()`, `valores()` | `conValores()` (crea la respuesta con su firma), `validas()` (no anuladas), `entreFechas()` |
| `ConsultaRevision` | `consulta()` (también eliminada), `encuestador()`, `barrio()` | cast `estado` → `EstadoRevision`; `porRevisar()` |

## 5. SQL de referencia para scopes

```sql
-- RN-02 Referido::visiblePara(coordinador $u)
r.lider_id IN (SELECT id FROM usuarios WHERE id = :u OR coordinador_id = :u)
-- "duplicado" (por fila): otro líder tiene a esa persona activa
EXISTS (SELECT 1 FROM referidos r2 WHERE r2.cedula = r.cedula AND r2.estado = 'activo' AND r2.lider_id <> r.lider_id)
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
12. `agregar_rol_encuestador` (amplía el check de `usuarios.rol` con `encuestador`; valores literales, no leídos del enum)
12-bis. `agregar_soporte_a_usuarios` (columna `soporte`, índice único parcial y check de RN-20)
13. `create_consultas_tables` (`consultas`, `consulta_asignaciones`, `consulta_respuestas`, con sus checks)
13-ter. `consultas_con_preguntas_libres` (2026-11-06; después de los módulos de 2026-10-21): crea `consulta_preguntas`, `consulta_opciones`, `consulta_respuesta_valores` y `consulta_revisiones`; agrega `consultas.eliminada_en` y `consulta_respuestas.firma`; convierte cada consulta anterior en sus 5 preguntas (con toda opción ya respondida aunque no esté en su lista) y cada respuesta en sus valores, y verifica que no falte ninguno antes de quitar las columnas viejas. Revertirla solo funciona si todo cabe en las 5 preguntas fijas; si no, se restaura el respaldo.
13-bis. `barrios_por_municipio` (2026-10-19): `barrios.municipio_id` (los existentes pasan al municipio predeterminado; si hay barrios y `MUNICIPIO_PREDETERMINADO` no existe, la migración falla con el mensaje de RN-13), `ux_barrios` sobre `(municipio_id, lower(nombre))`, `referidos.barrio_id` opcional con `barrio_texto` y su check, y `usuarios.barrio_texto`.
14. Seeders: `MunicipioSeeder`, `ResponsabilidadSeeder` (idempotentes, `insertOrIgnore`)

Los índices parciales/por expresión se crean con `DB::statement(...)` dentro de la migración y se prueban en una prueba de esquema.

Las equivalencias con el esquema del sistema anterior (SQLite) están en `doc/10-migracion-de-datos.md`.

## 7. Formato de los archivos de mapa (RF-MAP-04, D-6)

Los mapas no van en la base de datos: son archivos estáticos en `public/geo/`. Este formato toma como base el de San Martín (Meta). **Todo municipio nuevo debe llegar en este mismo formato**; agregarlo no cambia código.

### 7.1 Archivos y nombres
| Archivo | Contenido | Ejemplo |
|---|---|---|
| `public/geo/{departamento}.json` | Límites de los municipios del departamento (nivel 1 del mapa) | `public/geo/meta.json` |
| `public/geo/{departamento}/{municipio}.json` | Veredas, casco urbano y barrios de un municipio (niveles 2 y 3) | `public/geo/meta/san-martin.json` |
| `public/geo/{departamento}/{archivo de fondo}` | Plano del casco urbano, opcional | `public/geo/meta/san-martin-barrios.jpg` |

`{departamento}` y `{municipio}` se escriben como en la tabla `municipios`, pero sin tildes, en minúsculas y con guiones en lugar de espacios y signos ("San Martín" → `san-martin`, "Bogotá D.C." → `bogota-d-c`). JSON en UTF-8.

### 7.2 Reglas comunes
- **`formato`**: siempre `1`. Si el formato cambia, sube el número y la aplicación rechaza versiones que no conoce.
- **`lienzo`**: `[ancho, alto]` en enteros. Todas las coordenadas del archivo están en esas unidades. El origen está arriba a la izquierda, x crece hacia la derecha, y crece hacia abajo y el norte queda arriba. Se recomienda un lado mayor entre 900 y 3000.
- **`trazado`**: contorno de la zona como datos de trazado SVG (el atributo `d` de un `<path>`). Solo admite comandos absolutos de líneas rectas: `M`, `L`, `H`, `V` y `Z`, o pares de coordenadas seguidos después de un `M`. No admite curvas ni comandos relativos.
  - Coordenadas con un decimal como máximo, siempre dentro del lienzo.
  - Cada contorno se cierra con `Z`.
  - Una zona con **varias partes** (dos manzanas separadas con el mismo nombre) o con un **hueco** lleva varios contornos en el mismo trazado. Se dibuja con `fill-rule: evenodd`. **Nunca** se repite el nombre en dos zonas.
- **`rotulo`**: `[x, y]` es el punto donde se escribe el nombre. Debe caer dentro de la parte más grande de la zona.
- **`nombre`**: nombre oficial con mayúsculas y tildes, como debe aparecer en Listas ("Brisas del Manacacías", "IV Centenario"). Las veredas van sin la palabra "Vereda" (la aplicación la agrega al cargarlas como oficiales, RF-LIS-07).
  - Dentro de un mismo nivel no se pueden repetir los nombres, una vez normalizados según RF-MAP-03.
- **`alias`** (opcional): otros nombres con que la gente escribe la zona. Ejemplo: `["Cuarto Centenario", "4 Centenario"]`. Sirven para encontrar la zona, pero no se cargan como oficiales. Un alias no puede coincidir con el nombre ni con el alias de otra zona del mismo nivel.
- **`fuente`**: obligatoria. Es la entidad y el documento de donde salió el plano; se muestra bajo el mapa.
- **`nota`** (opcional): describe las limitaciones del plano y se muestra en la ayuda. Ejemplo: "Barrios muy pequeños sin forma propia: Julio Díaz, Villa Natalia, Genezaret II. San Nicolás quedó dentro de Camoa."
- **Tamaño**: cada JSON pesa como máximo 300 KB (San Martín ≈ 50 KB). Los trazados se simplifican a una precisión de 1 unidad del lienzo. El tamaño de cada zona, que decide qué rótulos se muestran primero, lo calcula la aplicación a partir del trazado; no va en el archivo.

### 7.3 Contenido de cada archivo

**Departamento** (`meta.json`). Cada zona es un municipio y su `nombre` debe existir en `municipios` para ese departamento:
```json
{
  "formato": 1,
  "departamento": "Meta",
  "fuente": "DANE — Marco Geoestadístico Nacional (MGN)",
  "lienzo": [900, 900],
  "zonas": [
    { "nombre": "Villavicencio", "trazado": "M302.6,211.7L311.6,233.5L355.3,247.8…Z", "rotulo": [332.1, 256.1] }
  ]
}
```

**Municipio** (`meta/san-martin.json`). El archivo trae `veredas`, `barrios` o ambos.
- Sin `veredas` no hay nivel 2.
- Sin `barrios` no hay nivel 3.
- Los barrios oficiales que se cargan en Listas (RF-LIS-07) son los nombres de `veredas.zonas` y `barrios.zonas`.

```json
{
  "formato": 1,
  "departamento": "Meta",
  "municipio": "San Martín",
  "veredas": {
    "fuente": "División Político Administrativa — Secretaría de Planeación Municipal de San Martín",
    "lienzo": [1995, 756],
    "borde": "M72,10 76,10 79,12 …Z",
    "casco": { "trazado": "M126.0,123.5 128.0,123.5 …Z", "rotulo": [127.5, 147.8] },
    "zonas": [
      { "nombre": "Altamira", "trazado": "M774,202 776,205 770,215 …Z", "rotulo": [599, 275] }
    ]
  },
  "barrios": {
    "fuente": "Mapa de barrios y urbanizaciones de San Martín",
    "nota": "Barrios muy pequeños sin forma propia: Julio Díaz, Villa Natalia, Genezaret II. San Nicolás quedó dentro de Camoa.",
    "lienzo": [2756, 2290],
    "fondo": "san-martin-barrios.jpg",
    "zonas": [
      { "nombre": "IV Centenario", "alias": ["Cuarto Centenario", "4 Centenario"], "trazado": "M…Z", "rotulo": [1210, 980] },
      { "nombre": "Los Molinos", "trazado": "M…Z M…Z", "rotulo": [1460, 1320] }
    ]
  }
}
```
- **`veredas.borde`**: contorno del municipio, solo para dibujar. Obligatorio si hay veredas.
- **`veredas.casco`**: área del casco urbano en el nivel 2, con `trazado` y `rotulo`. Obligatorio si hay veredas. En el nivel 2 el casco suma los registros de todos los barrios.
- **`barrios.fondo`** (opcional): plano oficial en gris, guardado junto al JSON.
  - Formato JPG, PNG o WebP, con las medidas exactas del `lienzo` y un peso máximo de 1 MB.
  - Solo se descarga al abrir el nivel 3.
  - Si no hay fondo, los barrios se dibujan sobre un fondo neutro.

### 7.4 Validación
`php artisan mapas:validar [archivo]` revisa un archivo, o todos los de `public/geo/` si no se indica ninguno. Lista los problemas por zona y termina con error si encuentra alguno:
- El nombre del archivo coincide con `departamento` y `municipio`, y estos existen en `municipios`.
- Todos los campos obligatorios están presentes y `formato` es una versión conocida.
- Cada trazado es válido: solo usa los comandos permitidos, sus contornos están cerrados y sus coordenadas caen dentro del lienzo.
- Cada rótulo cae dentro de su zona.
- No hay nombres ni alias repetidos dentro de un mismo nivel.
- Los nombres caben en la lista de barrios (RF-LIS-07): hasta 100 caracteres los barrios y 93 las veredas, que se cargan como "Vereda {nombre}".
- En el archivo de departamento, informa qué municipios de la tabla no tienen zona y qué zonas no corresponden a ningún municipio.
- El fondo existe, tiene las medidas del lienzo y no supera el peso máximo.

Una prueba automática ejecuta la validación sobre todos los archivos del repositorio, así que un mapa con errores no llega a producción.

### 7.5 Cómo se produce un mapa nuevo
La aplicación siempre lee el JSON de §7.3, pero casi nunca es lo que se recibe. Lo que hay que entregar depende de la fuente:

| Fuente | Qué se entrega | Cómo se convierte | Exactitud |
|---|---|---|---|
| **Datos geográficos** (Shapefile, GeoJSON o KML) de la alcaldía, el IGAC o el DANE | Una capa de veredas y otra de barrios, cada una con una columna con el nombre de la zona, y el límite del municipio. Para un departamento, la capa de municipios del Marco Geoestadístico Nacional del DANE. | `mapas:importar` (§7.6) | Alta: son los límites oficiales. |
| **Plano oficial en PDF o imagen** (lo común en municipios pequeños; así se hizo San Martín) | El PDF del plano de veredas y el del plano de barrios en la mejor calidad posible (el PDF original de ArcMap o AutoCAD si existe; si no, escaneado a 300 ppp o más) y la lista oficial de nombres, si existe. | Vectorización asistida (§7.7) | Aproximada: sirve para colorear zonas, no para medir distancias ni áreas. |

Si se tienen las dos fuentes, se prefieren los datos geográficos. Antes de importar, el Shapefile o el KML se convierte a GeoJSON con QGIS ("Exportar → Guardar objetos como", formato GeoJSON, sistema de referencia EPSG:4326) o con `ogr2ogr -f GeoJSON -t_srs EPSG:4326 salida.geojson entrada.shp`.

### 7.6 Importador de GeoJSON
```
php artisan mapas:importar Meta "San Martín" --veredas=veredas.geojson --barrios=barrios.geojson \
    --borde=limite.geojson --nombre=NOMBRE_VER --casco="Zona urbana" --fuente="IGAC, cartografía 1:25.000"
php artisan mapas:importar Meta --municipios=mgn_meta.geojson --nombre=MPIO_CNMBR --fuente="DANE — MGN"
```
- **Entrada:** GeoJSON en longitud y latitud (WGS 84), con geometrías `Polygon` o `MultiPolygon`. `--nombre` indica qué propiedad trae el nombre de la zona (por defecto `NOMBRE`); si la capa de barrios lo trae en otra, se indica con `--nombre-barrios`. Si ninguna geometría trae esa propiedad, el archivo se rechaza; las que no tienen nombre o no son polígonos se descartan y se cuentan en el resumen.
- **Proyección:** proyecta las coordenadas con la latitud media del mapa (a escala de un municipio la deformación no se nota) y las escala al lienzo.
  - El lado mayor mide 1600 por defecto (se cambia con `--lado`), se conserva la proporción y se deja un margen del 2 %.
  - Veredas, borde y casco comparten el mismo lienzo. Los barrios tienen el suyo, ajustado a la capa de barrios (el casco urbano).
- **Limpieza:**
  - Simplifica los contornos con una tolerancia de 1 unidad del lienzo y redondea a un decimal.
  - Une en una sola zona las geometrías que tienen el mismo nombre, como partes separadas.
  - Calcula el punto del rótulo dentro de la parte más grande de cada zona.
  - Copia el nombre tal como viene en la capa. Los alias y la `nota` se agregan después, a mano.
- **Casco urbano y borde:**
  - `--casco` dice qué zona de la capa de veredas es el casco urbano (obligatorio si hay veredas). Esa zona se separa de las veredas.
  - `--borde` es el límite del municipio y es obligatorio si hay veredas. También puede salir de la capa de municipios del Marco Geoestadístico Nacional.
  - Sin un fondo georreferenciado, los barrios importados se dibujan sobre un fondo neutro.
- **Salida:** escribe el archivo en `public/geo/` con el nombre de §7.1 (`--forzar` para reemplazar uno existente), ejecuta `mapas:validar` y muestra un resumen: zonas, partes unidas y geometrías sin nombre o descartadas.
- Está hecho en PHP puro, sin librerías de SIG, porque solo necesita leer JSON, proyectar, simplificar y calcular el rótulo.

### 7.7 Vectorización asistida desde un plano en PDF o imagen
Es un trabajo de una sola vez, fuera de la aplicación, con ayuda de Claude Code y Python (por ejemplo, PyMuPDF, Pillow y OpenCV):
1. **Preparar:** si el PDF es vectorial (exportado de ArcMap o AutoCAD), se extraen directamente las líneas de los límites y los textos, que es lo más exacto. Si no, la página se convierte en una imagen de 300 ppp o más.
2. **Separar las zonas:**
   - En el plano de veredas, por color, comparando con la leyenda.
   - En el de barrios, por el color de la línea de los límites (en San Martín, rojo).
   - Después se limpia el ruido y se cierran los huecos de las líneas.
3. **Trazar y nombrar:** se sacan los contornos, se simplifican y cada zona recibe el nombre que se lee en el plano, comparándolo con la lista oficial. Las zonas sin nombre o con nombre dudoso se anotan.
4. **Escribir el JSON** de §7.3:
   - El lienzo tiene las medidas de la imagen trabajada (o una escala de ella).
   - El fondo puede ser el mismo plano aclarado y en gris, de máximo 1 MB.
   - En `nota` se anotan las limitaciones, por ejemplo barrios sin forma propia o zonas que quedaron unidas.
5. **Revisar:**
   - `mapas:validar`.
   - Una persona superpone el dibujo sobre el plano y comprueba zona por zona el nombre y el límite.
   - Se comparan los nombres con la lista oficial, para que no falte ni sobre ninguno.

Los programas que se usen para convertir no forman parte de la aplicación. Si se guardan, van fuera de `app/`, en una carpeta de herramientas. Lo que entra al proyecto es el JSON, el fondo y la `nota`.
