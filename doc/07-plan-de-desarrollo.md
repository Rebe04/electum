# 07 · Plan de desarrollo

Método **SDD**: cada fase toma requisitos de la spec (doc 02), escribe primero las pruebas de *feature* del RF (doc 08), implementa backend, luego la pantalla mobile first, y cierra con la **Definición de Terminado (DoD)** común.

## DoD común (aplica a toda tarea)

- [ ] Pruebas de *feature* del RF en verde (agrupadas con el ID del RF).
- [ ] Textos en español, tono "usted", en `lang/`; validación con `lang/es`.
- [ ] Autorización verificada en servidor (Gate/Policy), con prueba de rol no permitido y de registro fuera de alcance.
- [ ] Acción de auditoría registrada (evento/listener) con la acción del catálogo RF-AUD-02.
- [ ] Pantalla revisada a 360 px y en escritorio; sin errores en consola ni violaciones de CSP.
- [ ] `pint`, `phpstan`, `npm run lint`, `npm run types`, `php artisan test` en verde.
- [ ] PR con referencia al RF.

## Mapa de fases

| Fase | Nombre | Depende de | Estimación (días, 1 dev senior) | Hito |
|---|---|---|---|---|
| F0 | Preparación del proyecto | — | 1,5 | M1 |
| F1 | Base de datos y dominio | F0 | 2 | M1 |
| F2 | Autenticación, sesiones y seguridad | F1 | 3 | M1 |
| F2-bis | Rehacer F0–F2 a la manera de Laravel (completada) | F2 | 3 | M1 |
| F3 | Layout, navegación y componentes base (completada) | F2-bis | 2,5 | M1 |
| F4 | Listas y candidatos (completada) | F3 | 1,5 | M2 |
| F4-bis | Identidad visual ELECTUM DATA (D-9) (completada) | F4 | 0,5 | M2 |
| F5 | Usuarios (completada) | F3 | 2,5 | M2 |
| F6 | Referenciados (registrar, listar, editar) | F4, F5 | 4 | M2 |
| F7 | Duplicados | F6 | 1 | M2 |
| F8 | Informes y motor de Excel | F6 | 3 | M3 |
| F9 | Importación desde Excel/CSV | F8 | 2,5 | M3 |
| F10 | Ficha del líder y fotos | F5, F6 | 2 | M3 |
| F11 | Testigos y cobertura | F4, F5 | 2,5 | M4 |
| F12 | Día E (testigo, E-14 offline, tablero) (completada) | F11, F8 | 4,5 | M4 |
| F18 | Mapa de la campaña y barrios oficiales (completada) | F6 | 4 | M3 |
| F19 | Consultas de intención de voto (encuestador) (completada) | F5, F18, F8 | 5 | M4 |
| F13 | Auditoría | F2 | 0,5 | M5 |
| F14 | PWA, accesibilidad, CSP y rendimiento (completada; Lighthouse pasa a F16) | F12, F19 | 2,5 | M5 |
| F15 | Respaldos y comandos de operación | F1 | 1 | M5 |
| F20 | Comparación detallada con el sistema base (antes de desplegar) (completada) | F14, F19 | 1,5 | M5 |
| F16 | Despliegue en Forge + DigitalOcean y simulacro | F14, F15, F20 | 2 | M5 |
| F17 | (Condicional) Migración de datos del sistema anterior | F16 | 2 | M5 |
| F21 | Almacén (rol almacenista, insumos, entregas, Mis insumos, mapa de entregas) | F5, F18, F8 | 4 | después de M5 |
| F22 | Agenda del candidato (rol coordinador de agenda, calendario, recordatorios por correo, informe) | F21 | 4 | después de M5 |
| F23 | Rol candidato de solo consulta (RN-23, RF-CAN) | F22 | 1,5 | después de M5 |
| F25 | Consultas con preguntas del administrador y cero pérdidas sin señal (2026-11-06) | F19, F14 | 3 | después de M5 |
| | **Total** | | **≈ 53 días + 15 % de contingencia ≈ 12 semanas** | |

Hitos:
- **M1 Base segura**: login, cambio de clave, roles, layout. Demo interna.
- **M2 Registro operativo**: listas, usuarios, registro, registros, duplicados. **Se puede pilotear con líderes reales** (staging).
- **M3 Gestión completa**: informes, exportaciones, importación, fichas.
- **M4 Testigos y Día E**: listo para simulacro.
- **M5 Producción**: auditoría, PWA, respaldos, despliegue, simulacro de carga.

Las fases F4/F5, F8/F10/F11 pueden ejecutarse en paralelo si hay dos personas.

**ELECTUM DATA 2.0.0** (octubre de 2026): el sistema de referencia agregó el mapa de la campaña, las consultas de intención de voto con el rol encuestador, la foto del E-14 desde la galería (2.000 px, ≤ 1,5 MB) y la app sin señal. Se agregan **F18** y **F19** (sin renumerar las demás) y se ajustan F5, F12 y F14. Orden recomendado: … F11 → F18 → F12 → F19 → F13 → F14 …

---

## F0 · Preparación del proyecto

**Objetivo**: proyecto Laravel listo, con calidad y CI desde el día uno.

Tareas:
1. Preparar el entorno WSL y copiar el proyecto a `~/electo` (doc 11 §1–§3). Dejar el sistema anterior como copia local en `legacy/referenciados-app/` (y el `.zip` en `legacy/`), fuera de git.
2. Instalar Laravel con el **React starter kit** oficial **en la raíz del repositorio** (doc 11 §4): se crea en una carpeta temporal y se mueve con `rsync --ignore-existing` para no pisar `CLAUDE.md` ni `doc/`. Confirmar versiones de Laravel, Inertia 3, React 19, Tailwind 4, TS. `git init`, `.gitignore` de Laravel + exclusiones de `legacy/` (doc 03 §4) y primer commit.
2b. Configurar las exclusiones de `legacy/` en Tailwind y en Oxlint/Oxfmt (`vite.config.ts`; doc 03 §4).
3. Eliminar lo que no aplica del starter kit: registro, recuperación por correo, verificación de email, 2FA y ajustes de perfil por defecto (si viene con Fortify, desactivar esas *features*); quitar `users`/`password_reset_tokens`.
4. PostgreSQL y Redis nativos en Ubuntu/WSL (doc 11 §2), base `referenciados` y `referenciados_test`. `.env.example` con todas las variables de doc 03 §6.
5. Instalar: `openspout/openspout`, `spatie/laravel-backup`, `spatie/laravel-csp`, `larastan/larastan`, `pestphp/pest` (+ plugin Laravel); npm: `vite-plugin-pwa`, `idb`, `sonner`, `vaul` (si no vienen).
6. `config/campana.php` y validación de `MUNICIPIO_PREDETERMINADO` al arrancar (después de sembrar municipios).
7. Pint (preset laravel), PHPStan nivel 7, Vite+ (`vp check`: Oxlint y Oxfmt), `tsconfig strict`.
8. CI (GitHub Actions): servicio PostgreSQL + Redis, `composer install`, `npm ci`, `npm run build` (antes de las pruebas: necesitan `public/build`), `pint --test`, `phpstan`, `npm run lint`, `npm run types`, `php artisan test`.
9. Datos de municipios en `database/data/`, `public/icono.svg` y `public/robots.txt` en `public/`.
10. Locale `es`, `APP_TIMEZONE=UTC`, traducciones en español (`lang/es`: validación, auth, paginación y estados HTTP). Los textos propios de la aplicación van en `lang/`.

