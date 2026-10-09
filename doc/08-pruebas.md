# 08 · Estrategia de pruebas

## 1. Pirámide

| Nivel | Herramienta | Alcance | Meta |
|---|---|---|---|
| Unitarias | Pest | Normalizadores, `MesasParser`, `GenerarCodigo`, `GenerarClaveTemporal`, `LectorHoja` (CSV/XLSX), `ExcelWriter` (reabrir el archivo), alertas Día E | 100 % de ramas en `Support/` |
| Arquitectura | Pest (`arch()`) | Convenciones del proyecto (§3) | Siempre en verde |
| Feature (HTTP) | Pest + `RefreshDatabase` (PostgreSQL real en CI) | Cada RF, por módulo, con el flujo completo petición → respuesta → base de datos | ≥ 80 % en acciones y controladores |
| Componentes | Vitest + Testing Library | `SelectorLugar`, `EstadoCedula`, indicador de cuadre E-14, cola offline (con `fake-indexeddb`), `TablaInforme` totales | Componentes críticos |
| E2E móvil | Playwright (viewport 360 × 740, Chromium y WebKit) | Flujos críticos (§6) | Flujos críticos |
| Carga | k6 o Playwright paralelo | Día E: N testigos enviando fotos | Antes de cada elección |
| Accesibilidad | `@axe-core/playwright` | Páginas principales | 0 violaciones serias |

Base de datos de pruebas: **PostgreSQL** (no SQLite) para validar índices parciales, `ILIKE`, `AT TIME ZONE` y agregaciones. El tiempo se controla con `freezeTime()` / `travelTo()` para "hoy" y "últimos 7 días".

## 2. Cómo se escriben las pruebas de *feature*

- **Ubicación:** `tests/Feature/<Modulo>/<Accion>Test.php` (por ejemplo `tests/Feature/Acceso/IngresoTest.php`, `tests/Feature/Referidos/RegistrarReferidoTest.php`).
- **Agrupación por requisito:** cada archivo usa `describe('RF-REF-03 · Registrar', function () { ... })` (o `->group('RF-REF-03')`), de modo que `php artisan test --filter=RF-REF-03` ejecuta todo lo que verifica ese RF. Los nombres de las pruebas describen el comportamiento, en español ("rechaza una cédula repetida del mismo líder").
- **Independencia:** cada prueba arma sus propios datos con **factories y estados** (`Usuario::factory()->lider()->create()`); ninguna depende del orden ni de datos que dejó otra. No hay un escenario compartido secuencial.
- **Helpers estándar de Laravel y Pest:** `actingAs`, `withSession`, `assertInvalid` / `assertSessionHasErrors`, `assertInertia`, `assertInertiaFlash`, `assertDatabaseHas`, `assertForbidden` / `assertNotFound`, `Storage::fake`, `Event::fake` + `assertDispatched`, `freezeTime` / `travelTo`, *datasets* (roles × rutas). En Pest no se usa `$this`: se usan las funciones de `Pest\Laravel` (`get`, `post`, `actingAs`…). El helper `ingresarComo($usuario)` de `tests/Pest.php` deja una sesión válida (incluido `login_en`).
- **Autorización:** cada acción protegida tiene una prueba de rol no permitido (403) y, si hay alcance, de registro fuera de alcance (404).
- **Auditoría:** una prueba por acción del catálogo RF-AUD-02, con `Event::fake()` para el evento y una prueba de integración que verifica la fila en `auditoria`.
- **Sesiones múltiples:** basta comprobar las filas de `sessions` o la cadena `AuthenticateSession`; no se simula un navegador.
- **Archivos:** `Storage::fake('local')` y `UploadedFile::fake()->image(...)`; los Excel exportados se reabren con OpenSpout para verificar hojas, título, encabezado y tipos.

## 3. Pruebas de arquitectura

`tests/Feature/ArquitecturaTest.php` hace cumplir con `arch()`: `declare(strict_types=1)` en `app/`; sin `dd`, `dump` ni `ray`; los controladores no usan `DB::` ni consultas Eloquent directas (lo hacen las acciones y los *scopes*); las acciones viven en `App\Actions` con método `handle()`; no hay referencias a archivos del sistema anterior; toda ruta autenticada tiene `can:` o está en la lista de rutas comunes (doc 05 §1).

## 4. Lista de comprobación de comportamientos por requisito

Cada línea es un comportamiento que debe tener al menos una prueba de *feature* (o unitaria, si no depende de HTTP). Está escrita en palabras, sin depender de ningún guion anterior. Las líneas marcadas **"escenario propio pendiente (Tarea 3)"** necesitan una cifra o un archivo que la spec todavía debe definir (doc 02, reglas de informes, importación y Día E); su prueba trae su propio escenario de datos con las cifras calculadas a mano.

