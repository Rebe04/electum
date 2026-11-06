# 08 · Estrategia de pruebas

## 1. Pirámide

| Nivel | Herramienta | Alcance | Meta |
|---|---|---|---|
| Unitarias | Pest | Normalizadores, `MesasParser`, `GenerarCodigo`, `GenerarClaveTemporal`, `LectorHoja` (CSV/XLSX), `ExcelWriter` (reabrir el archivo), alertas Día E | 100 % de ramas en `Support/` |
| Arquitectura | Pest (`arch()`) | Convenciones del proyecto (§3) | Siempre en verde |
| Feature (HTTP) | Pest + `RefreshDatabase` (PostgreSQL real en CI) | Cada RF, por módulo, con el flujo completo petición → respuesta → base de datos | ≥ 80 % en acciones y controladores |
| Componentes | Vitest (`vp test`, jsdom) + Testing Library — `npm test` | `SelectorLugar`, `EstadoCedula`, indicador de cuadre E-14, cola offline (con `fake-indexeddb`), `TablaInforme` totales | Componentes críticos |
| E2E móvil | Playwright (viewport 360 × 740, Chromium y WebKit) | Flujos críticos (§6) | Flujos críticos |
| Carga | k6 (`tests/Carga/`, §8) | Día E: testigos enviando fotos, tablero y consultas a la vez | Antes de cada elección, en el servidor de pruebas |
| Accesibilidad | `@axe-core/playwright` | Páginas principales | 0 violaciones serias |

Base de datos de pruebas: **PostgreSQL** (no SQLite) para validar índices parciales, `ILIKE`, `AT TIME ZONE` y agregaciones. El tiempo se controla con `freezeTime()` / `travelTo()` para "hoy" y "últimos 7 días".

## 2. Cómo se escriben las pruebas de *feature*

- **Ubicación:** `tests/Feature/<Modulo>/<Accion>Test.php` (por ejemplo `tests/Feature/Acceso/IngresoTest.php`, `tests/Feature/Referidos/RegistrarReferidoTest.php`).
- **Agrupación por requisito:** cada archivo usa `describe('RF-REF-03 · Registrar', function () { ... })` (o `->group('RF-REF-03')`), de modo que `php artisan test --filter=RF-REF-03` ejecuta todo lo que verifica ese RF. Los nombres de las pruebas describen el comportamiento, en español ("rechaza una cédula repetida del mismo líder").
- **Pruebas de carga:** van en el grupo `rendimiento` (`->group('rendimiento')`), excluido en `phpunit.xml` porque el tiempo depende de la máquina; se corren a mano al cerrar la fase con `php artisan test --group=rendimiento` (F6: 100.000 referidos ⇒ listado < 300 ms).
- **Independencia:** cada prueba arma sus propios datos con **factories y estados** (`Usuario::factory()->lider()->create()`); ninguna depende del orden ni de datos que dejó otra. No hay un escenario compartido secuencial.
- **Helpers estándar de Laravel y Pest:** `actingAs`, `withSession`, `assertInvalid` / `assertSessionHasErrors`, `assertInertia`, `assertInertiaFlash`, `assertDatabaseHas`, `assertForbidden` / `assertNotFound`, `Storage::fake`, `Event::fake` + `assertDispatched`, `freezeTime` / `travelTo`, *datasets* (roles × rutas). En Pest no se usa `$this`: se usan las funciones de `Pest\Laravel` (`get`, `post`, `actingAs`…). El helper `ingresarComo($usuario)` de `tests/Pest.php` deja una sesión válida (incluido `login_en`).
- **Autorización:** cada acción protegida tiene una prueba de rol no permitido (403) y, si hay alcance, de registro fuera de alcance (404).
- **Auditoría:** una prueba por acción del catálogo RF-AUD-02, con `Event::fake()` para el evento y una prueba de integración que verifica la fila en `auditoria`.
- **Sesiones múltiples:** basta comprobar las filas de `sessions` o la cadena `AuthenticateSession`; no se simula un navegador.
- **Archivos:** `Storage::fake('local')` y `UploadedFile::fake()->image(...)`; los Excel exportados se reabren con OpenSpout para verificar hojas, título, encabezado y tipos.
- **Cliente:** pruebas en `resources/js/**/*.test.ts(x)` junto al archivo que prueban; importan de `vite-plus/test`.

## 3. Pruebas de arquitectura

`tests/Feature/ArquitecturaTest.php` hace cumplir con `arch()`: `declare(strict_types=1)` en `app/`; sin `dd`, `dump` ni `ray`; los controladores no usan `DB::` ni consultas Eloquent directas (lo hacen las acciones y los *scopes*); las acciones viven en `App\Actions` con método `handle()`; no hay referencias a archivos del sistema anterior; toda ruta autenticada tiene `can:` o está en la lista de rutas comunes (doc 05 §1).

## 4. Lista de comprobación de comportamientos por requisito

Cada línea es un comportamiento que debe tener al menos una prueba de *feature* (o unitaria, si no depende de HTTP). Está escrita en palabras, sin depender de ningún guion anterior. Las líneas que citan un **escenario** (L, I, C, P o E) usan los datos y las cifras esperadas de §7; cada prueba crea ese escenario desde cero con *factories* (por ejemplo con un helper `escenarioInformes()`), sin depender de otra prueba.

### Acceso y seguridad (`tests/Feature/Acceso/`)
- RF-AUT-02: sin sesión no se obtiene ningún dato; se lleva al ingreso.
- RF-AUT-01: una clave errada se rechaza con el mensaje de credenciales incorrectas, sin revelar si el usuario existe.
- RF-AUT-04/05: el administrador con clave temporal es llevado a cambiarla y, antes del cambio, cualquier otra pantalla lo redirige a esa; tras cambiarla entra.
- RNF-04: una petición de otro sitio sin token CSRF no ejecuta la acción (419 con aviso).
- RF-SIS-07: el menú de cada rol tiene exactamente sus pantallas en el orden de la spec; `/` lleva a la primera; una pantalla fuera del menú responde 403.
- RF-SIS-07 (D-9, Vitest): con cuatro pantallas o menos, la barra inferior las muestra todas y marca la actual; con más, tres fijas y "Menú" con todas agrupadas, marcado si la actual está dentro; el menú lateral agrupa en Operación, Equipo, Inteligencia y Sistema con "Mi cuenta" al final, y no muestra títulos de grupo en un menú corto.
- RF-CTA-01: Mi cuenta para los cuatro roles; cambiar la contraseña desde allí deja al usuario en Mi cuenta con el aviso.

### Catálogos (`tests/Feature/Listas/`)
- RF-LIS-02: se pueden cargar puestos y barrios; los repetidos del texto se unen y los existentes se cuentan como repetidos (escenario L: 3 + 1 + 1 puestos creados, 2 barrios).
- RN-13: el municipio predeterminado existe y los puestos nuevos quedan en él.
- RF-LIS-05: las responsabilidades de testigo vienen precargadas (al menos cuatro).