Entregable: repositorio con CI en verde y página de login vacía.

---

## F1 · Base de datos y dominio

RF: doc 04 completo, RF-LIS-05, RN-13.

Tareas:
1. Migraciones en el orden de doc 04 §6, incluidos índices parciales y por expresión con `DB::statement`. Catálogos en tablas separadas (`puestos`, `barrios`, `responsabilidades`) con claves foráneas reales; `testigos.mesas` en `jsonb`.
2. Enum `Rol` y `EstadoReferido`.
3. Modelos con relaciones, *casts*, *scopes* de alcance (`visiblePara`) y *accessors* (`puesto_nombre`, `municipio_nombre`, `mesas_lista`).
4. `Support\Normalizador` (cédula, teléfono, encabezados de importación), *traits* de reglas en `app/Concerns/` (cédula, teléfono, nombre, clave) que normalizan en `prepareForValidation()` y validan con reglas estándar, y la regla propia `Rules\Mesas`.
5. `Support\MesasParser` (leer/escribir) y `Support\FechaLocal`.
6. `Actions\Usuarios\GenerarCodigo` (siguiente código por rol), `Actions\Usuarios\GenerarClaveTemporal`, `Models\Auditoria::registrar`.
7. Seeders `MunicipioSeeder` (1.105) y `ResponsabilidadSeeder`; `DemoSeeder` para desarrollo (puestos, barrios, coordinadores, líderes, referidos, testigos, candidatos).
8. Factories para todos los modelos.
9. Pruebas unitarias: normalizadores (`1.122.334.455` → `1122334455`, `0012` → `12`, `310 555 1234`, `+57 300…`), parser de mesas (`"1, 2, 5-7"`, rangos inválidos, > 60), siguiente código, clave temporal (formato y alfabeto), esquema (índice parcial impide dos activos del mismo líder pero permite descartado + activo).

DoD extra: `php artisan migrate:fresh --seed` < 10 s; 1.105 municipios y 4 responsabilidades.

---

## F2 · Autenticación, sesiones y seguridad

RF: RF-AUT-01…09, RN-05, RN-16, RNF-04. Pruebas: *feature* de RF-AUT-01…09 (ingreso, bloqueo de cuenta, límite por conexión, expiración por inactividad y por límite absoluto, cambio de clave obligatorio y voluntario, administrador inicial). El restablecimiento de la clave por un administrador y la desactivación inmediata se prueban de nuevo en F5.

Tareas (estado después de F2-bis):
1. *User provider* propio `usuarios_activos` registrado en `AppServiceProvider::boot()` con `Auth::provider(...)` y `withQuery(activo)`; `config/auth.php` apunta `providers.usuarios.driver` a él; `HASH_DRIVER=argon2id`.
2. `SesionController` (create/store/destroy) y `Auth\LoginRequest::authenticate()` (patrón del starter kit; la revisión del bloqueo va al principio de `authenticate()`, sin `ensureIsNotRateLimited()` aparte, con `claveLimite()`, `claveBloqueo()`, `bloqueada()`, `desbloquear()` y `minutosRestantes()`): usuario sin distinguir mayúsculas, bloqueo de cuenta con `RateLimiter` dentro de `LoginRequest` (5 fallos en 900 s) y límite por IP como middleware de ruta `throttle:login-ip` (30 en 15 min; su respuesta vuelve al formulario con el error bajo el campo `usuario`); `session()->regenerate()`. El evento `Login` guarda `login_en` y `ultimo_acceso`.
3. Auditoría por eventos: suscriptor `AuditarAcceso` para `Login`, `Failed`, `Lockout`, `Logout` y `ClaveCambiada` (`inicio_sesion`, `login_fallido`, `cuenta_bloqueada`, `cierre_sesion`, `cambio_clave`).
4. Middleware `LimiteSesion` y `CambioClavePendiente`; `AuthenticateSession` (`auth.session`); registro en `bootstrap/app.php`.
5. `CambioClaveController` + `PasswordUpdateRequest` (reglas de RF-AUT-05 con `Password::defaults()`); evento `ClaveCambiada`; las demás sesiones las cierra `AuthenticateSession` (la actual guarda el hash nuevo al responder; sin `Auth::logoutOtherDevices()`).
6. Gates `registrar`, `supervisar`, `administrar` y `reportar-e14` y middleware `can:` en los grupos de rutas; prop compartida `auth.can`.
7. Comandos `campana:instalar` (admin inicial, RF-AUT-08) y `campana:crear-admin` (RF-AUT-09).
8. `CabecerasSeguridad` + política CSP con nonce (Vite), `TrustProxies`, `X-Robots-Tag`, HSTS en producción.
9. Errores estándar (doc 03 §8): página Inertia `error`, 419 con aviso, sesión terminada con aviso y `clearHistory`.
10. CSRF: una petición de otro sitio sin token no ejecuta la acción (419).
11. Pantallas `auth/login` y `auth/cambiar-clave` (AccesoLayout), con `<Form>` e `InputError` por campo.
12. Prueba de ruta *default deny* (doc 05 §1).

DoD extra: probar en móvil real el flujo login → cambio obligatorio → inicio.

---

## F2-bis · Rehacer F0–F2 a la manera de Laravel (completada)

