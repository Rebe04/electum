# 07 · Plan de desarrollo

Método **SDD**: cada fase toma requisitos de la spec (doc 02), escribe primero las pruebas (doc 08), implementa backend, luego la pantalla mobile first, y cierra con la **Definición de Terminado (DoD)** común.

## DoD común (aplica a toda tarea)

- [ ] Pruebas Pest del RF en verde (incluidas las T-xxx de paridad asignadas a la fase).
- [ ] Mensajes y textos idénticos al legado (copiados de doc 02).
- [ ] Alcance verificado en servidor (prueba con usuario fuera de alcance ⇒ 404/403 según spec).
- [ ] Auditoría registrada con la acción y el detalle exactos.
- [ ] Pantalla revisada a 360 px y en escritorio; sin errores en consola ni violaciones de CSP.
- [ ] `pint`, `phpstan`, `npm run lint`, `npm run types`, `php artisan test` en verde.
- [ ] PR con referencia al RF y a la línea del legado.

## Mapa de fases

| Fase | Nombre | Depende de | Estimación (días, 1 dev senior) | Hito |
|---|---|---|---|---|
| F0 | Preparación del proyecto | — | 1,5 | M1 |
| F1 | Base de datos y dominio | F0 | 2 | M1 |
| F2 | Autenticación, sesiones y seguridad | F1 | 3 | M1 |
| F3 | Layout, navegación y componentes base | F2 | 2,5 | M1 |
| F4 | Listas y candidatos | F3 | 1,5 | M2 |
| F5 | Usuarios | F3 | 2,5 | M2 |
| F6 | Referenciados (registrar, listar, editar) | F4, F5 | 4 | M2 |
| F7 | Duplicados | F6 | 1 | M2 |
| F8 | Informes y motor de Excel | F6 | 3 | M3 |
| F9 | Importación desde Excel/CSV | F8 | 2,5 | M3 |
| F10 | Ficha del líder y fotos | F5, F6 | 2 | M3 |
| F11 | Testigos y cobertura | F4, F5 | 2,5 | M4 |
| F12 | Día E (testigo, E-14 offline, tablero) | F11, F8 | 4,5 | M4 |
| F13 | Auditoría | F2 | 0,5 | M5 |
| F14 | PWA, accesibilidad, CSP y rendimiento | F12 | 2 | M5 |
| F15 | Respaldos y comandos de operación | F1 | 1 | M5 |
| F16 | Despliegue en Forge + DigitalOcean y simulacro | F14, F15 | 2 | M5 |
| F17 | (Condicional) Migración de datos del legado | F16 | 2 | M5 |
| | **Total** | | **≈ 40 días + 15 % de contingencia ≈ 9 semanas** | |

Hitos:
- **M1 Base segura**: login, cambio de clave, roles, layout. Demo interna.
- **M2 Registro operativo**: listas, usuarios, registro, registros, duplicados. **Se puede pilotear con líderes reales** (staging).
- **M3 Gestión completa**: informes, exportaciones, importación, fichas.
- **M4 Testigos y Día E**: listo para simulacro.
- **M5 Producción**: auditoría, PWA, respaldos, despliegue, simulacro de carga.

Las fases F4/F5, F8/F10/F11 pueden ejecutarse en paralelo si hay dos personas.

---

## F0 · Preparación del proyecto

**Objetivo**: proyecto Laravel listo, con calidad y CI desde el día uno.