### Acceso y seguridad (`tests/Feature/Acceso/`)
- RF-AUT-02: sin sesión no se obtiene ningún dato; se lleva al ingreso.
- RF-AUT-01: una clave errada se rechaza con el mensaje de credenciales incorrectas, sin revelar si el usuario existe.
- RF-AUT-04/05: el administrador con clave temporal es llevado a cambiarla y, antes del cambio, cualquier otra pantalla lo redirige a esa; tras cambiarla entra.
- RNF-04: una petición de otro sitio sin token CSRF no ejecuta la acción (419 con aviso).

### Catálogos (`tests/Feature/Listas/`)
- RF-LIS-02: se pueden cargar puestos y barrios (escenario propio pendiente (Tarea 3): cantidades de un conjunto de datos de ejemplo).
- RN-13: el municipio predeterminado existe y los puestos nuevos quedan en él.
- RF-LIS-05: las responsabilidades de testigo vienen precargadas (al menos cuatro).

### Usuarios (`tests/Feature/Usuarios/`)
- RF-USU-01/03: los códigos de coordinador se asignan en secuencia (`C-001`, `C-002`).
- RF-USU-04: la carga masiva crea los líderes indicados.
- RF-USU-04: la carga masiva rechaza un coordinador inexistente y no crea ninguno (todo o nada), indicando la línea.

### Registro (`tests/Feature/Referidos/`)
- RF-REF-01: sin teléfono se rechaza.
- RF-REF-03: sin la autorización de datos se rechaza.
- RF-REF-03: se permite registrar sin mesa; no queda marcado como duplicado.
- RF-REF-03: el mismo líder no puede repetir una cédula activa.

### Duplicados al registrar
- RF-REF-04: la verificación avisa "duplicado" sin decir con quién (la respuesta solo trae el estado).
- RF-REF-03: sin confirmar, un duplicado pide confirmación y el mensaje no contiene códigos ni nombres de otros líderes.
- RF-REF-03: confirmado, se registra marcado como duplicado.
- RF-REF-03: un líder de otro coordinador también puede registrar esa cédula.
- RF-REF-05, RN-15: el líder ve su registro marcado como duplicado, sin datos del otro (no se expone `otros`).

### Visibilidad por rol (`tests/Feature/Referidos/`)
- RN-02: un líder ve solo sus propios registros.
- RN-02: otro líder ve solo los suyos.
- RN-02: un coordinador ve los de sus líderes y los suyos.
- RN-02: otro coordinador ve solo los de su equipo.
- RN-02: el administrador ve todos.
- RN-05: un líder no puede editar un registro ajeno (404).
- RF-INF-04: un líder no puede exportar (403).
- RF-INF-03: un líder no ve el informe de cruces (404).
- RF-USU-03: un coordinador no crea usuarios (403).

### Edición por coordinador
- RF-REF-06: un coordinador corrige la mesa de un registro de su líder.
- RF-REF-06: un coordinador no puede editar lo de otro coordinador (404).
- RF-REF-05: el líder ve la corrección hecha por su coordinador.
- RF-REF-03: un coordinador también registra.

### Cruces e informes (`tests/Feature/Duplicados/`, `tests/Feature/Informes/`)
- RF-DUP-01: un coordinador ve el cruce con los líderes involucrados y sus nombres.
- RF-DUP-01: un coordinador no puede resolver un cruce que involucra a otro coordinador.
- RF-DUP-02: la resolución está bloqueada para un coordinador con algún registro fuera de su alcance.
- RF-INF-03: el informe de duplicados muestra con quién (veces y líderes) — escenario propio pendiente (Tarea 3).
- RF-INF-02: el resumen cuenta registros, personas únicas y duplicadas — escenario propio pendiente (Tarea 3).
- RF-INF-03: el informe por barrio cuenta personas únicas — escenario propio pendiente (Tarea 3).
- RF-INF-03: el informe por líder, visto por un coordinador, incluye a sus líderes y a él mismo — escenario propio pendiente (Tarea 3).
- RF-INF-03: el informe por coordinador es solo del administrador (un coordinador recibe 404) — escenario propio pendiente (Tarea 3).
- RF-DUP-02: el administrador resuelve el cruce a favor de un líder.
- RF-DUP-01: tras resolver ya no quedan cruces.
- RF-DUP-02: el líder descartado ya no ve a esa persona.

### Exportación a Excel (`tests/Feature/Informes/`)
- RF-INF-04/05: la exportación completa de un coordinador es un archivo Excel válido con las hojas esperadas y sin la hoja "Por coordinador".
- RF-AUD-02: la auditoría registra la exportación y la resolución de cruces.