**Objetivo**: que lo construido en F0–F2 siga el principio nuevo (el sistema anterior define **qué**; Laravel define **cómo**) antes de que F3 construya encima. Plan: `doc/planes/2026-10-08-f2b-laravel-idiomatico.md` (decisiones D1–D13). No cambia ninguna función ni regla de negocio.

Tareas (una por commit, con la suite en verde):
1. Documentación del principio y la arquitectura (`CLAUDE.md`, doc 03, 05, 07, 08).
2. Documentación de la spec y los documentos de soporte (doc 01, 02, 04, 06, 09, 10, 11).
3. Reglas que solo existían en el código anterior, escritas en palabras en doc 02.
4. Base de pruebas, textos en `lang/` y configuración nativa (`APP_NAME`, `SESSION_LIFETIME`, `/up`).
5. Modelo de datos: catálogos separados (`puestos`, `barrios`, `responsabilidades`) y `testigos.mesas` en `jsonb`.
6. Dominio de F1: normalización en `prepareForValidation()`, reglas estándar, `Rules\Mesas` y `GenerarCodigo` como acción.
7. Ingreso con el patrón del starter kit (`LoginRequest`, `RateLimiter`) y auditoría por eventos.
8. Cambio de contraseña como el starter kit y sesiones con `AuthenticateSession` y *user provider* con `withQuery(activo)`.
9. Autorización con Gates y `can:`; `auth.can` compartido.
10. Errores estándar y página de error Inertia (`error`).
11. Frontend: props compartidas (`app`, `auth.user`, `auth.can`, flash `toast`), avisos sonner compatibles con la CSP y tipos.
12. Pruebas estándar (sin `Cliente` ni `Paridad`), pruebas de arquitectura y limpieza de referencias al sistema anterior.
13. Verificación en vivo (navegador a 360 px y escritorio) y cierre. Hecha: 53/53 comprobaciones, cero violaciones de CSP (ingreso, cambio de clave, inicio con aviso, menú lateral y página 404) y cero errores de consola.

DoD: `pint --test`, `phpstan`, `npm run lint`, `npm run types`, `npm run build` y `php artisan test` en verde; cero violaciones de CSP al mostrar un aviso.

---

## F3 · Layout, navegación y componentes base (completada)

RF: doc 06 §1–4, RF-SIS-06, RF-SIS-07, RF-CTA-01, RNF-01, RNF-06, RNF-09.

Tareas:
1. Documentación de F3 (spec primero) y pendientes de documentación.
2. Navegación en el servidor: `MenuPrincipal` (menú por rol), `InicioController` y Mi cuenta (`CuentaController`, `rol_etiqueta`).
3. Identidad visual: tokens en `app.css` (`@theme`) mapeados a las variables shadcn, solo tema claro, fuente del sistema y limpieza del starter kit.
4. Pruebas del cliente (Vitest, `npm test`) y utilidades `lib/formato.ts` y `lib/navegacion.ts`.
5. `AppLayout` con barra sticky, menú de píldoras (`MenuPildoras`, sustituido en F4-bis) y avisos (sonner).
6. Componentes base: `Campo`, `Modal` (Drawer/Dialog), `Confirmar`, `MostrarClave`, `Chip`, `Kpi`, `Barrita`, `Paginacion`, y CSP de vaul.
7. Página `Cuenta/Show` (RF-CTA-01).
8. Higiene de pruebas heredada de F2-bis.
9. Verificación en vivo y cierre de la fase.

Plan: `doc/planes/2026-10-09-f3-layout-navegacion.md` (tareas 1–6). Desde la tarea 7 se trabajó con la forma de trabajo de CLAUDE.md §4: tareas pequeñas con plan corto en el chat.

Cierre: verificación en un navegador real a 360 × 740 y 1280 × 800 con los cuatro roles y el cambio obligatorio de contraseña (148/148 comprobaciones): ingreso → Mi cuenta, barra y menú, nombres de 60 caracteres sin desplazamiento horizontal, cambio de contraseña con clave errada y correcta, cerrar sesión y botón Atrás, página 404, cero violaciones de CSP y cero errores de consola.

Queda para F4–F12: cada pantalla aparece sola en el menú al registrar su ruta con el nombre de doc 05 §2 (`MenuPrincipal`); la primera fase que use `Modal` en una página comprueba la CSP en vivo con un modal abierto.

### Pendientes heredados de F2

Solo queda la MEJORA candidata para la spec (se decide con el dueño antes de F12): el límite de 30 ingresos/15 min por IP cuenta ingresos exitosos; con NAT de operador el Día E podría bloquear testigos.

### Pendientes de F2-bis que se resolvían en F5

Resueltos en F5 (tareas 1–6): juego de caracteres del usuario en minúsculas, borrado de sesiones al desactivar, `GenerarCodigo` en transacción con reintento y chip «Bloqueado» con desbloqueo al restablecer.

---

## F4 · Listas y candidatos (admin) (completada)

RF: RF-LIS-01…06. Pruebas: *feature* de RF-LIS-01…06 (`tests/Feature/Listas/`) y Vitest de `Listas/Index`.

Tareas:
1. Catálogos: `ListaController@index` (puestos, barrios y responsabilidades con `usos`/`testigos`), `PuestoController`, `BarrioController`, `ResponsabilidadController` (carga en bloque con `insertOrIgnore` sobre los índices `lower(nombre)`, edición con `NombreLibre`, borrado bloqueado si está en uso), auditoría `lista_*` (evento `ListaAgregada` + `ListaObserver`). Spec completada: qué cuenta como "en uso" y formatos de detalle (doc 02 RF-LIS-03/04/06).
2. Candidatos: `CandidatoController` (orden consecutivo al final, mover con `MoverCandidato` y una sola auditoría por movimiento, borrado bloqueado con votos), nombre único sin distinguir mayúsculas (migración `ux_candidatos`), auditoría `candidato*`.
3. Página `Listas/Index`: 4 tarjetas con su propio `errorBag`, `SelectorMunicipio` (Departamento → Municipio, reutilizable por `SelectorLugar`), modales Mesas y Renombrar, confirmación de borrado.
4. Revisión del diff contra la spec y correcciones (municipio vacío ya no cae al predeterminado; `mover` no se combina con otros cambios; botones bloqueados mientras responde el servidor).

Cierre: verificación en un navegador real a 360 × 740 y 1280 × 800 (30/30 comprobaciones): carga en bloque con repetidos, error de una tarjeta sin afectar a las otras, modal Mesas (bottom sheet) y Renombrar (Dialog), desactivar, mover, eliminar, sin desplazamiento horizontal, cero violaciones de CSP con los modales abiertos y cero errores de consola.

