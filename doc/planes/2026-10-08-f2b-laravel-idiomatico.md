# F2-bis · Rehacer F0–F2 a la manera de Laravel — Plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Que lo construido en F0–F2 y la documentación sigan el principio nuevo: el sistema anterior define **qué** hace la aplicación; **cómo** lo decide Laravel (framework, starter kit oficial, patrones de Breeze, documentación de Laravel e Inertia).

**Architecture:** Primero se cambia la documentación (principio, arquitectura, spec y reglas que hoy solo existen en el código anterior). Después se rehace el código por capas, dejando la suite en verde en cada tarea:
1. Base de pruebas y configuración.
2. Modelo de datos y dominio de F1.
3. Ingreso.
4. Contraseña y sesiones.
5. Autorización.
6. Errores.
7. Frontend.
8. Limpieza de pruebas y comentarios.

Cada tarea reescribe sus propias pruebas en el mismo commit.

**Tech Stack:** Laravel 13.35, PHP 8.4, inertia-laravel 3.5.1, @inertiajs/react 3.8, React 19, TS strict, Tailwind 4, shadcn/ui, Wayfinder, Pest 5.3, Larastan nivel 7, PostgreSQL 16/17, Redis, spatie/laravel-csp.

**Spec:** `doc/02-especificacion-funcional.md` (la reescriben las Tareas 1–3). Fuentes del diagnóstico, en el directorio de trabajo del plan (`.superpowers/sdd/<este plan>/`):
- `auditoria-codigo.md`: hallazgos **H-01…H-25**, con la evidencia en `vendor/`.
- `auditoria-docs.md`: hallazgos **C1-xx, C2-xx y C3-xx**, y el texto nuevo de `CLAUDE.md` §4/§5.

Cada tarea cita los IDs que resuelve; el implementador debe leer esas secciones de la auditoría.

## Decisiones tomadas (el dueño delegó el "cómo")

| ID | Decisión | Si resulta equivocada |
|---|---|---|
| D1 | **Sin Fortify.** El ingreso y el cambio de clave siguen el patrón Breeze/React starter kit: `LoginRequest::authenticate()` (la revisión del bloqueo va dentro de `authenticate()`, sin `ensureIsNotRateLimited()` aparte; auxiliares `claveLimite()`, `claveBloqueo()`, `bloqueada()`, `desbloquear()`, `minutosRestantes()`) y `PasswordUpdateRequest`. Razones en auditoria-codigo §2.1. | Instalar Fortify más adelante (por ejemplo para 2FA) es aditivo. |
| D2 | **Bloqueo de cuenta con `RateLimiter`** (caché/Redis), con clave por cuenta de 5 intentos en 900 s. Se eliminan las columnas `usuarios.intentos_fallidos` y `bloqueado_hasta`. | Un `FLUSHALL` de Redis desbloquea cuentas; se acepta. |
| D3 | **Nombres de campo de Laravel.** Ingreso: `usuario`, `password`. Cambio de clave: `current_password`, `password`, `password_confirmation`. | Solo nombres. |
| D4 | **Sesiones:** `$middleware->authenticateSessions()` y un *user provider* con `withQuery(activo = true)`. Desaparecen `UsuarioActivo` y `Sesiones::cerrarDe/terminar`. Se conservan el driver `database`, la lotería `[0,100]` y la limpieza horaria, que pasa a `app('session')->driver()->getHandler()->gc(config('session.lifetime') * 60)`. | El corte ocurre en la siguiente petición, igual que antes. |
| D5 | **Errores estándar.** Validación ⇒ `errors.<campo>` (JSON 422). Permisos ⇒ 403. No encontrado ⇒ 404. CSRF ⇒ 419 con *redirect back* y aviso. Hay una sola página Inertia `error` vía `Inertia::handleExceptionsUsing`. Se eliminan `Respuestas` y `ErrorNegocio`. | — |
| D6 | **Autorización:** Gates `registrar`, `supervisar`, `administrar` y `reportar-e14`, con el middleware `can:` en los grupos. Un rol no permitido ve 403 (página de error), sin redirección silenciosa. | — |
| D7 | **Auditoría por eventos:** un suscriptor `AuditarAcceso` para `Login`, `Failed`, `Lockout`, `Logout` y el evento propio `ClaveCambiada`. | — |
| D8 | **Datos:** `listas` se divide en `puestos`, `barrios` y `responsabilidades`, con claves foráneas reales. `testigos.mesas` pasa a `jsonb` con *cast* `array` (`list<int>`). Se **editan las migraciones de creación**: no hay producción. La base local de desarrollo se recrea con `migrate:fresh --seed`. | Revertir las migraciones (todo está en git). |
| D9 | **Configuración nativa:** `APP_NAME` es el único nombre de la campaña (sale `APP_NOMBRE`). La inactividad usa `SESSION_LIFETIME` (sale `SESION_HORAS_INACTIVIDAD`). `env()` con valores por defecto; `config/campana.php` solo interpreta `AUTORIZACION_DATOS` (activa salvo `0`/`false`/`no`/`off`) y los enteros (vacíos o inválidos = valor por defecto). Se quita `/salud`; queda `/up`. | Cambiar nombres en `.env` de Forge (aún no hay despliegue). |
| D10 | **Textos libres en español, tono "usted"**, en `lang/es/*.php` y `lang/es.json`. Los de validación vienen de `lang/es/validation.php` + `attributes`. Se ajustan `lang/es/auth.php` (`failed`, `throttle`) a textos claros. | Solo textos. |
| D11 | **Pruebas estándar:** `actingAs`, `withSession`, `assertInvalid`, `assertInertia`, `assertInertiaFlash` y `Event::fake`. Se eliminan `Tests\Support\Cliente` y `tests/Feature/Paridad`. Las pruebas se agrupan por requisito (`describe('RF-AUT-01 …')`). | — |
| D12 | **Avisos (sonner)** compatibles con la CSP **sin** `unsafe-inline`. sonner 2.0.8 inyecta un `<style>` sin nonce (`node_modules/sonner/dist/index.mjs:2-9`); la Tarea 11 lo resuelve y lo prueba (cero violaciones). | — |
| D13 | **Lógica en clases inyectables** (`app/Actions/<Modulo>/`); utilidades puras en `app/Support/`. Nada estático con estado. | — |

## Global Constraints

- Principio: el sistema anterior define **qué**; Laravel define **cómo**. Prohibido copiar del código anterior formatos de respuesta, orden de verificaciones, códigos de estado o estructura. Prohibido citar archivos o líneas del sistema anterior en código, pruebas, commits o documentos (salvo en `doc/10-migracion-de-datos.md` y en el aviso histórico de `doc/01`).
- PHP: `declare(strict_types=1);`, tipado completo, Pint (preset laravel), PHPStan/Larastan **nivel 7 incluyendo `tests/`**. En las pruebas Pest no se usa `$this`: se usan las funciones de `Pest\Laravel` (`get`, `post`, `actingAs`…) o `test()->`.
- Dominio en español (tablas, columnas, modelos, URL, textos de UI, acciones de auditoría); plomería del framework en inglés.
- Textos al usuario en español, tono "usted", en archivos `lang/`; nunca literales sueltos en controladores ni servicios.
- Mobile first: inputs ≥ 46 px de alto con fuente de 16 px, objetivos táctiles ≥ 44 px, diseño a 360 px.
- CSP estricta con nonce: sin `unsafe-inline`, sin estilos en línea en HTML. `style` de React (CSSOM) está permitido.
- Cada tarea termina con `./vendor/bin/pint --test && ./vendor/bin/phpstan analyse && npm run lint && npm run types && npm run build && php artisan test` en verde y sin `public/hot`.
- Commits en español con prefijo convencional (`refactor(F2b): …`, `docs(F2b): …`, `test(F2b): …`) y la línea `Co-Authored-By` del modelo que hizo el trabajo.
- No tocar `legacy/` (solo lectura, y solo en la Tarea 3).
- Reglas que nunca se rompen (CLAUDE.md §7), sin excepción:
  - El testigo solo accede a Mis mesas, E-14, candidatos, Mi cuenta y Salir.
  - Con clave temporal, todo lleva a cambiarla salvo cambiar la contraseña y Salir.
  - Desactivar un usuario corta su acceso.
  - `noindex, nofollow`.
  - Las fotos son privadas.

## Review Focus

1. **Clave temporal + rol:** un testigo con clave temporal que abre una ruta de administración debe ir a cambiar la clave, no a un 403. La revisión de clave va antes que `can:`.
2. **Cuenta bloqueada y clave correcta:** tras 5 fallos, la clave correcta tampoco entra durante 15 minutos. El sexto intento no vuelve a auditar `cuenta_bloqueada`.
3. **Sesión terminada con la app abierta:** usuario desactivado, 3 días cumplidos o contraseña cambiada en otro dispositivo. Una visita Inertia debe llevar al ingreso con el aviso "Su sesión terminó…" y `clearHistory`. Una visita normal debe llevar al ingreso sin aviso.
4. **Usuario con mayúsculas o espacios internos:** `Admin` y `admin` son la misma cuenta. La contraseña nunca se recorta (`TrimStrings` ya excluye `password`, `current_password` y `password_confirmation`).
5. **CSP con avisos visibles:** mostrar un aviso (sonner) y abrir el menú lateral sin ninguna violación de CSP en la consola.