### Municipio de inscripción
- RF-REF-02: sin municipio se rechaza.
- RF-REF-02: en un municipio sin puestos cargados, el puesto se escribe a mano.
- RF-REF-02: en un municipio con puestos cargados, el puesto debe ser de la lista.
- RF-REF-02: un puesto de otro municipio se rechaza.
- RF-INF-03: el informe por municipio agrupa por municipio — escenario propio pendiente (Tarea 3).
- RF-REF-11: el catálogo trae los municipios usados.

### Testigos electorales (`tests/Feature/Testigos/`)
- RF-TES: un líder no accede a testigos (403).
- RF-TES-04: un coordinador registra un testigo con mesas válidas, sin avisos.
- RF-TES-02: se avisa cuando una mesa ya está asignada a otro testigo.
- RF-TES-01: una cédula de testigo repetida se rechaza.
- RF-TES-02: una mesa fuera del rango del puesto se rechaza.
- RN-04: un coordinador ve solo sus testigos y el administrador todos.
- RF-TES-08: la cobertura indica mesas cubiertas, faltantes y repetidas — escenario propio pendiente (Tarea 3).
- RF-TES-09: la exportación de testigos es un Excel válido.

### Ficha del líder (`tests/Feature/Fichas/`)
- RF-FIC-01: un líder no puede ver fichas (403).
- RF-FIC-01: un coordinador de otro equipo no ve la ficha (404).
- RF-FIC-03: una ficha sin autorización de datos se rechaza.
- RF-FIC-03: el coordinador del líder completa la ficha (cédula y mesa quedan guardadas).
- RF-FIC-02: se avisa que la cédula del líder también figura como referido.
- RF-FIC-04: un archivo que no es imagen se rechaza.
- RF-FIC-04: se sube la foto del líder.
- RF-FIC-04: el administrador ve la foto (la respuesta es una imagen con `Cache-Control: private, no-store`).
- RF-FIC-04: otro coordinador no puede ver la foto (404).
- RF-FIC-03: una cédula de ficha repetida en otro usuario se rechaza.
- RF-FIC-05: la exportación de fichas es un Excel válido.

### Carga desde Excel (`tests/Feature/Importacion/`)
- RF-IMP-01: la plantilla se descarga.
- RF-IMP-04/06: la vista previa clasifica filas nuevas, de otro líder y con error — escenario propio pendiente (Tarea 3).
- RF-IMP-04: los errores indican fila y motivo — escenario propio pendiente (Tarea 3).
- RF-IMP-06: sin autorización de datos no guarda.
- RF-IMP-06: guarda los nuevos y el duplicado marcado — escenario propio pendiente (Tarea 3).
- RF-IMP-06: al repetir el mismo archivo no se duplica nada para el mismo líder.
- RF-IMP-02: también lee CSV con separador `;`.
- RF-IMP-05: un coordinador no carga a nombre de un líder ajeno.
- RF-IMP-03: un archivo sin las columnas obligatorias da un error claro.

### Registraduría
- RF-REF-10: el enlace oficial está configurado y llega a la página (prop `app.registraduria_url`).

### E-14 y día de la elección (`tests/Feature/DiaE/`)
- RF-LIS-06: los candidatos del E-14 se cargan y el testigo solo ve los activos.
- RF-TES-06: el coordinador da acceso a su testigo (usuario `T-nnn`).
- RF-TES-06: otro coordinador no puede dar acceso a ese testigo (404).
- RN-16: el testigo no ve referidos ni catálogos (403).
- RF-USU-02: el testigo no aparece en la lista de usuarios.
- RF-DIA-02: el testigo ve solo sus mesas asignadas y los candidatos activos.
- RF-DIA-04: una mesa no asignada se rechaza.
- RF-DIA-04: sin foto se rechaza (la primera vez).
- RF-DIA-04: si falta un número se rechaza.
- RF-DIA-04: una mesa que cuadra se reporta sin alertas.
- RF-DIA-04: reenviar el mismo reporte no lo duplica (respuesta de reintento).
- RF-DIA-06: una mesa descuadrada genera las dos alertas (la suma no cuadra y hay más votos que sufragantes).
- RF-DIA-04: se corrige una mesa sin tomar otra foto.
- RF-DIA-07: el tablero cuenta mesas reportadas sobre el total — escenario propio pendiente (Tarea 3).
- RF-DIA-07: el consolidado suma la última versión de cada mesa — escenario propio pendiente (Tarea 3).
- RF-DIA-06: se alerta cuando dos testigos difieren en la misma mesa.
- RF-DIA-08: el administrador ve la foto del E-14.
- RF-DIA-08: el detalle del reporte trae los votos por candidato.
- RN-04: un coordinador ve solo los reportes de sus testigos y otro coordinador no ve la foto (404).
- RF-DIA-07: un líder no ve el tablero (403).
- RF-DIA-09: la exportación del Día E es un Excel válido.
- RF-TES-07: un testigo con reportes no se puede eliminar.
- RF-TES-05: un testigo retirado pierde el acceso al instante.