---

## F4-bis · Identidad visual ELECTUM DATA (D-9) (completada)

RF: doc 06 §1–4, RF-SIS-04, RF-SIS-07. El dueño aprobó la guía de estilo basada en el ícono; se aplica ahora porque cada fase siguiente se construye sobre el marco.

Tareas:
1. Spec: doc 06 §1–4 (tokens, fuentes, reglas, layouts, componentes), RF-SIS-04, RF-SIS-07 (presentación del menú), escala del mapa en azules (RF-MAP-03), paleta de candidatos (RF-CON-09) y encabezado del Excel.
2. Tokens en `app.css`, Lexend y Source Sans 3 servidas por la app (subconjunto latino), ícono y `marca.svg`, `theme-color`, variantes de `Button`, `Kpi`, `Chip`, `Paginacion`, `Barrita`.
3. Marco: `AccesoLayout` en azul noche; `AppLayout` con barra superior y `MenuInferior` en el celular y `MenuLateral` desde 1024 px (reemplazan a `MenuPildoras`); grupos e íconos en `lib/navegacion.ts` y `components/icono-menu.tsx`, con pruebas Vitest.

Cierre: capturas en un navegador real a 360 × 740, 1280 × 800 y 1366 × 820 (acceso, Listas y Mi cuenta como administrador y líder), sin desplazamiento horizontal.

---

## F5 · Usuarios (completada)

RF: RF-USU-01…08. Pruebas: *feature* de RF-USU-01…08 (incluidas: el coordinador no crea usuarios ni restablece claves de líderes ajenos; un usuario desactivado pierde la sesión).

Tareas:
0. Rol **encuestador** (RF-USU-01/03, RN-03, RN-18): caso `Encuestador` del enum (prefijo `E`), migración que amplía el check de `usuarios.rol` (valores literales; la migración de `usuarios` queda fija en los cuatro roles originales), Gate `encuestar`, excluido de líderes y alcances; solo alta individual.
1. `UsuarioController@index` (alcance, filtros, columnas calculadas con subconsultas, orden, `siguiente`, chip «Bloqueado» con `LoginRequest::bloqueada()`).
2. Usuario de soporte (RN-20, RF-AUT-10, MEJORA-06): columna `soporte` (único parcial y check), comando `campana:soporte`, `UsuarioPolicy` (otro admin solo el soporte; el soporte oculto ⇒ 404) y acciones por fila en el listado.
   Luego `store` (validaciones, clave temporal, flash `credenciales`, `GenerarCodigo` en transacción con reintento), `update` (reglas de admin, rol encuestador, desasignar líderes de coordinador degradado, borrar las sesiones al desactivar, detalle de auditoría con cambios).
3. `CargaMasivaUsuarioController` (parser de líneas con `;`/tab/`,` y comillas, encabezado, todo o nada, transacción, flash `creados`; claves temporales con Argon2id al mínimo de OWASP, ADR-09).
4. `restablecerClave` (coordinador solo sus líderes, fuera de alcance ⇒ 404; desbloquea con `LoginRequest::desbloquear()`), `cerrarSesiones`.
5. Página `Usuarios/Index` (admin y "Mis líderes"), modales de usuario, carga masiva con descarga CSV de credenciales (BOM, `;`, anti-fórmulas); `fechaCorta`/`horaCorta` aceptan `null`.
6. Pendientes de ingreso y contraseña: `login_fallido` y `cuenta_bloqueada` buscan la cuenta igual (también inactivas); la nueva contraseña exige dígitos ASCII; mensajes de contraseña acotados al cambio de contraseña; revisión de los 403/404 de doc 05 §3.
7. Revisión del diff contra la spec, verificación en vivo y cierre.

Decisiones (2026-10-16): usuario de soporte único por instalación, oculto, creado por consola, por encima de los administradores y que se salta las reglas de negocio de lo editable (cada RF lo indica con "Soporte:"); un admin crea admins pero no los modifica. Un coordinador que restablece la clave de un líder ajeno recibe 404 (RN-05), no 403; reglas del rol encuestador al editar en RF-USU-05.

---

## F6 · Referenciados

RF: RF-REF-01…11, RN-02, RN-06…09, RN-12, RN-15. Pruebas: *feature* de RF-REF-01…11 y de visibilidad por rol (RN-02).

Tareas:
1. Validación de municipio/puesto en el `FormRequest` (`Rule::exists`) y acciones `Referidos\RevisarCedula` y `Referidos\RegistrarReferido`: si el mismo líder ya tiene la cédula activa, error en `cedula`; si la tienen otros líderes y no hay confirmación, error en `confirmar_duplicado` (la página abre el diálogo y reenvía con `confirmar_duplicado: true`).
2. Consulta de filtros de referidos (q con escape e `ILIKE`, municipio, barrio, puesto, líder, coordinador, sin mesa, duplicados, estado según rol).
3. `ReferidoController`: `create` (catálogos), `store` (autorización, duplicados; ante una carrera, `UniqueConstraintViolationException` se relanza como error de validación en `cedula`), `index` (paginado 50, `otros` solo sup.), `update` (alcance por Policy, descartado, reasignación, duplicados), `descartar`, `restaurar`, `destroy` (admin). La auditoría la escribe el *observer* de `Referido`.
4. `VerificarCedulaController` (throttle, `excluir`).
5. Municipios agrupados y ordenados con colación española (`Collator('es')` o `usort` con `strcoll`), enviados como prop diferida de las páginas que los usan.
6. Páginas `Registrar/Create` y `Registros/Index` con `SelectorLugar`, `EstadoCedula`, `BotonRegistraduria`, `ConfirmarDuplicado`, modales editar/descartar, filtros en URL, paginación.
7. Mensaje de "faltan barrios" según rol.

DoD extra: prueba de carga local con 100.000 referidos ⇒ listado < 300 ms (`php artisan test --group=rendimiento`; excluida de la corrida normal).

---

## F7 · Duplicados

RF: RF-DUP-01…02. Pruebas: *feature* de RF-DUP-01…02.

Tareas:
1. Consulta de cruces `grupos(Usuario)` (cédulas con > 1 activo, `en_alcance` por fila, filtro de grupos visibles, `puede_resolver`).
2. Acción `Duplicados\ResolverCruce` (validaciones, Policy para el alcance, descarte en transacción con el motivo definido en RF-DUP-02; la auditoría sale del evento `CruceResuelto`).
3. Página `Duplicados/Index`.

