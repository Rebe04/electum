# CLAUDE.md — ELECTUM DATA (Electo)

Guía para Claude Code y para cualquier desarrollador que trabaje en este repositorio.

## 1. Qué es este proyecto

**ELECTUM DATA** (*inteligencia electoral basada en datos*; antes "Referenciados") es una aplicación web *mobile first* para campañas políticas en Colombia. Permite:

- Registrar **referenciados** (votantes) desde el celular, con control de **cédulas duplicadas** entre líderes.
- Gestionar la jerarquía **Administrador → Coordinador → Líder**, más los roles **Testigo** electoral, **Encuestador**, **Almacenista**, **Coordinador de agenda** y **Candidato** (solo consulta).
- Cargar personas desde **Excel/CSV** con revisión previa, generar **informes** y **exportar a Excel**.
- Gestionar **testigos electorales** (puesto, mesas, responsabilidad) y su **cobertura de mesas**.
- El **día de la elección (Día E)**: los testigos reportan el **formulario E-14** (foto + votos) desde el celular, **incluso sin señal** (cola offline), y la campaña ve un **tablero consolidado** con alertas.
- Ver el **mapa de la campaña**: el departamento por municipios, el municipio por veredas y el casco urbano por barrios, coloreados por referidos.
- Hacer **consultas internas** con las preguntas y opciones que define el administrador: los encuestadores las capturan en la calle, anónimas y sin señal; solo el administrador y el candidato ven los resultados (uso interno, Ley 2494 de 2025).
- Llevar la **agenda del candidato** (reuniones y eventos, recordatorios por correo y botón de WhatsApp, informe por responsable).
- Llevar el **almacén** de la campaña (insumos, entregas por cédula, devoluciones; solo cantidades) con su mapa de entregas.
- **Auditoría** completa de acciones y **respaldos** automáticos.

Regla de negocio de despliegue: **una instalación por campaña** (servidor, dominio, base de datos y administrador propios). Los datos de campañas distintas nunca se mezclan.

## 2. Estado del repositorio

El repositorio **es** el proyecto Laravel (instalado en la raíz, se crea en la Fase 0):

| Ruta | Qué es |
|---|---|
| `app/`, `bootstrap/`, `config/`, `database/`, `public/`, `resources/`, `routes/`, `tests/`… | **Proyecto Laravel** (raíz del repositorio = raíz que despliega Forge, *web directory* `/public`). |
| `doc/` | Especificación (SDD) y plan de desarrollo. **Leer antes de programar.** |
| `legacy/electum-data/` | **Sistema de referencia vigente: ELECTUM DATA 2.0.0** (Node.js 22 + SQLite + SPA vanilla JS), **solo en copia local y fuera de git** (se extrae de `legacy/ELECTUM-DATA-app-v2.0.0.zip`; su `DOCUMENTO-TECNICO.md` resume la versión). Sirve de consulta opcional para entender **qué** hace una función; **no** es norma. La fuente de verdad es `doc/02` (spec). Excluido de Tailwind, Oxlint/Oxfmt y PHPStan. |
| `legacy/referenciados-app/` | Versión 1.x anterior (histórica, ya no se consulta). Fuera de git. |
| `legacy/*.zip` | Copias originales (no se versionan en git; todo `legacy/` está en `.gitignore`). |

Objetivo actual: reconstruir en Laravel **todas las funciones y reglas de negocio** del sistema anterior, en su versión **ELECTUM DATA 2.0.0** (roles, permisos, datos y flujos de `doc/02`), implementadas **como lo haría Laravel**; la paridad es de comportamiento de negocio, no de textos, formatos de respuesta ni estructura de código. Se despliega con **Laravel Forge en DigitalOcean**.