Cada punto tiene su prueba en la tarea dueña: punto 1 → Tarea 9, punto 2 → Tarea 7, punto 3 → Tareas 8 y 10, punto 4 → Tareas 7 y 8, punto 5 → Tarea 11 (verificación en navegador).

---

## Mapa de archivos

| Archivo | Acción | Tarea |
|---|---|---|
| `CLAUDE.md`, `doc/README.md`, `doc/03`, `doc/05`, `doc/07`, `doc/08`, plan F2 (aviso histórico) | Modificar | 1 |
| `doc/01`, `doc/02`, `doc/04`, `doc/06`, `doc/09`, `doc/10`, `doc/11` | Modificar | 2 |
| `doc/02` (reglas C3 en palabras) | Modificar | 3 |
| `tests/Pest.php`, `lang/es/validation.php`, `lang/es/auth.php`, `config/campana.php`, `config/session.php`, `config/inertia.php`, `.env.example`, `routes/web.php`, `scripts/instalar-sistema.sh` | Modificar | 4 |
| Migraciones de F1, `app/Models/{Puesto,Barrio,Responsabilidad}.php` (crear), `app/Models/Lista.php` y `app/Enums/TipoLista.php` (borrar), factories, seeders | Crear/Modificar | 5 |
| `app/Support/Normalizador.php`, `app/Rules/*`, `app/Support/MesasParser.php`, `app/Services/Codigos.php` → `app/Actions/Usuarios/GenerarCodigo.php`, *traits* de reglas en `app/Concerns/` | Modificar/Crear | 6 |
| `app/Http/Requests/Auth/LoginRequest.php`, `SesionController.php`, `app/Listeners/AuditarAcceso.php`, `app/Services/Acceso.php` (borrar), `LimiteSesion.php`, `AppServiceProvider.php`, `pages/auth/login.tsx` | Modificar/Crear/Borrar | 7 |
| `PasswordUpdateRequest.php`, `CambioClaveController.php`, `app/Events/ClaveCambiada.php`, `config/auth.php`, `bootstrap/app.php`, `UsuarioActivo.php` y `Sesiones.php` (borrar), comandos de consola, `pages/auth/cambiar-clave.tsx` | Modificar/Crear/Borrar | 8 |
| `AppServiceProvider.php` (Gates), `routes/web.php`, `VerificarRol.php` (borrar), `RutasTest.php` | Modificar/Borrar | 9 |
| `bootstrap/app.php`, `Respuestas.php` y `ErrorNegocio.php` (borrar), `CambioClavePendiente.php`, `resources/js/pages/error.tsx` (crear), vistas de error | Modificar/Crear/Borrar | 10 |
| `HandleInertiaRequests.php`, `resources/js/app.tsx`, layouts, `types/`, hooks, componentes de avisos, `PoliticaCsp.php` | Modificar | 11 |
| `tests/Support/Cliente.php` y `tests/Feature/Paridad/` (borrar), `tests/Feature/ArquitecturaTest.php` (crear), comentarios en todo `app/`, `config/`, `database/`, `resources/js/`, `tests/` | Modificar | 12 |
| Verificación en vivo, `doc/07` (estado) | — | 13 |

---

### Task 1: Documentación — principio y arquitectura

Resuelve: C1-01…C1-17, C1-49…C1-62 y C2-01…C2-30 de `auditoria-docs.md` (lo que toca `CLAUDE.md`, `doc/README.md`, `doc/03`, `doc/05`, `doc/07` y `doc/08`). Aplica las decisiones D1–D13 de este plan.

**Files:**
- Modify: `CLAUDE.md`, `doc/README.md`, `doc/03-arquitectura-y-stack.md`, `doc/05-rutas-controladores-permisos.md`, `doc/07-plan-de-desarrollo.md`, `doc/08-pruebas.md`
- Modify: `doc/planes/2026-10-08-f2-autenticacion-sesiones-seguridad.md` (solo el aviso histórico al principio)

**Interfaces:**
- Produces: el principio escrito que siguen las Tareas 4–13. Los nombres que fija esta tarea (Gates `registrar|supervisar|administrar|reportar-e14`, página Inertia `error`, prop compartida `auth.user` + `auth.can`, flash `toast`) son los mismos que usan las tareas de código.

- [ ] **Step 1: CLAUDE.md**
  - Reemplazar §4 y §5 por el texto de `auditoria-docs.md` §4 ("Texto propuesto para CLAUDE.md §4 y §5"), con estos ajustes:
    - el nombre de la campaña es `APP_NAME` (D9);
    - las acciones van en `app/Actions/<Modulo>/` (D13);
    - en la línea de autenticación, mencionar el *user provider* con `withQuery(activo)` (D4).
  - §2 línea del legado: copia local fuera de git, consulta opcional del **qué**, nunca norma (C1-01).
  - §2 "Objetivo actual" (C1-02).
  - §6: comentario de `php artisan test` (C1-10) y nota opcional del sistema anterior (C1-11).
  - §7: clave temporal ⇒ "lleva a la pantalla de cambio de contraseña" (C1-12).
  - §3 Seguridad: "CSP con nonce (`spatie/laravel-csp`)".
- [ ] **Step 2: doc/README.md**
  - C1-13…C1-17.
  - Eliminar la convención `T-nnn`.
  - `MEJORA-nn` solo para cambios de **qué**.
- [ ] **Step 3: doc/03**
  - ADR-01/02/04/05/07/08/10 según C1-49…C1-52, C2-06, C2-10 y C2-12.
  - §5 pasa a llamarse "Acciones y servicios", con una columna "Requisitos" en lugar de "Origen legado".
  - §6 sigue D9: `APP_NAME`, `SESSION_LIFETIME`, sin `APP_NOMBRE` ni `SESION_HORAS_INACTIVIDAD`.
  - §7: props compartidas `app`, `auth.user` (id, codigo, nombre, usuario, rol, cambiar_clave, coordinador), `auth.can` y flash `toast`.
  - §8 **se reescribe completo** con D5: tabla de casos ⇒ respuesta estándar, `Inertia::handleExceptionsUsing`, 419 ⇒ *back* con aviso, `AuthenticationException` en visita Inertia ⇒ aviso + `clearHistory`. Se conservan la nota del historial cifrado (contexto seguro) y `store_previous_url`.
  - Línea 167: el sistema anterior **no** se versiona.
- [ ] **Step 4: doc/05**
  - §1: la tabla de middleware queda con `auth`, `auth.session`, `limite.sesion`, `clave.cambiada`, `can:<gate>`, `throttle:login-ip`, `throttle:verificar-cedula` y la fila global.
  - "Regla de oro": toda ruta autenticada tiene `can:` o está en la lista de rutas comunes.
  - §2: columna "Legado" ⇒ "RF". Se quitan `/salud` y `GET /yo`. El JSON de cobertura sale (C1-57).
  - Rutas JSON: solo las que justifica C2-14.
  - §4 "Alcance": *binding* acotado o `denyAsNotFound` (C2-09).
  - §5 errores estándar (C2-15).
  - §6: el bloque de rutas de ejemplo usa `can:registrar`, `can:supervisar`, `can:administrar` y `can:reportar-e14`.
- [ ] **Step 5: doc/07**
  - DoD nuevo (C1-60).
  - Por fase: "Pruebas: T-xxx" ⇒ "Pruebas: feature de RF-…" (C1-61).
  - F8: "comparar con el legado" ⇒ "cifras esperadas calculadas a mano en la spec".
  - Insertar una fase **F2-bis** (este plan) entre F2 y F3, con sus tareas en una línea cada una.
  - "Pendientes heredados de F2" en F3: tachar o quitar lo que resuelve este plan (avisos sonner, página de error, `auth.user`, `APP_NAME`, `aria-invalid`) y dejar lo que siga pendiente.
  - Línea 333: revisar contra el RF y doc 03.
- [ ] **Step 6: doc/08**
  - Reestructurar según C2-20: pirámide; pruebas de *feature* por módulo en `tests/Feature/<Modulo>/`; `describe('RF-…')`; helpers estándar; pruebas de arquitectura; E2E móvil.
  - El antiguo §3 (105 verificaciones) se convierte en una **lista de comprobación de comportamientos por RF**, en palabras y sin IDs `T-xxx`. Los casos que dependían del guion anterior quedan marcados "escenario propio pendiente (Tarea 3)".
  - Quitar §6 "Comparación con el legado".
- [ ] **Step 7: Plan F2 histórico.** Insertar justo después del título de `doc/planes/2026-10-08-f2-autenticacion-sesiones-seguridad.md`:

```markdown
> **Histórico.** Este plan se ejecutó bajo el principio de paridad literal con el sistema anterior, sustituido el 2026-10-08. Lo que contradice el principio nuevo lo rehace `doc/planes/2026-10-08-f2b-laravel-idiomatico.md`.
```