Tareas:
1. Preparar el entorno WSL y copiar el proyecto a `~/electo` (doc 11 §1–§3). Mover el sistema actual a `legacy/referenciados-app/` (y el `.zip` a `legacy/`).
2. Instalar Laravel con el **React starter kit** oficial **en la raíz del repositorio** (doc 11 §4): se crea en una carpeta temporal y se mueve con `rsync --ignore-existing` para no pisar `CLAUDE.md` ni `doc/`. Confirmar versiones de Laravel, Inertia 3, React 19, Tailwind 4, TS. `git init`, `.gitignore` de Laravel + exclusiones de `legacy/` (doc 03 §4) y primer commit.
2b. Configurar las exclusiones de `legacy/` en Tailwind, ESLint y Prettier (doc 03 §4).
3. Eliminar lo que no aplica del starter kit: registro, recuperación por correo, verificación de email, 2FA y ajustes de perfil por defecto (si viene con Fortify, desactivar esas *features*); quitar `users`/`password_reset_tokens`.
4. PostgreSQL y Redis nativos en Ubuntu/WSL (doc 11 §2), base `referenciados` y `referenciados_test`. `.env.example` con todas las variables de doc 03 §6.
5. Instalar: `openspout/openspout`, `spatie/laravel-backup`, `spatie/laravel-csp`, `larastan/larastan`, `pestphp/pest` (+ plugin Laravel); npm: `vite-plugin-pwa`, `idb`, `sonner`, `vaul` (si no vienen).
6. `config/campana.php` y validación de `MUNICIPIO_PREDETERMINADO` al arrancar (después de sembrar municipios).
7. Pint (preset laravel), PHPStan nivel 7, ESLint/Prettier, `tsconfig strict`.
8. CI (GitHub Actions): servicio PostgreSQL + Redis, `composer install`, `npm ci`, `npm run build`, `pint --test`, `phpstan`, `npm run lint`, `npm run types`, `php artisan test`.
9. Copiar desde `legacy/referenciados-app/`: `server/municipios.json` a `database/data/`, `public/icono.svg` y `public/robots.txt` a `public/`.
10. Locale `es`, `APP_TIMEZONE=UTC`, traducciones de validación en español (`lang/es`), aunque los mensajes de negocio se escriben literal.

Entregable: repositorio con CI en verde y página de login vacía.

---

## F1 · Base de datos y dominio

RF: doc 04 completo, RF-LIS-05, RN-13.

Tareas:
1. Migraciones en el orden de doc 04 §6, incluidos índices parciales y por expresión con `DB::statement`.
2. Enums `Rol`, `EstadoReferido`, `TipoLista`.
3. Modelos con relaciones, *casts*, *scopes* de alcance (`visiblePara`) y *accessors* (`puesto_nombre`, `municipio_nombre`, `mesas_lista`).
4. `Support\Normalizador` (texto, cédula, teléfono, `norm()` de importación) y reglas `Rules\Cedula`, `Telefono`, `TextoNormalizado`, `CodigoUsuario`, `ClaveSegura`.
5. `Support\MesasParser` (leer/escribir) y `Support\FechaLocal`.
6. `Services\Codigos` (siguiente código por rol), `Services\ClaveTemporal`, `Models\Auditoria::registrar`.
7. Seeders `MunicipioSeeder` (1.105) y `ResponsabilidadSeeder`; `DemoSeeder` para desarrollo (puestos, barrios, coordinadores, líderes, referidos, testigos, candidatos).
8. Factories para todos los modelos.
9. Pruebas unitarias: normalizadores (casos del legado: `1.122.334.455` → `1122334455`, `0012` → `12`, `310 555 1234`, `+57 300…`), parser de mesas (`"1, 2, 5-7"`, rangos inválidos, > 60), siguiente código, clave temporal (formato y alfabeto), esquema (índice parcial impide dos activos del mismo líder pero permite descartado + activo).

DoD extra: `php artisan migrate:fresh --seed` < 10 s; 1.105 municipios y 4 responsabilidades.

---

## F2 · Autenticación, sesiones y seguridad

RF: RF-AUT-01…09, RN-05, RN-16, RNF-04. Pruebas: T-001…T-004 y las adicionales de login/sesión de doc 08 §4 (login en minúsculas, bloqueo, límite por IP, expiración). (T-104 pasa a F5: requiere restablecer clave; T-105 se cubre por `UsuarioActivo` y F5 la repite vía `UsuarioController@update`).

Tareas:
1. `config/auth.php` con provider `usuarios`; `HASH_DRIVER=argon2id`.
2. `SesionController@store` + `LoginRequest`: búsqueda `lower(usuario)`, activo, hash de relleno para usuario inexistente, bloqueo de cuenta (5 → 15 min), `RateLimiter` por IP, auditoría (`login_fallido`, `cuenta_bloqueada`, `inicio_sesion`), `session()->regenerate()`, `session(['login_en' => now()])`, `ultimo_acceso`.
3. `SesionController@destroy` (auditoría `cierre_sesion`).
4. Middleware `UsuarioActivo`, `LimiteSesion`, `CambioClavePendiente`, `VerificarRol`; registro en `bootstrap/app.php`.
5. `CambioClaveController` (validaciones RF-AUT-05, cierre de otras sesiones, auditoría).
6. Servicio `Sesiones::cerrarDe(Usuario, ?exceptoId)` (borra en `sessions`).
7. Comandos `campana:instalar` (admin inicial, RF-AUT-08) y `campana:crear-admin` (RF-AUT-09).
8. `CabecerasSeguridad` + política CSP con nonce (Vite), `TrustProxies`, `X-Robots-Tag`, HSTS en producción.
9. Manejo de excepciones (doc 03 §8): JSON vs Inertia, mensajes del legado, 401 con `codigo: sesion`.
10. CSRF: prueba que una petición con `Origin` ajeno y sin token falla (T-004 se reinterpreta como "petición de otro sitio bloqueada" ⇒ 419/403).
11. Pantallas `Auth/Login` y `Auth/CambiarClave` (AccesoLayout).
12. Prueba de ruta *default deny* (doc 05 §1).