---

## F8 · Informes y motor de Excel

RF: RF-INF-01…05. Pruebas: *feature* de RF-INF-01…05, con cifras esperadas calculadas a mano en la spec (RF-INF-03) para cada informe.

Tareas:
1. `ExcelWriter` sobre OpenSpout: `descargar(nombreArchivo, hojas[])` con título, fila vacía, encabezado estilizado, anchos, numéricos, panel congelado, autofiltro, saneo de nombres de hoja y de caracteres de control. **Prueba que reabre el archivo** y verifica celdas, estilos y nombres de hoja.
2. Consulta `Informes`: definiciones de los 9 informes (títulos, columnas `{titulo, clave, ancho, numero}`, permiso, consulta PostgreSQL según las definiciones de RF-INF-03) + `resumen()` (KPIs, equipo, 30 días locales).
3. `InformeController@index` (pestaña + filtros; un informe no permitido para el rol se trata como inexistente: 404).
4. `ExportacionController` (un tipo o completo, nombres de hoja, título con fecha local y código, nombre de archivo, auditoría con querystring).
5. Página `Informes/Index` (pestañas, KPIs, `GraficaDias`, `TablaInforme` con barra y totales, descargas).

DoD extra: cada informe se verifica contra un escenario de datos propio, con cifras esperadas calculadas a mano en la spec.

### F8-bis · Inicio (tablero) (MEJORA-07, pedido el 2026-10-17)

RF: RF-INF-06, RF-SIS-07. Tareas: spec; `CrucesDuplicados::contar`; `TableroController` (`/inicio`) con props diferidas; entrada por rol en `MenuPrincipal`; página `Inicio/Index` con `GraficaDias` por período y promedio; pruebas *feature* por rol (alcance, líder sin datos de otros), de menú y entrada, de rendimiento con 100.000 referidos, y Vitest de la página.

---

## F9 · Importación desde Excel/CSV

RF: RF-IMP-01…06. Pruebas: *feature* de RF-IMP-01…06.

Tareas:
1. `LectorHoja`: .xlsx (primera hoja, números como texto sin `.0`, notación científica entera) y .csv (codificación UTF-8/Latin-1, BOM, separador detectado, comillas) según RF-IMP-02; rechazo de `.xls` con la indicación de guardarlo como .xlsx o CSV; límites de tamaño.
2. Acciones `Importacion\*`: plantilla (4 hojas, con las instrucciones de RF-IMP-01), mapeo de encabezados por alias normalizados, resolución de municipio (departamento/predeterminado/homónimos), puesto, barrio, cédula repetida, clasificación, líder destino, guardado con `insertOrIgnore` en transacción, auditoría.
3. `ImportacionController@plantilla` y `@store` (formulario Inertia multipart; la vista previa vuelve como prop).
4. `ModalImportar` en Registros (selector "Cargar a nombre de" para sup., radios de duplicados, autorización, revisión, KPIs, tablas, guardar).

---

## F10 · Ficha del líder y fotos

RF: RF-FIC-01…05. Pruebas: *feature* de RF-FIC-01…05.

Tareas:
1. Fotos: `FormRequest` con `File::image()->types([...])->max(1536)`, `store()` en el disco privado (nombre aleatorio), entrega por controlador tras la Policy con `Cache-Control: private, no-store`, borrado.
2. `FichaController` (alcance de fichas, `show` con estadísticas y `como_referido`, `update` con validación y `Rule::unique` para la cédula, auditoría por *observer*).
3. `FotoLiderController` (store multipart ≤ 1,5 MB con `forceFormData`, destroy, show).
4. Exportación de fichas (`UsuarioController@exportar`).
5. Modal `Ficha` (foto circular con iniciales, cámara frontal y reducción 720 px/0,82, cifras, aviso como referido, formulario con `SelectorLugar`).

---

## F11 · Testigos y cobertura

RF: RF-TES-01…09. Pruebas: *feature* de RF-TES-01…09.

Tareas:
1. `TestigoRequest` (validaciones y `MesasParser` contra mesas del puesto) y avisos de mesas ocupadas.
2. `TestigoController` (index con alcance y filtros, store/update con `Rule::unique` para la cédula y avisos en flash, estado con efecto en usuario y sesiones, destroy admin con bloqueo por reportes, exportar 2 hojas).
3. Consulta `Cobertura` (todos los puestos activos y testigos activos).
4. `AccesoTestigoController` (crear `T-###` o restablecer; flash credenciales).
5. Página `Testigos/Index` (pestañas, filtros, tarjetas, modal `FormTestigo`, KPIs y tabla de cobertura).

---

## F12 · Día de la elección (completada)

RF: RF-DIA-01…09. Pruebas: *feature* de RF-DIA-01…09.

Tareas (backend):
1. Consulta `DiaE`: `testigoDe(usuario)`, `mesasPermitidas`, `alertas(reporte, votos)`, `cargarReportes(usuario)` (alcance, votos, alertas, mesa con cifras distintas, `principal` = el reporte más reciente por puesto+mesa, según la regla de RF-DIA-07), `resumen(usuario)` (consolidado, porcentajes, avance por puesto, totales, máx. 400 reportes).
2. `MisMesasController@index|datos|show`.
3. `ReporteMesaController@store` (`ReporteMesaRequest`: mesa permitida, `cliente_id`, idempotencia, candidatos activos, números 0–5000, foto obligatoria la primera vez ≤ 1,5 MB; *upsert* en transacción; reemplazo de votos; limpieza de fotos; auditoría `e14_reportado|e14_corregido`; respuesta con alertas).
4. `DiaEController@index|reporte|foto|exportar` (3 hojas con columna por candidato).

Tareas (frontend):
5. `Mesas/Index` con lista de mesas, formulario E-14 en página, cámara trasera **y galería**, reducción 2.000 px con calidades 0,8/0,7/0,6 hasta ≤ 1,5 MB (sin metadatos, muestra el peso), indicador de cuadre, validación previa, envío multipart.
6. `lib/cola-offline.ts` (IndexedDB + memoria, sincronización `online`/20 s/al montar, reglas de error) y guardado de "última info" para sin señal.
7. `DiaE/Index` con `usePoll(30000)`, KPIs, consolidado con barras, avance por puesto, reportes con chips y `VerReporte`.