- [ ] **Step 8: Verificar.**
  - Correr `grep -rn "legado manda\|literal\|paridad\|T-0[0-9][0-9]\|\.js:[0-9]" CLAUDE.md doc/README.md doc/03-arquitectura-y-stack.md doc/05-rutas-controladores-permisos.md doc/07-plan-de-desarrollo.md doc/08-pruebas.md`.
  - Cada coincidencia que quede debe ser legítima (por ejemplo, "paridad de negocio"). Listarlas en el informe.
- [ ] **Step 9: Commit** — `docs(F2b): principio "qué lo define la spec, cómo lo define Laravel" y arquitectura`.

---

### Task 2: Documentación — spec y documentos de soporte

Resuelve: C1-18…C1-48 y C1-56…C1-59, más las partes de C2 que tocan `doc/02` y `doc/04`. Aplica D2, D3, D8 y D9.

**Files:**
- Modify: `doc/01-analisis-sistema-actual.md`, `doc/02-especificacion-funcional.md`, `doc/04-modelo-de-datos.md`, `doc/06-interfaz-mobile-first.md`, `doc/09-despliegue-forge-digitalocean.md`, `doc/10-migracion-de-datos.md`, `doc/11-entorno-local-wsl.md`

**Interfaces:**
- Consumes: el principio de la Tarea 1.
- Produces: la spec que verifican las pruebas de las Tareas 5–10. Los RF-AUT-* deben quedar con estas reglas exactas:
  1. el ingreso no distingue mayúsculas;
  2. solo entran usuarios activos;
  3. el mismo mensaje cuando el usuario no existe y cuando la clave es errada;
  4. 5 fallos ⇒ cuenta bloqueada 15 min, ni la clave correcta entra;
  5. 30 intentos / 15 min por conexión;
  6. se auditan `login_fallido`, `cuenta_bloqueada` (una vez por bloqueo), `inicio_sesion`, `cierre_sesion` y `cambio_clave`;
  7. contraseña nueva de 8–200 caracteres, con letras (incluye tildes y ñ) y números, distinta de la actual y confirmada;
  8. el cambio cierra las **demás** sesiones;
  9. inactividad de 8 h (`SESSION_LIFETIME=480`) y máximo de 3 días desde el ingreso (`SESION_DIAS_MAXIMO`);
  10. con clave temporal todo lleva a la pantalla de cambio salvo cambiar la clave y Salir.

- [ ] **Step 1: doc/02.**
  - Cabecera (C1-25).
  - RN-05 (C1-26), RN-06…09 (C1-27), RN-13 (C1-28), RN-17 (C1-29).
  - RF-AUT-01…09 según la lista de Interfaces (C1-30…C1-33).
  - RF-USU, FIC, REF, DUP, INF, IMP, LIS, TES y DIA: quitar códigos HTTP y textos "literales" y redactar la regla en palabras (C1-34…C1-46). Los textos entre comillas que se conserven quedan como **texto sugerido**.
  - RF-SIS-01 ⇒ `/up` (C1-47).
  - RNF-08 (C1-48).
  - RF-USU-02, chip "Bloqueado": se calcula con el limitador de la cuenta (D2). Restablecer la clave desbloquea la cuenta.
  - RF-LIS: tres catálogos `puestos`, `barrios` y `responsabilidades` (D8).
  - RF-TES-02: las mesas son una lista de números, y "1, 2, 5" es solo la forma de mostrarlas (D8).
- [ ] **Step 2: doc/04.**
  - §2.2: fuera `intentos_fallidos` y `bloqueado_hasta` (D2).
  - §2.4: tablas `puestos`, `barrios` y `responsabilidades`, con los mismos tipos, restricciones e índices por tabla:
    - `puestos(id, nombre varchar(100), municipio_id int null FK, mesas smallint null check 1..500, activo bool)` con unique `(municipio_id, nombre)` `NULLS NOT DISTINCT`;
    - `barrios(id, nombre varchar(100) unique, activo)`;
    - `responsabilidades(id, nombre varchar(100) unique, activo)`.
  - Las FK de `referidos`, `usuarios`, `testigos` y `reportes_mesa` apuntan a su tabla.
  - §2.7: `testigos.mesas jsonb null` con cast `array`.
  - Las equivalencias con SQLite pasan a doc 10 (C1-56).
- [ ] **Step 3: doc/01.**
  - Retitular como informativo (C1-18).
  - §2 a un anexo "Histórico" (C1-19).
  - §5 ⇒ inventario de capacidades por rol (C1-21).
  - §7: las reglas a doc 02, los detalles de implementación fuera (C1-23).
  - §8 (C1-24).
- [ ] **Step 4: doc/06** — C1-59 y C2-28.
- [ ] **Step 5: doc/09**
  - El sistema anterior no está en el repositorio.
  - Variables según D9.
  - El monitor de Forge usa `/up`.
  - Sin `campana:verificar` exigiendo el driver de sesión (D4).
- [ ] **Step 6: doc/10**
  - Recibe las equivalencias SQLite⇄PostgreSQL de doc 04.
  - Mapea `listas.tipo` ⇒ tabla, y `testigos.mesas` texto ⇒ jsonb.
  - El usuario sin columnas de bloqueo.
- [ ] **Step 7: doc/11** — la copia del sistema anterior es opcional y queda fuera del repositorio. Quitar la fila "Legado" de §5.
- [ ] **Step 8: Verificar.**
  - Correr `grep -rn "legado\|literal\|\.js:[0-9]\|T-[0-9]\{3\}" doc/0[1-9]*.md doc/11*.md`.
  - Solo pueden quedar menciones en doc 01 (marcado como informativo) y en doc 10. Listar las que queden en el informe.
- [ ] **Step 9: Commit** — `docs(F2b): spec en palabras, modelo de datos y documentos de soporte`.

---

### Task 3: Documentación — reglas que solo existían en el código anterior

Resuelve: C3-01…C3-16. Es la **única** tarea que lee `legacy/referenciados-app/`, y lo hace para averiguar **qué** hacía cada función. Lo que encuentre se escribe en palabras en `doc/02`: el orden y las columnas de cada informe, las reglas de importación, la detección del separador y la codificación de los CSV, la regla del reporte "principal" con su desempate y los formatos de auditoría.

**Files:**
- Modify: `doc/02-especificacion-funcional.md` (RF-INF-02/03/04, RF-IMP-01/02/04, RF-USU-04, RF-REF-06, RF-USU-05, RF-DIA "principal", y un RF-SIS nuevo "Menú por rol" con la tabla de doc 01 §6)
- Modify: `doc/08-pruebas.md` (los casos marcados "escenario propio pendiente" reciben su escenario de datos y sus cifras esperadas)

**Interfaces:**
- Consumes: la estructura de doc 02 y doc 08 que dejan las Tareas 1 y 2.
- Produces: reglas verificables sin el sistema anterior, para F5–F12.

- [ ] **Step 1: Informes (C3-01, C3-07, C3-08, C3-10).**
  - Para cada informe, escribir en RF-INF-03:
    - la clave de agrupación;
    - el orden y los desempates;
    - la definición de cada columna calculada;
    - qué filas entran con cero;
    - cómo aplican los filtros.
  - Resolver la ambigüedad "activos en 24 h" con lo que hace el código anterior.
  - El formato del detalle de auditoría de `exportacion` es libre: definir uno legible (por ejemplo `"{tipo}: {n} filas; filtros: municipio=…, líder=…"`).
- [ ] **Step 2: Importación (C3-02, C3-03, C3-04, C3-11).**
  - Contenido de la hoja de instrucciones (redacción libre).
  - Hojas Puestos y Barrios.
  - Lectura de la primera hoja.
  - Enteros y notación científica.
  - Algoritmo de detección del separador y de la codificación.
  - Reglas de comillas.
- [ ] **Step 3: Día E y auditoría (C3-06, C3-09).**
  - Regla del reporte principal, incluido el desempate.
  - Formato del detalle de `edicion`: campos cambiados como `campo: antes → después`, con redacción libre.
- [ ] **Step 4: Menú por rol (C3-14) y capacidades (C3-15).**
  - RF-SIS-07 con la tabla del menú.
  - Comprobar que cada capacidad de doc 01 §5 tiene un RF; si falta, agregarlo.
- [ ] **Step 5: doc/08 (C3-05).** Cada caso que dependía del guion anterior recibe su propio escenario: qué datos se crean y qué cifra se espera.
- [ ] **Step 6: Verificar** que `grep -n "\.js\|legacy/\|informes.js\|importar.js\|hoja-leer" doc/02-especificacion-funcional.md doc/08-pruebas.md` no devuelve nada.
- [ ] **Step 7: Commit** — `docs(F2b): reglas de informes, importación y Día E escritas en la spec`.

---

### Task 4: Base de pruebas, textos y configuración nativa

Resuelve: H-11, H-12, H-25, D9, D10 y la parte de pruebas de D11.