DoD extra: probar en móvil real el flujo login → cambio obligatorio → inicio.

---

## F3 · Layout, navegación y componentes base

RF: doc 06 §1–4, RF-SIS-06, RNF-01, RNF-06, RNF-09.

Tareas:
1. Tokens en `app.css` (`@theme`) y mapeo a variables shadcn.
2. `AppLayout` (barra sticky, menú por rol desde `menu` compartido, píldoras con scroll y activa centrada), `AccesoLayout`.
3. `HandleInertiaRequests::share` (`app`, `yo`, `menu`, `flash`).
4. `InicioController` (redirige a la primera vista del menú).
5. Componentes: `Campo`, `Modal` (Drawer/Dialog), `Confirmar`, `MostrarClave`, `Chip`, `Kpi`, `Barrita`, `Paginacion`, avisos (sonner, máx. 2, duraciones).
6. `lib/http.ts` (axios con manejo de 401/403 `cambiar_clave` → redirección, error de red ⇒ `{status:0}`), `lib/formato.ts` (`num()` es-CO, `fechaCorta`, `horaCorta`).
7. Página `Cuenta/Show` (RF-CTA-01).
8. Pruebas: menú por rol (4 roles), redirección de vista no permitida, `Cuenta` para testigo.

### Pendientes heredados de F2

- Título del documento y `<title>` con `APP_NOMBRE` (`config('campana.nombre')`), no `APP_NAME`/`VITE_APP_NAME` (RF-SIS-02).
- Error de negocio en una visita GET de Inertia: hoy devuelve texto plano (modal de Inertia); hacer una página de error Inertia antes de F4 ("Registro no encontrado." al abrir un registro ajeno).
- Páginas de error del framework en español (RNF-09).
- Reintroducir avisos (sonner) de forma compatible con la CSP (F2 quitó `<Toaster />`) y mostrar `flash.exito` ("Contraseña actualizada").
- `aria-invalid`/`aria-describedby` en los campos de acceso (RNF-06).
- Tokens de color (`#16324f`, `#0e2238`) en lugar de literales en `AccesoLayout`.
- Helpers globales de pruebas (`RutasTest`, `claveImpresa`) a un namespace o closures; `esPublica()` solo por nombre (o método+URI).
- `Tests\Support\Cliente`: reiniciar también `Inertia\ResponseFactory` entre peticiones cuando F3 agregue `Inertia::share`/flash condicional.
- Retirar `name`, `auth` y `sidebarOpen` de las props compartidas junto con el layout del starter.
- MEJORA candidata para la spec: el límite de 30 ingresos/15 min por IP cuenta ingresos exitosos; con NAT de operador el Día E podría bloquear testigos.
- `lib/http.ts`: al recibir 401 (`codigo: sesion`) por axios, llamar `router.clearHistory()` antes de ir al login (la rama JSON de `Respuestas::sesionTerminada` no puede marcar `clearHistory`).

---

## F4 · Listas y candidatos (admin)

RF: RF-LIS-01…06. Pruebas: T-005…T-007, T-081.

Tareas:
1. `ListaController` (index con `usos`/`testigos`, store en bloque con municipio, update nombre/activo/mesas con unicidad, destroy con bloqueo por uso).
2. `CandidatoController` (index por rol, store en bloque con orden, update con mover arriba/abajo, destroy con bloqueo por votos).
3. Página `Listas/Index` con 4 tarjetas, `SelectorLugar` (solo depto/municipio) para puestos, modales Mesas/Renombrar/Eliminar.
4. Auditorías `lista_*`, `candidato*`.

---

## F5 · Usuarios

RF: RF-USU-01…08. Pruebas: T-008…T-010, T-028, T-104, T-105.