### Usuarios (`tests/Feature/Usuarios/`)
- RF-USU-01/03: los códigos de coordinador se asignan en secuencia (`C-001`, `C-002`).
- RF-USU-04: la carga masiva crea los líderes indicados.
- RF-USU-04: la carga masiva rechaza un coordinador inexistente y no crea ninguno (todo o nada), indicando la línea.
- RF-USU-04 (unidad): lectura de líneas: separador por línea, comillas, encabezado, líneas en blanco y tabulaciones al principio.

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
- RF-INF-03: el informe de duplicados muestra con quién: una fila, cédula 100, veces 3 y los tres líderes con su coordinador (escenario I).
- RF-INF-02: el resumen cuenta registros, personas únicas y duplicadas: admin 6 / 4 / 1, coordinador C-001 4 / 3 / 1, líder L-003 2 / 2 / 1 (escenario I).
- RF-INF-03: el informe por barrio cuenta personas únicas: Centro tiene 3 registros pero 2 personas (escenario I).
- RF-INF-03: el informe por líder, visto por un coordinador, incluye a sus líderes (también la inactiva, en cero) y a él mismo: 4 filas (escenario I).
- RF-INF-03: el informe por coordinador es solo del administrador (un coordinador recibe 404); el administrador ve C-001 con 4 registros y C-002 con 2 (escenario I).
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
- RF-INF-03: el informe por municipio agrupa por municipio: San Martín 3 personas / 4 registros, Granada 2 / 2 (escenario I).
- RF-REF-11: el catálogo trae los municipios usados.

### Testigos electorales (`tests/Feature/Testigos/`)
- RF-TES: un líder no accede a testigos (403).
- RF-TES-04: un coordinador registra un testigo con mesas válidas, sin avisos.
- RF-TES-02: se avisa cuando una mesa ya está asignada a otro testigo.
- RF-TES-01: una cédula de testigo repetida se rechaza.
- RF-TES-02: una mesa fuera del rango del puesto se rechaza.
- RN-04: un coordinador ve solo sus testigos y el administrador todos.
- RF-TES-08: la cobertura indica mesas cubiertas, faltantes y repetidas: Colegio Central 4 de 6, faltan "5, 6", repetida "3", 67 % (escenario C).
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
- RF-IMP-04/06: la vista previa clasifica las filas: 8 filas, 2 nuevas, 1 de otro líder, 1 ya registrada y 4 con error (escenario P).
- RF-IMP-04: los errores indican fila y motivo, solo el primero de cada fila: filas 6, 7, 9 y 10 con los motivos de §7 (escenario P).
- RF-IMP-06: sin autorización de datos no guarda.
- RF-IMP-06: guarda los nuevos y el duplicado marcado: 3 registros a nombre de L-001 (escenario P).
- RF-IMP-06: al repetir el mismo archivo no se duplica nada para el mismo líder.
- RF-IMP-02: también lee CSV con separador `;` (el escenario P guardado como CSV da las mismas cifras).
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
- RF-DIA-04: una foto del E-14 de más de 1,5 MB se rechaza; una de hasta 1,5 MB se acepta.
- RF-DIA-07: el tablero cuenta mesas reportadas sobre el total: admin 3 / 4 (75 %), coordinador C-001 2 / 4 (50 %) (escenario E).
- RF-DIA-07: el consolidado suma solo el reporte principal de cada mesa: Lista A 122 (58,9 %), Lista B 75 (36,2 %), urna 215 (escenario E).
- RF-DIA-07: con la misma hora exacta en dos reportes de una mesa, es principal el de id mayor (variante del escenario E).
- RF-DIA-06: se alerta cuando dos testigos difieren en la misma mesa.
- RF-DIA-08: el administrador ve la foto del E-14.
- RF-DIA-08: el detalle del reporte trae los votos por candidato.
- RN-04: un coordinador ve solo los reportes de sus testigos y otro coordinador no ve la foto (404).
- RF-DIA-07: un líder no ve el tablero (403).
- RF-DIA-09: la exportación del Día E es un Excel válido.
- RF-TES-07: un testigo con reportes no se puede eliminar.
- RF-TES-05: un testigo retirado pierde el acceso al instante.

### Mapa de la campaña (`tests/Feature/Mapa/`)
- RF-MAP-01: el administrador ve el mapa de toda la campaña; el coordinador, solo el de su equipo.
- RF-MAP-01: el líder, el testigo y el encuestador no ven el mapa (403).
- RF-MAP-01: el filtro de un coordinador o líder fuera del alcance responde como inexistente.
- RF-MAP-02: solo cuentan los referidos activos; los totales por municipio, por barrio (con líderes distintos) y los puestos del municipio predeterminado coinciden con el escenario I.
- RF-MAP-02 (D-7): con "El Prado" y "Barrio El Prado" en la lista y un mismo líder con registros en ambos, la zona El Prado suma los registros de las dos entradas y cuenta **1** líder.
- RF-MAP-03 (Pest, en el servidor): "Barrio El Libertador", "libertador" y "EL LIBERTADOR" caen en la misma zona; "Cuarto Centenario" = "IV Centenario" (alias del archivo); "Vereda La Castañeda" va a veredas; un nombre sin coincidencia queda en "no ubicados".
- RF-MAP-04 (D-6): con otro municipio predeterminado sin archivo no hay niveles 2 y 3 y se muestra "No hay mapa cargado para {Municipio}."; con un archivo de prueba para ese municipio, aparecen sin cambiar código.
- RF-MAP-04: `mapas:validar` pasa con todos los archivos de `public/geo/`, y falla con un nombre repetido, un trazado con curvas o abierto, un rótulo fuera de su zona, un municipio que no existe y un fondo con medidas distintas al lienzo.
- RF-MAP-04: `mapas:importar` con un GeoJSON pequeño de prueba (dos veredas, una con dos partes y el mismo nombre, más el casco y el borde) genera un archivo que pasa `mapas:validar`: une las dos partes en una zona, separa el casco, deja todas las coordenadas dentro del lienzo y pone cada rótulo dentro de su zona. Rechaza un GeoJSON sin la propiedad del nombre y no reemplaza un archivo existente sin `--forzar`.
- RF-INF-06 (mapa en Inicio): el admin y el coordinador reciben diferido el mapa de su alcance con las pestañas "Casco urbano" y "Veredas" y las zonas con sus referidos y líderes; el líder no lo recibe; sin archivo de mapa del municipio llega vacío.
- RF-MAP-03 (Vitest): la escala de color da gris con 0 y el color más oscuro con el máximo.
- RF-LIS-07: cargar los oficiales de San Martín crea 73 barrios y veredas; si ya existía "vereda la castañeda", crea 72; audita `lista_agregada`; un municipio sin mapa da error; el coordinador no puede (403).
- RF-LIS-04: un barrio con asignaciones o respuestas de consultas no se elimina.

