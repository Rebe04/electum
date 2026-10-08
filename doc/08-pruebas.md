# 08 · Estrategia de pruebas

## 1. Pirámide

| Nivel | Herramienta | Alcance | Meta |
|---|---|---|---|
| Unitarias | Pest | Normalizadores, `MesasParser`, `Codigos`, `ClaveTemporal`, `LectorHoja` (CSV/XLSX), `ExcelWriter` (reabrir archivo), alertas Día E | 100 % de ramas en `Support/` |
| Feature (HTTP) | Pest + `RefreshDatabase` (PostgreSQL real en CI) | Cada RF; **105 verificaciones de paridad** del legado | ≥ 80 % en `Services/` y controladores |
| Componentes | Vitest + Testing Library | `SelectorLugar`, `EstadoCedula`, indicador de cuadre E-14, cola offline (con `fake-indexeddb`), `TablaInforme` totales | Componentes críticos |
| E2E móvil | Playwright (viewport 360 × 740, Chromium y WebKit) | Login + cambio de clave, registrar con duplicado, importar Excel, flujo testigo con modo avión, tablero Día E | Flujos críticos |
| Carga | k6 o Playwright paralelo | Día E: N testigos enviando fotos | Antes de cada elección |
| Accesibilidad | `@axe-core/playwright` | Páginas principales | 0 violaciones serias |

Base de datos de pruebas: **PostgreSQL** (no SQLite) para validar índices parciales, `ILIKE`, `AT TIME ZONE` y agregaciones. Zona horaria congelada con `Carbon::setTestNow()` / `travelTo()` para "hoy" y "últimos 7 días".

## 2. Escenario base compartido (port de `scripts/prueba.js`)

Un `ScenarioSeeder`/helper de Pest reproduce el guion del legado para que las pruebas sean comparables:

- Admin `admin` (clave inicial `Inicial123`, cambia a `AdminNueva2026`).
- Puestos: "I.E. Colegio Central", "Escuela La Esperanza", "Coliseo Municipal" (San Martín, Meta). Barrios: "Centro", "El Bosque", "Vereda La Castañeda".
- Coordinadores C-001 "Coordinadora Uno", C-002 "Coordinador Dos". Líderes por carga masiva: L-001 (C-001), L-002 (C-001, sin teléfono), L-003 (C-002).
- Persona base: "María Fernanda López", cédula `1.122.334.455`, teléfono `310 555 1234`.

Helpers: `ingresar($usuario, $clave, $nueva)` (login + cambio obligatorio), `comoRol()`, `crearXlsx(filas)` (usa `ExcelWriter`), `jpgFalso()` (FF D8 FF E0 + 400 bytes).

## 3. Mapeo de paridad (105 verificaciones)

Cada fila es una prueba Pest con el mismo nombre (en español) que el `paso()` del legado. Archivo sugerido: `tests/Feature/Paridad/<Grupo>Test.php`.

### Acceso y seguridad — `AccesoTest`
| ID | Verificación | RF |
|---|---|---|
| T-001 | sin sesión no hay datos (401 / redirect a login) | RF-AUT-02 |
| T-002 | clave errada rechazada (401 "Usuario o contraseña incorrectos.") | RF-AUT-01 |
| T-003 | admin cambia la clave inicial y entra (antes del cambio, `/registros` ⇒ 403/redirect `cambiar_clave`) | RF-AUT-04/05 |
| T-004 | petición desde otro sitio bloqueada (sin token CSRF / `Origin` ajeno ⇒ 419 o 403) | RNF-04 |

### Catálogos — `CatalogosTest`
| T-005 | 3 puestos y 3 barrios cargados | RF-LIS-02 |
| T-006 | municipio predeterminado: San Martín (Meta), y los puestos quedan en él | RN-13 |
| T-007 | responsabilidades de testigo precargadas (≥ 4) | RF-LIS-05 |

### Usuarios — `UsuariosTest`
| T-008 | códigos automáticos de coordinador (C-001, C-002) | RF-USU-01/03 |
| T-009 | carga masiva de 3 líderes | RF-USU-04 |
| T-010 | carga masiva rechaza coordinador inexistente (400, 1 error) | RF-USU-04 |

