# 03 · Arquitectura y stack

## 1. Stack elegido

| Capa | Elección | Versión objetivo |
|---|---|---|
| Lenguaje servidor | PHP | 8.4 |
| Framework | Laravel | 13.x (13.38 instalado) |
| Puente SPA | Inertia.js (servidor `inertiajs/inertia-laravel`, cliente `@inertiajs/react`) | 3.x |
| UI | React + TypeScript | React 19, TS 5 |
| Estilos | Tailwind CSS (configuración CSS-first con `@theme`); solo tema claro; identidad ELECTUM DATA (D-9, doc 06 §1) con Lexend y Source Sans 3 servidas por la app (`@fontsource-variable/*`) | 4.x |
| Componentes | shadcn/ui (Radix) del React starter kit + `sonner` (avisos) + `vaul` (bottom sheet) | — |
| Iconos | `lucide-react` | 1.x |
| Rutas tipadas en el cliente | Wayfinder (incluido en el starter kit) | — |
| Base de datos | PostgreSQL | 16 o 17 |
| Caché, rate limiting, colas | Redis (phpredis) | 7 |
| Sesiones | Driver `database` | — |
| Excel | `openspout/openspout` | 5.x |
| Respaldos | `spatie/laravel-backup` + disco S3 (DigitalOcean Spaces) | 10.x |
| CSP / cabeceras | `spatie/laravel-csp` (nonce) + middleware `CabecerasSeguridad` | — |
| PWA | `vite-plugin-pwa` (Workbox) + `idb` (IndexedDB) | — |
| Pruebas | Pest (+ plugin Laravel), Vitest + Testing Library, Playwright (E2E móvil) | Pest 5, Vitest 5 (el de Vite+) |
| Calidad | Pint, Larastan (nivel 7), Vite+ (`vp check`: Oxlint y Oxfmt, configurados en `vite.config.ts`), `tsc --noEmit` | Vite+ 1.3 |
| Compilación del cliente | Node.js (solo en el despliegue; el servidor no ejecuta Node) | 24 LTS (22.22.2+ funciona) |
| Servidor | DigitalOcean Droplet Ubuntu 24.04 LTS, aprovisionado por **Laravel Forge** (Nginx + PHP-FPM + PostgreSQL + Redis + Let's Encrypt) | — |
| Almacenamiento de objetos | DigitalOcean Spaces (respaldos; opcional para fotos) | — |

## 2. Decisiones de arquitectura (ADR)

### ADR-01 · Inertia + React en lugar de API REST + SPA separada
- **Contexto**: el sistema anterior era una SPA que consumía una API propia con cookie de sesión. El equipo domina Laravel + Inertia + React, y el starter kit oficial ya trae esa base.
- **Decisión**: monolito Laravel con Inertia. Las páginas reciben sus datos como *props* desde el controlador; las mutaciones usan `useForm`/`router` y responden con *redirect back* + *flash*.
- **Excepciones JSON** (rutas `web`, misma sesión y CSRF, respuesta `application/json`): solo donde Inertia no sirve: la verificación de cédula en vivo (al salir del campo) y, para el testigo, `/mis-mesas`, `/mis-mesas/{mesa}` y `/reportes`, y para el encuestador, `/mis-barrios/datos` y `/mis-barrios/respuestas` (las colas *offline* y la idempotencia del E-14 y de las consultas necesitan reintentar sin recargar la página). Todo lo demás es Inertia: los catálogos (candidatos, municipios, puestos, barrios) llegan como *props* de la página que los usa; la ficha del líder y el detalle de un reporte se piden con **recarga parcial** (`router.reload({ only: [...] })`); la importación y las fotos se envían con formularios Inertia (`forceFormData`). Los JSON que queden se consumen con el cliente HTTP de Inertia (`useHttp`) o `fetch`, no con una librería aparte, y usan respuestas estándar (doc 05 §5).
- **Consecuencias**: un solo despliegue, autenticación por sesión sin tokens, sin CORS, tipado de *props* compartido.

### ADR-02 · PostgreSQL en lugar de MySQL
- El modelo **requiere** unicidad parcial: un líder no repite una cédula activa (`(lider_id, cedula) WHERE estado = 'activo'`) y la cédula de una ficha es única cuando existe (`WHERE cedula IS NOT NULL`). PostgreSQL los soporta nativamente; MySQL exigiría columnas generadas y trucos con `NULL`.
- Unicidad **insensible a mayúsculas** de `codigo`/`usuario`: índice por expresión `lower(usuario)`.
- Unicidad de nombres en los catálogos (`puestos` por municipio, `barrios`, `responsabilidades`): índices por expresión sobre el nombre normalizado.
- `AT TIME ZONE 'America/Bogota'` para agrupar por día local, `STRING_AGG`, `COUNT(DISTINCT)`, `FILTER (WHERE …)` para informes.
- Forge instala y gestiona PostgreSQL en el mismo Droplet.

### ADR-03 · Una instalación por campaña (sin multi-tenencia)
- Se respeta RN-01: cada campaña = un *site* en Forge con su propia base de datos. Recomendación: **un Droplet por campaña** para aislar datos y la carga del Día E. Forge permite repetir la configuración de servidor/site.

### ADR-04 · Nombres de dominio en español
- Nombres de dominio en español **por convención del proyecto** (`usuarios`, `referidos`, `puestos`, `barrios`, `creado_en`…): facilita la comunicación con el cliente y una eventual migración de datos (doc 10).
- Excepciones: la columna de contraseña se llama `password` (convención de `Authenticatable`) y la tabla de sesiones es la estándar `sessions`.

### ADR-05 · Lógica en acciones inyectables, alcance en scopes y policies
- La lógica de negocio vive en **acciones inyectables** de un solo propósito, en `app/Actions/<Modulo>/<Verbo>.php` (método `handle()`), que el contenedor resuelve en controladores y comandos: `RegistrarReferido`, `ResolverCruce`, `CrearUsuario`, `GenerarCodigo`, `GuardarReporteE14`, etc. Las consultas complejas (informes, cobertura, tablero del Día E) son clases de consulta o *scopes*. Las utilidades puras sin estado (`Normalizador`, `MesasParser`) viven en `app/Support/`. Nada estático con estado.
- Alcance en *query scopes* (`visiblePara(Usuario $u)`) reutilizados por listados, informes y exportaciones; *Policies* para acciones sobre una instancia. Un registro fuera de alcance se trata como inexistente (404): *route model binding* acotado con `visiblePara(auth()->user())` o una Policy que responde `Response::denyAsNotFound()` (doc 05 §4).

### ADR-06 · Fotos por `multipart` con reducción en el cliente
- El cliente reduce la imagen con `<canvas>` (720 px ficha; 2.000 px E-14 con calidad 0,8 → 0,7 → 0,6 hasta ≤ 1,5 MB, sin metadatos) y envía un `Blob` JPEG por `FormData` en lugar de base64. El servidor valida con `FormRequest` (`File::image()->types(['jpg','jpeg','png','webp'])->max(1536)`; Laravel detecta el tipo por el contenido), guarda con `store()` (nombre aleatorio de `hashName()`) en el disco privado `local` y entrega por controlador tras la Policy (`Storage::disk('local')->response(...)` con `Cache-Control: private, no-store`). Un archivo no válido o demasiado pesado es un error de validación (422).
- La cola offline guarda el `Blob` en IndexedDB (IndexedDB admite `Blob`).

### ADR-07 · Excel con OpenSpout
- Escritura en *streaming* (baja memoria) con estilos, anchos, título y encabezado coloreado. Panel congelado y autofiltro: OpenSpout 5 expone vistas de hoja (filas congeladas) y autofiltro; **verificar en la Fase 8** con una prueba que abra el archivo generado. Si alguna capacidad faltara, usar PhpSpreadsheet solo para esa hoja (los informes son pequeños).
- Lectura de .xlsx y .csv con OpenSpout + lógica propia de detección de separador y codificación para CSV, según las reglas de RF-IMP-02.

### ADR-08 · Sesiones con límite absoluto
- `SESSION_DRIVER=database`, `SESSION_LIFETIME` en **minutos** de inactividad (480 = 8 horas; lo aplica el *handler* de sesión de Laravel), `SESSION_SAME_SITE=strict`, `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`.
- **Usuario activo:** `AppServiceProvider::boot()` registra un *user provider* propio: `Auth::provider('usuarios_activos', fn ($app, array $config) => (new EloquentUserProvider($app['hash'], $config['model']))->withQuery(fn ($q) => $q->where('activo', true)))`, y `config/auth.php` fija `providers.usuarios.driver = 'usuarios_activos'` (la clausura no puede ir en la configuración). Un usuario desactivado (o un testigo retirado) no puede autenticarse y, en su siguiente petición, el guard ya no lo encuentra: la sesión termina sin middleware propio.
- **Contraseña cambiada:** middleware estándar `AuthenticateSession` (alias `auth.session`) en el grupo autenticado. Cualquier cambio de contraseña (propio, restablecido por el administrador o por consola) cierra las demás sesiones en su siguiente petición, porque el hash guardado en ellas (`password_hash_web`) ya no coincide. Al cambiar la propia, la sesión actual se conserva porque el middleware guarda el hash nuevo al terminar la respuesta. No se usa `Auth::logoutOtherDevices()`.
- **Límite absoluto:** middleware `LimiteSesion` (`limite.sesion`; Laravel no trae uno). Un *listener* del evento `Login` guarda `login_en` en la sesión; si pasan `SESION_DIAS_MAXIMO` días (o falta `login_en`), cierra la sesión y lanza `AuthenticationException`. En pruebas se usa `withSession(['login_en' => …])`.
- **Auditoría del cierre:** solo el límite de días (o la falta de `login_en`) audita `cierre_sesion`, porque `LimiteSesion` cierra la sesión con la cuenta todavía resuelta (evento `Logout`). Una cuenta desactivada o una contraseña cambiada en otro dispositivo terminan la sesión sin auditar `cierre_sesion`: el guard ya no resuelve la cuenta (o `AuthenticateSession` sale con `logoutCurrentDevice()`).
- **Prioridad:** `LimiteSesion` y `CambioClavePendiente` se agregan a la lista de prioridad antes de `SubstituteBindings` (`prependToPriorityList` en `bootstrap/app.php`): con la sesión vencida o la contraseña temporal, un id inexistente en la URL no responde 404 sino el redirect que corresponde.
- **Aviso de sesión terminada:** `AuthenticationException` en una visita Inertia ⇒ redirect al ingreso con el aviso "Su sesión terminó. Ingrese de nuevo." y `Inertia::clearHistory()`; en una visita normal ⇒ redirect al ingreso sin aviso (§8). Para que la fila vencida no se borre a mitad de la petición y se pierda el aviso, la lotería de sesiones queda en `[0, 100]` (desactivada) y la limpieza vencida corre cada hora en el *scheduler* (`limpiar-sesiones`) con `app('session')->driver()->getHandler()->gc(config('session.lifetime') * 60)`.
- "Cerrar sesiones" (administrador) borra las filas de `sessions` por `user_id` dentro de una acción inyectable (`Actions/Usuarios/CerrarSesiones`): el driver `database` no ofrece otra API.

### ADR-09 · Contraseñas Argon2id
- `HASH_DRIVER=argon2id`. Para migración de datos desde el sistema anterior (scrypt), ver doc 10.
- Carga masiva de usuarios (RF-USU-04): sus contraseñas temporales se cifran con Argon2id al mínimo de OWASP (19 MiB, 2 pasadas; nunca por encima de la configuración), para que 1000 líneas quepan en una petición; son aleatorias, de un solo uso y se vuelven a cifrar a costo completo al ingresar (`rehash_on_login`). La ruta amplía su tiempo máximo a 120 s.

### ADR-10 · Rate limiting en Redis
- Ingreso, con dos límites. Por **cuenta**, dentro de `LoginRequest::authenticate()` (el starter kit separa la revisión en `ensureIsNotRateLimited()`; aquí va al principio de `authenticate()`, con `claveLimite()`, `claveBloqueo()` y `minutosRestantes()`): el usuario se normaliza una sola vez en PHP (`Str::lower(Str::squish(...))`) y ese mismo valor sirve para la búsqueda (`lower(usuario) = ?`) y para las claves del limitador. 5 fallos en 900 s (contador `login:cuenta:{usuario}`) abren el bloqueo `login:bloqueo:{usuario}`, que dura 15 minutos desde el quinto fallo (ni la clave correcta entra mientras dure); al empezar el bloqueo se dispara `Lockout` una vez y se responde con un error de validación (`trans_choice('auth.throttle', $minutos)`: "1 minuto" o "N minutos", redondeado hacia arriba y nunca 0). Por **IP**: middleware de ruta `throttle:login-ip` (`RateLimiter::for('login-ip')`, 30 intentos en 15 minutos) cuya respuesta es `back()->withErrors(['usuario' => trans_choice('auth.throttle', 15, ['minutes' => 15])])`: el error aparece bajo el campo usuario, sin página 429 en el formulario de ingreso. No hay columnas de bloqueo en `usuarios`; desbloquear al restablecer una clave es `LoginRequest::desbloquear($usuario)` y el chip "Bloqueado" de RF-USU-02 es `LoginRequest::bloqueada($usuario)`. Un `FLUSHALL` de Redis desbloquea cuentas; se acepta.
- Tiempo uniforme: `auth.timebox_duration` = `AUTH_TIMEBOX_DURATION` (1 s por defecto, en microsegundos), mayor que lo que tarda Argon2id, así un usuario inexistente y una clave errada tardan lo mismo; los ingresos correctos no esperan. Cada ingreso fallido ocupa un *worker* de PHP-FPM durante ese tiempo: en producción se mide Argon2id en el droplet y se fija apenas por encima (doc 09 §6).
- Cambio de la propia contraseña: `throttle:6,1` en `clave.update` (6 intentos por minuto por usuario, como el starter kit) para que una sesión abierta no pueda adivinar la contraseña actual; el 7.º recibe la página `error` 429 sin llegar a la validación.
- `RateLimiter::for('verificar-cedula', 120 por minuto por usuario)` con `throttle:verificar-cedula` y la respuesta estándar 429.
- `RateLimiter::for('respuestas-consulta', 40 por minuto por usuario)` con `throttle:respuestas-consulta` (RF-CON-12).
- `TrustProxies` configurado para Nginx local (Forge) ⇒ IP real.

### ADR-11 · PWA y offline (RF-SIS-08)
- `vite-plugin-pwa` genera el *service worker*: *precache* del *shell* (JS/CSS/íconos y datos geográficos estáticos) y estrategia *network-first* para las páginas `/mesas` y `/mis-barrios`. Así el testigo y el encuestador pueden abrir la app sin señal.
- Los datos de "Mis mesas" y "Mis barrios" se guardan en IndexedDB además de memoria (para mostrar la última información descargada); una sola librería de cola (`cola-offline.ts`) con un almacén por tipo (reportes E-14, respuestas de consultas).

### ADR-13 · Mapas
- Los mapas son SVG dibujados por un componente React propio (`MapaZonas`): sin librerías de mapas ni teselas externas (la CSP solo permite `'self'` y no se necesita conexión a terceros).
- Los datos geográficos (límites del departamento, veredas y barrios del municipio, plano de fondo) son **recursos estáticos** en `public/geo/`, en el formato de doc 04 §7 (JSON + imagen); no van en la base de datos. Se agregan municipios agregando archivos (D-6).
- `App\Support\Mapas` lee esos archivos (catálogo de mapas disponibles, zonas, alias) y hace la **coincidencia de nombres barrio ↔ zona en el servidor** (RF-MAP-03), porque los líderes distintos se cuentan por zona del plano (D-7). El servidor entrega totales por zona ya resueltos y la lista de no ubicados; el cliente solo dibuja. Comandos `mapas:importar` (de GeoJSON al formato propio, en PHP puro: proyección, simplificación y punto del rótulo) y `mapas:validar` (revisa un archivo nuevo).
- La lista de barrios oficiales (RF-LIS-07) se lee de esos mismos archivos.

### ADR-12 · Zona horaria
- `APP_TIMEZONE=UTC`; columnas `timestampTz`. Configuración `campana.zona_horaria = America/Bogota` para presentación (`$fecha->setTimezone(...)->format('Y-m-d H:i:s')`) y SQL (`AT TIME ZONE`).

## 3. Diagrama de componentes

```
┌──────────────────────── Navegador (móvil primero) ────────────────────────┐
│ React 19 + Inertia 3 · Tailwind 4 · shadcn/ui · sonner · vaul             │
│ Service worker (Workbox) · IndexedDB (cola E-14, última info de mesas)    │
└──────────────┬───────────────────────────────────────────────┬────────────┘
       Inertia (HTML/JSON props)                       JSON (useHttp) / FormData
               ▼                                               ▼
┌──────────────────────────── Nginx (Forge, TLS) ───────────────────────────┐
└──────────────────────────────────┬────────────────────────────────────────┘
                                   ▼
┌───────────────────────────── Laravel (PHP-FPM) ───────────────────────────┐
│ Middleware: CabecerasSeguridad · CSP nonce · auth · auth.session ·        │
│   limite.sesion · clave.cambiada · can:{gate}                             │
│ Controllers (delgados) → FormRequests → Actions → Models (scopes)         │
│ Gates y Policies · Eventos/Listeners (auditoría) · Observers              │
│ Actions por módulo (Usuarios, Referidos, Testigos, DiaE, ...)             │
│ Consultas: Informes · Cobertura · DiaE · Excel (ExcelWriter, LectorHoja)  │
│ Scheduler: backup:run · backup:clean · limpieza de sesiones               │
└──────┬───────────────────────┬──────────────────────────┬─────────────────┘
       ▼                       ▼                          ▼
 PostgreSQL 16/17           Redis                storage/app/private (fotos)
                                                 → spatie/backup → DO Spaces
```

## 4. Estructura del proyecto Laravel

```
electo/   (raíz del repositorio = proyecto Laravel)
├─ app/
│  ├─ Actions/<Modulo>/          acciones inyectables (Usuarios/GenerarCodigo, Referidos/RegistrarReferido, ...)
│  ├─ Console/Commands/          CampanaInstalar, CampanaCrearAdmin, CampanaVerificar, ImportarSqliteLegado (opcional, F17)
│  ├─ Enums/                     Rol, EstadoReferido
│  ├─ Events/ y Listeners/       ClaveCambiada y eventos de dominio; AuditarAcceso (suscriptor) y listeners de auditoría
│  ├─ Http/
│  │  ├─ Controllers/
│  │  │  ├─ Auth/                SesionController (create/store/destroy), CambioClaveController
│  │  │  ├─ InicioController (`/`: redirige a la primera entrada del menú), CuentaController
│  │  │  ├─ ReferidoController, VerificarCedulaController, DuplicadoController
│  │  │  ├─ InformeController, ExportacionController
│  │  │  ├─ ImportacionController (plantilla, analizar, guardar)
│  │  │  ├─ UsuarioController, CargaMasivaUsuarioController, FichaController, FotoLiderController
│  │  │  ├─ ListaController (página de catálogos), PuestoController, BarrioController, ResponsabilidadController,
│  │  │  │  CandidatoController, AuditoriaController
│  │  │  ├─ TestigoController, CoberturaController, AccesoTestigoController
│  │  │  ├─ MisMesasController, ReporteMesaController
│  │  │  └─ DiaEController (tablero, detalle, foto, exportar)
│  │  ├─ Middleware/             CabecerasSeguridad, LimiteSesion, CambioClavePendiente,
│  │  │                          HandleInertiaRequests (props compartidas)
│  │  ├─ Requests/               Auth/LoginRequest, Auth/PasswordUpdateRequest, ReferidoRequest,
│  │  │                          UsuarioStoreRequest, UsuarioUpdateRequest, FichaRequest,
│  │  │                          TestigoRequest, ReporteMesaRequest, ImportacionRequest, ...
│  │  └─ Resources/              API Resources, solo para los endpoints JSON que queden
│  ├─ Concerns/                  Reglas reutilizables por los FormRequest (persona: cédula, teléfono, nombre; clave)
│  ├─ Models/                    Usuario, Referido, Puesto, Barrio, Responsabilidad, Municipio, Testigo, Candidato,
│  │                             ReporteMesa, ReporteVoto, Auditoria
│  ├─ Observers/                 ReferidoObserver, TestigoObserver, ... (auditoría de altas, cambios y bajas)
│  ├─ Policies/                  ReferidoPolicy, UsuarioPolicy, TestigoPolicy, ReporteMesaPolicy
│  ├─ Providers/                 AppServiceProvider (Gates, limitadores, Inertia::handleExceptionsUsing, Password::defaults)
│  ├─ Rules/                     Mesas (única regla propia; el resto son reglas estándar de Laravel)
│  └─ Support/                   Normalizador (cédula, teléfono, encabezados), MesasParser, FechaLocal, MenuPrincipal
├─ config/campana.php            (ver §6)
├─ database/
│  ├─ data/municipios.json       33 departamentos, 1.105 municipios
│  ├─ factories/  migrations/  seeders/ (MunicipioSeeder, ResponsabilidadSeeder, DemoSeeder)
├─ lang/es/ y lang/es.json       textos de la aplicación en español
├─ resources/js/
│  ├─ app.tsx  types/  lib/ (formato.ts, navegacion.ts, avisos.ts, textos.ts, fotos.ts, cola-offline.ts, …)  test/setup.ts
│  ├─ layouts/                   AppLayout (barra + nav por rol), AccesoLayout (login)
│  ├─ components/                ui/ (shadcn), Campo, SelectorLugar, EstadoCedula, Chip, Kpi,
│  │                             Paginacion, TablaInforme, Barrita, GraficaDias, Modal (Dialog/Drawer),
│  │                             MostrarClave, Confirmar, FilaReferido, FilaUsuario, ...
│  └─ pages/                     auth/, error.tsx, Registrar/, Registros/, Duplicados/, Informes/,
│                                Usuarios/, Listas/, Testigos/, DiaE/, Auditoria/, Cuenta/, Mesas/,
│                                Mapa/, Consultas/, MisBarrios/
├─ routes/ web.php  console.php
├─ public/ robots.txt  icono.svg  geo/ (mapas)  (manifest y sw generados por vite-plugin-pwa)   ← web directory en Forge
├─ tests/ Feature/<Modulo>/ (por requisito)  Unit/ (normalizadores, parser de mesas, lector CSV)  ArquitecturaTest
├─ doc/                          especificación y plan (este directorio)
├─ legacy/referenciados-app/     copia local del sistema anterior (fuera de git; consulta opcional)
├─ CLAUDE.md
└─ composer.json  package.json  vite.config.ts  .env.example ...
```

Exclusiones obligatorias de `legacy/` (para que las herramientas no lo procesen):
- Tailwind 4 (`resources/css/app.css`): `@source not "../../legacy";`
- Oxlint y Oxfmt (`npm run lint` = `vp check`): `'legacy/**'` en `lint.ignorePatterns` y `fmt.ignorePatterns` de `vite.config.ts`.
- PHPStan analiza solo `app/`, `config/`, `database/`, `routes/`, `tests/` (no requiere cambio). Pint no encuentra PHP en `legacy/`.
- Git: el sistema anterior **no** se versiona (`.gitignore` ignora `legacy/referenciados-app/` y `legacy/*.zip`).

## 5. Acciones y servicios

| Clase | Requisitos | Responsabilidad |
|---|---|---|
| `Auditoria::registrar()` (la llaman los *listeners* y *observers*, no los controladores) | RN-11, RF-AUD-01/02 | Inserta el evento de auditoría; corta el detalle a 2000 caracteres. |
| `Actions/Usuarios/GenerarCodigo` | RF-USU-01 | Siguiente código por rol (`C-001`, `L-001`, `T-001`), dentro de una transacción. |
| `Actions/Usuarios/GenerarClaveTemporal` | RF-AUT-04, RF-USU-06 | Genera la clave temporal `xxxxx-xxxxx`. |
| Scopes de alcance | RN-02/03/04 | `Referido::visiblePara`, `Usuario::visiblePara`, `Testigo::visiblePara`, `Usuario::enAlcanceDe`. |
| `Actions/Referidos/*` (`RegistrarReferido`, `ActualizarReferido`, `DescartarReferido`, ...) | RF-REF-* | Reglas de municipio/puesto, duplicados y demás reglas del registro. |
| `Actions/Referidos/RevisarCedula` | RF-REF-03/04, RN-15 | Estado de una cédula (`nuevo`, `duplicado`, `propio`) sin revelar con quién. |
| `Actions/Duplicados/ResolverCruce` y consulta de cruces | RF-DUP-01/02 | Agrupa cédulas con más de un activo y resuelve un cruce. |
| Consulta de filtros de referidos | RF-REF-04, RF-INF-* | Construye la consulta a partir de la *query string* (listado, informes, exportaciones). |
| `Informes` (consulta) | RF-INF-01…05 | Definición de cada informe (título, columnas, permiso, consulta) y `resumen()`. |
| `ExcelWriter` | RF-INF-05 | `libro([hojas])` → *stream* de descarga con el formato de RF-INF-05. |
| `LectorHoja` | RF-IMP-02 | `.xlsx` / `.csv` → filas de texto, con errores claros. |
| `Actions/Importacion/*` | RF-IMP-01…06 | Plantilla, mapeo de encabezados, análisis y guardado. |
| `Support/LineasCargaMasiva` y `Actions/Usuarios/CargarUsuariosMasivo` | RF-USU-04 | Lectura de líneas (separador por línea, comillas, encabezado); alta de todo el lote o de nada. |
| `Support/MesasParser` | RF-TES-02 | `"1, 2, 5-7"` ↔ `[1,2,5,6,7]`. |
| `Cobertura` (consulta) | RF-TES-08 | Cobertura por puesto. |
| `DiaE` (consulta) y `Actions/DiaE/GuardarReporteE14` | RF-DIA-* | Mesas permitidas, alertas, carga de reportes, principal, consolidado, avance. |
| Guardado de fotos | RF-FIC-04, RF-DIA-04 | `FormRequest` con `File::image()` + `store()` + entrega por controlador tras la Policy (ADR-06). |

## 6. Configuración (`config/campana.php` ↔ `.env`)

El nombre de la campaña y la duración de la sesión usan las variables nativas de Laravel; el resto son variables propias de la campaña.

| `.env` | Clave | Defecto | Uso |
|---|---|---|---|
| `APP_NAME` | `app.name` | `ELECTUM DATA` | Nombre visible de la aplicación: título de la página, del manifest y de los Excel. |
| `MUNICIPIO_PREDETERMINADO` | `campana.municipio_predeterminado` | `Meta/San Martín` | Preselección, puestos, importación. Validado al arrancar. |
| `AUTORIZACION_DATOS` | `campana.autorizacion_datos` | `true` | RN-12. Activa salvo `0`, `false`, `no` u `off` (sin distinguir mayúsculas); vacía o con otro valor, queda activa. |
| `REGISTRADURIA_URL` | `campana.registraduria_url` | `https://wsp.registraduria.gov.co/censo/consultar/` | RF-REF-10. |
| `SESSION_LIFETIME` | `session.lifetime` | `480` | Minutos de inactividad antes de cerrar la sesión (8 horas). |
| `SESION_DIAS_MAXIMO` | `campana.sesion_dias_maximo` | `3` | Límite absoluto de la sesión desde el ingreso, aunque haya actividad (`LimiteSesion`). La vida de la cookie y la inactividad las fija `SESSION_LIFETIME`. |
| `RESPALDO_CADA_HORAS` | `campana.respaldo_cada_horas` | `24` | Frecuencia del scheduler de respaldos. |
| `RESPALDOS_CONSERVAR` | `campana.respaldos_conservar` | `30` | Retención (`backup.cleanup`). |
| `ADMIN_CLAVE_INICIAL` | `campana.admin_clave_inicial` | vacío | `campana:instalar`. |
| `ZONA_HORARIA_LOCAL` | `campana.zona_horaria` | `America/Bogota` | Zona de presentación y de agrupación por día. |

Las variables se leen con `env()` solo dentro de `config/`, con valores por defecto. `config/campana.php` interpreta dos casos: `AUTORIZACION_DATOS` (arriba) y los enteros (`SESION_DIAS_MAXIMO`, `RESPALDO_CADA_HORAS`, `RESPALDOS_CONSERVAR`), que toman su valor por defecto si están vacíos, no son un entero o son menores que 1 (`filter_var` con `FILTER_VALIDATE_INT`). La salud del servidor es la ruta estándar `/up`.

Conexión a PostgreSQL (`config/database.php`, `server_options`, sin consultas extra): `jit = off` (compilar una consulta de informe cuesta cientos de milisegundos y no se recupera) y `work_mem` = `DB_WORK_MEM` (por defecto `8MB`: contar las personas de 100.000 registros cabe en memoria). Con 100.000 registros cada pestaña de Informes responde en menos de 300 ms y la exportación completa se escribe en streaming (unos 9 s y 13 MB).

Variables de plataforma: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `APP_TIMEZONE=UTC`, `APP_LOCALE=es`, `DB_CONNECTION=pgsql`, `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=strict`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis` (o `sync`), `HASH_DRIVER=argon2id`, `FILESYSTEM_DISK=local`, `AWS_*` (Spaces para respaldos), `BACKUP_*`.

## 7. Props compartidas de Inertia (`HandleInertiaRequests::share`)

```ts
type Compartido = {
  app: { nombre: string; registraduria_url: string; autorizacion_datos: boolean };   // nombre = config('app.name'); registraduria_url = campana.registraduria_url; autorizacion_datos = campana.autorizacion_datos
  auth: {
    user: { id: number; codigo: string; nombre: string; usuario: string;
            rol: 'admin'|'coordinador'|'lider'|'testigo'; rol_etiqueta: string; cambiar_clave: boolean;
            coordinador: { codigo: string; nombre: string } | null } | null;
    can: Record<'registrar'|'supervisar'|'administrar'|'reportar-e14'|'encuestar', boolean>;   // una por Gate (doc 05 §1)
  };
  menu: Array<{ id: string; titulo: string; href: string }>;   // calculado en servidor por rol y por las pantallas que existen (`App\Support\MenuPrincipal`)
  flash: {
    toast?: { tipo: 'exito'|'aviso'|'error'; mensaje: string };   // aviso breve (sonner)
    credenciales?: { titulo: string; usuario: string; clave: string };   // se muestra una vez
    creados?: Array<{ codigo: string; nombre: string; rol: string; usuario: string; clave_temporal: string }>;
  };
};
```

- `auth.user` no incluye la contraseña, la cédula ni el teléfono. `auth.can` permite mostrar u ocultar acciones en la interfaz; **la autorización real siempre se verifica en el servidor** (Gates y Policies).
- El flash `toast` lo muestran los avisos (`sonner`) de forma uniforme: "Contraseña actualizada", "Su sesión terminó. Ingrese de nuevo.", "La página venció. Intente de nuevo.". Las acciones lo envían con `Inertia::flash('toast', [...])`; llega en `page.flash.toast` (no en `props`) y lo muestra `resources/js/lib/avisos.ts` (`router.on('flash')`). Un `->with('toast', …)` de sesión no llega al cliente: no se comparte en `HandleInertiaRequests`.
- `menu` sigue el orden y los rótulos de RF-SIS-07; una entrada aparece cuando su ruta existe y el Gate del usuario la concede; para el invitado es `[]`.

Los catálogos (`puestos`, `barrios`, `responsabilidades`, `municipios`, `lideres`, `coordinadores`, `candidatos`) se envían como props de las páginas que los usan (Registrar, Registros, Informes, Testigos, Listas, Usuarios) — nunca al testigo, salvo los candidatos activos en Mis mesas. La lista completa de municipios (≈ 30 KB) se envía como prop *deferred* o se cachea en el cliente para no repetirla en cada visita.

## 8. Manejo de errores y respuestas

Se usa el manejo estándar de Laravel e Inertia. No existen formatos de error propios, ni una clase que arme las respuestas de error, ni excepciones de negocio con texto y código de estado.

| Caso | Respuesta |
|---|---|
| Datos no válidos (incluidas las reglas de negocio que rechazan una operación, como una cédula repetida) | `ValidationException`: en Inertia, `errors.<campo>` del formulario; en JSON, 422 `{ message, errors }`. |
| El rol no permite la acción (Gate o Policy) | 403: página de error Inertia (`error`); en JSON, 403 `{ message }`. |
| Recurso inexistente o fuera del alcance del usuario | 404 (`ModelNotFoundException` o `denyAsNotFound()`): página `error`; en JSON, 404 `{ message }`. |
| Sesión vencida o usuario desactivado (`AuthenticationException`) | Redirect al ingreso; en una **visita Inertia**, con el aviso "Su sesión terminó. Ingrese de nuevo." y `clearHistory`; en una visita normal, sin aviso; en JSON, 401 `{ message }`. |
| Token CSRF vencido (419) | Redirect a la página anterior (de la sesión, solo si es de esta aplicación; si no, `inicio`) con el aviso "La página venció. Intente de nuevo." (flash `toast`); en JSON, 419. |
| Demasiadas solicitudes (`throttle:`) | 429 estándar con `Retry-After`: página `error`; en JSON, `{ message }`. **El ingreso es la excepción:** tanto el límite por cuenta (`LoginRequest`) como el de IP (`throttle:login-ip`) vuelven al formulario con un error bajo el campo `usuario` (ADR-10). |
| Contraseña temporal pendiente (`clave.cambiada`) | Redirect a `clave.edit`; en JSON, 403 `{ message }`. |
| Error inesperado (500) o mantenimiento (503) | Página `error` sin detalles internos (en producción); el detalle queda en el log. Con `APP_DEBUG=true` se ve la página de depuración de Laravel. |
| Cualquier otro 4xx (405 método no permitido, 413 envío demasiado grande…) o 5xx | Página `error` con el texto del estado si existe en `lang/es/errores.php` (413) o el genérico de su familia (`4xx`, `5xx`); en JSON, `{ message }`. |

- **Una sola página de error:** `resources/js/pages/error.tsx` recibe `status` y muestra un título y una descripción en español (`lang/es/errores.php`, elegidos por `App\Support\TextosError`: los del estado o, si no tiene, los genéricos `4xx`/`5xx`) con un enlace "Volver al inicio". Se registra con `Inertia::handleExceptionsUsing` en `AppServiceProvider::boot()`: todo 4xx siempre (salvo el 419, que redirige); todo 5xx solo cuando `APP_DEBUG=false`. Así nunca sale la página de Symfony (en inglés y con un `<style>` sin nonce que la CSP bloquea). Las peticiones que no son Inertia (JSON, descargas) reciben la respuesta estándar de Laravel.
- **`bootstrap/app.php` → `withExceptions`:** solo un `render` para `AuthenticationException`: invalida la sesión (si la cuenta se reactiva, ese dispositivo no vuelve a entrar), pone el aviso en una visita Inertia, llama `Inertia::clearHistory()` y redirige a `login` sin URL pretendida: tras ingresar se va siempre a `inicio` (en un celular compartido, la siguiente persona no cae en la página de la anterior).
- **El 419 va en el mismo callback de `Inertia::handleExceptionsUsing`** (redirect 303 con el aviso a la página anterior guardada en la sesión si es de esta aplicación, si no a `inicio`; nunca a un `Referer` ajeno): el manejador de excepciones de Laravel guarda un solo callback `respond` (`Handler::respondUsing`) y `handleExceptionsUsing` lo ocupa; un `$exceptions->respond()` aparte quedaría anulado. La página `error` conserva las cabeceras de la excepción (`Retry-After` del 429); si no se puede armar (p. ej. base de datos caída), queda la respuesta estándar de Laravel con las vistas de `resources/views/errors/` (`4xx`, `5xx` y el *layout* `minimal`, en español y con nonce).
- Los avisos de sesión terminada y página vencida llegan en el *flash* de Inertia (`Inertia::flash('toast', ['tipo' => 'aviso', 'mensaje' => …])`, en la página: `flash.toast`).
- Los textos de los errores estándar salen de `lang/es/http-statuses.php`, `lang/es/auth.php` y `lang/es/validation.php`; los de la página `error` y los avisos, de `lang/es/errores.php`.
- Cabeceras de seguridad y CSP se registran con `prepend` en el middleware global, para cubrir también los 413/503/400 que salen de middleware global. Las respuestas de error llevan `Cache-Control: no-store`.
- El disco `local` tiene `'serve' => false`: no hay URLs firmadas públicas para archivos privados (CLAUDE.md §7).
- Laravel 13 acepta sin token las peticiones con `Sec-Fetch-Site: same-origin`; las de otro origen sin token terminan en 419.
- `inertia.store_previous_url = true`: con `Referrer-Policy: no-referrer`, `back()` depende de la URL previa guardada en sesión.
- **Historial cifrado (botón Atrás tras salir):** `inertia.history.encrypt = true` cifra las props que Inertia guarda en `history.state`. `SesionController@destroy` y toda sesión terminada (`AuthenticationException` en visita Inertia) llaman `Inertia::clearHistory()`, así la página de ingreso rota la llave y el navegador ya no puede mostrar páginas de la sesión anterior. El cifrado usa `window.crypto.subtle`, que solo existe en **contexto seguro** (HTTPS, `localhost` o `127.0.0.1`): en desarrollo, abrir la app desde otro equipo o celular por la IP de la LAN con `http://` **no funciona** (Inertia falla con "Unable to encrypt history"; usar un túnel HTTPS o `localhost`). En producción HTTPS es obligatorio (CLAUDE.md §7).