### Consultas de intención de voto (`tests/Feature/Consultas/`)
- RN-19: el coordinador y el líder no ven consultas, resultados ni el Excel (403).
- RN-18: el encuestador no ve referidos, catálogos, testigos ni resultados (403); su inicio es Mis barrios.
- RF-USU-03: el administrador crea un encuestador (`E-001`); no tiene coordinador; no se puede crear por carga masiva.
- RF-REF-06 / RF-IMP-05: un encuestador no puede ser líder responsable de un referido.
- RF-CON-01/03: plantilla al crear; 1–50 preguntas y 2–50 opciones sin repetir; una sola principal; opción de la campaña dentro de ella; al editar se conservan las filas de lo que sigue; con respuestas (aun anuladas o por revisar) solo se agregan opciones y se reordena.
- Paso a preguntas libres (`ConversionPreguntasTest`): cada consulta anterior queda con sus 5 preguntas y cada respuesta con lo que respondió, incluso una opción que ya no estaba en la lista; misma firma que una respuesta nueva; revertir devuelve lo mismo o se detiene si no cabe.
- RF-CON-04: cerrar y reabrir; con respuestas no se elimina; eliminar la marca y conserva sus preguntas; restaurarla la deja cerrada.
- RF-CON-05: guardar asignaciones reemplaza todas; un usuario que no es encuestador se rechaza.
- RF-CON-12: una respuesta en una consulta cerrada o eliminada, en un barrio no asignado o con una opción que no es de su pregunta queda por revisar (no se bota); las claves solo pueden ser ids o las 5 anteriores; el formato de la versión anterior se reconoce; reenviar el mismo `cliente_id` no duplica; el envío 41 en un minuto da 429; una hora de captura de hace 20 días se reemplaza por la del servidor.
- RF-CON-12: la respuesta guardada no tiene ningún dato personal de quien responde (anonimato).
- RF-CON-06/07: avance por barrio frente a la meta, "hoy" en hora de Colombia, alertas "6 o más en 10 minutos" e "idénticas seguidas" (escenario Q); ninguna respuesta suelta en la pestaña.
- RF-CON-13: por revisar no cuenta; aceptar la convierte con su hora de captura, aun con la consulta cerrada; descartar exige motivo y no borra; se auditan; solo el administrador; hoja "Por revisar" del Excel.
- Cliente (Vitest, RF-CON-11/12): queda en el celular antes de enviarse, aunque la app se cierre durante el envío; lo que el servidor no acepta se conserva; un celular que no puede guardar no abre el flujo; borrador para continuar; aviso a las 24 horas.
- RF-CON-07: anular con motivo saca las respuestas de los resultados; restaurar las devuelve; ambas se auditan.
- RF-CON-08: consultas válidas, margen de error (n = 42 ⇒ 15,1), distribución de cada pregunta, cruce con la principal, quién va adelante solo con 30 o más, barrios para reforzar (escenario Q); sin pregunta principal, solo porcentajes.
- RF-CON-10: el Excel trae las hojas Respuestas, Resumen y Avance con la marca en la fila 1 y en el nombre del archivo; la descarga se audita con filtros y filas.

### Cuentas (`tests/Feature/Usuarios/`)
- RF-USU-06: un coordinador no restablece claves de líderes ajenos (404, fuera de su alcance: RN-05).
- RF-USU-05: un usuario desactivado pierde la sesión al instante.
- RN-20: un admin crea otro admin pero no lo edita, desactiva, degrada ni le restablece la clave (403); el soporte sí. El soporte no aparece en Usuarios y cualquier acción de un admin sobre él da 404. Solo puede existir un soporte (índice único) y solo con rol admin activo (check).
- RF-AUT-10: `campana:soporte` crea el soporte; ejecutado de nuevo, lo restablece; falla si `soporte`/`SOPORTE` los tiene otra cuenta.

### Comportamientos adicionales
| Grupo | Casos |
|---|---|
| Ingreso | Usuario en minúsculas o mayúsculas es la misma cuenta; bloqueo de la cuenta al 5.º fallo (ni la clave correcta entra durante 15 minutos y no se audita de nuevo `cuenta_bloqueada`); límite por conexión (`throttle:login-ip`: el intento 31 vuelve al formulario con el error bajo el campo usuario); usuario inexistente audita `login_fallido`; la contraseña nunca se recorta. |
| Sesión | Expiración por inactividad y por límite absoluto de 3 días (`travelTo`); cambiar la clave cierra las demás sesiones y conserva la actual; "Cerrar sesiones" del administrador; una sesión terminada con la app abierta lleva al ingreso con el aviso "Su sesión terminó…" y `clearHistory`, y en una visita normal, sin aviso. |
| Rutas | Recorrido de rutas autenticadas: toda ruta tiene `can:` o es común; un testigo con clave temporal que abre una ruta de administración va a cambiar la clave, no a un 403. |
| Usuarios | No quitarse el rol de administrador a sí mismo; siempre queda un administrador activo; un coordinador degradado libera a sus líderes; un código en conflicto se rechaza. |
| Referidos | Editar un descartado se rechaza; reasignar fuera de alcance se rechaza; restaurar con conflicto se rechaza; búsqueda con `%`/`_` escapados; paginación de 50. |
| Informes | Cada informe del escenario I con sus cifras de §7, también con filtros (municipio, barrio, puesto, líder, coordinador); la exportación completa del coordinador C-001 audita `completo: 18 filas; sin filtros`; "hoy" en el límite de medianoche de Colombia (23:30 local = 04:30 UTC del día siguiente). |
| Importación | `.xls` rechazado; CSV Latin-1 con tildes; separador tabulación; municipio homónimo sin departamento; más de 5000 filas. |
| Testigos | Parser de mesas (casos inválidos y límite 60); retirar/reactivar sincroniza el usuario. |
| Día E | Sin candidatos no se reporta; sufragantes opcional; mesa libre cuando el puesto no tiene mesas definidas (límite 500); testigo inactivo no reporta; el consolidado incluye candidatos inactivos con votos; porcentaje con 1 decimal. |
| Seguridad | Cabeceras presentes en todas las respuestas; fotos con `Cache-Control: private, no-store`; foto de más de 1,5 MB en ficha se rechaza; archivo `.jpg` con contenido de texto se rechaza. |
| Auditoría | Cada acción de RF-AUD-02 (+ MEJORA-01) se registra con su detalle. |
| Agenda | Hora local ↔ UTC (un evento del domingo a las 23:30 sigue en su semana); cruce de horario que se confirma (contiguos no se cruzan); reprogramar cuenta y rehabilita el recordatorio; realizado solo después de empezar; recordatorios una sola vez, dentro de la ventana elegida, respetando el interruptor y a quien se salió (`Mail::fake`). |
| Almacén | Existencia nunca negativa (bloqueo de los insumos y CHECK en la base); devolución ≤ lo que tiene la persona, contando anulados; anular que dejaría la bodega en negativo o con más devuelto que recibido; búsqueda exacta, auditada y con límite de 30/min que no cuenta abrir la página; la persona externa que ya recibió se reutiliza; Mis insumos solo con entregas. |
| Excel | Reabrir cada archivo exportado y verificar nombres de hoja, título en la fila 1, encabezado en la fila 3, tipos numéricos, autofiltro y panel congelado. |

## 5. Cobertura de la lista