### Entorno de desarrollo
- Se trabaja en **WSL 2 (Ubuntu)**, con el proyecto en el sistema de archivos de Linux: `~/electo`. **Nunca** en `/mnt/c` o `/mnt/d` (muy lento y rompe la recarga de Vite).
- Editor: VS Code con la extensión *WSL* (`code .` desde Ubuntu). Claude Code se ejecuta dentro de WSL.
- Servicios locales en Ubuntu: PHP 8.4, Composer, Node 24 LTS (o 22.22.2+), PostgreSQL, Redis. Guía de instalación: `doc/11-entorno-local-wsl.md`.

## 3. Stack (decidido — ver `doc/03-arquitectura-y-stack.md`)

- **Backend:** Laravel 13 (13.38 instalado), PHP 8.4, Pest 5 para pruebas, Pint, Larastan.
- **Frontend:** Inertia.js 3 (inertia-laravel 3.5, `@inertiajs/react` 3) + React 19 + TypeScript + Tailwind CSS 4 + shadcn/ui (React starter kit oficial de Laravel), Vite.
- **Base de datos:** PostgreSQL 16/17 (índices únicos parciales y por expresión, `AT TIME ZONE`, `STRING_AGG`).
- **Caché / rate limiting:** Redis (instalado por Forge). Sesiones en driver `database`.
- **Excel:** `openspout/openspout` (lectura y escritura en streaming).
- **Respaldos:** `spatie/laravel-backup` → DigitalOcean Spaces (S3).
- **Seguridad:** cabeceras y CSP con nonce (`spatie/laravel-csp`), Argon2id para contraseñas.
- **PWA:** manifest + service worker (vite-plugin-pwa) para que el testigo abra la app sin señal; cola offline en IndexedDB.
- **Infraestructura:** DigitalOcean Droplet (Ubuntu 24.04) aprovisionado por Laravel Forge (Nginx, PHP-FPM, PostgreSQL, Redis, Let's Encrypt, scheduler).

## 4. Metodología: SDD (Spec-Driven Development)

**Principio:** el sistema anterior (Node.js, ya fuera del repositorio) definió **qué** hace la aplicación: funciones, reglas de negocio, roles y permisos, datos y flujos. Eso está escrito en `doc/02-especificacion-funcional.md`. **Cómo** se implementa lo decide Laravel: se usa el framework y su ecosistema como lo hace la documentación oficial y el starter kit.

1. **Spec primero.** Todo cambio parte de un requisito con ID en `doc/02` (`RF-xxx`, `RN-xxx`, `RNF-xxx`). Si algo no está especificado, se especifica antes de programarlo, en palabras y sin referirse a código del sistema anterior.
2. **La spec manda.** Ante una duda de comportamiento manda `doc/02`; si no lo cubre, se completa la spec (se puede consultar una copia local del sistema anterior para averiguar *qué* hacía, nunca para copiar *cómo*). No se citan archivos ni líneas del sistema anterior en código, pruebas ni PR.
3. **Plan.** `doc/07-plan-de-desarrollo.md` define fases, tareas y criterios de terminado (DoD).
4. **Pruebas primero (TDD).** Cada requisito tiene pruebas Pest de *feature* en `tests/Feature/<Modulo>/`, independientes entre sí (factories y estados), nombradas por comportamiento y agrupadas por el ID del requisito. Se escribe la prueba, falla, se implementa, pasa.
5. **Paridad de negocio, no de implementación.** Se conservan todas las funciones y reglas; los textos de la interfaz, los formatos de respuesta, los códigos HTTP y la estructura del código siguen las convenciones de Laravel/Inertia. `MEJORA-nn` se usa solo para cambiar **qué** hace el sistema (una función o regla), no para decisiones de implementación.

### Forma de trabajar con Claude Code

1. **Sin flujos de planes largos.** No se usan los skills `brainstorming`, `writing-plans`, `subagent-driven-development` ni `executing-plans`, y no se escriben planes nuevos en `doc/planes/` (los que existen quedan como registro).
2. **Tareas pequeñas.** Cada fase de `doc/07` se divide en tareas de un RF o un grupo de RF, más o menos una sesión cada una. Al empezar una fase, lo primero es proponer esa división.
3. **Plan corto en el chat.** Para cada tarea se leen solo las secciones de `doc/02`, `04`, `05` y `08` que la tarea toca, se propone en el chat un plan corto (archivos, pruebas, dudas) y se espera confirmación antes de escribir código.
4. **Implementación en la sesión principal**, sin subagentes, con pruebas primero según el DoD.
5. **Revisión antes del PR.** Como último paso, un solo subagente revisor compara el diff con los RF de la spec y busca errores. Se corrige lo que encuentre y se abre el PR.
6. **Lo que no está en la spec se pregunta.** Si una regla no está en `doc/02`, se pregunta al dueño antes de completar la spec. No se inventa ni se copia de `legacy/`.

## 5. Convenciones de código

- **Idioma del dominio: español** por convención del proyecto: tablas, columnas, modelos, rutas URL, textos de UI y acciones de auditoría (`referidos`, `lider_id`, `cruce_resuelto`). Plomería del framework en inglés según la convención de Laravel (`ReferidoController@store`, `FormRequest`, `Policy`, `handle()`).
- **Textos al usuario:** redactados en español, tono "usted", claros y breves; no tienen que coincidir con el sistema anterior. Van en `lang/es/*.php` (`__()`), no como literales en el código. Los mensajes de validación son los de `lang/es/validation.php`, con los nombres de campo en `attributes`.
- **Zona horaria:** se guarda todo en **UTC** (`timestamptz`); se muestra en **America/Bogota**. Agrupaciones por día con `AT TIME ZONE 'America/Bogota'`.
- **Configuración:** el nombre de la campaña es `APP_NAME` (único); la inactividad de la sesión es `SESSION_LIFETIME`; la salud del servidor es `/up`. Variables propias de la campaña en `config/campana.php`.
- **Autorización:** Gates `registrar`, `supervisar`, `administrar`, `reportar-e14`, `encuestar`, `operar-almacen`, `recibir-insumos`, `ver-agenda`, `gestionar-agenda`, `informe-agenda`, `recibir-recordatorios` y los de lectura del candidato (`ver-campana`, `ver-supervision`, `ver-consultas`, `ver-almacen`, `ver-mapa-entregas`, `ver-usuarios`) (middleware `can:` en los grupos de rutas) y Policies por modelo (`Gate::authorize`, `->can()`). Toda ruta autenticada declara su autorización (*default deny*). Un registro fuera del alcance del usuario responde 404 (`Response::denyAsNotFound()` o *binding* acotado). El alcance de listados se aplica siempre con *scopes* Eloquent (`Referido::visiblePara($usuario)`), nunca solo en el frontend. Las capacidades se comparten con el frontend en `auth.can` (junto a `auth.user`).
- **Validación:** `FormRequest` con reglas estándar de Laravel (`required`, `digits_between`, `Rule::unique`, `Rule::exists`, `File::image()`, `Password::defaults()`, `current_password`, `confirmed`…). La entrada se normaliza en `prepareForValidation()` (cédula sin separadores ni ceros a la izquierda, teléfono sin `57`, espacios colapsados). Reglas propias solo cuando no exista una estándar (p. ej. `Mesas`). Las reglas de negocio que rechazan una operación se expresan como errores de validación en el campo afectado.
- **Errores:** manejo estándar de Laravel e Inertia: validación ⇒ `errors` del formulario (JSON: 422 `{message, errors}`); sin permiso ⇒ 403; no encontrado ⇒ 404; sesión expirada (CSRF) ⇒ 419 con *redirect back*; *throttle* ⇒ 429. Hay una sola página de error Inertia (`pages/error.tsx`), registrada con `Inertia::handleExceptionsUsing` en `AppServiceProvider::boot()`; ese mismo *callback* convierte el 419 en un *redirect back* a la URL anterior de la aplicación (nunca a un Referer ajeno) con aviso, porque Laravel mantiene un único callback `respond`. En `bootstrap/app.php` (`withExceptions`) solo vive el `render` de `AuthenticationException` (aviso + `clearHistory` + sesión invalidada, y después al login). Tras iniciar sesión, el usuario siempre va a `inicio`. Los avisos al usuario llegan en el *flash* `toast`. No se inventan formatos de error propios.
- **Autenticación y sesiones:** patrón del starter kit (`LoginRequest::authenticate()` con `Auth::attempt` y `RateLimiter`, evento `Lockout`), un *user provider* con `withQuery(activo)` (un usuario inactivo no se autentica ni conserva la sesión), `AuthenticateSession` (`auth.session`): al cambiar la contraseña, las demás sesiones quedan fuera en su siguiente petición porque el hash guardado ya no coincide, y la actual se conserva porque el middleware guarda el hash nuevo al responder (no se usa `Auth::logoutOtherDevices()`). Desactivar un usuario o retirar un testigo corta su acceso en la siguiente petición.
- **Auditoría:** por eventos: eventos de autenticación del framework, *observers* para altas/cambios/bajas y eventos de dominio para el resto (`CruceResuelto`, `ExportacionGenerada`…). Un único listener escribe en `auditoria` (detalle cortado a 2000 caracteres). El catálogo de acciones está en la spec (RF-AUD-02).
- **Lógica de negocio:** controladores delgados; operaciones en **acciones inyectables** en `app/Actions/<Modulo>/<Verbo>.php` (método `handle()`), consultas complejas (informes, cobertura, tablero Día E) en clases de consulta o *scopes*; utilidades puras en `app/Support/`. Nada de servicios con estado estático.
- **Inertia primero:** las páginas reciben sus datos como *props* y mutan con formularios Inertia (*redirect back* + *flash*). Datos bajo demanda con recargas parciales o props diferidas. Endpoints JSON solo cuando Inertia no sirve (verificación de cédula en vivo, colas *offline* del E-14 y de las consultas), con API Resources y respuestas estándar.
- **Frontend:** páginas en `resources/js/pages/<Modulo>/`, componentes en `resources/js/components/` construidos sobre las primitivas shadcn del starter kit, tipos en `resources/js/types/`. Mobile first: diseñar a 360 px y ampliar con `sm:`/`md:`/`lg:`. Objetivos táctiles ≥ 44 px, inputs ≥ 46 px y fuente 16 px.
- **Sin estilos en línea en HTML** (CSP estricta con nonce). Anchos dinámicos de barras: vía `style` de React (CSSOM, permitido).
- **Pruebas:** helpers estándar (`actingAs`, `assertInertia`, `assertSessionHasErrors`, `assertDatabaseHas`, `Storage::fake`, `Event::fake`, `freezeTime`); PostgreSQL real; pruebas de arquitectura de Pest para estas convenciones.
- PHP: `declare(strict_types=1);`, tipado completo, Pint (preset laravel), Larastan nivel 7.
- TS: `strict: true`; lint y formato con Vite+ del starter kit (`npm run lint` = `vp check`: Oxlint + Oxfmt, configurados en `vite.config.ts`; no hay ESLint ni Prettier).

## 6. Comandos habituales (en la raíz del repositorio, dentro de WSL)

```bash
composer install && npm ci
cp .env.example .env && php artisan key:generate
php artisan migrate --seed            # crea esquema, municipios y responsabilidades
php artisan campana:instalar          # crea el administrador inicial (muestra la clave una vez)
php artisan db:seed --class=DemoSeeder  # solo desarrollo: listas, usuarios C-/L-/ALM-001/AG-001/CAN-001 (clave Demo12345), ~200 registros, el almacén y la agenda; se suma a lo que haya
composer run dev                      # servidor + vite + cola + logs
npm run build                         # antes de las pruebas: necesitan public/build (y sin public/hot)
php artisan test                      # Pest (pruebas por módulo y requisito)
./vendor/bin/pint && ./vendor/bin/phpstan analyse
npm run lint && npm run types
npm test                              # Vitest (vp test): utilidades y componentes del cliente
npm run e2e                           # Playwright (móvil) sobre la base referenciados_e2e; antes npm run build (doc 08 §6)
php artisan campana:crear-admin admin "Nombre"   # crear/restablecer administrador
php artisan campana:soporte                      # crear/restablecer el usuario de soporte (RN-20)
php artisan backup:run                # respaldo manual
php artisan legado:importar base.db archivos/ --simular   # migración desde el sistema anterior (doc 10); sin --simular, guarda
```

Opcional, solo si se tiene la copia local del sistema de referencia: `cd legacy/electum-data && npm test && PORT=3100 npm start` (Node 22+; puerto 3100 para no chocar con Laravel). No forma parte del flujo de trabajo.

## 7. Reglas que nunca se rompen

- Los **líderes no exportan** ni ven con quién está un duplicado; nunca exponer `otros`, nombres de otros líderes ni fichas a un líder.
- El **testigo** solo accede a: Mis mesas, reporte E-14, candidatos activos, Ayuda, Mi cuenta, salir.
- El **encuestador** solo accede a: Mis barrios, registrar respuestas de consulta, Ayuda, Mi cuenta, salir.
- El **candidato** es de **solo consulta** (RN-23): ve la campaña como el administrador (Inicio, Registros, Informes, Día E, Mapa, Consultas —Resultados y Mapa—, Almacén, Agenda y Usuarios con las fichas en solo lectura, con sus Excel auditados), sin Registrar, Duplicados, Testigos, Listas ni Auditoría. **Nunca modifica nada**: el middleware `solo.lectura` rechaza toda escritura salvo salir, su clave y sus recordatorios.
- El **coordinador de agenda** solo accede a: Agenda (ver, programar, reprogramar, cerrar y cancelar eventos), Ayuda, Mi cuenta (clave, correo y recordatorios), salir. La agenda no la ven coordinadores ni líderes.
- El **almacenista** solo accede a: Almacén (existencias, entradas, entregas, devoluciones, movimientos y su Excel), Ayuda, Mi cuenta, salir. Busca personas solo por cédula exacta, una a la vez y auditada; nunca lista el padrón.
- Las **consultas internas** son anónimas (sin nombre, cédula, teléfono ni ubicación de quien responde; las preguntas solo admiten opciones, nunca texto libre) y de **uso interno**: resultados solo para el administrador y el candidato, marca "USO INTERNO — NO PUBLICAR" y cada descarga auditada.
- El **usuario de soporte** (RN-20) es único, está oculto, se crea solo por consola (`campana:soporte`) y es el único que modifica administradores; un admin crea admins pero no los modifica.
- Contraseña temporal obligatoria de cambiar; mientras `cambiar_clave = true` toda ruta, salvo cambiar la contraseña y salir, **lleva a la pantalla de cambio de contraseña**.
- Desactivar un usuario o retirar un testigo **cierra sus sesiones al instante**.
- Nada se borra si tiene registros asociados (se desactiva); los descartes no borran.
- Las fotos (fichas y E-14) **nunca** son públicas: disco privado y entrega por controlador con permisos, `Cache-Control: private, no-store`.
- `noindex, nofollow` en todo; HTTPS obligatorio.
- Datos personales (Ley 1581 de 2012): casilla de autorización cuando `AUTORIZACION_DATOS=1`.

## 8. Documentación

`doc/README.md` es el índice. Orden de lectura recomendado: 11 (entorno) → 01 → 02 → 03 → 04 → 05 → 06 → 07 → 08 → 09 (→ 10 solo si hay datos que migrar).