**Files:**
- Modify: `tests/Pest.php`, `lang/es/validation.php` (`attributes`), `lang/es/auth.php`, `config/campana.php`, `config/session.php`, `config/inertia.php` (volver a publicarlo), `.env.example`, `routes/web.php`, `resources/views/app.blade.php`, `resources/js/app.tsx`, `scripts/instalar-sistema.sh` (si menciona las variables), `doc/09` si quedó algo pendiente
- Modify tests: `tests/Unit/ConfigCampanaTest.php`, `tests/Feature/ArranqueTest.php`, `tests/Feature/Acceso/RutasTest.php` (la lista pública pierde `salud`)

**Interfaces:**
- Produces (lo usan todas las tareas siguientes):

```php
// tests/Pest.php
use App\Models\Usuario;
use Tests\TestCase;

/** Sesión autenticada como la deja un ingreso real (incluye el inicio para el límite de 3 días). */
function ingresarComo(Usuario $usuario): TestCase
{
    return test()->actingAs($usuario)->withSession(['login_en' => now()->getTimestamp()]);
}
```

- `config('campana.*')` conserva estas claves: `municipio_predeterminado`, `autorizacion_datos`, `registraduria_url`, `sesion_dias_maximo`, `respaldo_cada_horas` y las demás que existan, salvo `nombre` y `sesion_horas_inactividad`, que **salen**. El nombre de la campaña es `config('app.name')`.

- [ ] **Step 1: Pruebas (RED).**
  - `ConfigCampanaTest`: con `AUTORIZACION_DATOS=false`, `config('campana.autorizacion_datos') === false`.
  - Sin variables ⇒ valores por defecto.
  - `config('session.lifetime')` sale de `SESSION_LIFETIME` (480 por defecto).
  - `config('campana')` no tiene `nombre` ni `sesion_horas_inactividad`.
  - `ArranqueTest`: `get('/up')->assertOk()` y `get('/salud')->assertNotFound()`.
  - Hay que usar el helper `Tests\Support\Entorno` existente para cargar la config sin el `.env` local. Si no sirve, se reemplaza por `putenv`/`Env` en la prueba.
- [ ] **Step 2: Ver fallar** — `php artisan test --filter='ConfigCampana|Arranque'`.
- [ ] **Step 3: Implementar.**
  - `config/campana.php` con `env('X', defecto)` y conversiones nativas (`(int) env(...)`, `(bool) env(...)`); sin *closures*.
  - `config/session.php`: `'lifetime' => (int) env('SESSION_LIFETIME', 480)`.
  - `.env.example`: `APP_NAME="Referenciados"` y `SESSION_LIFETIME=480`; fuera `APP_NOMBRE` y `SESION_HORAS_INACTIVIDAD`.
  - Cambiar los usos de `config('campana.nombre')` por `config('app.name')`; buscarlos con `grep -rn "campana.nombre\|APP_NOMBRE\|sesion_horas" app config resources routes tests scripts`.
  - Quitar `/salud` de `routes/web.php`.
  - Volver a publicar `config/inertia.php` (`php artisan vendor:publish --tag=inertia-config --force`) y reaplicar `history.encrypt => true` y `store_previous_url => true`, con su comentario.
  - `lang/es/auth.php`: `'failed' => 'Usuario o contraseña incorrectos.'` y `'throttle' => 'Demasiados intentos. Intente de nuevo en :minutes minutos.'`.
  - `lang/es/validation.php` → `attributes`: `usuario` ⇒ "usuario", `password` ⇒ "contraseña", `current_password` ⇒ "contraseña actual", `cedula` ⇒ "cédula", `telefono` ⇒ "teléfono", `nombre_completo` ⇒ "nombre completo", `codigo` ⇒ "código", `puesto_id` ⇒ "puesto", `barrio_id` ⇒ "barrio", `municipio_id` ⇒ "municipio", `mesas` ⇒ "mesas", `correo` ⇒ "correo".
  - Agregar `ingresarComo()` a `tests/Pest.php`.
- [ ] **Step 4: Ver pasar** y correr la puerta completa.
- [ ] **Step 5: Commit** — `refactor(F2b): configuración nativa (APP_NAME, SESSION_LIFETIME, /up) y textos en lang/es`.

---

### Task 5: Modelo de datos — catálogos separados y mesas en jsonb

Resuelve: D8, H-20, C2-22 y C2-23. Las columnas de bloqueo (D2) se quitan en la Tarea 7, cuando el ingreso deja de usarlas.

**Files:**
- Modify: `database/migrations/2026_10_08_000002_create_listas_table.php`, que se reemplaza por `…000002_create_catalogos_tables.php` con `puestos`, `barrios` y `responsabilidades`
- Modify: `…000003_create_usuarios_table.php` (las columnas de bloqueo se quedan hasta la Tarea 7; `rol` con `$table->enum(...)`; FK a `puestos` y `barrios`), `…000005_create_referidos_table.php`, `…000007_create_testigos_table.php` (`mesas` `jsonb` nulo; FK a `puestos` y `responsabilidades`), `…000009_create_reportes_mesa_table.php`
- Create: `app/Models/Puesto.php`, `app/Models/Barrio.php`, `app/Models/Responsabilidad.php` y sus factories
- Delete: `app/Models/Lista.php`, `app/Enums/TipoLista.php`, `database/factories/ListaFactory.php`
- Modify: `app/Models/{Usuario,Referido,Testigo,ReporteMesa,Municipio}.php` (relaciones y casts), `database/seeders/{ResponsabilidadSeeder,DemoSeeder}.php`
- Test: `tests/Feature/Dominio/EsquemaTest.php`, `ModelosTest.php`, `SemillasTest.php`

**Interfaces:**
- Produces:
  - `Puesto` (`municipio(): BelongsTo`, `#[Scope] activos`), `Barrio` y `Responsabilidad`.
  - Relaciones: `Referido::puesto(): BelongsTo<Puesto>`, `Referido::barrio(): BelongsTo<Barrio>`, `Usuario::puesto()` / `Usuario::barrio()`, `Testigo::puesto()` / `Testigo::responsabilidad()`, `ReporteMesa::puesto()`, `Municipio::puestos(): HasMany<Puesto>`.
  - `Testigo::$mesas` es `list<int>|null` (cast `array`); `Testigo::mesas_lista` desaparece.

- [ ] **Step 1: Pruebas (RED)** en `EsquemaTest`:
  - existen las tablas `puestos`, `barrios` y `responsabilidades`;
  - no existe `listas`;
  - `testigos.mesas` es `jsonb` (`Schema::getColumnType('testigos','mesas') === 'jsonb'`);
  - insertar dos puestos con el mismo nombre y `municipio_id` nulo lanza `UniqueConstraintViolationException` (prueba de `nullsNotDistinct`);
  - `referidos.barrio_id` rechaza el id de una responsabilidad (FK a `barrios`).

  En `ModelosTest`:
  - `Testigo::factory()->create(['mesas' => [3, 1]])->refresh()->mesas === [3, 1]`;
  - `Referido::factory()->create()->barrio` es instancia de `Barrio`.

  Las pruebas existentes de `Lista` se reescriben para los modelos nuevos.
- [ ] **Step 2: Ver fallar.**
- [ ] **Step 3: Implementar.**
  - Migraciones con Blueprint donde alcance:
    - `$table->enum('rol', array_column(Rol::cases(), 'value'))` y lo mismo para `estado` de `referidos`;
    - `$table->unique(['municipio_id','nombre'])->nullsNotDistinct()`.
  - SQL crudo solo para lo que Blueprint no soporta: índices por expresión `lower(...)`, el índice parcial y los CHECK de rango.
  - Quitar las referencias al sistema anterior en los comentarios de esos archivos.
  - Modelos con `HasFactory`, `#[Scope]` y tipado de relaciones como los existentes.
  - Semillas: `ResponsabilidadSeeder` escribe en `responsabilidades`; `DemoSeeder` crea puestos y barrios en sus tablas y las mesas de testigos como arreglos.
- [ ] **Step 4: Ver pasar** y correr la puerta completa. `php artisan migrate:fresh --seed` contra la base de **pruebas** no hace falta (las pruebas usan `RefreshDatabase`).
- [ ] **Step 5: Commit** — `refactor(F2b): catálogos en tablas propias y mesas en jsonb`.

---

### Task 6: Dominio de F1 — normalización, reglas nativas y código de usuario

Resuelve: H-15, H-16, H-17, H-18, H-21, H-22 y C2-13.