La lista de §4 reemplaza a cualquier catálogo numerado: la trazabilidad es por **ID de RF** (`describe('RF-…')`). Al cerrar cada fase se revisa que cada línea de §4 de sus módulos tenga su prueba y que las que citan un escenario comprueben **todas** las cifras de ese escenario en §7 que correspondan a su RF.

## 6. E2E (Playwright, móvil)

Cómo se corren: `npm run build && npm run e2e`. `playwright.config.ts` levanta la aplicación con `php -S` (puerto 8123) sobre una base aparte, `referenciados_e2e` (créela una vez; `tests/e2e/preparar.ts` la rehace con `migrate:fresh --seed` y `E2eSeeder`, y se niega a correr si la configuración apunta a otra base). Chromium con las dependencias del sistema: `npx playwright install --with-deps chromium`. En GitHub Actions corren en el job `e2e` de `.github/workflows/tests.yml` (si fallan, el rastro queda como artefacto `rastro-e2e`). El flujo 4 vive en `tests/e2e/testigo-sin-senal.spec.ts` (la recarga sin red espera al service worker de F14).

1. **Primer ingreso**: admin con clave inicial → cambio obligatorio → inicio en "Registrar".
2. **Registrar con duplicado**: el líder 2 registra la cédula del líder 1 → aviso ámbar al salir del campo → diálogo "Persona ya registrada" → "Registrado (marcado como duplicado)".
3. **Importar**: descargar la plantilla, subir un archivo con errores, ver KPIs y tabla de errores, guardar.
4. **Testigo offline**: ingreso del testigo → Mis mesas → mesa 1 con foto (archivo de prueba) y votos → enviada; `setOffline(true)` → mesa 2 → "Pendiente de envío"; recargar la página sin red (service worker) → sigue visible; `setOffline(false)` → "Enviada" y el tablero muestra 2 mesas.
5. **Tablero**: el admin abre Día E, espera el *polling* y abre "Ver E-14".
6. **Sesión terminada con la app abierta**: se desactiva al usuario desde otro contexto y se navega → ingreso con el aviso "Su sesión terminó…".
7. **Almacén** (RF-ALM, `tests/e2e/almacen.spec.ts`): el almacenista ALM-900 entra a Almacén, registra una entrada, entrega al líder L-900 buscado por su cédula y a una persona externa, recibe una devolución y la anula; el líder confirma en "Mis insumos". `calidad.spec.ts` recorre además las pantallas del almacén (CSP, consola y accesibilidad de Almacén y Entregar).
9. **Candidato** (RN-23, `tests/e2e/candidato.spec.ts`): CAN-900 recorre Inicio, Registros, Informes, Día E, Mapa, Almacén, Agenda y Consultas sin ver ningún botón de cambio; `calidad.spec.ts` revisa CSP y consola en esas pantallas. En Pest, `CandidatoTest` recorre **todas** las rutas autenticadas que no son GET y exige 403.
8. **Agenda** (RF-AGE, `tests/e2e/agenda.spec.ts`): el coordinador de agenda AG-900 programa un evento con responsable, lo reprograma ("Reprogramada ×1") y lo cancela, y en el celular despliega el mes y toca el día del evento para abrir su semana; el administrador abre el informe. `calidad.spec.ts` revisa la Agenda y el Informe.

## 7. Escenarios de datos con cifras esperadas

Cada escenario se crea **desde cero** en cada prueba que lo usa (*factories* y estados; un helper por escenario). Las cifras se calcularon a mano con las reglas de doc 02; al lado de cada una va la cuenta. "Hoy" es la fecha local congelada con `freezeTime()` (por ejemplo, hoy a las 15:00 hora de Colombia).

### Escenario L · Listas (RF-LIS-02)

Datos: municipios San Martín (Meta, predeterminado) y Granada (Meta), sin puestos ni barrios.

| Paso | Catálogo y texto pegado | Creados | Repetidos | Por qué |
|---|---|---|---|---|
| 1 | Puestos, San Martín: `Colegio Central` / `Escuela Norte` / *(línea en blanco)* / `  colegio   central ` / `Instituto Sur` | 3 | 0 | La línea en blanco se ignora; `colegio central` normalizado es el mismo nombre que `Colegio Central` dentro del texto, así que se une (no cuenta como repetido). Aviso "3 agregado(s)". Auditoría `lista_agregada` "puestos: 3 nuevos". |
| 2 | Puestos, San Martín: `Escuela Norte` / `Coliseo` | 1 | 1 | `Escuela Norte` ya existe en San Martín. Aviso "1 agregado(s), 1 ya existían". |
| 3 | Puestos, Granada: `Escuela Norte` | 1 | 0 | El nombre es único por municipio. |
| 4 | Barrios: `Centro` / `La Esperanza` / `CENTRO` | 2 | 0 | `CENTRO` es el mismo nombre que `Centro` sin distinguir mayúsculas. |

Al final: 4 puestos en San Martín (Colegio Central, Escuela Norte, Instituto Sur, Coliseo), 1 en Granada y 2 barrios.

### Escenario I · Informes (RF-INF-02, RF-INF-03, RF-INF-04)

Catálogo: municipios San Martín (Meta, predeterminado) y Granada (Meta). Puesto de lista "Colegio Central" en San Martín (Granada no tiene puestos). Barrios "Centro" y "La Esperanza".

Usuarios:

| Código | Nombre | Rol | Coordinador | Activo | Último ingreso |
|---|---|---|---|---|---|
| A-001 | Administrador | admin | — | sí | nunca |
| C-001 | Carla Gómez | coordinador | — | sí | nunca |
| C-002 | Darío Mora | coordinador | — | sí | nunca |
| L-001 | Ana Pérez | líder | C-001 | sí | hace 2 horas |
| L-002 | Beto Ruiz | líder | C-001 | sí | nunca |
| L-003 | Ciro Díaz | líder | C-002 | sí | hace 30 horas |
| L-004 | Eva Sáenz | líder | C-001 | **no** | nunca |

Referidos (en este orden de creación):

| # | Líder | Nombre | Cédula | Municipio | Puesto | Mesa | Barrio | Estado | Creado |
|---|---|---|---|---|---|---|---|---|---|
| r1 | L-001 | María López | 100 | San Martín | Colegio Central (lista) | 1 | Centro | activo | hoy 08:00 |
| r2 | L-001 | José Ríos | 200 | San Martín | Colegio Central (lista) | — | Centro | activo | hoy 08:10 |
| r3 | L-002 | Maria Lopez | 100 | San Martín | Colegio Central (lista) | 10 | Centro | activo | hoy 08:20 |
| r4 | L-003 | María López | 100 | Granada | `Escuela Rural` (escrito) | 2 | La Esperanza | activo | hoy 08:30 |
| r5 | L-003 | Luis Gil | 300 | Granada | `escuela rural` (escrito) | — | La Esperanza | activo | hoy 08:40 |
| r6 | C-001 | Rosa Vega | 400 | San Martín | Colegio Central (lista) | 2 | La Esperanza | activo | hace 10 días |
| r7 | L-002 | José Ríos | 200 | San Martín | Colegio Central (lista) | 3 | Centro | **descartado** | hoy 08:50 |