### Registro y campos obligatorios — `RegistroTest`
| T-011 | falta teléfono → rechazado | RF-REF-01 |
| T-012 | falta autorización → rechazado | RF-REF-03 |
| T-013 | registro sin mesa se permite (`duplicado = false`) | RF-REF-03 |
| T-014 | mismo líder no puede repetir cédula (`codigo = propio`) | RF-REF-03 |

### Duplicados — `DuplicadosRegistroTest`
| T-015 | verificación avisa duplicado sin decir quién (respuesta solo `{estado}`) | RF-REF-04 |
| T-016 | sin confirmar → pide confirmación (409 `duplicado`, el mensaje no contiene "L-001" ni "Uno") | RF-REF-03 |
| T-017 | confirmado → se registra marcado como duplicado | RF-REF-03 |
| T-018 | líder de otro coordinador también puede registrarlo | RF-REF-03 |
| T-019 | líder ve su registro marcado duplicado, sin datos del otro (`otros` ausente) | RF-REF-05, RN-15 |

### Visibilidad por rol — `VisibilidadTest`
| T-020 | líder 1 ve solo sus 2 registros | RN-02 |
| T-021 | líder 2 ve solo el suyo | RN-02 |
| T-022 | coordinador 1 ve lo de L-001 y L-002 (3) | RN-02 |
| T-023 | coordinador 2 ve solo lo de L-003 (1) | RN-02 |
| T-024 | admin ve todo (4) | RN-02 |
| T-025 | líder no puede editar registro ajeno (404) | RN-05 |
| T-026 | líder no puede exportar (403) | RF-INF-04 |
| T-027 | líder no ve informe de cruces (404) | RF-INF-03 |
| T-028 | coordinador no crea usuarios (403) | RF-USU-03 |

### Edición por coordinador — `EdicionCoordinadorTest`
| T-029 | coordinador corrige la mesa de su líder | RF-REF-06 |
| T-030 | coordinador no puede editar lo de otro coordinador (404) | RF-REF-06 |
| T-031 | el líder ve la corrección | RF-REF-05 |
| T-032 | coordinador también registra | RF-REF-03 |

### Cruces e informes — `CrucesInformesTest`
| T-033 | coordinador 1 ve el cruce con los 3 líderes y sus nombres | RF-DUP-01 |
| T-034 | coordinador 1 no puede resolver (involucra a C-002) | RF-DUP-01 |
| T-035 | resolución bloqueada para coordinador fuera de alcance (403) | RF-DUP-02 |
| T-036 | informe de duplicados muestra con quién (veces 3, L-001 y L-003) | RF-INF-03 |
| T-037 | resumen: 5 registros, 3 personas únicas, 1 duplicada | RF-INF-02 |
| T-038 | por barrio cuenta personas únicas (Centro = 2) | RF-INF-03 |
| T-039 | por líder (coord 1) incluye a sus líderes y a él mismo (3 filas, L-001 = 2) | RF-INF-03 |
| T-040 | por coordinador solo para admin (coord 404; admin 2 filas) | RF-INF-03 |
| T-041 | admin resuelve el cruce a favor de L-002 | RF-DUP-02 |
| T-042 | ya no quedan cruces | RF-DUP-01 |
| T-043 | L-001 ya no ve a esa persona (total 1) | RF-DUP-02 |

### Exportación a Excel — `ExportacionTest`
| T-044 | archivo Excel generado (`exportar/completo` por coordinador, empieza por `PK`; además: hojas esperadas y sin "Por coordinador") | RF-INF-04/05 |
| T-045 | auditoría registra exportación y resolución | RF-AUD-02 |

### Municipio de inscripción — `MunicipioTest`
| T-046 | sin municipio → rechazado | RF-REF-02 |
| T-047 | otro municipio sin puestos cargados → puesto escrito a mano | RF-REF-02 |
| T-048 | en San Martín el puesto debe ser de la lista | RF-REF-02 |
| T-049 | puesto de otro municipio rechazado | RF-REF-02 |
| T-050 | informe por municipio (2 filas, incluye San Martín) | RF-INF-03 |
| T-051 | catálogo con municipios usados | RF-REF-11 |