**Files:**
- Modify: `app/Support/Normalizador.php` (quedan `cedula()`, `telefono()` y `encabezado()`, la antigua `norm`, sobre `Str`; salen `ESPACIOS` y `texto()`, que se cambian por `Str::squish`. `cadena()` sale solo si ya nadie la usa; si la usan `LoginRequest` o `CambioClaveRequest`, la borra la Tarea 8)
- Create: `app/Concerns/ReglasDePersona.php` (*trait* con `reglasCedula()`, `reglasTelefono()`, `reglasNombre()`), `app/Concerns/ReglasDeClave.php` (`reglasClave(): array`, que usa la Tarea 8)
- Create: `app/Rules/Mesas.php` (regla nativa que valida la lista escrita "1, 2, 5-7" con mensajes de `lang/es/validation.php` → `custom`/clave propia)
- Modify: `app/Support/MesasParser.php` (función pura: `leer(string $texto, ?int $mesasDelPuesto): list<int>` lanza `\InvalidArgumentException` con la clave de traducción; `escribir(list<int>): string` solo para mostrar)
- Create: `app/Actions/Usuarios/GenerarCodigo.php` (`handle(Rol $rol, list<string> $reservados = []): string`), que sustituye a `app/Services/Codigos.php` (borrar)
- Modify: `app/Models/{Usuario,Referido,Testigo}.php` (*mutators* `Attribute::set` para `cedula`, `telefono` y `codigo`), `app/Models/Auditoria.php` (`registrar(?Usuario $usuario, string $accion, ?string $detalle = null, ?string $ip = null)`: si `$ip` es null usa `request()?->ip()`)
- Delete: `app/Rules/{Cedula,Telefono,TextoNormalizado,CodigoUsuario}.php` (`ClaveSegura` lo usa `Acceso::cambiarClave` hasta la Tarea 8, que la borra)
- Modify: `app/Support/FechaLocal.php` (quitar `formato()` si nadie lo usa; quedan `sql()` y `diaSql()`)
- Modify: `app/Console/Commands/{CampanaInstalar,CampanaCrearAdmin}.php` (usan `GenerarCodigo`; `trim()` en lugar de `Normalizador::cadena`)
- Test: `tests/Unit/NormalizadorTest.php`, `tests/Unit/ReglasTest.php` (se reescribe para `Mesas` y los *traits*), `tests/Unit/MesasParserTest.php`, `tests/Feature/Dominio/CodigosTest.php`, `ModelosTest.php`

**Interfaces:**
- Consumes: modelos de la Tarea 5.
- Produces: `App\Actions\Usuarios\GenerarCodigo::handle(Rol, list<string>): string`; *trait* `App\Concerns\ReglasDeClave::reglasClave(): array` (lo usa la Tarea 8); `Auditoria::registrar` con la IP por defecto.

- [ ] **Step 1: Pruebas (RED):**
  - `Usuario::factory()->create(['cedula' => '01.234.567'])->cedula === '1234567'` (*mutator*);
  - `Referido` con teléfono `'57 310 555 1234'` ⇒ `'3105551234'`;
  - `Usuario` con `codigo => ' l-007 '` ⇒ `'L-007'`;
  - `app(GenerarCodigo::class)->handle(Rol::Lider)` con `L-001` y `L-009` existentes ⇒ `'L-010'`; con `reservados: ['L-010']` ⇒ `'L-011'`; sin líderes ⇒ `'L-001'`;
  - `Validator::make(['mesas' => '1, 2, 5-7'], ['mesas' => [new Mesas(mesasDelPuesto: 10)]])->passes()` es verdadero; `'0'`, `'3-1'`, `'11'` (con 10 mesas) y 61 mesas fallan, cada una con su mensaje en español;
  - `Normalizador::encabezado('Número de teléfono') === 'numero de telefono'`; `Normalizador::encabezado('Peñol') === 'penol'`;
  - `Auditoria::registrar(null, 'x')` dentro de una petición guarda la IP de la petición.
- [ ] **Step 2: Ver fallar.**
- [ ] **Step 3: Implementar.**
  - `GenerarCodigo` calcula el máximo en PostgreSQL: `max((regexp_match(upper(codigo), '^' || ? || '-(\d+)'))[1]::int)`, con el prefijo de `Rol::prefijo()`. Considera los reservados y da formato `%s-%03d`.
  - Los mensajes nuevos van en `lang/es/validation.php` → `custom` o en `lang/es/mesas.php`.
  - Los textos de los comandos van en `lang/es`.
- [ ] **Step 4: Ver pasar** y correr la puerta completa.
- [ ] **Step 5: Commit** — `refactor(F2b): normalización con mutators y Str, reglas nativas, GenerarCodigo y cast de mesas`.

---

### Task 7: Ingreso con el patrón del starter kit y auditoría por eventos

Resuelve: H-02, H-03, H-09, H-13, D1, D2, D3 y D7 (eventos de ingreso y salida).

**Files:**
- Modify: `database/migrations/2026_10_08_000003_create_usuarios_table.php` (fuera `intentos_fallidos` y `bloqueado_hasta`, D2), `app/Models/Usuario.php` (casts/docblock), `database/factories/UsuarioFactory.php`, `tests/Feature/Dominio/EsquemaTest.php` (`Schema::hasColumn('usuarios','intentos_fallidos') === false`)
- Modify: `app/Http/Requests/Auth/LoginRequest.php`, `app/Http/Controllers/Auth/SesionController.php`, `app/Http/Middleware/LimiteSesion.php`, `app/Providers/AppServiceProvider.php` (limitador `login-ip`), `bootstrap/app.php` (quitar la excepción de `trimStrings` **solo para login**)
- Create: `app/Listeners/AuditarAcceso.php` (suscriptor)
- Delete: `app/Services/Acceso.php` → **no** en esta tarea, porque `cambiarClave` sigue vivo hasta la Tarea 8. Se borra `ingresar()` y queda solo `cambiarClave()`.
- Modify: `resources/js/pages/auth/login.tsx` (campo `password`; errores por campo con `InputError`)
- Modify: `app/Console/Commands/CampanaCrearAdmin.php` (al restablecer: `RateLimiter::clear(LoginRequest::claveLimite($usuario))` en lugar de poner en cero las columnas)
- Test: `tests/Feature/Acceso/LoginTest.php` (reescrito), `SesionTest.php` (lo del límite de 3 días)

**Interfaces:**
- Consumes: `ingresarComo()` (Tarea 4), `Auditoria::registrar` con IP por defecto (Tarea 6).
- Produces:
  - `LoginRequest::claveLimite(string $usuario): string` (estático, `'login:cuenta:'.Str::lower(Str::squish($usuario))`). Lo usan la Tarea 8 y F5 (chip "Bloqueado").
  - `LoginRequest::MAX_INTENTOS = 5`, `LoginRequest::SEGUNDOS_BLOQUEO = 900`.
  - Suscriptor `AuditarAcceso`: `Login` ⇒ `inicio_sesion` + `ultimo_acceso` + `session(['login_en' => timestamp])`; `Failed` ⇒ `login_fallido`; `Lockout` ⇒ `cuenta_bloqueada`; `Logout` ⇒ `cierre_sesion`. La Tarea 8 le agrega `ClaveCambiada`.

Código base (patrón Breeze, adaptado):

```php
final class LoginRequest extends FormRequest
{
    public const MAX_INTENTOS = 5;
    public const SEGUNDOS_BLOQUEO = 900;

    public function authorize(): bool { return true; }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['usuario' => ['required', 'string', 'max:60'], 'password' => ['required', 'string']];
    }

    public static function claveLimite(string $usuario): string
    {
        return 'login:cuenta:'.Str::lower(Str::squish($usuario));
    }

    /** @throws ValidationException */
    public function authenticate(): void
    {
        $clave = self::claveLimite($this->string('usuario')->toString());

        if (RateLimiter::tooManyAttempts($clave, self::MAX_INTENTOS)) {
            throw ValidationException::withMessages([
                'usuario' => __('auth.throttle', ['minutes' => (int) ceil(RateLimiter::availableIn($clave) / 60)]),
            ]);
        }

        $credenciales = [
            'usuario' => fn (Builder $q) => $q->porUsuario($this->string('usuario')->toString()),
            'password' => $this->string('password')->toString(),
        ];

        if (! Auth::attempt($credenciales)) {
            RateLimiter::hit($clave, self::SEGUNDOS_BLOQUEO);

            if (RateLimiter::tooManyAttempts($clave, self::MAX_INTENTOS)) {
                event(new Lockout($this));
            }

            throw ValidationException::withMessages(['usuario' => __('auth.failed')]);
        }

        RateLimiter::clear($clave);
    }
}
```

`activo = true` **no** va en las credenciales: lo aplica el *user provider* de la Tarea 8. En esta tarea se agrega temporalmente `'activo' => true` a `$credenciales`, y la Tarea 8 lo quita al registrar el *provider*. Comprobar en `vendor/laravel/framework/src/Illuminate/Auth/EloquentUserProvider.php` (`retrieveByCredentials`) que las credenciales con *closure* y los valores escalares se combinan como se espera, y que la clave `password` se excluye de la consulta.

Controlador:

```php
public function store(LoginRequest $request): RedirectResponse
{
    $request->authenticate();
    $request->session()->regenerate();

    return redirect()->intended(route('inicio'));
}
```

El middleware `clave.cambiada` lleva a `clave.edit` cuando hace falta. `destroy`: `Auth::guard('web')->logout()`, `invalidate()`, `regenerateToken()`, `Inertia::clearHistory()` y `to_route('login')`. La auditoría la hace el *listener* de `Logout`.

`Failed` ⇒ el detalle es `'usuario: '.Str::limit($request->input('usuario'), 60, '')` cuando `$event->user` es null. `Lockout` ⇒ el usuario se busca por `porUsuario` para registrar su id (puede ser null).