Registros contados por el admin: r1–r6 (r7 está descartado). Cédula 100 es duplicada (r1, r3, r4 activos); la 200 no lo es (su otro registro, r7, está descartado).

**Resumen (RF-INF-02)**

| Cifra | Admin | Coordinador C-001 (r1, r2, r3, r6) | Líder L-003 (r4, r5) |
|---|---|---|---|
| Registros | 6 | 4 | 2 |
| Personas | 4 (100, 200, 300, 400) | 3 (100, 200, 400) | 2 (100, 300) |
| Personas duplicadas | 1 (100) | 1 (100) | 1 (100; también la tienen otros) |
| Sin mesa | 2 (r2, r5) | 1 (r2) | 1 (r5) |
| Hoy | 5 (r1–r5) | 3 (r1–r3) | 2 |
| Últimos 7 días | 5 (r6 tiene 10 días) | 3 | 2 |
| `por_dia` | 30 días; hoy = 5, hace 10 días = 1, el resto 0 (suma 6) | hoy = 3, hace 10 días = 1 | hoy = 2 |
| `equipo.total` | 5 (C-001, C-002, L-001, L-002, L-003; L-004 inactiva y A-001 admin no cuentan) | 3 (C-001, L-001, L-002) | — |
| `equipo.con_registros` | 4 (C-002 no tiene) | 3 | — |
| `equipo.activos_24h` | 1 (L-001; L-003 ingresó hace 30 h) | 1 | — |

**Por municipio (admin)** — Personas de mayor a menor:

| Departamento | Municipio | Personas | Registros | Sin mesa | Cuenta |
|---|---|---|---|---|---|
| Meta | San Martín | 3 | 4 | 1 | r1, r2, r3, r6; cédulas 100, 200, 400; sin mesa r2 |
| Meta | Granada | 2 | 2 | 1 | r4, r5; cédulas 100, 300; sin mesa r5 |

Fila Total: Registros 6, Sin mesa 2, Personas vacía. Con el filtro municipio = Granada solo queda la fila de Granada.

**Por barrio (admin)**: La Esperanza 3 personas / 3 registros / 1 sin mesa (r4, r5, r6; cédulas 100, 300, 400); Centro 2 / 3 / 1 (r1, r2, r3; cédulas 100, 200, 100). La Esperanza va primero (3 > 2).

**Por puesto (admin)**: San Martín (Meta) · Colegio Central: 3 personas, 4 registros, 3 con mesa (r1, r3, r6), 1 sin mesa. Granada (Meta) · Escuela Rural: 2 personas, 2 registros, 1 con mesa, 1 sin mesa; `Escuela Rural` y `escuela rural` son una sola fila y se muestra la escritura de r4, el más antiguo.

**Por mesa (admin)** — 6 filas, en este orden: Granada (Meta) · Escuela Rural · 2 · 1; Granada (Meta) · Escuela Rural · Sin mesa · 1; San Martín (Meta) · Colegio Central · 1 · 1; · 2 · 1 (r6); · 10 · 1 (r3); · Sin mesa · 1 (r2). La mesa 2 va antes que la 10 (orden numérico).

**Por líder (admin)** — Registros de mayor a menor, empate por código; A-001 no aparece porque no tiene registros:

| Código | Rol | Coordinador | Registros | Duplicados | Sin mesa | Último registro | Estado |
|---|---|---|---|---|---|---|---|
| L-001 | Líder | C-001 - Carla Gómez | 2 (r1, r2) | 1 (r1) | 1 (r2) | hoy 08:10 | Activo |
| L-003 | Líder | C-002 - Darío Mora | 2 (r4, r5) | 1 (r4) | 1 (r5) | hoy 08:40 | Activo |
| C-001 | Coordinador | | 1 (r6) | 0 | 0 | hace 10 días | Activo |
| L-002 | Líder | C-001 - Carla Gómez | 1 (r3; r7 descartado no cuenta) | 1 | 0 | hoy 08:20 | Activo |
| C-002 | Coordinador | | 0 | 0 | 0 | | Activo |
| L-004 | Líder | C-001 - Carla Gómez | 0 | 0 | 0 | | Inactivo |

Total: Registros 6, Duplicados 3, Sin mesa 2. Con el filtro municipio = Granada siguen las 6 filas, solo L-003 con 2 / 1 / 1 y el resto en 0; orden L-003, C-001, C-002, L-001, L-002, L-004. Visto por el coordinador C-001: 4 filas, L-001 (2), C-001 (1), L-002 (1), L-004 (0).

**Por coordinador (admin)**: C-001 · Líderes (activos) 2 (L-001, L-002; L-004 inactiva) · Registros 4 (r6 + r1, r2 + r3) · Personas 3 (100, 200, 400) · Duplicados 2 (r1, r3) · Sin mesa 1 (r2). C-002 · 1 (L-003) · 2 · 2 · 1 (r4) · 1 (r5). El coordinador y el líder reciben 404.

**Duplicados**: una fila: cédula 100 · María López (r1, el más antiguo) · Veces 3 · "L-001 Ana Pérez (coord. C-001) | L-002 Beto Ruiz (coord. C-001) | L-003 Ciro Díaz (coord. C-002)". El coordinador C-002 ve la misma fila (r4 está en su alcance), con las mismas Veces y los mismos líderes. El líder recibe 404.

**Sin mesa (admin)**: 2 filas, por puesto y nombre: José Ríos (Colegio Central), Luis Gil (`escuela rural`: esta tabla no agrupa, así que muestra el puesto tal como se escribió en r5).

**Exportación completa del coordinador C-001, sin filtros**: hojas Base, Por municipio, Por barrio, Por puesto, Por mesa, Por líder, Duplicados, Sin mesa (sin "Por coordinador"). Filas: Base 4 + Por municipio 1 + Por barrio 2 (Centro, La Esperanza) + Por puesto 1 + Por mesa 4 (1, 2, 10, Sin mesa) + Por líder 4 + Duplicados 1 + Sin mesa 1 = 18. Auditoría `exportacion`: "completo: 18 filas; sin filtros".

### Escenario C · Cobertura de mesas (RF-TES-08)

Puestos: "Colegio Central" (San Martín, 6 mesas, activo), "Escuela Norte" (San Martín, sin mesas definidas, activo), "Coliseo" (San Martín, 4 mesas, **inactivo**).

| Testigo | Registrado por | Puesto | Mesas | Estado |
|---|---|---|---|---|
| T1 | C-001 | Colegio Central | 1, 2, 3 | activo |
| T2 | C-002 | Colegio Central | 3, 4 | activo |
| T3 | C-002 | Colegio Central | 5, 6 | **retirado** |
| T4 | C-002 | Colegio Central | — | activo |
| T5 | C-002 | Escuela Norte | 1, 2 | activo |
| T6 | C-002 | Coliseo | 1 | activo |

Resultado (igual para el admin y para el coordinador C-001, porque la cobertura no tiene alcance):