Tareas:
1. `UsuarioController@index` (alcance, filtros, columnas calculadas con subconsultas, orden, `siguiente`).
2. `store` (validaciones, clave temporal, flash `credenciales`), `update` (reglas de admin, desasignar líderes de coordinador degradado, cierre de sesiones al desactivar, detalle de auditoría con cambios).
3. `CargaMasivaUsuarioController` (parser de líneas con `;`/tab/`,` y comillas, encabezado, todo o nada, transacción, flash `creados`).
4. `restablecerClave` (reglas coordinador/admin), `cerrarSesiones`.
5. Página `Usuarios/Index` (admin y "Mis líderes"), modales de usuario, carga masiva con descarga CSV de credenciales (BOM, `;`, anti-fórmulas).

---

## F6 · Referenciados

RF: RF-REF-01…11, RN-02, RN-06…09, RN-12, RN-15. Pruebas: T-011…T-025, T-029…T-032, T-046…T-049, T-051, T-080.

Tareas:
1. `Services\Lugar` (validación municipio/puesto/texto) y `Services\Duplicados` (`revisarCedula`, `controlar` con códigos `propio`/`duplicado`).
2. `Services\FiltrosReferidos` (q con escape e `ILIKE`, municipio, barrio, puesto, líder, coordinador, sin mesa, duplicados, estado según rol).
3. `ReferidoController`: `create` (catálogos), `store` (autorización, duplicados, captura de violación única ⇒ `propio`), `index` (paginado 50, `otros` solo sup.), `update` (alcance, descartado, reasignación, duplicados con mensajes alternos, auditoría con campos cambiados), `descartar`, `restaurar` (captura única), `destroy` (admin).
4. `VerificarCedulaController` (throttle, `excluir`).
5. `MunicipioController` (agrupado y ordenado con colación española: `Collator('es')` o `usort` con `strcoll`).
6. Páginas `Registrar/Create` y `Registros/Index` con `SelectorLugar`, `EstadoCedula`, `BotonRegistraduria`, `ConfirmarDuplicado`, modales editar/descartar, filtros en URL, paginación.
7. Mensaje de "faltan barrios" según rol.

DoD extra: prueba de carga local con 100.000 referidos (factory) ⇒ listado < 300 ms.

---

## F7 · Duplicados

RF: RF-DUP-01…02. Pruebas: T-033…T-035, T-041…T-043.

Tareas:
1. `Duplicados::grupos(Usuario)` (cédulas con > 1 activo, `en_alcance` por fila, filtro de grupos visibles, `puede_resolver`).
2. `Duplicados::resolver` (validaciones, 403 fuera de alcance, descarte en transacción con motivo literal, auditoría).
3. Página `Duplicados/Index`.

---

## F8 · Informes y motor de Excel

RF: RF-INF-01…05. Pruebas: T-026, T-027, T-036…T-040, T-044, T-045, T-050.

Tareas:
1. `Services\ExcelWriter` sobre OpenSpout: `descargar(nombreArchivo, hojas[])` con título, fila vacía, encabezado estilizado, anchos, numéricos, panel congelado, autofiltro, saneo de nombres de hoja y de caracteres de control. **Prueba que reabre el archivo** y verifica celdas, estilos y nombres de hoja.
2. `Services\Informes`: definiciones de los 9 informes (títulos, columnas `{titulo, clave, ancho, numero}`, permiso, consulta PostgreSQL equivalente a `informes.js`) + `resumen()` (KPIs, equipo, 30 días locales).
3. `InformeController@index` (pestaña + filtros; 404 "Informe no disponible.").
4. `ExportacionController` (un tipo o completo, nombres de hoja, título con fecha local y código, nombre de archivo, auditoría con querystring).
5. Página `Informes/Index` (pestañas, KPIs, `GraficaDias`, `TablaInforme` con barra y totales, descargas).

DoD extra: comparar con el legado los resultados de cada informe sobre el mismo conjunto de datos (script de comparación opcional que carga el mismo escenario en ambos).

---

## F9 · Importación desde Excel/CSV

RF: RF-IMP-01…06. Pruebas: T-071…T-079.