`LimiteSesion`: sin la rama `runningUnitTests`. Si falta `login_en` o se superó `SESION_DIAS_MAXIMO`, lanza `AuthenticationException` después de `Auth::guard('web')->logout()` y `invalidate()`. La Tarea 10 decide la respuesta.

Limitador por IP en `AppServiceProvider`:

```php
RateLimiter::for('login-ip', fn (Request $r) => Limit::perMinutes(15, 30)->by('login-ip:'.$r->ip())
    ->response(fn () => back()->withErrors(['usuario' => __('auth.throttle', ['minutes' => 15])])->onlyInput('usuario')));
```

- [ ] **Step 1: Pruebas (RED)** en `LoginTest`, agrupadas en `describe('RF-AUT-01 Ingreso')`. Usan `post(route('login.store'), [...])` y `assertSessionHasErrors` / `assertInvalid`:
  - ingreso correcto ⇒ redirige a `inicio`, `assertAuthenticatedAs`, `ultimo_acceso` no nulo, auditoría `inicio_sesion` con IP, `session('login_en')` entero;
  - `ADMIN` con mayúsculas entra a la cuenta `admin`;
  - clave errada ⇒ `errors.usuario === __('auth.failed')`, sin sesión, auditoría `login_fallido` del usuario;
  - usuario inexistente ⇒ el **mismo** error y auditoría `login_fallido` con detalle `usuario: noexiste`;
  - usuario inactivo ⇒ el mismo error que si no existiera;
  - 5 fallos ⇒ el quinto audita `cuenta_bloqueada` **una vez**; el sexto intento **con la clave correcta** falla con el texto de `auth.throttle` y no audita otro `cuenta_bloqueada` (Review Focus 2);
  - tras `travel(15)->minutes()` + 1 s, la clave correcta entra;
  - 31 peticiones desde la misma IP ⇒ la 31 vuelve con `errors.usuario` de `throttle` y no llega a autenticar;
  - la contraseña con espacios al borde `' clave1234 '` se compara tal cual (Review Focus 4): entra con `' clave1234 '` y no con `'clave1234'`;
  - falta `usuario` ⇒ `errors.usuario` con el mensaje de `required` en español;
  - `post(route('logout'))` autenticado ⇒ invitado, auditoría `cierre_sesion`, redirect a `login`;
  - una visita Inertia (`X-Inertia: true`) al salir ⇒ la página siguiente trae `clearHistory`.

  En `SesionTest`:
  - `ingresarComo($u)` + `travel(3)->days()` + 1 s ⇒ `get('/')` redirige a `login` y queda invitado;
  - sesión autenticada sin `login_en` (`actingAs` solo) ⇒ redirige a `login` (falla en modo cerrado);
  - `Event::fake([Lockout::class])` + 5 fallos ⇒ `Event::assertDispatchedTimes(Lockout::class, 1)`.
- [ ] **Step 2: Ver fallar.**
- [ ] **Step 3: Implementar** lo descrito. `login.tsx`:
  - usa `<Form>` con la ruta de Wayfinder (`import { store } from '@/routes/login'`, verificando el nombre generado en `resources/js/routes/`), `resetOnSuccess={['password']}` y `InputError` bajo cada campo;
  - conserva el diseño actual (`AccesoLayout`, inputs de 48 px y fuente de 16 px, `PasswordInput`).
- [ ] **Step 4: Ver pasar** y correr la puerta completa.
- [ ] **Step 5: Commit** — `refactor(F2b): ingreso con LoginRequest::authenticate, RateLimiter por cuenta y auditoría por eventos`.

---

### Task 8: Cambio de contraseña como el starter kit y sesiones con `AuthenticateSession`

Resuelve: H-04, H-05, D3, D4 y D7 (`ClaveCambiada`).

**Files:**
- Create: `app/Http/Requests/Auth/PasswordUpdateRequest.php`, `app/Events/ClaveCambiada.php`
- Modify: `app/Http/Controllers/Auth/CambioClaveController.php`, `app/Listeners/AuditarAcceso.php` (+`ClaveCambiada` ⇒ `cambio_clave`), `app/Providers/AppServiceProvider.php` (`Password::defaults(fn () => Password::min(8)->max(200)->letters()->numbers())`, siempre y no solo en producción; *provider* `usuarios_activos`), `config/auth.php` (`providers.usuarios.driver => 'usuarios_activos'`), `bootstrap/app.php` (`$middleware->authenticateSessions()`; quitar el alias `usuario.activo` y toda la excepción de `trimStrings`), `routes/web.php` (grupo `['auth', 'limite.sesion']`), `routes/console.php` (limpieza horaria con el *handler*)
- Modify: `app/Http/Requests/Auth/LoginRequest.php` (quitar `'activo' => true` de las credenciales)
- Modify: `app/Console/Commands/CampanaVerificar.php` (deja de exigir `SESSION_DRIVER=database`), `CampanaCrearAdmin.php` (sin `Sesiones::cerrarDe`: al cambiar el hash, `AuthenticateSession` cierra las sesiones)
- Delete: `app/Services/Acceso.php`, `app/Services/Sesiones.php`, `app/Http/Middleware/UsuarioActivo.php`, `app/Http/Requests/Auth/CambioClaveRequest.php`, `app/Rules/ClaveSegura.php`, y `Normalizador::cadena()` si quedó
- Modify: `resources/js/pages/auth/cambiar-clave.tsx` (campos `current_password`, `password`, `password_confirmation`; errores por campo; sin comparación propia en el cliente, porque `confirmed` lo valida el servidor)
- Test: `tests/Feature/Acceso/CambioClaveTest.php` y `SesionTest.php` (reescritos), `tests/Feature/Consola/*`

**Interfaces:**
- Consumes: `ReglasDeClave::reglasClave()` (Tarea 6), `LoginRequest::claveLimite()` (Tarea 7).
- Produces: `App\Events\ClaveCambiada(Usuario $usuario)`; flash `Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('Contraseña actualizada.')])`, que consume la Tarea 11.

```php
// PasswordUpdateRequest::rules()
return [
    'current_password' => ['required', 'string', 'current_password'],
    'password' => ['required', 'string', ...$this->reglasClave(), 'confirmed', 'different:current_password'],
];

// AppServiceProvider::boot()
Auth::provider('usuarios_activos', fn (Application $app, array $config) =>
    (new EloquentUserProvider($app['hash'], $config['model']))->withQuery(fn (Builder $q) => $q->where('activo', true)));

// CambioClaveController::update()
$usuario = $request->user();
$obligatorio = $usuario->cambiar_clave;
$usuario->update(['password' => $request->validated('password'), 'cambiar_clave' => false]);
event(new ClaveCambiada($usuario));
Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('Contraseña actualizada.')]);

return $obligatorio ? to_route('inicio') : back();
```

`AuthenticateSession` cierra las **otras** sesiones en su siguiente petición, porque el hash guardado en ellas ya no coincide. La sesión actual sobrevive porque el middleware vuelve a guardar el hash al terminar la respuesta (ver `vendor/laravel/framework/src/Illuminate/Session/Middleware/AuthenticateSession.php`). **Verificar** ese comportamiento en el `vendor/` instalado antes de escribir la prueba; si la sesión actual no sobrevive, usar `Auth::logoutOtherDevices($nueva)` antes de `update` y documentarlo en el informe.

Limpieza horaria en `routes/console.php`:

```php
Schedule::call(fn () => app('session')->driver()->getHandler()->gc((int) config('session.lifetime') * 60))
    ->hourly()->name('limpiar-sesiones');
```

Se conserva la lotería `[0,100]` con su comentario actual, reescrito sin referencias al sistema anterior.

- [ ] **Step 1: Pruebas (RED)** en `describe('RF-AUT-05 Cambio de contraseña')`:
  - clave actual errada ⇒ `errors.current_password`;
  - `password` de 7 caracteres, sin números, sin letras y de 201 caracteres ⇒ `errors.password` con el mensaje en español correspondiente (dataset);
  - `'contraseña1'` (con ñ) es válida;
  - nueva igual a la actual ⇒ `errors.password` (`different`);
  - confirmación distinta ⇒ `errors.password` (`confirmed`);
  - cambio válido ⇒ `Hash::check`, `cambiar_clave === false`, auditoría `cambio_clave`, flash `toast` (`assertInertiaFlash` o `session('inertia.flash')`, según lo que exponga inertia-laravel 3.5.1), redirect a `inicio` si era obligatorio y *back* si no;
  - en ninguna respuesta de error se guardó la clave nueva.

  En `describe('RF-AUT-02 Sesiones')`:
  - **otra sesión expulsada:** autenticar, guardar el hash viejo con `withSession([...'password_hash_web' => <hash viejo>])`, cambiar la clave desde la "otra" sesión y comprobar que una petición con el hash viejo redirige a `login`. Usar el nombre de clave que exponga `AuthenticateSession` en `vendor/`;
  - la sesión que cambió la clave sigue autenticada en la petición siguiente;
  - usuario desactivado (`update(['activo' => false])`) ⇒ la siguiente petición redirige a `login` y queda invitado;
  - `campana:crear-admin` sobre un admin existente desbloquea la cuenta (`RateLimiter::attempts(LoginRequest::claveLimite('admin')) === 0`) y las sesiones abiertas de ese admin quedan fuera en su siguiente petición;
  - `campana:verificar` pasa con `config(['session.driver' => 'file'])`;
  - la tarea `limpiar-sesiones` está programada cada hora y borra filas de `sessions` con `last_activity` vencido (insertar filas directamente).