| Puesto | Mesas | Testigos | Cubiertas | Sin testigo | Cobertura | Lista sin testigo | Repetidas |
|---|---|---|---|---|---|---|---|
| Colegio Central | 6 | 3 (T1, T2, T4) | 4 ({1,2,3} ∪ {3,4}) | 2 | 67 % (4 ÷ 6 = 66,7) | 5, 6 | 3 |
| Escuela Norte | — | 1 (T5) | 2 (mesas distintas asignadas) | — | — | Defina el número de mesas del puesto | — |

Coliseo no sale (inactivo) y T3 no cuenta (retirado). KPIs: Testigos activos 4 (3 + 1), Mesas definidas 6, Mesas con testigo 4 (solo puestos con mesas definidas), Cobertura 67 % en ámbar (4 < 6).

### Escenario P · Importación (RF-IMP-02 a RF-IMP-06)

Catálogo: San Martín (Meta, predeterminado) con el puesto activo "Colegio Central"; Granada (Meta) sin puestos; barrio activo "Centro". Ya existen: cédula 111 activa de L-001 y cédula 222 activa de L-002. Importa L-001 (a su nombre) el archivo `prueba.xlsx`; su primera hoja tiene el encabezado de la plantilla en la fila 1 y estas filas:

| Fila | Nombre completo | Cédula | Teléfono | Departamento | Municipio | Puesto de votación | Mesa | Barrio o vereda | Resultado esperado |
|---|---|---|---|---|---|---|---|---|---|
| 2 | Ana María Ruiz | 333 | 3001112233 | | San Martín | Colegio Central | 1 | Centro | nuevo |
| 3 | Pedro Gómez Paz | 444 | 3001112234 | Meta | Granada | Escuela Rural | | Centro | nuevo (Granada no tiene puestos: se guarda el texto) |
| 4 | Luis Torres Mesa | 222 | 3001112235 | | san martin | colegio central | 2 | centro | duplicado (la tiene L-002; municipio, puesto y barrio coinciden al normalizar) |
| 5 | Rosa Díaz Leal | 111 | 3001112236 | | San Martín | Colegio Central | | Centro | ya registrado (la tiene L-001) |
| 6 | Juan Paz Ruiz | 12 | 3001112237 | | San Martín | Colegio Central | | Centro | error: la cédula debe tener entre 3 y 11 dígitos |
| 7 | Marta Ríos Gil | 555 | 3001112238 | | San Martín | Colegio Norte | | Centro | error: `el puesto "Colegio Norte" no está en la lista de puestos de San Martín` |
| 8 | *(vacía)* | | | | | | | | se ignora |
| 9 | Ana María Ruiz | 333 | 3001112233 | | San Martín | Colegio Central | 1 | Centro | error: `la cédula 333 está repetida en el archivo (fila 2)` |
| 10 | Sofía Vega Ruiz | 666 | | | San Martín | Colegio Central | | Barrio Nuevo | error: `falta Teléfono` (solo el primer error; el barrio inexistente no se informa) |

- Vista previa, opción "No cargarlo": total 8 (filas 2–7, 9 y 10; la 8 está vacía), nuevos 2 (filas 2, 3), duplicados 1 (fila 4), ya registrados 1 (fila 5), errores 4 (filas 6, 7, 9, 10); 2 + 1 + 1 + 4 = 8. `a_guardar` = 2. Con "Cargarlo marcado como duplicado": `a_guardar` = 3.
- Guardar con "marcar" y la autorización: se guardan 3 (cédulas 333, 444 y 222 a nombre de L-001; la 222 queda duplicada con L-002). L-001 queda con 4 registros activos (111, 333, 444, 222). Auditoría `importacion`: "3 registros desde prueba.xlsx a nombre de L-001 (4 con error, 1 duplicados marcados)".
- Repetir el mismo archivo después de guardar: nuevos 0, duplicados 0, ya registrados 4 (filas 2, 3, 4, 5), errores 4; no hay nada que guardar.
- El mismo contenido como CSV con `;` (UTF-8 o Windows-1252) da las mismas cifras.

### Escenario Q · Consultas (RF-CON-06 a RF-CON-10)

Definido en F19 (`escenarioQ()` en `tests/Pest.php`), con cifras calculadas a mano. "Ahora" es el 20 de octubre de 2026 a las 15:00 en Colombia.

**Datos.** Consulta "Sondeo Q" con 5 preguntas: Intención (principal; Ana, de la campaña, Beto y Carla), Segunda (Ana, Beto, Carla y Ninguna), Decisión (Totalmente decidido, Puede cambiar y No ha decidido), Problema (Empleo, Vías y Salud) y Edad (18–29, 30–44, 45–59 y 60 o más). Encuestadores E-001 Elena Ruiz y E-002 Mario Díaz; barrios Centro, Norte y Sur. Asignaciones: E-001 Centro 40 y Norte 20; E-002 Sur 30 y Centro 10 (meta total 100).

| Grupo | Quién | Cuándo (hora local) | Respuestas (intención · segunda · decisión · problema) |
|---|---|---|---|
| Centro, 32 | 30 de E-001 y 2 de E-002 | E-001: 15 de octubre desde las 08:00, cada 20 min; E-002: 18 de octubre 12:00 y 19 de octubre 23:30 | Beto·Ana·Totalmente·Empleo ×5; Beto·Ana·Totalmente·Vías ×3; Beto·Ninguna·Puede cambiar·Empleo ×4; Beto·Ninguna·No ha decidido·Salud ×2; Ana·Beto·Totalmente·Empleo ×6; Ana·Carla·Totalmente·Vías ×3; Ana·Carla·Puede cambiar·Salud ×3; Carla·Ana·Totalmente·Vías ×2; Carla·Ana·Puede cambiar·Empleo ×2; Carla·Ana·No ha decidido·Salud ×2 (las dos últimas son las de E-002) |
| Norte, 6 | E-001 | hoy 09:00 a 09:05, un minuto entre cada una | Ana·Beto·Totalmente·Empleo ×4; Beto·Ana·Puede cambiar·Vías ×2 |
| Sur, 4 | E-002 | hoy 10:00, 10:20, 10:40 y 11:00 | Ana·Beto·Puede cambiar·Vías, edad 18–29, las 4 idénticas |
| Sur, 10 anuladas | E-002 | hoy desde las 12:00, una por minuto | Carla·Ninguna·No ha decidido·Salud, 60 o más; motivo "Inventadas" |

El rango de edad de Centro y Norte recorre 18–29, 30–44, 45–59 y 60 o más en ese orden (Centro primero), así que ninguna respuesta de E-001 es idéntica a la anterior.

**Trabajo de campo (RF-CON-06/07).**
- KPIs: 42 recibidas, meta 100, avance 42 %, 2 encuestadores con alertas, 10 anuladas.
- Por barrio: Centro 32 de 50 (64,0 %), Norte 6 de 20 (30,0 %), Sur 4 de 30 (13,3 %).
- E-001: barrios "Centro, Norte", hoy 6, total 36, meta 60, alerta "6 o más consultas en 10 minutos" (las 6 de Norte).
- E-002: barrios "Centro, Sur", hoy 4 (la de las 23:30 del 19 no es de hoy), total 6, meta 40, alerta "4 respuestas idénticas seguidas" (las 4 de Sur).
- Las 10 anuladas no dan alerta aunque son 10 en 10 minutos.