### Testigos electorales — `TestigosTest`
| T-052 | líder no accede a testigos (403) | RF-TES |
| T-053 | coordinador registra testigo con mesas 1-3 (sin avisos) | RF-TES-04 |
| T-054 | aviso de mesa ya asignada (`Mesa(s) 3 …`) | RF-TES-02 |
| T-055 | cédula de testigo repetida bloqueada (409) | RF-TES-01 |
| T-056 | mesa fuera del rango del puesto bloqueada (400) | RF-TES-02 |
| T-057 | coordinador ve solo sus testigos (1) y admin todos (2) | RN-04 |
| T-058 | cobertura: 4 de 6 mesas, faltan 5 y 6, mesa 3 repetida | RF-TES-08 |
| T-059 | Excel de testigos | RF-TES-09 |

### Ficha del líder — `FichaTest`
| T-060 | el líder no puede ver fichas (403) | RF-FIC-01 |
| T-061 | coordinador de otro equipo no ve la ficha (404) | RF-FIC-01 |
| T-062 | ficha sin autorización de datos → rechazada | RF-FIC-03 |
| T-063 | su coordinador completa la ficha (cédula y mesa guardadas) | RF-FIC-03 |
| T-064 | avisa que la cédula del líder también es referido | RF-FIC-02 |
| T-065 | foto que no es imagen → rechazada | RF-FIC-04 |
| T-066 | sube la foto del líder | RF-FIC-04 |
| T-067 | el administrador ve la foto (primer byte 0xFF) | RF-FIC-04 |
| T-068 | otro coordinador no puede ver la foto (404) | RF-FIC-04 |
| T-069 | cédula de ficha repetida en otro usuario → rechazada (409) | RF-FIC-03 |
| T-070 | Excel de fichas | RF-FIC-05 |

### Carga desde Excel — `ImportacionTest`
| T-071 | plantilla descargable | RF-IMP-01 |
| T-072 | vista previa: 2 nuevos, 1 de otro líder, 3 con error | RF-IMP-04/06 |
| T-073 | los errores dicen fila y motivo (fila 4 barrio; "repetida en el archivo") | RF-IMP-04 |
| T-074 | sin autorización no guarda | RF-IMP-06 |
| T-075 | guarda nuevos + duplicado marcado (3) | RF-IMP-06 |
| T-076 | al repetir el archivo, nada se duplica para el mismo líder (0 nuevos, 3 ya registrados) | RF-IMP-06 |
| T-077 | también lee CSV (`;`) | RF-IMP-02 |
| T-078 | coordinador no carga a nombre de líder ajeno | RF-IMP-05 |
| T-079 | archivo sin columnas obligatorias → error claro ("Faltan columnas") | RF-IMP-03 |

### Registraduría — `RegistraduriaTest`
| T-080 | enlace oficial configurado (`registraduria.gov.co` en props) | RF-REF-10 |

### E-14 y día de la elección — `DiaETest`
| T-081 | candidatos del E-14 cargados (2) | RF-LIS-06 |
| T-082 | el coordinador da acceso a su testigo (usuario `T-nnn`) | RF-TES-06 |
| T-083 | otro coordinador no puede dar acceso a ese testigo (404) | RF-TES-06 |
| T-084 | el testigo no ve referidos ni catálogos (403) | RN-16 |
| T-085 | el testigo no aparece en la lista de usuarios | RF-USU-02 |
| T-086 | ve solo sus mesas asignadas (1, 2, 3) y 2 candidatos | RF-DIA-02 |
| T-087 | mesa no asignada → rechazada | RF-DIA-04 |
| T-088 | sin foto → rechazada | RF-DIA-04 |
| T-089 | falta un número → rechazada | RF-DIA-04 |
| T-090 | reporta mesa 1 (cuadra, sin alertas) | RF-DIA-04 |
| T-091 | reenvío del mismo reporte no lo duplica (`repetido`) | RF-DIA-04 |
| T-092 | mesa 2 descuadrada → 2 alertas (suma y más votos que sufragantes) | RF-DIA-06 |
| T-093 | corrige la mesa 2 sin tomar otra foto | RF-DIA-04 |
| T-094 | tablero: 3 mesas reportadas de 6 | RF-DIA-07 |
| T-095 | consolidado suma la última versión de cada mesa (120 + 90 + 55 = 265) | RF-DIA-07 |
| T-096 | alerta cuando dos testigos difieren en la misma mesa | RF-DIA-06 |
| T-097 | el administrador ve la foto del E-14 | RF-DIA-08 |
| T-098 | detalle del reporte con votos por candidato (2) | RF-DIA-08 |
| T-099 | coordinador ve solo reportes de sus testigos; otro coordinador no ve la foto (404) | RN-04 |
| T-100 | líder no ve el tablero del día E (403) | RF-DIA-07 |
| T-101 | Excel del día E | RF-DIA-09 |
| T-102 | testigo con reportes no se puede eliminar | RF-TES-07 |
| T-103 | testigo retirado pierde el acceso al instante (401) | RF-TES-05 |