Tareas:
1. `Services\LectorHoja`: .xlsx (primera hoja, números como texto sin `.0`, notación científica entera) y .csv (codificación UTF-8/Latin-1, BOM, separador detectado, comillas); rechazo de `.xls` con mensaje literal; límites de tamaño.
2. `Services\Importacion`: plantilla (4 hojas, instrucciones literales), mapeo de encabezados por alias normalizados, resolución de municipio (departamento/predeterminado/homónimos), puesto, barrio, cédula repetida, clasificación, líder destino, guardado con `insertOrIgnore` en transacción, auditoría.
3. `ImportacionController@plantilla` y `@store` (JSON, multipart).
4. `ModalImportar` en Registros (selector "Cargar a nombre de" para sup., radios de duplicados, autorización, revisión, KPIs, tablas, guardar).

---

## F10 · Ficha del líder y fotos

RF: RF-FIC-01…05. Pruebas: T-060…T-070.

Tareas:
1. `Services\Fotos` (validar tamaño/mimes/magic bytes, guardar `{carpeta}/{32hex}.{ext}` en disco privado, entregar con cabeceras, borrar).
2. `FichaController` (alcance de fichas, `show` con estadísticas y `como_referido`, `update` con validación, unicidad de cédula ⇒ 409, auditoría).
3. `FotoLiderController` (store multipart ≤ 1,5 MB, destroy, show).
4. Exportación de fichas (`UsuarioController@exportar`).
5. Modal `Ficha` (foto circular con iniciales, cámara frontal y reducción 720 px/0,82, cifras, aviso como referido, formulario con `SelectorLugar`).

---

## F11 · Testigos y cobertura

RF: RF-TES-01…09. Pruebas: T-052…T-059, T-082, T-083, T-102, T-103.

Tareas:
1. `TestigoRequest` (validaciones y `MesasParser` contra mesas del puesto) y avisos de mesas ocupadas.
2. `TestigoController` (index con alcance y filtros, store/update con unicidad de cédula ⇒ 409 y avisos en flash, estado con efecto en usuario y sesiones, destroy admin con bloqueo por reportes, exportar 2 hojas).
3. `Services\Cobertura` (todos los puestos activos y testigos activos).
4. `AccesoTestigoController` (crear `T-###` o restablecer; flash credenciales).
5. Página `Testigos/Index` (pestañas, filtros, tarjetas, modal `FormTestigo`, KPIs y tabla de cobertura).

---

## F12 · Día de la elección

RF: RF-DIA-01…09. Pruebas: T-081…T-101.

Tareas (backend):
1. `Services\DiaE`: `testigoDe(usuario)`, `mesasPermitidas`, `alertas(reporte, votos)`, `cargarReportes(usuario)` (alcance, votos, alertas, mesa con cifras distintas, `principal` = más reciente por puesto+mesa usando `COALESCE(actualizado_en, creado_en)` con milisegundos), `resumen(usuario)` (consolidado, porcentajes, avance por puesto, totales, máx. 400 reportes).
2. `MisMesasController@index|datos|show`.
3. `ReporteMesaController@store` (`ReporteMesaRequest`: mesa permitida, `cliente_id`, idempotencia, candidatos activos, números 0–5000, foto obligatoria la primera vez ≤ 4,5 MB; *upsert* en transacción; reemplazo de votos; limpieza de fotos; auditoría `e14_reportado|e14_corregido`; respuesta con alertas).
4. `DiaEController@index|reporte|foto|exportar` (3 hojas con columna por candidato).

Tareas (frontend):
5. `Mesas/Index` con lista de mesas, formulario E-14 en página, cámara trasera, reducción 1800 px/0,8, indicador de cuadre, validación previa, envío multipart.
6. `lib/cola-offline.ts` (IndexedDB + memoria, sincronización `online`/20 s/al montar, reglas de error) y guardado de "última info" para sin señal.
7. `DiaE/Index` con `usePoll(30000)`, KPIs, consolidado con barras, avance por puesto, reportes con chips y `VerReporte`.

DoD extra: prueba E2E (Playwright, viewport móvil) del flujo testigo: reportar con red, cortar red (`context.setOffline(true)`), reportar otra mesa ⇒ "Pendiente de envío", restaurar red ⇒ "Enviada" sin duplicados.

---

## F13 · Auditoría

RF: RF-AUD-01…02 (+ MEJORA-01). Pruebas: T-045.

Tareas: `AuditoriaController@index` (filtros, 100 por página, lista de acciones), diccionario de etiquetas en `resources/js/lib/acciones.ts`, página `Auditoria/Index`. Prueba que **toda** acción del legado se registra (tabla de RF-AUD-02 + MEJORA-01).

---

## F14 · PWA, accesibilidad, CSP y rendimiento

RF: MEJORA-02, RNF-01…06, RF-SIS-03/04.