- [ ] **Step 2: Ver fallar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Ver pasar** y correr la puerta completa.
- [ ] **Step 5: Commit** — `refactor(F2b): cambio de contraseña con reglas de Laravel, AuthenticateSession y provider de usuarios activos`.

---

### Task 9: Autorización con Gates y `can:`

Resuelve: H-06, D6, C2-08 y Review Focus 1.

**Files:**
- Modify: `app/Providers/AppServiceProvider.php` (Gates), `routes/web.php`, `bootstrap/app.php` (quitar el alias `rol`), `app/Http/Middleware/HandleInertiaRequests.php` (prop `auth.can`)
- Delete: `app/Http/Middleware/VerificarRol.php`
- Test: `tests/Feature/Acceso/RolesTest.php` y `RutasTest.php` (reescritos)

**Interfaces:**
- Produces:
  - Gates `registrar` (admin, coordinador, lider), `supervisar` (admin, coordinador), `administrar` (admin) y `reportar-e14` (testigo).
  - Constante `App\Providers\AppServiceProvider::CAPACIDADES = ['registrar', 'supervisar', 'administrar', 'reportar-e14']`.
  - Prop `auth.can: Record<'registrar'|'supervisar'|'administrar'|'reportar-e14', boolean>`.
  - Convención de rutas: los grupos de F3+ usan `->middleware('can:<gate>')` **dentro** del grupo `clave.cambiada`.

```php
Gate::define('registrar', fn (Usuario $u): bool => in_array($u->rol, [Rol::Admin, Rol::Coordinador, Rol::Lider], true));
Gate::define('supervisar', fn (Usuario $u): bool => $u->rol->esSupervisor());
Gate::define('administrar', fn (Usuario $u): bool => $u->rol === Rol::Admin);
Gate::define('reportar-e14', fn (Usuario $u): bool => $u->rol === Rol::Testigo);
```

(Verificar los nombres reales de los casos de `App\Enums\Rol` y de `esSupervisor()`.)

- [ ] **Step 1: Pruebas (RED).**
  - `RolesTest` (dataset de roles × gates): `Gate::forUser($u)->allows($gate)` da exactamente la matriz anterior.
  - Una ruta de prueba registrada en la prueba (`Route::middleware(['web','auth','limite.sesion','clave.cambiada','can:administrar'])->get('/_prueba/admin', fn () => 'ok')`) responde 200 al admin y 403 al líder. En visita Inertia, el 403 se ve como página de error en la Tarea 10; aquí basta `assertForbidden()`.
  - Review Focus 1: un testigo con `cambiar_clave = true` que pide `/_prueba/admin` ⇒ redirige a `clave.edit`, no 403.
  - `RutasTest` (*default deny*). Para cada ruta de `Route::getRoutes()` que no sea pública (lista de nombres: `login`, `login.store`, más las rutas sin nombre del framework: `up`, `storage.local`, las de Wayfinder/Boost si existen; justificar cada una en un comentario), comprobar que tiene `auth`, `limite.sesion` y `auth.session` (vía el grupo web), y además:
    - o bien tiene `clave.cambiada` antes que `can:`,
    - o bien está en la lista de rutas comunes (`logout`, `clave.edit`, `clave.update`, `inicio`).
  - Prueba de detección: una ruta con `can:` antes de `clave.cambiada`, o autenticada sin `can:`, es reportada.
  - `PropsCompartidasTest`: `auth.can` del líder ⇒ `registrar: true, supervisar: false, administrar: false, reportar-e14: false`.
- [ ] **Step 2: Ver fallar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Ver pasar** y correr la puerta completa.
- [ ] **Step 5: Commit** — `refactor(F2b): autorización con Gates y can:, capacidades compartidas con Inertia`.

---

### Task 10: Manejo de errores estándar y página de error Inertia

Resuelve: H-01, H-14, D5, C2-01, C2-02, C2-17, C2-18, C2-27 y Review Focus 3.

**Files:**
- Modify: `bootstrap/app.php` (`withExceptions`), `app/Http/Middleware/CambioClavePendiente.php` (sin `ErrorNegocio`: página ⇒ redirect a `clave.edit`; JSON ⇒ `abort(403, __('Debe cambiar su contraseña.'))`), `app/Providers/AppServiceProvider.php` (`Inertia::handleExceptionsUsing`)
- Create: `resources/js/pages/error.tsx` (estados 403, 404, 419, 429, 500 y 503, con textos en español; enlace "Volver al inicio"; usa `AccesoLayout` o un layout mínimo; sin estilos en línea)
- Create: `lang/es/errores.php` (títulos y descripciones por estado)
- Delete: `app/Exceptions/Respuestas.php`, `app/Exceptions/ErrorNegocio.php` (antes, `grep -rn ErrorNegocio app tests` debe quedar vacío)
- Test: `tests/Feature/Acceso/ErroresTest.php` (reescrito)

**Interfaces:**
- Consumes: Gates (Tarea 9), `LimiteSesion` lanzando `AuthenticationException` (Tarea 7), *provider* de activos (Tarea 8).
- Produces: componente Inertia `error` con prop `status: number`; flash `toast` de tipo `aviso` para "Su sesión terminó" y "La página venció".

```php
// bootstrap/app.php
->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->render(function (AuthenticationException $e, Request $request) {
        if ($request->expectsJson()) {
            return null; // 401 estándar {message}
        }

        if ($request->header('X-Inertia')) {
            Inertia::flash('toast', ['tipo' => 'aviso', 'mensaje' => __('Su sesión terminó. Ingrese de nuevo.')]);
        }

        Inertia::clearHistory();

        return redirect()->guest(route('login'));
    });

    $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
        if ($response->getStatusCode() === 419 && ! $request->expectsJson()) {
            return back()->with('toast', ['tipo' => 'aviso', 'mensaje' => __('La página venció. Intente de nuevo.')]);
        }

        return $response;
    });
})

// AppServiceProvider::boot()
Inertia::handleExceptionsUsing(function (ExceptionResponse $r) {
    $siempre = in_array($r->statusCode(), [403, 404, 429], true);
    $sinDebug = in_array($r->statusCode(), [500, 503], true) && ! app()->hasDebugModeEnabled();

    if ($siempre || $sinDebug) {
        return $r->render('error', ['status' => $r->statusCode()])->withSharedData();
    }

    return null;
});
```

Comprobar las firmas reales en `vendor/inertiajs/inertia-laravel/src/ExceptionResponse.php` y en `vendor/laravel/framework/src/Illuminate/Foundation/Configuration/Exceptions.php` antes de escribir el código. Hay que ajustar dos cosas:
- **Cómo se pasa el flash junto al redirect.** Si `Inertia::flash` no sobrevive a `redirect()`, usar `->with()` en la sesión y compartir `toast` desde `HandleInertiaRequests`. Esa decisión se documenta en el informe y la consume la Tarea 11.
- **La condición de debug.** Con `APP_DEBUG=true`, 500 y 503 muestran la página de depuración de Laravel; 403, 404 y 429 siempre muestran la página `error`.

Las respuestas de error llevan `Cache-Control: no-store`: comprobar que el middleware actual ya lo pone o agregarlo en `CabecerasSeguridad` para los estados ≥ 400.

- [ ] **Step 1: Pruebas (RED)** en `describe('RNF Errores')`:
  - visita Inertia a una ruta inexistente ⇒ 404 con `component === 'error'` y `props.status === 404` (`assertInertia`);
  - un líder en `/_prueba/admin` (definida en la prueba) ⇒ 403, componente `error`;
  - POST sin token CSRF y con `Sec-Fetch-Site: cross-site` ⇒ no ejecuta la acción. Con encabezado `Referer` ⇒ redirect *back* y flash `toast` con "La página venció" (419 convertido);
  - JSON a una ruta inexistente ⇒ 404 `{message}` estándar; validación JSON ⇒ 422 `{message, errors}`;
  - Review Focus 3, sesión terminada con la app abierta: usuario desactivado + visita Inertia ⇒ redirect a `login`, el flash trae `toast.mensaje === 'Su sesión terminó. Ingrese de nuevo.'` y la página de login trae `clearHistory: true`. Igual para el límite de 3 días y para la contraseña cambiada en otro dispositivo;
  - sesión terminada en visita **no** Inertia ⇒ redirect a `login` **sin** aviso;
  - sin sesión (nunca ingresó) en visita normal ⇒ redirect a `login` sin aviso;
  - JSON sin sesión ⇒ 401 `{message}`;
  - una excepción no controlada con `APP_DEBUG=false` (ruta de prueba que lanza `RuntimeException`) ⇒ 500, componente `error`, sin el mensaje interno en la respuesta;
  - toda respuesta ≥ 400 lleva `Cache-Control` con `no-store` y las cabeceras de seguridad (`X-Robots-Tag`, CSP).