**Resultados (RF-CON-08)**, sin filtros:
- 42 válidas; margen de error 15,1 puntos (1,96 × √(0,25 ÷ 42) × 100; cifra de control heredada).
- Intención: Ana 20 (47,6 %), Beto 16 (38,1 %), Carla 6 (14,3 %).
- Segunda opción: Ana 16 (38,1 %), Beto 14 (33,3 %), Carla 6 (14,3 %), Ninguna 6 (14,3 %). En el empate, Carla va antes que Ninguna porque ese es el orden de las opciones.
- Decisión: Totalmente decidido 23 (54,8 %), Puede cambiar 15 (35,7 %), No ha decidido 4 (9,5 %).
- Problema: Empleo 21 (50,0 %), Vías 14 (33,3 %), Salud 7 (16,7 %).
- Edad, con los 3 primeros en intención:

  | Rango | Respuestas | Los 3 primeros en intención |
  |---|---|---|
  | 18–29 | 14 (33,3 %) | Ana 8, Beto 5, Carla 1 |
  | 30–44 | 10 (23,8 %) | Beto 5, Ana 4, Carla 1 |
  | 45–59 | 9 (21,4 %) | Ana 4, Beto 3, Carla 2 |
  | 60 o más | 9 (21,4 %) | Ana 4, Beto 3, Carla 2 |

- Cruce de Decisión con Intención: Ana (20): Totalmente decidido 13 (65,0 %), Puede cambiar 7 (35,0 %), No ha decidido 0; Beto (16): 8 (50,0 %), 6 (37,5 %), 2 (12,5 %); Carla (6): 2 (33,3 %), 2 (33,3 %), 2 (33,3 %).
- Por barrio:

  | Barrio | Respuestas | Margen | Va adelante | Ventaja | Ana |
  |---|---|---|---|---|---|
  | Centro | 32 | 17,3 | Beto 43,8 % | 6,3 puntos | 37,5 % |
  | Norte | 6 | 40,0 | "Pocas consultas" | — | 66,7 % |
  | Sur | 4 | 49,0 | "Pocas consultas" | — | 100,0 % |

- Para reforzar: Centro, "Beto adelante por 6,3 puntos". Si la opción de la campaña fuera Beto, Centro sería "empate técnico", porque su ventaja de 6,3 puntos es menor que el margen de 17,3.

**Variantes**
- Sin opción de la campaña no hay "Para reforzar". Sin pregunta principal tampoco hay "Va adelante", cruce ni mapa.
- Con "desde 2026-10-20" quedan 10 respuestas (Norte y Sur; la de las 23:30 del 19 no entra) y el margen es 31,0 puntos.
- Con "hasta 2026-10-19" quedan 32.
- Con el barrio Sur quedan 4.

### Escenario E · Tablero del Día E (RF-DIA-06, RF-DIA-07)

Candidatos: "Lista A" (orden 1) y "Lista B" (orden 2), activos. Puestos activos: "Colegio Central" (San Martín, 4 mesas) y "Escuela Norte" (San Martín, sin mesas). Testigos activos: T1 (registrado por C-001, Colegio Central, mesas 1 y 2), T2 (C-001, Colegio Central, mesa 1), T3 (C-002, Colegio Central, mesa 3).

| Reporte | Testigo | Mesa | Hora | Lista A | Lista B | Blanco | Nulos | No marcados | Urna | Suma |
|---|---|---|---|---|---|---|---|---|---|---|
| R1 | T1 | 1 | 08:00 | 50 | 30 | 5 | 3 | 2 | 90 | 90 |
| R2 | T2 | 1 | 09:00 | 52 | 30 | 5 | 1 | 2 | 90 | 90 |
| R3 | T1 | 2 | 08:30 | 40 | 20 | 3 | 1 | 1 | 65 | 65 |
| R4 | T3 | 3 | 10:00 | 30 | 25 | 2 | 2 | 1 | 60 | 60 |

Todos cuadran (suma = urna), pero R1 y R2 son de la misma mesa con cifras distintas: ambos llevan la alerta "Otro testigo reportó cifras distintas para esta misma mesa.".

| Cifra | Admin (R1–R4) | Coordinador C-001 (R1–R3) | Coordinador C-002 (R4) |
|---|---|---|---|
| Principales | R2 (mesa 1, 09:00 > 08:00), R3, R4 | R2, R3 | R4 |
| Mesas reportadas | 3 / 4 (75 %) | 2 / 4 (50 %) | 1 / 4 (25 %) |
| Avance Colegio Central | 3 reportadas, pendientes "4" | 2, pendientes "3, 4" | 1, pendientes "1, 2, 4" |
| Avance Escuela Norte | 0, "Defina las mesas del puesto" | no sale (no tiene testigos allí) | no sale |
| Lista A | 122 (52 + 40 + 30); 58,9 % (122 ÷ 207) | 92 (52 + 40); 61,3 % (92 ÷ 150) | 30; 52,6 % (30 ÷ 57) |
| Lista B | 75 (30 + 20 + 25); 36,2 % (75 ÷ 207) | 50; 33,3 % (50 ÷ 150) | 25; 43,9 % (25 ÷ 57) |
| Blanco / Nulos / No marcados | 10 / 4 / 4 | 8 / 2 / 3 | 2 / 2 / 1 |
| Votos en la urna | 215 (90 + 65 + 60) | 155 (90 + 65) | 60 |
| Reportes con alerta | 2 (R1, R2) | 2 | 0 |
| Orden de la lista | R4, R2, R3, R1 (R1 con chip "Reemplazado") | R2, R3, R1 | R4 |

Divisor del porcentaje = candidatos + blanco: admin 122 + 75 + 10 = 207; C-001 92 + 50 + 8 = 150; C-002 30 + 25 + 2 = 57. Comprobación de la urna del admin: 122 + 75 + 10 + 4 + 4 = 215.

Variantes:
- **Desempate**: si R1 y R2 tienen exactamente la misma hora (mismo milisegundo), es principal R2 por tener el id mayor; las cifras del admin no cambian.
- **Candidato inactivo con votos**: si después de los reportes se desactiva "Lista B", el consolidado la sigue mostrando con 75 votos; un tercer candidato inactivo sin votos no aparece.

## 8. Simulacro de carga del Día E (k6)

Se corre en el servidor de pruebas (nunca en el de una campaña) antes de cada elección y después de cambios grandes. Los archivos están en `tests/Carga/`:

| Archivo | Qué hace |
|---|---|
| `datos-volumen.sql` | Carga 40 puestos × 25 mesas, 60 barrios, 6 candidatos, 20 coordinadores (`PC-01`…), 400 líderes (`PL-001`…), 1.000 testigos con una mesa cada uno (`PT-0001`…) y 100.000 referidos en 90 días (2.000 cruces activos, 2 % descartados), en Meta/San Martín. Se niega si la base tiene algo más que administradores (referidos, testigos, listas, candidatos u otras cuentas): solo va en el servidor de pruebas, nunca en el de una campaña. No usa Faker, que no se instala en producción. |
| `foto-e14.php` | Genera `e14.jpg` (1500 × 2000 px, ≈ 780 KB), como la foto que deja el celular. No se versiona. |
| `dia-e.js` | Script de k6 con tres escenarios a la vez: testigos que entran y envían su E-14 con foto, coordinadores con el tablero del Día E abierto (recarga cada 15 s), y líderes recorriendo Inicio, Registros e Informes. |

**Pasos:**
1. Cargar los datos, una sola vez y sobre la base de pruebas. Todas las cuentas de carga quedan con la misma contraseña, sin cambio obligatorio:
   ```bash
   cd ~/<dominio>/current
   php artisan tinker --execute="DB::unprepared(str_replace('{{clave}}', Hash::make('<clave de carga>'), file_get_contents('tests/Carga/datos-volumen.sql')));"
   ```
2. En el equipo que genera la carga: `php tests/Carga/foto-e14.php`.
3. Medir mientras corre, en el servidor: `vmstat -t 5` (columnas `r` = procesos en cola, `us`/`sy` = CPU, `st` = *CPU steal*, `free` = RAM).
4. Correr:
   ```bash
   cd tests/Carga
   k6 run -e URL=https://<dominio> -e CLAVE='<clave de carga>' -e TESTIGOS=300 -e LLEGADA=300 dia-e.js
   ```
   Variables: `TESTIGOS` (cuántos reportan), `LLEGADA` (segundos de la ventana de reportes), `INGRESO`, `COORDINADORES`, `LIDERES` y `DURACION`. Con `INGRESO=0`, cada testigo ingresa en los `LLEGADA` segundos y reporta 20–60 s después (más duro que la realidad). Con `INGRESO=900`, ingresan repartidos en 15 minutos y todos reportan en los `LLEGADA` segundos siguientes, como el Día E (corrida 3 de §8.1). Una segunda corrida con los mismos testigos envía correcciones.
5. Para cargas por encima de la subida del equipo propio (≈ 5 fotos por segundo con 50 Mbps), correr k6 desde un Droplet temporal en la misma región y destruirlo al terminar.

**Umbrales** (el script falla si no se cumplen): menos de 1 % de peticiones fallidas, 99 % de comprobaciones correctas, p95 del envío del E-14 menor que 3 s (incluye subir la foto) y p95 del tablero y de las consultas menor que 1,5 s.

**Lectura:** el envío del E-14 cuenta desde el celular, así que incluye la subida de la foto. Si una corrida falla, se mira primero `vmstat` (si la CPU no estaba al 100 %, la causa suele ser la red del equipo que genera la carga) y el log de Laravel. Ingresar es lo que más CPU consume: cada ingreso verifica Argon2id (349 ms en 2 vCPU). En un Día E real, los testigos ya ingresaron en la mañana (la sesión dura 8 horas de inactividad), así que el pico del cierre es de reportes y no de ingresos: el simulacro, que hace ingresar a cada testigo justo antes de reportar, es más duro que la realidad.

### 8.1 Resultados en el servidor de pruebas (2026-10-19)

Servidor: Premium Intel 2 vCPU / 4 GB, NYC3, `pm.max_children = 35`, OPcache encendido, 100.000 referidos cargados. Carga generada desde Colombia (subida ≈ 6 MB/s), así que los tiempos del E-14 incluyen subir la foto de 776 KB.

| Corrida | Carga | Fallas | p95 E-14 | p95 tablero | p95 consultas | CPU |
|---|---|---|---|---|---|---|
| 1 | 300 testigos que **ingresan y reportan** en 5 min, 10 coordinadores, 20 líderes | 2 de 6.298 (1 E-14) | 1,49 s | 0,49 s | 0,44 s | 50 % en promedio; picos de 15 s al 100 % cuando coinciden varios ingresos |
| 2 | 600 testigos que **ingresan y reportan** en 2 min (5 ingresos/s), 20 coordinadores, 40 líderes | 11 % (el 80 % de los ingresos por tiempo de espera) | 45 s | 28 s | 28 s | saturada: 45 de 78 muestras al 100 %, cola de hasta 42 procesos |
| 3 | 1.000 testigos que **ingresan repartidos en 15 min** y **reportan todos en 5 min** (3,3 E-14/s), 20 coordinadores, 30 líderes | **0 de 24.056** | **1,05 s** | **0,37 s** | **0,32 s** | 65 % en promedio; en la ventana del cierre 60 %, nunca saturada |

- *CPU steal* menor que 1 % en las tres: el CPU compartido no fue un problema.
- Memoria: nunca menos de ≈ 100 MB libres, sin uso real de swap. 35 procesos de PHP-FPM caben en 4 GB.
- Sin errores de la aplicación en el log de Laravel. La única falla de la corrida 1 coincidió con un pico de ingresos; en la app real la cola sin señal reintenta ese reporte con el mismo `cliente_id`.
- 1.000 fotos del E-14 ocupan 758 MB.

**Conclusiones:**
1. **El cuello de botella es el ingreso, no el E-14.** Cada ingreso verifica Argon2id con 64 MB y t=4: 349 ms de CPU. En 2 vCPU caben unos 2–3 ingresos por segundo antes de saturar, y una ola de ingresos degrada a todos (tablero y consultas incluidos).
2. **El reporte del E-14 es liviano:** 1.000 mesas en 5 minutos, con el tablero y las consultas abiertos, dejaron un 40 % de CPU libre en 2 vCPU. Una campaña municipal grande (≈ 1.500 mesas) reporta en 30–60 minutos, muy por debajo de esta carga.
3. **Que los testigos ingresen antes del cierre** (runbook D-1 y la mañana del Día E) es lo que hace cómodo el cierre. La sesión dura 8 horas de inactividad.
4. Para el Día E se mantiene la ampliación a 4 vCPU / 8 GB (doc 09 §12): duplica el margen para olas de ingresos y para campañas departamentales.
5. Argon2id con los parámetros mínimos de OWASP cuesta 45–86 ms en este servidor (19 MB, t=2, o 46 MB, t=1), entre 4 y 8 veces menos que hoy. Es una decisión de seguridad del dueño, pendiente.

### 8.2 Lighthouse móvil en el servidor de pruebas (2026-10-19)

Lighthouse 12.6 con el perfil móvil por defecto (4G lento y CPU limitada simulados), con sesión de una cuenta de carga para las pantallas con ingreso. Meta (viene de F14): ≥ 90 en Rendimiento y Accesibilidad.

| Pantalla | Rendimiento | Accesibilidad | FCP | LCP | TBT | CLS |
|---|---|---|---|---|---|---|
| Ingreso | 98 | 100 | 1,6 s | 2,0 s | 100 ms | 0 |
| Registrar (líder) | 94 | 100 | 1,7 s | 2,2 s | 200 ms | 0,053 |
| Mis mesas (testigo) | 98 | 100 | 1,7 s | 2,1 s | 60 ms | 0 |