DoD extra: prueba E2E (Playwright, viewport móvil) del flujo testigo: reportar con red, cortar red (`context.setOffline(true)`), reportar otra mesa ⇒ "Pendiente de envío", restaurar red ⇒ "Enviada" sin duplicados.

---

## F13 · Auditoría

RF: RF-AUD-01…02 (+ MEJORA-01). Pruebas: *feature* de RF-AUD-01…02.

Tareas: `AuditoriaController@index` (filtros, 100 por página, lista de acciones), diccionario de etiquetas en `resources/js/lib/acciones.ts`, página `Auditoria/Index`. Prueba que **toda** acción del catálogo RF-AUD-02 (+ MEJORA-01) se registra.

---

## F14 · PWA, accesibilidad, CSP y rendimiento (completada; Lighthouse pasa a F16)

RF: RF-SIS-08, RNF-01…06, RF-SIS-03/04.

Tareas:
1. `vite-plugin-pwa`: manifest con la marca ELECTUM DATA, service worker (doc 06 §8) con *precache* de los datos geográficos, aviso de actualización disponible que no interrumpe un reporte ni una consulta en curso.
2. Auditoría de CSP en todas las páginas (cero violaciones), cabeceras verificadas con prueba.
3. Revisión de accesibilidad (axe en Playwright) en Login, Registrar, Registros, Mis mesas, Mis barrios, Mapa, Día E.
4. Lighthouse móvil ≥ 90 (Rendimiento/Accesibilidad) en Login, Registrar y Mis mesas.
5. Índices y consultas: `EXPLAIN ANALYZE` de listados, informes y tablero con datos de volumen.

Hecho el 2026-10-18:
1. **PWA:** service worker propio y manifest servido por Laravel (doc 06 §8). E2E `app-sin-senal.spec.ts`: el encuestador y el testigo abren la app sin señal.
2. **CSP y consola:** cero violaciones de la CSP y ningún error en la consola en todas las pantallas de los 5 roles (E2E `calidad.spec.ts`).
3. **Accesibilidad:** axe (WCAG 2.1 AA) sin hallazgos en ingreso, Registrar, Registros, Mapa, Día E, Mis mesas, Mis barrios y Consultas.
4. **Lighthouse:** pasa a F16. Se mide en staging con HTTPS, compresión y la caché de Nginx; en `php -S` local no es representativo.
5. **Volumen:** las pruebas de rendimiento de las fases 6 a 18, más `RendimientoConsultasTest`. Con 50.000 respuestas:
   - Trabajo de campo: 345 ms.
   - Resultados y Mapa: 77 ms.
   - Envío de una respuesta desde el celular: 7 ms.
   - Excel: 4,3 s con 6 MB de memoria.

   Se corren con `php artisan test --group=rendimiento`.

---

## F15 · Respaldos y comandos de operación

RF: RF-SIS-05 (+ MEJORA-05).

Tareas:
1. `spatie/laravel-backup`: base (pg_dump) + `storage/app/private`; destinos `local` y `spaces`; retención `RESPALDOS_CONSERVAR`; notificación por correo opcional.
2. Scheduler: `backup:run` cada `RESPALDO_CADA_HORAS` (por defecto diario), `backup:clean`, `backup:monitor`.
3. Documentar y probar **restauración** en un entorno limpio (doc 09 §9).
4. Comandos finales: `campana:instalar`, `campana:crear-admin`, `backup:run` (manual).

---

## F20 · Comparación detallada con el sistema base (antes de desplegar) (completada)

Resultado en doc 12 (2026-10-18). Las correcciones están en la rama `f20-paridad` y las decisiones pendientes, en doc 12 §5.

Pedida por el dueño el 2026-10-18. Se hace **al final de todo el desarrollo, justo antes de desplegar** en el servidor para pruebas (antes de F16). El objetivo es que el socio, al usar esta versión, sienta que usa el sistema que él hizo, pero mejorado.

Tareas:
1. Inventario de funciones del sistema base (ELECTUM DATA 2.0.0, copia local en `legacy/electum-data`): pantallas, acciones, roles, reglas, mensajes, exportaciones, comportamiento sin señal.
2. Comparar una por una contra esta versión: qué hace igual, qué hace distinto (y si la diferencia es una decisión de la spec), qué falta.
3. Comparar el esquema de datos (SQLite del sistema base, desde su `db.js` o una base real si el dueño la entrega) con el de PostgreSQL: campos, restricciones e índices, y que no se pierda información al migrar (doc 10).
4. Comparar seguridad (autenticación, sesiones, permisos, CSP, límites de envío, archivos privados) y rendimiento (consultas con volumen, tamaño de las páginas, tiempos de respuesta).
5. Informe al dueño con los hallazgos: lo que falta, lo que hay que cambiar y lo que quedó mejor. Lo que falte se convierte en tareas antes de F16.

Se pueden usar varios agentes en paralelo (uno por módulo) y un revisor final.

---

## F16 · Despliegue en Forge + DigitalOcean y simulacro

Ver doc 09. Tareas (división acordada con el dueño el 2026-10-19):
1. **Servidor de pruebas** en Forge sobre DigitalOcean: servidor, base, site, SSL, variables, script de despliegue, scheduler, PHP, Nginx, firewall, alertas y respaldos en Spaces. *Hecha el 2026-10-19* (`pruebas.electum.com.co`).
2. **Doc 09 al día** con lo aprendido en la instalación: servicios y costos, tamaños, la interfaz actual de Forge, la plantilla completa del `.env`, el script *zero downtime*, Nginx sin cabeceras duplicadas, Spaces en otra región, red privada por campaña, ampliación para el Día E.
3. **Datos de prueba en el servidor:** volumen (≈ 100.000 referidos, cientos de testigos con sus mesas) sin Faker, que no se instala en producción.
4. **Simulacro del Día E:** testigos simulados (k6) enviando fotos de 1–2 MB, junto con el tablero, Registros e Informes. Medir tiempos, errores, CPU, RAM y *CPU steal*; fijar `pm.max_children`, `AUTH_TIMEBOX_DURATION` y el tamaño del servidor.
5. **Lighthouse móvil ≥ 90** (Rendimiento y Accesibilidad) en Login, Registrar y Mis mesas, sobre el servidor de pruebas (viene de F14).
6. **Sentry:** errores del servidor y del celular, sin datos personales.
7. **Cloudflare:** la app confía en las IP de Cloudflare (doc 12 §5, decisión 6), el firewall solo admite Cloudflare y la configuración segura del panel (doc 09 §7.3).
8. **Desplegar solo con el CI en verde:** el CI llama al *deploy hook* y se apaga *Push to deploy*.