### Cuentas (`tests/Feature/Usuarios/`)
- RF-USU-06: un coordinador no restablece claves de líderes ajenos (403).
- RF-USU-05: un usuario desactivado pierde la sesión al instante.

### Comportamientos adicionales
| Grupo | Casos |
|---|---|
| Ingreso | Usuario en minúsculas o mayúsculas es la misma cuenta; bloqueo de la cuenta al 5.º fallo (ni la clave correcta entra durante 15 minutos y no se audita de nuevo `cuenta_bloqueada`); límite por conexión (`throttle:login-ip`: el intento 31 vuelve al formulario con el error bajo el campo usuario); usuario inexistente audita `login_fallido`; la contraseña nunca se recorta. |
| Sesión | Expiración por inactividad y por límite absoluto de 3 días (`travelTo`); cambiar la clave cierra las demás sesiones y conserva la actual; "Cerrar sesiones" del administrador; una sesión terminada con la app abierta lleva al ingreso con el aviso "Su sesión terminó…" y `clearHistory`, y en una visita normal, sin aviso. |
| Rutas | Recorrido de rutas autenticadas: toda ruta tiene `can:` o es común; un testigo con clave temporal que abre una ruta de administración va a cambiar la clave, no a un 403. |
| Usuarios | No quitarse el rol de administrador a sí mismo; siempre queda un administrador activo; un coordinador degradado libera a sus líderes; un código en conflicto se rechaza. |
| Referidos | Editar un descartado se rechaza; reasignar fuera de alcance se rechaza; restaurar con conflicto se rechaza; búsqueda con `%`/`_` escapados; paginación de 50. |
| Informes | Cada informe con sus filtros (municipio, barrio, puesto, líder, coordinador) contra cifras esperadas; "hoy" en el límite de medianoche de Colombia (23:30 local = 04:30 UTC del día siguiente). |
| Importación | `.xls` rechazado; CSV Latin-1 con tildes; separador tabulación; municipio homónimo sin departamento; más de 5000 filas. |
| Testigos | Parser de mesas (casos inválidos y límite 60); retirar/reactivar sincroniza el usuario. |
| Día E | Sin candidatos no se reporta; sufragantes opcional; mesa libre cuando el puesto no tiene mesas definidas (límite 500); testigo inactivo no reporta; el consolidado incluye candidatos inactivos con votos; porcentaje con 1 decimal. |
| Seguridad | Cabeceras presentes en todas las respuestas; fotos con `Cache-Control: private, no-store`; foto de más de 1,5 MB en ficha se rechaza; archivo `.jpg` con contenido de texto se rechaza. |
| Auditoría | Cada acción de RF-AUD-02 (+ MEJORA-01) se registra con su detalle. |
| Excel | Reabrir cada archivo exportado y verificar nombres de hoja, título en la fila 1, encabezado en la fila 3, tipos numéricos, autofiltro y panel congelado. |

## 5. Cobertura de la lista

La lista de §4 reemplaza a cualquier catálogo numerado: la trazabilidad es por **ID de RF** (`describe('RF-…')`). Al cerrar cada fase se revisa que cada línea de §4 de sus módulos tenga su prueba; las líneas "escenario propio pendiente (Tarea 3)" se completan cuando doc 02 defina la cifra.

## 6. E2E (Playwright, móvil)

1. **Primer ingreso**: admin con clave inicial → cambio obligatorio → inicio en "Registrar".
2. **Registrar con duplicado**: el líder 2 registra la cédula del líder 1 → aviso ámbar al salir del campo → diálogo "Persona ya registrada" → "Registrado (marcado como duplicado)".
3. **Importar**: descargar la plantilla, subir un archivo con errores, ver KPIs y tabla de errores, guardar.
4. **Testigo offline**: ingreso del testigo → Mis mesas → mesa 1 con foto (archivo de prueba) y votos → enviada; `setOffline(true)` → mesa 2 → "Pendiente de envío"; recargar la página sin red (service worker) → sigue visible; `setOffline(false)` → "Enviada" y el tablero muestra 2 mesas.
5. **Tablero**: el admin abre Día E, espera el *polling* y abre "Ver E-14".
6. **Sesión terminada con la app abierta**: se desactiva al usuario desde otro contexto y se navega → ingreso con el aviso "Su sesión terminó…".
