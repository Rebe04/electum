# 03 · Arquitectura y stack

## 1. Stack elegido

| Capa | Elección | Versión objetivo |
|---|---|---|
| Lenguaje servidor | PHP | 8.4 |
| Framework | Laravel | 13.x (13.35 instalado) |
| Puente SPA | Inertia.js (servidor `inertiajs/inertia-laravel`, cliente `@inertiajs/react`) | 3.x |
| UI | React + TypeScript | React 19, TS 5 |
| Estilos | Tailwind CSS (configuración CSS-first con `@theme`) | 4.x |
| Componentes | shadcn/ui (Radix) del React starter kit + `sonner` (avisos) + `vaul` (bottom sheet) | — |
| Iconos | `lucide-react` | — |
| Rutas tipadas en el cliente | Wayfinder (incluido en el starter kit) | — |
| Base de datos | PostgreSQL | 16 o 17 |
| Caché, rate limiting, colas | Redis (phpredis) | 7 |
| Sesiones | Driver `database` | — |
| Excel | `openspout/openspout` | 5.x |
| Respaldos | `spatie/laravel-backup` + disco S3 (DigitalOcean Spaces) | 10.x |
| CSP / cabeceras | `spatie/laravel-csp` (nonce) + middleware `CabecerasSeguridad` | — |
| PWA | `vite-plugin-pwa` (Workbox) + `idb` (IndexedDB) | — |
| Pruebas | Pest (+ plugin Laravel), Vitest + Testing Library, Playwright (E2E móvil) | Pest 5 |
| Calidad | Pint, Larastan (nivel 7), ESLint, Prettier, `tsc --noEmit` | — |
| Servidor | DigitalOcean Droplet Ubuntu 24.04 LTS, aprovisionado por **Laravel Forge** (Nginx + PHP-FPM + PostgreSQL + Redis + Let's Encrypt) | — |
| Almacenamiento de objetos | DigitalOcean Spaces (respaldos; opcional para fotos) | — |

## 2. Decisiones de arquitectura (ADR)

### ADR-01 · Inertia + React en lugar de API REST + SPA separada
- **Contexto**: el legado es una SPA que consume `/api/*` con cookie de sesión. El equipo domina Laravel + Inertia + React.
- **Decisión**: monolito Laravel con Inertia. Las páginas reciben sus datos como *props* desde el controlador; las mutaciones usan `useForm`/`router` y responden con *redirect back* + *flash*.
- **Excepciones JSON** (rutas `web`, misma sesión y CSRF, respuesta `application/json`): verificación de cédula en vivo, vista previa/guardado de importación, ficha del líder (modal), envío de reportes E-14 (necesario para la cola offline e idempotencia), detalle de mesa del testigo, detalle de reporte en el tablero. Se consumen con `axios` (XSRF automático).
- **Consecuencias**: un solo despliegue, autenticación por sesión sin tokens, sin CORS, tipado de *props* compartido.

### ADR-02 · PostgreSQL en lugar de MySQL
- El legado depende de **índices únicos parciales**: `(lider_id, cedula) WHERE estado = 'activo'` y cédula única de ficha `WHERE cedula IS NOT NULL`. PostgreSQL los soporta nativamente; MySQL exigiría columnas generadas y trucos con `NULL`.
- Unicidad **insensible a mayúsculas** de `codigo`/`usuario` (legado `COLLATE NOCASE`): índice por expresión `lower(usuario)`.
- Unicidad `listas(tipo, COALESCE(municipio_id,0), nombre)`: índice por expresión.
- `AT TIME ZONE 'America/Bogota'` para agrupar por día local, `STRING_AGG` (= `GROUP_CONCAT`), `COUNT(DISTINCT)`, `FILTER (WHERE …)` para informes.
- Forge instala y gestiona PostgreSQL en el mismo Droplet.

### ADR-03 · Una instalación por campaña (sin multi-tenencia)
- Se respeta RN-01: cada campaña = un *site* en Forge con su propia base de datos. Recomendación: **un Droplet por campaña** para aislar datos y la carga del Día E. Forge permite repetir la configuración de servidor/site.

### ADR-04 · Nombres de dominio en español
- Tablas y columnas iguales al legado (`usuarios`, `referidos`, `listas`, `creado_en`…). Facilita la migración de datos (doc 10), la comparación con el legado y la comunicación con el cliente.
- Excepciones: la columna de contraseña se llama `password` (convención de `Authenticatable`) y la tabla de sesiones es la estándar `sessions`.

### ADR-05 · Lógica en servicios, alcance en scopes y policies
- `app/Services/*` contienen las reglas portadas 1:1 del legado (duplicados, informes, importación, cobertura, día E, Excel).
- Alcance en *query scopes* (`visiblePara(Usuario $u)`) reutilizados por listados, informes y exportaciones; *Policies* para acciones sobre una instancia. Fuera de alcance ⇒ `throw new ErrorNegocio('Registro no encontrado.', 404)` (según el recurso: "Testigo no encontrado.", "Ficha no encontrada.", "Reporte no encontrado.").

### ADR-06 · Fotos por `multipart` con reducción en el cliente (MEJORA-03)
- El cliente sigue reduciendo la imagen con `<canvas>` (720 px ficha; 1800 px E-14) pero envía un `Blob` JPEG por `FormData` en lugar de base64. El servidor valida tamaño, `mimes:jpg,jpeg,png,webp` y *magic bytes* (`finfo`), guarda en el disco privado `local` (`storage/app/private/{lideres|e14}/{32hex}.{ext}`) y entrega por controlador (`Storage::response` con `Cache-Control: private, no-store`).
- La cola offline guarda el `Blob` en IndexedDB (IndexedDB admite `Blob`).

### ADR-07 · Excel con OpenSpout
- Escritura en *streaming* (baja memoria) con estilos, anchos, título y encabezado coloreado. Panel congelado y autofiltro: OpenSpout 5 expone vistas de hoja (filas congeladas) y autofiltro; **verificar en la Fase 8** con una prueba que abra el archivo generado. Si alguna capacidad faltara, usar PhpSpreadsheet solo para esa hoja (los informes son pequeños).
- Lectura de .xlsx y .csv con OpenSpout + lógica propia de detección de separador/codificación para CSV (paridad con `hoja-leer.js`).

### ADR-08 · Sesiones con límite absoluto
- `SESSION_DRIVER=database`, `session.lifetime = SESION_HORAS_INACTIVIDAD × 60` (inactividad; lo calcula `config/session.php`, no se define `SESSION_LIFETIME`), `SESSION_SAME_SITE=strict`, `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`.
- Middleware `LimiteSesion`: guarda `login_en` en la sesión al autenticar; si pasan `SESION_DIAS_MAXIMO` días ⇒ cierra sesión (401/redirect con "Su sesión terminó. Ingrese de nuevo.").
- Middleware `UsuarioActivo`: si el usuario quedó inactivo ⇒ cierra sesión. Desactivar/retirar también borra filas de `sessions` por `user_id` (efecto inmediato).
- Inactividad: la aplica el *handler* de sesión de Laravel (`last_activity` + `session.lifetime`); limpieza horaria con `Sesiones::limpiarVencidas` en el *scheduler*. La lotería de Laravel está desactivada (`session.lottery = [0, 100]`): borraba la fila vencida a mitad de la petición y se perdía el aviso "Su sesión terminó. Ingrese de nuevo.".
- "Cerrar sesiones" y "cambiar clave" usan `DB::table('sessions')->where('user_id', …)->where('id', '<>', session()->getId())->delete()`.

### ADR-09 · Contraseñas Argon2id
- `HASH_DRIVER=argon2id`. Para migración de datos desde el legado (scrypt), ver doc 10.

### ADR-10 · Rate limiting en Redis (MEJORA-04)
- `RateLimiter::for('login-ip', 30 por 15 min por IP)`, `RateLimiter::for('verificar-cedula', 120 por minuto por usuario)`. El bloqueo de cuenta (5 intentos/15 min) sigue en columnas de `usuarios` (persistente, auditable).
- `TrustProxies` configurado para Nginx local (Forge) ⇒ IP real.

### ADR-11 · PWA y offline (MEJORA-02)
- `vite-plugin-pwa` genera el *service worker*: *precache* del *shell* (JS/CSS/íconos) y estrategia *network-first* para la página `/mesas`. Así el testigo puede abrir la app sin señal (antes era obligatorio tenerla abierta).
- Los datos de "Mis mesas" se guardan en IndexedDB además de memoria (para mostrar la última información descargada).

### ADR-12 · Zona horaria
- `APP_TIMEZONE=UTC`; columnas `timestampTz`. Configuración `campana.zona_horaria = America/Bogota` para presentación (`$fecha->setTimezone(...)->format('Y-m-d H:i:s')`) y SQL (`AT TIME ZONE`).

## 3. Diagrama de componentes

```
┌──────────────────────── Navegador (móvil primero) ────────────────────────┐
│ React 19 + Inertia 3 · Tailwind 4 · shadcn/ui · sonner · vaul             │
│ Service worker (Workbox) · IndexedDB (cola E-14, última info de mesas)    │
└──────────────┬───────────────────────────────────────────────┬────────────┘
       Inertia (HTML/JSON props)                       axios JSON / FormData
               ▼                                               ▼
┌──────────────────────────── Nginx (Forge, TLS) ───────────────────────────┐
└──────────────────────────────────┬────────────────────────────────────────┘
                                   ▼
┌───────────────────────────── Laravel (PHP-FPM) ───────────────────────────┐
│ Middleware: CabecerasSeguridad · CSP nonce · auth · LimiteSesion ·        │
│   UsuarioActivo · CambioClavePendiente · rol:{...} · RestringirTestigo    │
│ Controllers (delgados) → FormRequests → Services → Models (scopes)        │
│ Services: Duplicados · Informes · Importacion · LectorHoja · ExcelWriter  │
│           Cobertura · DiaE · Fotos · Codigos · ClaveTemporal · Auditoria  │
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
│  ├─ Console/Commands/          CampanaInstalar, CampanaCrearAdmin, ImportarSqliteLegado
│  ├─ Enums/                     Rol, EstadoReferido, TipoLista
│  ├─ Http/
│  │  ├─ Controllers/
│  │  │  ├─ Auth/                SesionController (login/logout), CambioClaveController
│  │  │  ├─ CuentaController
│  │  │  ├─ ReferidoController, VerificarCedulaController, DuplicadoController
│  │  │  ├─ InformeController, ExportacionController
│  │  │  ├─ ImportacionController (plantilla, analizar, guardar)
│  │  │  ├─ UsuarioController, CargaMasivaUsuarioController, FichaController, FotoLiderController
│  │  │  ├─ ListaController, CandidatoController, AuditoriaController
│  │  │  ├─ TestigoController, CoberturaController, AccesoTestigoController
│  │  │  ├─ MisMesasController, ReporteMesaController
│  │  │  └─ DiaEController (tablero, detalle, foto, exportar)
│  │  ├─ Middleware/             CabecerasSeguridad, LimiteSesion, UsuarioActivo,
│  │  │                          CambioClavePendiente, VerificarRol, RestringirTestigo,
│  │  │                          HandleInertiaRequests (props compartidas)
│  │  ├─ Requests/               LoginRequest, CambioClaveRequest, ReferidoRequest,
│  │  │                          UsuarioStoreRequest, UsuarioUpdateRequest, FichaRequest,
│  │  │                          ListaStoreRequest, ListaUpdateRequest, TestigoRequest,
│  │  │                          ReporteMesaRequest, ImportacionRequest, ...
│  │  └─ Resources/              ReferidoResource, UsuarioResource, TestigoResource, ...
│  ├─ Models/                    Usuario, Referido, Lista, Municipio, Testigo, Candidato,
│  │                             ReporteMesa, ReporteVoto, Auditoria
│  ├─ Policies/                  ReferidoPolicy, UsuarioPolicy, TestigoPolicy, ReporteMesaPolicy
│  ├─ Rules/                     Cedula, Telefono, TextoNormalizado, CodigoUsuario, ClaveSegura
│  ├─ Services/                  (ver §5)
│  └─ Support/                   Normalizador (texto, cédula, teléfono, norm() de importación),
│                                MesasParser, FechaLocal, Lugar (validación municipio/puesto)
├─ config/campana.php            (ver §6)
├─ database/
│  ├─ data/municipios.json       copiado del legado (33 dptos, 1.105 municipios)
│  ├─ factories/  migrations/  seeders/ (MunicipioSeeder, ResponsabilidadSeeder, DemoSeeder)
├─ resources/js/
│  ├─ app.tsx  types/  lib/ (http.ts, fotos.ts, cola-offline.ts, formato.ts)
│  ├─ layouts/                   AppLayout (barra + nav por rol), AccesoLayout (login)
│  ├─ components/                ui/ (shadcn), Campo, SelectorLugar, EstadoCedula, Chip, Kpi,
│  │                             Paginacion, TablaInforme, Barrita, GraficaDias, Modal (Dialog/Drawer),
│  │                             MostrarClave, Confirmar, FilaReferido, FilaUsuario, ...
│  └─ pages/                     Auth/, Registrar/, Registros/, Duplicados/, Informes/,
│                                Usuarios/, Listas/, Testigos/, DiaE/, Auditoria/, Cuenta/, Mesas/
├─ routes/ web.php  console.php
├─ public/ robots.txt  icono.svg  (manifest y sw generados por vite-plugin-pwa)   ← web directory en Forge
├─ tests/ Feature/ (paridad por módulo)  Unit/ (normalizadores, parser de mesas, lector CSV)
├─ doc/                          especificación y plan (este directorio)
├─ legacy/referenciados-app/     sistema Node de referencia (solo lectura)
├─ CLAUDE.md
└─ composer.json  package.json  vite.config.ts  .env.example ...
```

Exclusiones obligatorias de `legacy/` (para que las herramientas no lo procesen):
- Tailwind 4 (`resources/css/app.css`): `@source not "../../legacy";`
- ESLint (`eslint.config.js`): agregar `'legacy/**'` a `ignores`.
- Prettier: `legacy/` en `.prettierignore`.
- PHPStan analiza solo `app/`, `config/`, `database/`, `routes/`, `tests/` (no requiere cambio). Pint no encuentra PHP en `legacy/`.
- Git: versionar el código del legado, pero ignorar `legacy/referenciados-app/datos/`, `legacy/*.zip` y `legacy/**/node_modules`.

## 5. Servicios (port 1:1 del legado)

| Servicio | Origen legado | Responsabilidad |
|---|---|---|
| `Auditoria::registrar()` | `db.js:103` | Inserta evento, corta detalle a 2000. |
| `ClaveTemporal` | `auth.js:35` | Genera `xxxxx-xxxxx`. |
| `Codigos` | `usuarios.js:15` | `siguiente(Rol, extra[])`, `validar()`. |
| Scopes de alcance | `alcance.js` | `Referido::visiblePara`, `Usuario::visiblePara`, `Testigo::visiblePara`, `Usuario::enAlcanceDe`. |
| `Lugar` | `lugar.js` | Validar municipio/puesto/texto; *accessors* `puesto_nombre`, `municipio_nombre`. |
| `Duplicados` | `referidos.js:35-49, 289` | `revisarCedula`, `controlar`, `grupos`, `resolver`. |
| `FiltrosReferidos` | `referidos.js:72` | Construye la consulta a partir de la query (listado, informes, export). |
| `Informes` | `informes.js` | Definiciones (título, columnas, permiso, consulta) + `resumen()`. |
| `ExcelWriter` | `xlsx.js` | `libro([hojas])` → *stream* de descarga con el formato RF-INF-05. |
| `LectorHoja` | `hoja-leer.js` | `.xlsx` / `.csv` → filas de texto, errores literales. |
| `Importacion` | `importar.js` | Plantilla, mapeo de encabezados, análisis, guardado. |
| `CargaMasivaUsuarios` | `usuarios.js:135` | Parseo de líneas, todo o nada. |
| `MesasParser` | `testigos.js:17` | `"1, 2, 5-7"` ↔ `[1,2,5,6,7]`. |
| `Cobertura` | `testigos.js:119` | Cobertura por puesto. |
| `DiaE` | `diae.js` | Mesas permitidas, alertas, carga de reportes, principal, consolidado, avance. |
| `Fotos` | `archivos.js` | Guardar/validar/entregar/borrar. |

## 6. Configuración (`config/campana.php` ↔ `.env`)

Se conservan los nombres de variables del legado para que la operación sea idéntica.

| `.env` | Clave | Defecto | Uso |
|---|---|---|---|
| `APP_NOMBRE` | `campana.nombre` | `Referenciados` | Título, Excel. También `APP_NAME`. |
| `MUNICIPIO_PREDETERMINADO` | `campana.municipio_predeterminado` | `Meta/San Martín` | Preselección, puestos, importación. Validado al arrancar. |
| `AUTORIZACION_DATOS` | `campana.autorizacion_datos` | `true` | RN-12. |
| `REGISTRADURIA_URL` | `campana.registraduria_url` | `https://wsp.registraduria.gov.co/censo/consultar/` | RF-REF-10. |
| `SESION_HORAS_INACTIVIDAD` | `campana.sesion_horas_inactividad` | `8` | → `session.lifetime` (min), derivado en `config/session.php`. |
| `SESION_DIAS_MAXIMO` | `campana.sesion_dias_maximo` | `3` | Límite absoluto y vida de la cookie. |
| `RESPALDO_CADA_HORAS` | `campana.respaldo_cada_horas` | `24` | Frecuencia del scheduler de respaldos. |
| `RESPALDOS_CONSERVAR` | `campana.respaldos_conservar` | `30` | Retención (`backup.cleanup`). |
| `ADMIN_CLAVE_INICIAL` | `campana.admin_clave_inicial` | vacío | `campana:instalar`. |
| `ZONA_HORARIA_LOCAL` | `campana.zona_horaria` | `America/Bogota` | Reemplaza `DESFASE_HORAS`. |

Variables de plataforma: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `APP_TIMEZONE=UTC`, `APP_LOCALE=es`, `DB_CONNECTION=pgsql`, `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=strict`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis` (o `sync`), `HASH_DRIVER=argon2id`, `FILESYSTEM_DISK=local`, `AWS_*` (Spaces para respaldos), `BACKUP_*`.

## 7. Props compartidas de Inertia (`HandleInertiaRequests::share`)

```ts
type Compartido = {
  app: { nombre: string; registraduria_url: string; autorizacion_datos: boolean };
  yo: { id: number; codigo: string; nombre: string; usuario: string; rol: 'admin'|'coordinador'|'lider'|'testigo';
        coordinador: { codigo: string; nombre: string } | null } | null;
  menu: Array<{ id: string; titulo: string; href: string }>;   // calculado en servidor por rol (app.js:233)
  flash: { exito?: string; alerta?: string; error?: string;
           credenciales?: { titulo: string; usuario: string; clave: string };   // se muestra una vez
           creados?: Array<{ codigo: string; nombre: string; rol: string; usuario: string; clave_temporal: string }> };
};
```

Los catálogos (`puestos`, `barrios`, `responsabilidades`, `municipios`, `lideres`, `coordinadores`) se envían como props de las páginas que los usan (Registrar, Registros, Informes, Testigos, Listas, Usuarios) — nunca al testigo. La lista completa de municipios (≈ 30 KB) se envía como prop *deferred* o se cachea en el cliente para no repetirla en cada visita.

## 8. Manejo de errores y respuestas

- **Inertia**: errores de validación como `errors` (mismos textos del legado). Errores de negocio con código (409 `propio`/`duplicado`) se devuelven como error de validación en una clave especial (`errors.duplicado`, `errors.propio`) para que la página abra el modal de confirmación.
- **JSON** (axios): `{ error: string, codigo?: string, errores?: string[] }` con el mismo status que el legado (400/401/403/404/409/413/415/429/500).
- 401 en navegación Inertia ⇒ redirect a `/login` con flash "Su sesión terminó. Ingrese de nuevo.". 403 `cambiar_clave` ⇒ redirect a `/cambiar-clave`.
- `bootstrap/app.php → withExceptions`: el limitador de IP del login (`RateLimiter::for('login-ip')->response()`) lanza `ErrorNegocio` con el texto del legado (no se mapea `ThrottleRequestsException`). Las `HttpException` del framework en JSON reciben textos fijos vía `Respuestas` (413 "La solicitud es demasiado grande."; ruta inexistente 404 "Recurso no encontrado."). No hay mapeo explícito de `PostTooLargeException` ni de `ModelNotFoundException`: los recursos fuera de alcance se lanzan como `ErrorNegocio('… no encontrado.', 404)` (convención siguiente), sin depender de `ModelNotFoundException`.
- **Convención:** todo mensaje de negocio se lanza como `ErrorNegocio($mensaje, $status, $codigo)`; no se usa `abort($status, $mensaje)`. Las `HttpException` del framework (ruta inexistente, 405, 413, `AuthorizationException`) reciben un texto fijo por status. `App\Exceptions\Respuestas` es la única clase que arma respuestas de error.
- Cabeceras de seguridad y CSP se registran con `prepend` en el middleware global, para cubrir también los 413/503/400 que salen de middleware global.
- El disco `local` tiene `'serve' => false`: no hay URLs firmadas públicas para archivos privados (CLAUDE.md §7).
- `TokenMismatchException` ⇒ 403 "Origen no permitido." (paridad `index.js:209`). Laravel 13 acepta sin token las peticiones con `Sec-Fetch-Site: same-origin` (equivale a `mismoOrigen()` del legado).
- `ValidationException` en JSON ⇒ 400 `{error: primer mensaje}` (el legado valida campo a campo y responde 400).
- `inertia.store_previous_url = true`: con `Referrer-Policy: no-referrer`, `back()` depende de la URL previa guardada en sesión.
- **Historial cifrado (botón Atrás tras salir):** `inertia.history.encrypt = true` cifra las props que Inertia guarda en `history.state`; `SesionController@destroy` y `Respuestas::sesionTerminada` (toda sesión terminada: inactividad, `Sesiones::terminar`, falta de `auth`) llaman `Inertia::clearHistory()`, así la página de ingreso rota la llave y el navegador ya no puede mostrar páginas de la sesión anterior. El cifrado usa `window.crypto.subtle`, que solo existe en **contexto seguro** (HTTPS, `localhost` o `127.0.0.1`): en desarrollo, abrir la app desde otro equipo o celular por la IP de la LAN con `http://` **no funciona** (Inertia falla con "Unable to encrypt history"; usar un túnel HTTPS o `localhost`). En producción HTTPS es obligatorio (CLAUDE.md §7).