Estado (2026-10-19): tareas 2 a 8 hechas (PR #28 a #32, llevados a `main` en el PR #33). Resultados del simulacro y de Lighthouse en doc 08 §8. Costo de Argon2id: se conserva (doc 12 §5, decisión 9). En el servidor de pruebas quedaron activos Sentry (servidor y navegador), el despliegue desde el CI, el correo con DMARC y Cloudflare completo (doc 09 §7.3: nube naranja, DNS-01, firewall de DigitalOcean y *Authenticated Origin Pulls*), todo comprobado el 2026-10-19.

Después: ensayo con el respaldo real del socio (`legado:importar --simular`), comparación final, servidor del primer cliente con el checklist (doc 09 §11) y licenciamiento.

**Pendiente heredado de F2 (resuelto en la tarea 1):** el script de doc 09 §7.1 lleva `set -e` y carga los municipios (`MunicipioSeeder`, idempotente) antes de `campana:verificar`, que se ejecuta antes de activar la versión: si falla, la versión anterior sigue en servicio.

---

## F17 · (Condicional) Migración de datos del sistema anterior (completada)

Solo si existe una instalación del sistema anterior (Node) en uso con datos reales. Ver doc 10. RF: RF-SIS-09 (comando `legado:importar {base} {archivos} {--simular}`, conteos y cifras verificados, auditoría `migracion_legado`), RF-SIS-10 (opción A: la clave anterior entra una vez y se guarda con Argon2id). Pruebas: *feature* en `tests/Feature/Migracion/` sobre bases SQLite del esquema 4 armadas en la prueba (`tests/Support/BaseLegado.php`): IDs y relaciones, municipios por nombre, uniones por mayúsculas (puestos, barrios, candidatos, reportes, metas), textos, fotos (faltantes, no imagen, ruta insegura), simulación, base de otra versión, destino con datos y reversión ante error; unitaria de scrypt con vectores de la RFC 7914 y hashes hechos por el sistema anterior. Ensayo con bases generadas por el propio sistema anterior (doc 10 §6), que además corrigió el rendimiento de los filtros de Informes/Registros y de Inicio (doc 12 §6).

---

## F18 · Mapa de la campaña y barrios oficiales (completada)

RF: RF-MAP-01…04, RF-LIS-07. Pruebas: *feature* de RF-MAP (alcance por rol, filtros, conteos solo activos, 403 a líder/testigo/encuestador) y RF-LIS-07 (73 oficiales, repetidos sin distinguir mayúsculas, auditoría); Pest de la normalización de nombres, los líderes distintos por zona y el validador de mapas; Vitest de la escala de color.

Tareas:
1. Formato de mapas (doc 04 §7): conversión única de Meta y San Martín al formato (fusiona las formas repetidas, como Los Molinos, y pasa los alias a los archivos); `App\Support\Mapas` (catálogo por departamento/municipio, zonas, alias) y comando `mapas:validar` con su prueba sobre todos los archivos; comando `mapas:importar` (GeoJSON → formato propio, doc 04 §7.6).
2. Normalización y coincidencia barrio ↔ zona en el servidor (RF-MAP-03) y consulta `MapaCampana` (por municipio, por zona con líderes distintos, no ubicados, puestos del municipio predeterminado); `MapaController@index` con filtros y alcance.
3. `lib/escala-color.ts`, con pruebas Vitest.
4. Componente `MapaZonas` (SVG, rótulos, ficha, zoom con botones/rueda/pellizco, arrastre) y página `Mapa/Index` (tres niveles, rankings, leyenda, no ubicados).
5. `BarrioOficialController` y botón en `Listas/Index` (RF-LIS-07).
6. Mapa del municipio en Inicio para admin y coordinador (RF-INF-06, pedido por el dueño el 2026-10-17): pestañas "Casco urbano" y "Veredas" con `MapaNivel`, encima de la lista de barrios.

---

## F19 · Consultas de intención de voto (encuestador) (completada)

RF: RF-CON-01…12, RN-18, RN-19. Pruebas: *feature* de RF-CON con el **escenario Q** de doc 08 (márgenes, voto blando, quién va adelante, alertas, anulación, Excel, auditoría de descargas, anonimato, idempotencia, límite 40/min, cerrada y barrio no asignado).

Tareas:
1. Esquema (`consultas`, `consulta_asignaciones`, `consulta_respuestas`), modelos, enum `EstadoConsulta`; `Barrio::enUso()` incluye consultas.
2. `ConsultaController` (index, store, show por pestañas, update con la regla de opciones con respuestas, cierre/reapertura, destroy), `AsignacionConsultaController`.
3. Clases de consulta `TrabajoDeCampo` (avance, hoy, alertas de calidad) y `ResultadosConsulta` (distribuciones, margen, voto blando, por barrio, para reforzar); `AnulacionConsultaController`.
4. Exportación Excel (3 hojas con la marca, OpenSpout en *streaming*) y auditoría de la descarga.
5. Encuestador: `MisBarriosController@index|datos`, `RespuestaConsultaController@store` (validación en orden, idempotencia, limitador 40/min, hora de captura).
6. Páginas `Consultas/Index`, `Consultas/Show` (5 pestañas, mapa de resultados con `MapaZonas`) y `MisBarrios/Index` (flujo de 5 preguntas, cola sin señal con `cola-offline.ts`).

DoD extra: E2E (Playwright, viewport móvil) del encuestador: consulta con red, cortar red, dos consultas ⇒ "{n} sin enviar", restaurar red ⇒ enviadas sin duplicados. Hecho en `tests/e2e/encuestador-sin-senal.spec.ts`, más el recorrido del administrador por las 5 pestañas a 360 px y en escritorio (sin errores en la consola ni desbordes).

---

## F21 · Almacén (propuesta del socio, 2026-10-20)

RF: RF-ALM-01…11, RN-21. Pruebas: *feature* por RF en `tests/Feature/Almacen/` (existencias que nunca bajan de 0, también con dos entregas a la vez; devolución ≤ lo que tiene la persona; anulación que revierte y sus dos bloqueos; búsqueda exacta, auditada y con límite; acceso del almacenista solo a su módulo; Mis insumos solo con entregas; Excel auditado).

Tareas (una rama por grupo, PR apilados):
1. Rol `almacenista` (enum, migración del CHECK, crear/editar/listar usuarios, menú, entrada, gate `operar-almacen`), tablas `insumos`, `movimientos_almacen` y `movimiento_lineas`, insumos (admin) y existencias.
2. Entradas, entregas y devoluciones con la búsqueda por cédula (recarga parcial, limitador `buscar-cedula-almacen`).
3. Movimientos, anulación y Excel.
4. Mis insumos (gate `recibir-insumos`, confirmación).
5. Mapa de entregas (reutiliza `MapaNivel` con los textos en "unidades").
6. Ayuda del almacenista y del almacén; datos de demostración y E2E móvil del almacenista.

---

## F22 · Agenda del candidato (propuesta del socio, 2026-10-20)

RF: RF-AGE-01…10, RN-22, RF-CTA-02. El rol **candidato** (solo lectura de toda la campaña) va en su propia fase después de esta.

Tareas: (1) rol `coordinador_agenda`, correo y recordatorios en usuarios, tabla `ajustes`; (2) eventos: crear, editar, cruce de horario, reprogramar, cerrar y cancelar; (3) calendario semanal y WhatsApp; (4) recordatorios por correo (tarea cada minuto, interruptor y Mi cuenta); (5) informe y Excel; (6) Ayuda, datos de prueba, E2E y documentación.

---

## F23 · Rol candidato (solo consulta, 2026-10-20)

RF: RN-23, RF-CAN-01…03 (y los cambios en RN-19, RF-AGE-01/07/09, RF-CTA-02). Tareas: (1) rol, gates de lectura (`ver-campana`, `ver-supervision`, `ver-consultas`, `ver-almacen`, `ver-mapa-entregas`) y rutas de lectura separadas de las de escritura; (2) middleware `solo.lectura`; (3) alcance como el administrador (`Rol::veTodo()`, `Rol::veComoSupervisor()`); (4) páginas sin acciones de cambio; (5) Ayuda, datos de prueba, E2E. Prueba clave: toda ruta autenticada que no es GET responde 403 al candidato.

---

## F24 · Ajustes de los módulos tras la revisión del dueño (2026-10-21)

RF: RF-ALM-05 (la cédula buscada vale solo para la pantalla que la buscó: marca al azar en la dirección, nunca la cédula; salir y volver deja la pantalla vacía), RN-23 y RF-CAN-02/03, RF-USU-02, RF-FIC-01/02/05 (el candidato ve Usuarios y las fichas en solo lectura, gate `ver-usuarios`), RF-AGE-02 (vista por mes: cuadrícula desde 1024 px y mes desplegable con puntos en el celular). Pruebas: `MovimientosTest` (marca, error con persona, volver a entrar), `CandidatoTest` (Usuarios, ficha, foto y 403 de escrituras), `EventosTest` (semanas completas del mes en hora local, mes por defecto), Vitest de la ficha de solo lectura, de Usuarios del candidato y de las dos vistas del mes, y pasos nuevos en los E2E de almacén, candidato y agenda.


---

## F25 · Consultas con preguntas del administrador (decisión del dueño y su socio, 2026-11-06)

RF: RF-CON-01, 03, 04, 06, 07, 08, 09, 10, 11, 12 y 13, RF-DIA-05, RN-19. Decisiones: el administrador escribe las preguntas y sus opciones (una opción por respuesta, sin texto libre); una pregunta principal opcional da "va adelante", "para reforzar", el cruce y el mapa; el cruce reemplaza al voto blando y a la segunda opción; con respuestas solo se agregan opciones y se reordena. El modo sin señal se conserva (opción A del dueño) con estas protecciones: guardar antes de enviar (también el E-14), lo que el servidor no puede contar queda por revisar en vez de borrarse, aviso real si el celular no puede guardar, borrador paso a paso y aviso a las 24 horas sin enviar.

Tareas: (1) spec; (2) esquema, conversión de lo existente sin perder respuestas y formulario de preguntas; (3) encuestador, validación y cola; (4) resultados, cruce, mapa, alertas y Excel; (5) por revisar; (6) importador, Ayuda y E2E. Pendiente del dueño: la prueba real con un celular y una tablet (encuestar sin señal, apagar el equipo y volver a conectarlo).
---

## Riesgos y mitigaciones

| Riesgo | Impacto | Mitigación |
|---|---|---|
| Diferencias SQLite → PostgreSQL en informes (SUM de booleanos, CAST de mesa, LIKE sensible a mayúsculas, GROUP BY estricto) | Cifras distintas | Pruebas por informe con cifras esperadas calculadas a mano; consultas revisadas en doc 04 §5. |
| CSP estricta rompe componentes que inyectan estilos | Pantallas sin estilo | Prueba temprana con `sonner`, Radix y vaul (F2-bis la resuelve para los avisos); nonce o CSS en el *bundle*. |
| Offline del testigo en iOS (IndexedDB/SW con restricciones) | Reportes perdidos | E2E + prueba manual en iPhone en modo avión; mensaje claro "no cierre la app"; idempotencia por `cliente_id`. |
| Carga simultánea de fotos el Día E | Errores 413/502 | Límites Nginx/PHP, servidor 4 GB ese día, simulacro previo. |
| OpenSpout sin alguna capacidad de formato | Excel distinto | Verificación en F8; PhpSpreadsheet como respaldo. |
| Contraseñas scrypt del sistema anterior | Usuarios sin acceso tras migrar | Doc 10: proveedor de usuarios que acepta el hash anterior y lo rehace al ingresar, o regeneración planificada de claves. |
| Datos personales (Ley 1581) | Riesgo legal | Autorización obligatoria, servidor por campaña, respaldos cifrados en Spaces privado, borrado al cerrar. |
| Publicación de resultados de consultas (Ley 2494 de 2025) | Riesgo legal | Resultados solo para el admin, marca "USO INTERNO — NO PUBLICAR" en pantalla y Excel, auditoría de cada descarga (RN-19). |
| Mapas de otro municipio | Sin niveles 2 y 3 | Datos geográficos como archivos; agregar un municipio = agregar sus archivos (RF-MAP-04). |

## Orden sugerido de trabajo con Claude Code

1. Abrir sesión en `Electo/` (carga `CLAUDE.md`).
2. Por fase: "Implementa la Fase Fn del plan (doc 07) siguiendo SDD: primero las pruebas de *feature* de los RF de la fase (doc 08), luego backend, luego la página". Revisar el diff contra el RF y doc 03 (convenciones).
3. Cerrar cada fase con el DoD y un commit por tarea.