### Cuentas — `CuentasTest`
| T-104 | coordinador no restablece claves de líderes ajenos (403) | RF-USU-06 |
| T-105 | usuario desactivado pierde la sesión al instante (401) | RF-USU-05 |

> Nota sobre T-095: el legado ordena por `COALESCE(actualizado_en, creado_en)` con milisegundos; en la prueba se usa `travel(1)->seconds()` entre envíos para que el orden sea determinista.

## 4. Pruebas adicionales (más allá del legado)

| Grupo | Casos |
|---|---|
| Login | usuario en minúsculas (`l-002`); bloqueo al 5.º intento y mensaje de cuenta bloqueada; límite por IP (31.º intento ⇒ 429); hash de relleno (usuario inexistente audita `login_fallido` con `usuario: …`). |
| Sesión | expiración por inactividad (> 8 h) y por máximo (> 3 días con `travel`); cambio de clave cierra otras sesiones y conserva la actual; "Cerrar sesiones" del admin. |
| Ruta *default deny* | recorrer rutas autenticadas y verificar 403/redirect para testigo, salvo lista blanca. |
| Usuarios | no quitarse admin a sí mismo; último admin activo; coordinador degradado libera líderes; cambio de código con conflicto ⇒ 409. |
| Referidos | edición de descartado ⇒ 400; reasignación fuera de alcance ⇒ 400; restaurar con conflicto ⇒ 409; búsqueda con `%`/`_` escapados; paginación de 50. |
| Informes | cada informe con filtros (municipio, barrio, puesto, líder, coordinador) contra cifras esperadas; "hoy" en límite de medianoche Colombia (23:30 local = 04:30 UTC del día siguiente). |
| Importación | `.xls` rechazado; CSV Latin-1 con tildes; separador tab; municipio homónimo sin departamento; > 5000 filas. |
| Testigos | parser de mesas (casos inválidos y límites 60); retirar/reactivar sincroniza usuario. |
| Día E | sin candidatos ⇒ 400; sufragantes opcional; mesa libre cuando el puesto no tiene mesas (> 500 ⇒ 400); testigo inactivo ⇒ 403 con mensaje; consolidado incluye candidato inactivo con votos; porcentaje con 1 decimal. |
| Seguridad | cabeceras presentes en todas las respuestas; fotos con `Cache-Control: private, no-store`; foto de 2 MB en ficha ⇒ 413; archivo con extensión `.jpg` pero contenido de texto ⇒ 400. |
| Auditoría | cada acción de RF-AUD-02 + MEJORA-01 se registra con su detalle. |
| Excel | reabrir cada archivo exportado y verificar: nombres de hoja, título fila 1, encabezado fila 3, tipos numéricos, autofiltro, panel congelado. |

## 5. E2E (Playwright, móvil)

1. **Primer ingreso**: admin con clave inicial → cambio obligatorio → inicio en "Registrar".
2. **Registrar con duplicado**: líder 2 registra cédula de líder 1 → aviso ámbar al salir del campo → modal "Persona ya registrada" → "Registrado (marcado como duplicado)".
3. **Importar**: descargar plantilla, subir archivo con errores, ver KPIs y tabla de errores, guardar.
4. **Testigo offline**: login testigo → Mis mesas → mesa 1 con foto (archivo de prueba) y votos → enviada; `setOffline(true)` → mesa 2 → "Pendiente de envío"; recargar página sin red (service worker) → sigue visible; `setOffline(false)` → "Enviada" y tablero muestra 2 mesas.
5. **Tablero**: admin abre Día E, espera el *polling*, abre "Ver E-14".

## 6. Comparación con el legado (opcional, recomendada en F8/F12)

Script que levanta el legado (`npm start` con `DATA_DIR` temporal) y la app Laravel, ejecuta el mismo guion de datos en ambos y compara las respuestas de informes, resumen y tablero Día E (normalizando nombres de campos). Útil para detectar diferencias de agregación SQLite/PostgreSQL.