- [ ] **Step 2: Ver fallar.**
- [ ] **Step 3: Implementar.** Borrar `Respuestas` y `ErrorNegocio` y quitar sus importaciones.
- [ ] **Step 4: Ver pasar** y correr la puerta completa.
- [ ] **Step 5: Commit** — `refactor(F2b): errores estándar de Laravel e Inertia con página de error en español`.

---

### Task 11: Frontend — props compartidas, avisos y tipos

Resuelve: H-08, H-10, D10 y D12.

**Files:**
- Modify: `app/Http/Middleware/HandleInertiaRequests.php`:
  - `app` pasa a `{nombre: config('app.name'), ...}`;
  - `auth.user` con `id, codigo, nombre, usuario, rol, cambiar_clave, coordinador: {codigo, nombre}|null`;
  - `auth.can` de la Tarea 9;
  - fuera `yo`, `name`, `sidebarOpen` (si el layout provisional lo necesita, se mantiene y se anota) y `quote`;
  - flash `toast`.
- Modify: `resources/js/types/` (`auth.ts` sin `email_verified_at`; `compartido.ts` con `Usuario`, `Capacidades`, `Toast`), `resources/js/app.tsx`, layouts (`acceso-layout.tsx`, `app-layout.tsx`), los componentes del starter que leen `auth.user.name`/`email` (`nav-user.tsx`, `user-info.tsx`, `user-menu-content.tsx`), `resources/js/hooks/use-flash-toast.ts`, `components/ui/sonner.tsx`
- Delete: `resources/js/hooks/use-error-de-red.ts` (sustituido por un aviso global `router.on('networkError')` → `toast.error(...)`), la prop `mensaje` de `SesionController::create`, `components/aviso-formulario.tsx` si ya nadie lo usa (si se conserva, que sea sobre `Alert` de shadcn)
- Modify: `app/Support/PoliticaCsp.php` (solo si la solución D12 lo requiere)
- Modify: `resources/views/app.blade.php` (`<title>` con `config('app.name')`)
- Test: `tests/Feature/Acceso/PropsCompartidasTest.php`, `tests/Feature/Acceso/CabecerasTest.php` (si cambia la política)

**Interfaces:**
- Consumes: flash `toast` `{tipo: 'exito'|'aviso'|'error', mensaje: string}` (Tareas 8 y 10) y `auth.can` (Tarea 9).
- Produces: `<Toaster />` montado una vez en `app.tsx`. `useFlashToast()` muestra el `toast` de cada visita. `usePage<CompartidoPage>().props.auth` está tipado.

**D12, avisos sin `unsafe-inline`.** sonner 2.0.8 inserta un `<style>` sin nonce al importarse. Estas son las opciones, en orden de preferencia. Elegir la primera que funcione y documentar por qué:
1. Importar `sonner/dist/styles.css` desde `resources/css/app.css` y neutralizar la inyección con un alias de Vite a un módulo envoltorio que no ejecute `__insertCSS`. Por ejemplo, un plugin de Vite que reemplace `__insertCSS(` por una función vacía solo en `node_modules/sonner/dist/index.mjs`.
2. Agregar a `style-src` el hash `sha256` exacto del CSS que inyecta sonner, calculado en una prueba que lea `node_modules/sonner/dist/index.mjs`. Así una actualización de sonner rompe la prueba en vez de romper la CSP en silencio.

Con cualquiera de las dos, **cero violaciones de CSP** al mostrar un aviso. Lo comprueba la Tarea 13 en el navegador.

- [ ] **Step 1: Pruebas (RED)** en `PropsCompartidasTest`:
  - `auth.user` de un líder tiene exactamente las claves `id, codigo, nombre, usuario, rol, cambiar_clave, coordinador` y no expone `password`, `cedula` ni `telefono`;
  - `app.nombre === config('app.name')`;
  - no existe la prop `yo`;
  - el flash `toast` de un cambio de clave llega a la siguiente página.

  Si se elige la opción 2 de D12, va también la prueba del hash.
- [ ] **Step 2: Ver fallar.**
- [ ] **Step 3: Implementar.** Comprobar a mano con `npm run build` que no queda ninguna referencia a `yo`, `auth.user.name` ni `auth.user.email`: `grep -rn "props.yo\|\.name\b.*auth\|auth.user.email" resources/js`.
- [ ] **Step 4: Ver pasar** y correr la puerta completa.
- [ ] **Step 5: Commit** — `refactor(F2b): props compartidas del dominio, avisos sonner compatibles con la CSP y tipos`.

---

### Task 12: Pruebas estándar y limpieza de referencias al sistema anterior

Resuelve: H-07, H-23, C3-16 y D11.

**Files:**
- Delete: `tests/Support/Cliente.php`, `tests/Feature/Acceso/ClienteTest.php`, `tests/Feature/Paridad/` (lo que todavía valga se mueve a `tests/Feature/Acceso/` o `tests/Feature/Consola/` con nombres de comportamiento), `tests/Support/Entorno.php` si ya nadie lo usa
- Create: `tests/Feature/ArquitecturaTest.php`
- Modify: comentarios y nombres de pruebas en `app/`, `bootstrap/`, `config/`, `database/`, `resources/js/`, `routes/`, `tests/`

**Interfaces:**
- Consumes: todo lo anterior.

- [ ] **Step 1: Pruebas de arquitectura (RED si aún quedan citas):**

```php
arch('código estricto')->expect('App')->toUseStrictTypes();
arch('sin funciones de depuración')->expect(['dd', 'dump', 'ray', 'var_dump'])->not->toBeUsed();
arch('controladores delgados')->expect('App\Http\Controllers')->not->toUse('Illuminate\Support\Facades\DB');
arch('acciones con handle')->expect('App\Actions')->toHaveMethod('handle');

it('no cita el sistema anterior en el código', function () {
    $patron = '/legacy\/|legado|\b[a-z-]+\.js:\d+|scripts\/prueba/i';
    $archivos = collect(['app', 'bootstrap', 'config', 'database', 'routes', 'resources/js', 'tests'])
        ->flatMap(fn (string $d) => File::allFiles(base_path($d)))
        ->reject(fn ($f) => str_contains($f->getPathname(), 'ArquitecturaTest.php') || str_contains($f->getPathname(), 'resources/js/routes') || str_contains($f->getPathname(), 'resources/js/actions') || str_contains($f->getPathname(), 'resources/js/wayfinder'));
    $hallazgos = $archivos->filter(fn ($f) => preg_match($patron, $f->getContents()))->map(fn ($f) => $f->getRelativePathname())->values()->all();

    expect($hallazgos)->toBe([]);
});
```

(Ajustar las exclusiones a los directorios que genera Wayfinder, comprobándolo con `ls resources/js`.)
- [ ] **Step 2: Ver fallar.** Listar las coincidencias.
- [ ] **Step 3: Limpiar.**
  - Cada cita se reemplaza por el ID del requisito (`RF-…`/`RN-…`) o se elimina si el código ya se explica solo.
  - Mover y reescribir las pruebas de `Paridad/` que sigan aportando un comportamiento no cubierto, con helpers estándar.
  - Borrar `Cliente` y `ClienteTest`.
  - Comprobar con `grep -rn "Cliente\b" tests` que no queda ningún uso.
- [ ] **Step 4: Ver pasar** y correr la puerta completa. El número de pruebas puede bajar; en el informe se lista qué comportamientos cubre cada archivo de `tests/Feature/Acceso/`.
- [ ] **Step 5: Commit** — `test(F2b): pruebas estándar por requisito, arquitectura y sin referencias al sistema anterior`.

---

### Task 13: Verificación en vivo y cierre

**Files:**
- Modify: `doc/07-plan-de-desarrollo.md` (F2-bis completada)

- [ ] **Step 1: Base de desarrollo nueva.**
  - Crear una base de datos aparte para la verificación (`createdb electo_verificacion`).
  - Correr `DB_DATABASE=electo_verificacion php artisan migrate:fresh --seed`.
  - Crear el admin con `campana:crear-admin`.
  - **No** tocar la base de desarrollo del usuario.
- [ ] **Step 2: Navegador sin interfaz, a 360 × 740 y 1280 px.** Usar el script de Playwright del scratchpad de la sesión, adaptado a los campos nuevos. Recorrido:
  - ingreso con clave errada, con mensaje bajo el campo;
  - clave temporal ⇒ cambiar la clave;
  - confirmación distinta ⇒ error del servidor bajo el campo;
  - guardar ⇒ inicio con el aviso "Contraseña actualizada.";
  - abrir el menú lateral;
  - Salir.

  En todo el recorrido: **cero violaciones de CSP** y cero errores de consola; inputs ≥ 46 px con fuente de 16 px; botón de mostrar contraseña ≥ 44 px.
- [ ] **Step 3: Página de error.** `/no-existe` muestra la página `error` 404 en español.
- [ ] **Step 4: doc/07.** Marcar F2-bis como completada y anotar lo que haya quedado pendiente para F3.
- [ ] **Step 5: Commit** — `docs(F2b): F2-bis completada`.