Tareas:
1. `vite-plugin-pwa`: manifest, service worker (doc 06 §8), aviso de actualización disponible que no interrumpe un reporte en curso.
2. Auditoría de CSP en todas las páginas (cero violaciones), cabeceras verificadas con prueba.
3. Revisión de accesibilidad (axe en Playwright) en Login, Registrar, Registros, Mis mesas, Día E.
4. Lighthouse móvil ≥ 90 (Rendimiento/Accesibilidad) en Login, Registrar y Mis mesas.
5. Índices y consultas: `EXPLAIN ANALYZE` de listados, informes y tablero con datos de volumen.

---

## F15 · Respaldos y comandos de operación

RF: RF-SIS-05 (+ MEJORA-05).

Tareas:
1. `spatie/laravel-backup`: base (pg_dump) + `storage/app/private`; destinos `local` y `spaces`; retención `RESPALDOS_CONSERVAR`; notificación por correo opcional.
2. Scheduler: `backup:run` cada `RESPALDO_CADA_HORAS` (por defecto diario), `backup:clean`, `backup:monitor`.
3. Documentar y probar **restauración** en un entorno limpio (doc 09 §8).
4. Comandos finales: `campana:instalar`, `campana:crear-admin`, `backup:run` (manual).

---

## F16 · Despliegue en Forge + DigitalOcean y simulacro

Ver doc 09. Tareas:
1. Crear servidor (staging) en Forge sobre DigitalOcean; site, base de datos, Redis, SSL, variables, deploy script, scheduler, firewall.
2. `campana:instalar` en staging; carga de datos de prueba.
3. **Simulacro del Día E**: N testigos simulados (script k6 o Playwright en paralelo) enviando fotos de 1–2 MB; medir tiempos, errores, uso de CPU/RAM; ajustar `pm.max_children`, `client_max_body_size`, `upload_max_filesize`, `post_max_size`.
4. Servidor de producción por campaña; checklist de salida a producción (doc 09 §10).

**Pendiente heredado de F2:** el script de despliegue de doc 09 ejecuta `php artisan campana:verificar` después de `migrate --force` sin `--seed` y sin `set -e`: en el primer despliegue la tabla `municipios` está vacía y el sitio quedaría en mantenimiento. Usar `php artisan migrate --force --seed` (los seeders son idempotentes) y `set -e` al inicio del script.

---

## F17 · (Condicional) Migración de datos del legado

Solo si existe una instalación Node en uso con datos reales. Ver doc 10. Comando `legado:importar {ruta.db} {ruta-archivos}`, verificación de conteos y de muestras, estrategia de contraseñas.

---

## Riesgos y mitigaciones

| Riesgo | Impacto | Mitigación |
|---|---|---|
| Diferencias SQLite → PostgreSQL en informes (SUM de booleanos, CAST de mesa, LIKE sensible a mayúsculas, GROUP BY estricto) | Cifras distintas | Pruebas de paridad por informe con el escenario de `prueba.js`; consultas revisadas en doc 04 §5. |
| CSP estricta rompe componentes que inyectan estilos | Pantallas sin estilo | Prueba temprana en F3 con `sonner`, Radix y vaul; nonce o CSS en bundle. |
| Offline del testigo en iOS (IndexedDB/SW con restricciones) | Reportes perdidos | E2E + prueba manual en iPhone en modo avión; mensaje claro "no cierre la app"; idempotencia por `cliente_id`. |
| Carga simultánea de fotos el Día E | Errores 413/502 | Límites Nginx/PHP, servidor 4 GB ese día, simulacro previo. |
| OpenSpout sin alguna capacidad de formato | Excel distinto | Verificación en F8; PhpSpreadsheet como respaldo. |
| Contraseñas scrypt del legado | Usuarios sin acceso tras migrar | Doc 10: verificador *legacy* con rehash o regeneración planificada de claves. |
| Datos personales (Ley 1581) | Riesgo legal | Autorización obligatoria, servidor por campaña, respaldos cifrados en Spaces privado, borrado al cerrar. |

## Orden sugerido de trabajo con Claude Code

1. Abrir sesión en `Electo/` (carga `CLAUDE.md`).
2. Por fase: "Implementa la Fase Fn del plan (doc 07) siguiendo SDD: primero las pruebas T-xxx de doc 08, luego backend, luego la página". Revisar el diff contra el archivo legado citado.
3. Cerrar cada fase con el DoD y un commit por tarea.
