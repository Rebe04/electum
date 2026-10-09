# F2 · Autenticación, sesiones y seguridad — Plan de implementación

> **Histórico.** Este plan se ejecutó bajo el principio de paridad literal con el sistema anterior, sustituido el 2026-10-08. Lo que contradice el principio nuevo lo rehace `doc/planes/2026-10-08-f2b-laravel-idiomatico.md`.

> **Para agentes:** SUB-SKILL REQUERIDA: usar superpowers:subagent-driven-development (recomendado) o superpowers:executing-plans para ejecutar este plan tarea por tarea. Los pasos usan casillas (`- [ ]`) para el seguimiento.

**Objetivo:** que una persona pueda ingresar, quedar obligada a cambiar su contraseña temporal, trabajar con una sesión que vence por inactividad (8 h) y por duración máxima (3 días), y salir; con bloqueo de cuenta, límite por IP, cabeceras/CSP estrictas, CSRF por origen, roles *default deny* y los comandos de consola del administrador.

**Arquitectura:** controladores delgados (`SesionController`, `CambioClaveController`) sobre un servicio `Acceso` (port de `server/auth.js`) y un servicio `Sesiones` (cierre de sesiones en la tabla `sessions`). Cuatro middleware propios (`usuario.activo`, `limite.sesion`, `clave.cambiada`, `rol:`) más `CabecerasSeguridad` y la CSP de `spatie/laravel-csp` con nonce. Toda respuesta de error sale de una sola clase, `App\Exceptions\Respuestas`, que decide JSON (axios) vs Inertia vs página, con los textos literales del legado.

**Stack real del repositorio:** Laravel **13.35**, Inertia **3** (`inertiajs/inertia-laravel` 3.5, `@inertiajs/react` 3), React 19, Tailwind 4, Pest 5, PHPStan **nivel 7** (analiza también `tests/`), PostgreSQL. La spec dice "Laravel 12+ / Inertia 2": las diferencias que importan aquí están anotadas en cada tarea (middleware CSRF `PreventRequestForgery` con verificación por `Sec-Fetch-Site`, opción `inertia.store_previous_url`, `createInertiaApp({ nonce })`).

**Spec:** `doc/02-especificacion-funcional.md` §0 (RN-05, RN-16, RN-17) y §1 (RF-AUT-01…09), RNF-04; `doc/03-arquitectura-y-stack.md` ADR-08…10, §7, §8; `doc/05-rutas-controladores-permisos.md` §1, §2.1, §2.2, §6; `doc/06-interfaz-mobile-first.md` §3, §5.1, §5.2, §7; `doc/08-pruebas.md` T-001…T-004, T-105 y §4 (Login, Sesión, *default deny*). Legado: `legacy/referenciados-app/server/auth.js`, `server/index.js:179-225`, `server/routes/usuarios.js:43-80`, `scripts/crear-admin.js`, `public/app.js:170-290`.

**Fuera de esta fase (decidido):**
- **T-104** (coordinador no restablece claves ajenas) necesita `UsuarioController@restablecerClave` ⇒ se prueba en **F5** (ya figura allí). T-105 se cubre aquí por el mecanismo (`UsuarioActivo`); F5 la repite a través de `UsuarioController@update`.
- Menú por rol, `InicioController`, `flash` compartido, avisos (sonner) y `Cuenta/Show` son **F3**. En F2 `/` sigue siendo el `dashboard` del starter kit.
- `sonner` inyecta un `<style>` sin nonce al importarse (`node_modules/sonner/dist/index.mjs:2`), lo que la CSP bloquea. En F2 se quita `<Toaster />` de `app.tsx`; **F3 tarea 5** lo reintroduce con una solución compatible (riesgo ya listado en doc 07). Consecuencia: en F2 el aviso "Contraseña actualizada" queda en la sesión (`flash exito`) pero no se ve hasta F3.

## Restricciones globales

- Textos al usuario **literales** del legado (copiar exactamente, con tildes y punto final):
  - "Usuario o contraseña incorrectos." · "Demasiados intentos. La cuenta quedó bloqueada 15 minutos." · "La cuenta está bloqueada temporalmente por intentos fallidos. Intente más tarde." · "Demasiados intentos desde esta conexión. Espere 15 minutos."
  - "Su sesión terminó. Ingrese de nuevo." (`codigo: sesion`) · "Debe cambiar su contraseña." (`codigo: cambiar_clave`) · "No tiene permiso para esta acción." · "Origen no permitido." · "Recurso no encontrado." · "La solicitud es demasiado grande." · "Ocurrió un error inesperado. Intente de nuevo."
  - "La contraseña actual no es correcta." · "La nueva contraseña debe ser diferente a la actual." · "Las contraseñas nuevas no coinciden." (solo cliente) · "Contraseña actualizada" (sin punto) · "Por seguridad, cree una contraseña personal antes de continuar." · "Mínimo 8 caracteres, con letras y números."
- Acciones de auditoría exactas: `login_fallido`, `cuenta_bloqueada`, `inicio_sesion`, `cierre_sesion`, `cambio_clave`, `admin_inicial_creado`, `admin_restablecido_consola`, `admin_creado_consola`. Siempre vía `Auditoria::registrar($usuario, $accion, $detalle, $ip)`.
- Constantes: 5 intentos ⇒ bloqueo 15 min; 30 intentos / 15 min por IP; `SESION_HORAS_INACTIVIDAD` = 8 (→ `SESSION_LIFETIME` = 480 min); `SESION_DIAS_MAXIMO` = 3; hash **Argon2id**.
- Formato de error JSON: `{ "error": string, "codigo"?: string, "errores"?: string[] }` con `Cache-Control: no-store`.
- **Convención nueva (se documenta en doc 03 §8, tarea 2):** todo error con mensaje para el usuario se lanza como `App\Exceptions\ErrorNegocio($mensaje, $status, $codigo)`; **no** se usa `abort($status, $mensaje)` para mensajes de negocio (las `HttpException` del framework reciben un texto fijo por código de estado).
- Fuera de alcance ⇒ 404; rol no permitido ⇒ 403 "No tiene permiso para esta acción." (RN-05).
- PHP: `declare(strict_types=1);`, tipado completo, Pint, PHPStan nivel 7 (incluye `tests/`; en pruebas **no** usar `$this`: usar las funciones de `Pest\Laravel\*`). TS `strict`.
- Mobile first: inputs ≥ 46 px de alto y 16 px de fuente (`h-12 text-base`), botones ≥ 44 px, sin `style="…"` en el HTML.
- Commits: uno por tarea, mensaje `tipo(F2.n): descripción` en español, terminado en la línea `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Foco de revisión

1. **Formulario de Inertia con error tras navegar sin recargar:** el usuario entra a una página por navegación Inertia (XHR), envía un formulario y el servidor responde con error ⇒ debe volver a **esa** página, no a la última que cargó completa. Con `Referrer-Policy: no-referrer` el navegador no manda `Referer`, y Laravel no guarda la URL previa en visitas XHR ⇒ se activa `inertia.store_previous_url` (tarea 2, prueba "vuelve a la página de la visita Inertia").
2. **Sesión vencida a mitad de uso:** con la app abierta, la siguiente visita o envío Inertia debe llevar al login **con** "Su sesión terminó. Ingrese de nuevo."; una carga completa de página sin sesión va al login **sin** mensaje (paridad con `public/app.js:90`). Pruebas en tareas 2 y 4.
3. **Evasión del límite por IP falsificando `X-Forwarded-For`:** solo se confía en el proxy local `127.0.0.1`; una cabecera `X-Forwarded-For` enviada por un cliente directo se ignora (tarea 8).
4. **Campos de ingreso vacíos, con espacios o en minúsculas:** `" l-002 "` ingresa como `L-002`; vacío ⇒ 401 "Usuario o contraseña incorrectos." y auditoría `login_fallido` con `usuario: ` (tarea 3).
5. **Contraseñas con tildes y ñ:** "Ñandú2026x" es válida como nueva contraseña y permite ingresar después (tarea 7).

---

## Mapa de archivos

| Archivo | Acción | Responsabilidad |
|---|---|---|
| `phpunit.xml` | Modificar | Forzar Argon2id barato en pruebas. |
| `tests/Support/Cliente.php` | Crear | Navegador simulado con su cookie de sesión (port de `cliente()` de `scripts/prueba.js`). |
| `app/Exceptions/Respuestas.php` | Crear | Única fuente de respuestas de error (JSON / Inertia / página). |
| `bootstrap/app.php` | Modificar | Registrar `Respuestas`, alias de middleware, globales, proxies, `redirectUsersTo`. |
| `config/inertia.php` | Modificar | `store_previous_url => true`. |
| `app/Services/Acceso.php` | Crear | `ingresar()` (auth.js:102) y `cambiarClave()` (usuarios.js:69). |
| `app/Services/Sesiones.php` | Crear | `cerrarDe()`, `terminar()`, `limpiarVencidas()`. |
| `app/Http/Requests/Auth/LoginRequest.php`, `CambioClaveRequest.php` | Crear | Lectura normalizada de la entrada (sin reglas: el orden de errores es el del legado). |
| `app/Http/Controllers/Auth/SesionController.php` | Modificar | `create` (prop `mensaje`), `store`, `destroy`. |
| `app/Http/Controllers/Auth/CambioClaveController.php` | Crear | `edit`, `update`. |
| `app/Http/Middleware/UsuarioActivo.php`, `LimiteSesion.php`, `CambioClavePendiente.php`, `VerificarRol.php`, `CabecerasSeguridad.php` | Crear | Middleware de doc 05 §1. |
| `app/Support/PoliticaCsp.php` + `config/csp.php` | Crear | Política CSP (legado `index.js:180` + doc 06 §7). |
| `app/Http/Middleware/HandleInertiaRequests.php` | Modificar | Props compartidas `app` y `yo` (RF-AUT-06). |
| `app/Providers/AppServiceProvider.php` | Modificar | `RateLimiter::for('login-ip')`. |
| `routes/web.php`, `routes/console.php` | Modificar | Grupos de doc 05 §6; limpieza horaria de sesiones. |
| `app/Console/Commands/CampanaInstalar.php`, `CampanaCrearAdmin.php` | Crear | RF-AUT-08, RF-AUT-09. |
| `resources/views/app.blade.php`, `resources/js/app.tsx` | Modificar | Nonce en `<script>`/`<style>` en línea y en Inertia; quitar `Toaster`. |
| `resources/js/layouts/acceso-layout.tsx`, `resources/js/components/aviso-formulario.tsx` | Crear | `AccesoLayout` (doc 06 §3) y caja de error/info. |
| `resources/js/pages/auth/login.tsx`, `auth/cambiar-clave.tsx` | Modificar / Crear | Pantallas doc 06 §5.1–5.2. |
| `resources/js/types/compartido.ts`, `types/global.d.ts`, `types/index.ts`, `types/ui.ts` | Crear / Modificar | Tipos `Yo`, `Rol`, `AppInfo`. |
| `resources/js/layouts/auth-layout.tsx`, `layouts/auth/*` | Eliminar | Layouts del starter reemplazados por `AccesoLayout`. |
| `tests/Feature/Paridad/AccesoTest.php`, `Paridad/CuentasTest.php` | Crear | T-001…T-004, T-105. |
| `tests/Feature/Acceso/*.php`, `tests/Feature/Consola/*.php` | Crear | Pruebas adicionales de doc 08 §4. |
| `doc/03`, `doc/05`, `doc/07` | Modificar | Convención `ErrorNegocio`, versiones reales, T-104 en F5. |

---

## Tarea 0: Rama de trabajo

- [ ] **Paso 1:** desde `main` limpio:

```bash
git switch -c fase-2-autenticacion
```

---

## Tarea 1: Infraestructura de pruebas (cliente con sesión real y Argon2id)

**Archivos:**
- Modificar: `phpunit.xml`
- Crear: `tests/Support/Cliente.php`
- Prueba: `tests/Feature/Acceso/ClienteTest.php`

**Interfaces:**
- Produce: `Tests\Support\Cliente` con `json(string $metodo, string $uri, array $datos = [], array $cabeceras = []): TestResponse`, `inertia(...)` (misma firma), `pagina(string $uri): TestResponse`, `idSesion(): ?string`. La tarea 7 le agrega `ingresar()`.
- Cada `Cliente` usa el driver de sesión `database`: borrar filas de `sessions` (cerrar sesiones) tiene efecto real, igual que en producción. Varios `Cliente` en una prueba = varios dispositivos.

- [ ] **Paso 1: Escribir la prueba que falla** — `tests/Feature/Acceso/ClienteTest.php`

```php
<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\Support\Cliente;

beforeEach(function () {
    Route::middleware('web')->get('/_prueba/contar', function () {
        $n = (int) session('n', 0) + 1;
        session(['n' => $n]);

        return response((string) $n);
    });
});

it('cada cliente conserva su propia sesión en la base de datos', function () {
    $a = new Cliente;
    $b = new Cliente;

    expect($a->pagina('/_prueba/contar')->getContent())->toBe('1')
        ->and($a->pagina('/_prueba/contar')->getContent())->toBe('2')
        ->and($b->pagina('/_prueba/contar')->getContent())->toBe('1')
        ->and($a->idSesion())->not->toBe($b->idSesion())
        ->and(DB::table('sessions')->count())->toBe(2);
});

it('cifra las contraseñas con Argon2id (ADR-09)', function () {
    expect(Hash::make('Clave12345'))->toStartWith('$argon2id$');
});
```

- [ ] **Paso 2: Ejecutar y verificar que falla**

Run: `php artisan test tests/Feature/Acceso/ClienteTest.php`
Expected: FAIL — `Class "Tests\Support\Cliente" not found`.

- [ ] **Paso 3: `phpunit.xml`** — dentro de `<php>`, después de `BCRYPT_ROUNDS`, agregar (Argon2id real pero barato; las pruebas no dependen del `.env` local):

```xml
        <env name="HASH_DRIVER" value="argon2id"/>
        <env name="ARGON_MEMORY" value="1024"/>
        <env name="ARGON_TIME" value="1"/>
```

- [ ] **Paso 4: Implementar `tests/Support/Cliente.php`**

```php
<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Pest\TestSuite;

/**
 * Navegador simulado con su propia cookie de sesión (port de cliente() en scripts/prueba.js:15).
 *
 * Cada petición arranca "en frío", como un proceso PHP-FPM nuevo: sin guard ni sesión en memoria,
 * leyendo la sesión desde la tabla `sessions` con la cookie de este cliente.
 */
final class Cliente
{
    private ?string $sesion = null;

    public function __construct()
    {
        config(['session.driver' => 'database']);
    }

    /**
     * Petición JSON (axios).
     *
     * @param  array<string, mixed>  $datos
     * @param  array<string, string>  $cabeceras
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    public function json(string $metodo, string $uri, array $datos = [], array $cabeceras = []): TestResponse
    {
        return $this->enviar($metodo, $uri, $datos, [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            ...$cabeceras,
        ]);
    }

    /**
     * Visita o envío desde Inertia (XHR con X-Inertia), como lo hace el navegador con la app abierta.
     *
     * @param  array<string, mixed>  $datos
     * @param  array<string, string>  $cabeceras
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    public function inertia(string $metodo, string $uri, array $datos = [], array $cabeceras = []): TestResponse
    {
        return $this->enviar($metodo, $uri, $datos, [
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/')),
            'Accept' => 'text/html, application/xhtml+xml',
            'Content-Type' => 'application/json',
            ...$cabeceras,
        ]);
    }

    /**
     * Carga completa de página (barra de direcciones).
     *
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    public function pagina(string $uri): TestResponse
    {
        return $this->enviar('GET', $uri, [], ['Accept' => 'text/html,application/xhtml+xml']);
    }

    public function idSesion(): ?string
    {
        return $this->sesion;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  array<string, string>  $cabeceras
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function enviar(string $metodo, string $uri, array $datos, array $cabeceras): TestResponse
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('auth.driver');
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');

        $nombre = (string) config('session.cookie');
        $cookies = $this->sesion === null ? [] : [
            $nombre => encrypt(CookieValuePrefix::create($nombre, app('encrypter')->getKey()).$this->sesion, false),
        ];

        $servidor = [];
        foreach ($cabeceras as $clave => $valor) {
            $clave = strtoupper(str_replace('-', '_', $clave));
            $servidor[$clave === 'CONTENT_TYPE' ? $clave : 'HTTP_'.$clave] = $valor;
        }

        $esGet = strtoupper($metodo) === 'GET';

        $prueba = TestSuite::getInstance()->test;
        assert($prueba instanceof TestCase);

        $respuesta = $prueba->call(
            $metodo,
            $uri,
            $esGet ? $datos : [],
            $cookies,
            [],
            $servidor,
            $esGet ? null : json_encode($datos, JSON_THROW_ON_ERROR),
        );

        $cookie = $respuesta->getCookie($nombre);
        if ($cookie !== null && is_string($cookie->getValue())) {
            $this->sesion = $cookie->getValue();
        }

        return $respuesta;
    }
}
```

> Si PHPStan se queja del genérico de `TestResponse`, ajustar el `@return` al que use la versión instalada (`TestResponse` sin genérico) — no cambiar la lógica.

- [ ] **Paso 5: Ejecutar y verificar que pasa**

Run: `php artisan test tests/Feature/Acceso/ClienteTest.php`
Expected: PASS (2 pruebas).

- [ ] **Paso 6: Calidad y commit**

```bash
./vendor/bin/pint tests/Support tests/Feature/Acceso && ./vendor/bin/phpstan analyse tests/Support tests/Feature/Acceso
git add phpunit.xml tests/Support/Cliente.php tests/Feature/Acceso/ClienteTest.php
git commit -m "test(F2.0): cliente con sesión en base de datos y Argon2id en pruebas" -m "Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

## Tarea 2: Respuestas de error (JSON vs Inertia vs página)

**RF:** doc 03 §8, RN-05, RN-17, RF-AUT-02 (401 `codigo: sesion`), RNF-04 (límites de tamaño).

**Archivos:**
- Crear: `app/Exceptions/Respuestas.php`
- Modificar: `bootstrap/app.php`, `config/inertia.php`, `app/Exceptions/ErrorNegocio.php` (solo docblock), `doc/03-arquitectura-y-stack.md` §8, `doc/05-rutas-controladores-permisos.md` §4
- Prueba: `tests/Feature/Acceso/ErroresTest.php`

**Interfaces:**
- Consume: `App\Exceptions\ErrorNegocio(string $mensaje, int $status = 400, ?string $codigo = null, array $errores = [])` (ya existe).
- Produce: constantes `Respuestas::SESION_TERMINADA`, `Respuestas::SIN_PERMISO`, `Respuestas::ERROR_INESPERADO`; `Respuestas::registrar(Exceptions $exceptions): void`; `Respuestas::json(string $mensaje, int $status, ?string $codigo = null, array $errores = []): JsonResponse`. Reglas:
  - `ErrorNegocio` → JSON `{error, codigo?, errores?}` con su status · GET de página ⇒ texto plano con su status · mutación Inertia/formulario ⇒ `back()->withErrors([codigo ?? 'error' => mensaje])`.
  - `AuthenticationException` → JSON 401 `{error: SESION_TERMINADA, codigo: 'sesion'}` · visita Inertia (cabecera `X-Inertia`) ⇒ redirect `/login` con flash `mensaje` · carga completa ⇒ redirect `/login` sin mensaje.
  - `TokenMismatchException` → `ErrorNegocio('Origen no permitido.', 403)` (paridad `index.js:209`).
  - Solo JSON: `ValidationException` ⇒ 400 `{error: primer mensaje}`; `HttpException` ⇒ texto fijo por status (403 SIN_PERMISO; 404/405 "Recurso no encontrado."; 413 "La solicitud es demasiado grande."; otro ⇒ ERROR_INESPERADO); cualquier otra excepción con `app.debug = false` ⇒ 500 ERROR_INESPERADO.

- [ ] **Paso 1: Escribir las pruebas que fallan** — `tests/Feature/Acceso/ErroresTest.php`

```php
<?php

declare(strict_types=1);

use App\Exceptions\ErrorNegocio;
use App\Exceptions\Respuestas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\Support\Cliente;

use function Pest\Laravel\call;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    Route::middleware('web')->group(function () {
        Route::post('/_prueba/negocio', fn () => throw new ErrorNegocio('Ya existe.', 409, 'duplicado'));
        Route::get('/_prueba/negocio', fn () => throw new ErrorNegocio('Registro no encontrado.', 404));
        Route::get('/_prueba/fallo', fn () => throw new RuntimeException('detalle interno'));
        Route::post('/_prueba/validacion', fn (Request $r) => $r->validate(
            ['nombre' => 'required'],
            ['nombre.required' => 'El campo "Nombre" es obligatorio.'],
        ));
        Route::get('/_prueba/a', fn () => 'a');
        Route::inertia('/_prueba/b', 'auth/login', ['mensaje' => null]);
    });
});

it('responde un error de negocio en JSON con status y código', function () {
    $r = postJson('/_prueba/negocio')
        ->assertStatus(409)
        ->assertExactJson(['error' => 'Ya existe.', 'codigo' => 'duplicado']);

    expect((string) $r->headers->get('Cache-Control'))->toContain('no-store');
});

it('devuelve el error de negocio al formulario bajo la clave del código', function () {
    from('/_prueba/a')->post('/_prueba/negocio')
        ->assertRedirect('/_prueba/a')
        ->assertSessionHasErrors(['duplicado' => 'Ya existe.']);
});

it('vuelve a la página de la visita Inertia aunque no haya Referer (no-referrer)', function () {
    $c = new Cliente;
    $c->pagina('/_prueba/a');
    $c->inertia('GET', '/_prueba/b')->assertOk();

    expect((string) $c->inertia('POST', '/_prueba/negocio')->headers->get('Location'))->toEndWith('/_prueba/b');
});

it('muestra el mensaje de negocio como texto en una carga de página', function () {
    get('/_prueba/negocio')->assertNotFound()->assertSee('Registro no encontrado.');
});

it('responde 404 con el texto del legado para rutas inexistentes en JSON', function () {
    getJson('/no-existe')->assertNotFound()->assertExactJson(['error' => 'Recurso no encontrado.']);
});

it('oculta el detalle de errores inesperados en JSON (RN-17)', function () {
    config(['app.debug' => false]);

    getJson('/_prueba/fallo')->assertStatus(500)->assertExactJson(['error' => Respuestas::ERROR_INESPERADO]);
});

it('responde la validación JSON con 400 y el primer mensaje', function () {
    postJson('/_prueba/validacion')->assertStatus(400)
        ->assertExactJson(['error' => 'El campo "Nombre" es obligatorio.']);
});

it('rechaza cuerpos demasiado grandes con 413', function () {
    call('POST', '/_prueba/negocio', [], [], [], ['CONTENT_LENGTH' => '999999999999', 'HTTP_ACCEPT' => 'application/json'])
        ->assertStatus(413)
        ->assertExactJson(['error' => 'La solicitud es demasiado grande.']);
});

it('sin sesión responde 401 con código sesion en JSON', function () {
    getJson('/')->assertUnauthorized()
        ->assertExactJson(['error' => 'Su sesión terminó. Ingrese de nuevo.', 'codigo' => 'sesion']);
});

it('sin sesión una carga completa va al login sin mensaje', function () {
    get('/')->assertRedirect('/login')->assertSessionMissing('mensaje');
});

it('sin sesión una visita Inertia va al login con el mensaje', function () {
    $c = new Cliente;
    $c->inertia('GET', '/')->assertRedirect('/login');

    expect($c->inertia('GET', '/login')->json('props.mensaje'))->toBe('Su sesión terminó. Ingrese de nuevo.');
});
```

> La última prueba necesita la prop `mensaje` del login, que llega en la tarea 3 (`SesionController@create`). En esta tarea queda **1 fallo conocido**; se cierra en la tarea 3.

- [ ] **Paso 2: Ejecutar y verificar que falla**

Run: `php artisan test tests/Feature/Acceso/ErroresTest.php`
Expected: FAIL — `Class "App\Exceptions\Respuestas" not found` y formatos por defecto de Laravel (`{"message": …}`, 422, 419).

- [ ] **Paso 3: Implementar `app/Exceptions/Respuestas.php`**

```php
<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Respuestas de error con los textos y formatos del legado (doc 03 §8, util.js:4, index.js:206-274).
 * JSON = peticiones axios; Inertia/formulario = redirect con errores; página = texto plano.
 */
final class Respuestas
{
    public const SESION_TERMINADA = 'Su sesión terminó. Ingrese de nuevo.';

    public const SIN_PERMISO = 'No tiene permiso para esta acción.';

    public const ERROR_INESPERADO = 'Ocurrió un error inesperado. Intente de nuevo.';

    public static function registrar(Exceptions $exceptions): void
    {
        $exceptions->dontReport(ErrorNegocio::class);

        // index.js:209 — el legado responde 403 a peticiones de otro origen.
        $exceptions->map(TokenMismatchException::class, fn () => new ErrorNegocio('Origen no permitido.', 403));

        $exceptions->render(fn (ErrorNegocio $e, Request $request) => self::negocio($e, $request));

        $exceptions->render(fn (AuthenticationException $e, Request $request) => self::sesionTerminada($request));

        $exceptions->render(fn (ValidationException $e, Request $request) => $request->expectsJson()
            ? self::json((string) (Arr::first(Arr::flatten($e->errors())) ?? 'Datos inválidos.'), 400)
            : null);

        $exceptions->render(fn (HttpExceptionInterface $e, Request $request) => $request->expectsJson()
            ? self::json(self::mensajeHttp($e->getStatusCode()), $e->getStatusCode())
            : null);

        $exceptions->render(fn (Throwable $e, Request $request) => $request->expectsJson() && ! config('app.debug')
            ? self::json(self::ERROR_INESPERADO, 500)
            : null);
    }

    /**
     * @param  list<string>  $errores
     */
    public static function json(string $mensaje, int $status, ?string $codigo = null, array $errores = []): JsonResponse
    {
        $cuerpo = ['error' => $mensaje];

        if ($codigo !== null) {
            $cuerpo['codigo'] = $codigo;
        }

        if ($errores !== []) {
            $cuerpo['errores'] = $errores;
        }

        return response()->json($cuerpo, $status, ['Cache-Control' => 'no-store']);
    }

    private static function negocio(ErrorNegocio $e, Request $request): Response
    {
        if ($request->expectsJson()) {
            return self::json($e->getMessage(), $e->status, $e->codigo, $e->errores);
        }

        if ($request->isMethod('GET')) {
            return response($e->getMessage(), $e->status, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return back()->withErrors([$e->codigo ?? 'error' => $e->getMessage()]);
    }

    /** RF-AUT-02 y app.js:90 — solo se avisa si la app estaba abierta (visita Inertia). */
    private static function sesionTerminada(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return self::json(self::SESION_TERMINADA, 401, 'sesion');
        }

        $destino = redirect()->route('login');

        return $request->hasHeader('X-Inertia') ? $destino->with('mensaje', self::SESION_TERMINADA) : $destino;
    }

    private static function mensajeHttp(int $status): string
    {
        return match ($status) {
            403 => self::SIN_PERMISO,
            404, 405 => 'Recurso no encontrado.',
            413 => 'La solicitud es demasiado grande.',
            default => self::ERROR_INESPERADO,
        };
    }
}
```

- [ ] **Paso 4: `bootstrap/app.php`** — reemplazar el bloque `withExceptions` y agregar `redirectUsersTo`:

```php
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Quien ya tiene sesión y abre /login vuelve al inicio (doc 05 §2.1).
        $middleware->redirectUsersTo('/');

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Respuestas::registrar($exceptions);
    })->create();
```

(agregar `use App\Exceptions\Respuestas;` y quitar `use Illuminate\Http\Request;` si queda sin uso).

- [ ] **Paso 5: `config/inertia.php`** — antes del cierre del arreglo, agregar:

```php
    /*
    | Guardar la URL previa también en visitas Inertia (XHR). Necesario porque
    | Referrer-Policy: no-referrer impide que back() use la cabecera Referer.
    */
    'store_previous_url' => true,
```

- [ ] **Paso 6: Docblock de `ErrorNegocio`** — reemplazar la segunda línea del comentario de clase por:

```php
 * Es la única forma de responder un mensaje al usuario: no usar abort($status, $mensaje).
 * El formato (JSON, Inertia o página) lo decide App\Exceptions\Respuestas (doc 03 §8).
```

- [ ] **Paso 7: doc 03 §8 y doc 05 §4** — agregar al final de doc 03 §8:

```markdown
- **Convención:** todo mensaje de negocio se lanza como `ErrorNegocio($mensaje, $status, $codigo)`; no se usa `abort($status, $mensaje)`. Las `HttpException` del framework (ruta inexistente, 405, 413, `AuthorizationException`) reciben un texto fijo por status. `App\Exceptions\Respuestas` es la única clase que arma respuestas de error.
- `TokenMismatchException` ⇒ 403 "Origen no permitido." (paridad `index.js:209`). Laravel 13 acepta sin token las peticiones con `Sec-Fetch-Site: same-origin` (equivale a `mismoOrigen()` del legado).
- `ValidationException` en JSON ⇒ 400 `{error: primer mensaje}` (el legado valida campo a campo y responde 400).
- `inertia.store_previous_url = true`: con `Referrer-Policy: no-referrer`, `back()` depende de la URL previa guardada en sesión.
```

En doc 05 §4 reemplazar `abort(404, 'Registro no encontrado.')` por `throw new ErrorNegocio('Registro no encontrado.', 404)` (todas las apariciones).

- [ ] **Paso 8: Ejecutar** `php artisan test tests/Feature/Acceso/ErroresTest.php` — Expected: PASS salvo "sin sesión una visita Inertia va al login con el mensaje" (se cierra en la tarea 3).

- [ ] **Paso 9: Calidad y commit**

```bash
./vendor/bin/pint && ./vendor/bin/phpstan analyse
git add app/Exceptions bootstrap/app.php config/inertia.php tests/Feature/Acceso/ErroresTest.php doc/03-arquitectura-y-stack.md doc/05-rutas-controladores-permisos.md
git commit -m "feat(F2.9): respuestas de error con formato y textos del legado" -m "Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

## Tarea 3: Iniciar sesión (RF-AUT-01)

**Archivos:**
- Crear: `app/Services/Acceso.php`, `app/Http/Requests/Auth/LoginRequest.php`
- Modificar: `app/Http/Controllers/Auth/SesionController.php`, `app/Providers/AppServiceProvider.php`, `routes/web.php`
- Pruebas: `tests/Feature/Acceso/LoginTest.php`, `tests/Feature/Paridad/AccesoTest.php` (T-002)

**Interfaces:**
- Consume: `Usuario::query()->porUsuario(string)->activos()`, `Auditoria::registrar()`, `ErrorNegocio`, `Normalizador::cadena()`.
- Produce: `App\Services\Acceso::ingresar(string $usuarioTexto, string $clave, ?string $ip): Usuario` (lanza `ErrorNegocio` 401/429; deja `intentos_fallidos`, `bloqueado_hasta`, `ultimo_acceso` actualizados). `Acceso::MAX_INTENTOS = 5`, `Acceso::MINUTOS_BLOQUEO = 15`. Ruta `POST /login` (`login.store`, `throttle:login-ip`). Clave de sesión `login_en` (timestamp Unix entero) que consume `LimiteSesion` (tarea 4). `SesionController@create` envía la prop `mensaje: string|null`.

- [ ] **Paso 1: Escribir las pruebas que fallan** — `tests/Feature/Paridad/AccesoTest.php`

```php
<?php

declare(strict_types=1);

use App\Models\Usuario;

use function Pest\Laravel\postJson;

// Paridad con scripts/prueba.js:58-64 ("Acceso y seguridad").

it('T-002 clave errada rechazada', function () {
    Usuario::factory()->admin()->create(['usuario' => 'admin']);

    postJson('/login', ['usuario' => 'admin', 'clave' => 'mala'])
        ->assertUnauthorized()
        ->assertExactJson(['error' => 'Usuario o contraseña incorrectos.']);
});
```

`tests/Feature/Acceso/LoginTest.php`

```php
<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Usuario;
use Database\Factories\UsuarioFactory;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Cliente;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\freezeTime;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;
use function Pest\Laravel\withServerVariables;

function ultimaAuditoria(string $accion): ?Auditoria
{
    return Auditoria::query()->where('accion', $accion)->latest('id')->first();
}

it('ingresa sin distinguir mayúsculas y recortando espacios', function () {
    $u = Usuario::factory()->create(['codigo' => 'L-002', 'usuario' => 'L-002']);

    post('/login', ['usuario' => ' l-002 ', 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/');

    assertAuthenticatedAs($u);
});

it('al ingresar reinicia intentos, guarda último acceso, inicio de sesión y audita', function () {
    freezeTime();
    $u = Usuario::factory()->create(['intentos_fallidos' => 3]);

    post('/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/');

    $u->refresh();
    expect($u->intentos_fallidos)->toBe(0)
        ->and($u->bloqueado_hasta)->toBeNull()
        ->and($u->ultimo_acceso?->getTimestamp())->toBe(now()->getTimestamp())
        ->and(session('login_en'))->toBe(now()->getTimestamp())
        ->and(ultimaAuditoria('inicio_sesion')?->usuario_id)->toBe($u->id)
        ->and(ultimaAuditoria('inicio_sesion')?->ip)->toBe('127.0.0.1');
});

it('con contraseña temporal lleva a cambiarla', function () {
    $u = Usuario::factory()->conClaveTemporal()->create();

    post('/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/cambiar-clave');
});

it('regenera el identificador de sesión al ingresar', function () {
    $u = Usuario::factory()->create();
    $c = new Cliente;
    $c->inertia('GET', '/login');
    $antes = $c->idSesion();

    $c->inertia('POST', '/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/');

    expect($c->idSesion())->not->toBeNull()->not->toBe($antes);
});

it('usuario inexistente: 401 y auditoría con el texto escrito', function () {
    postJson('/login', ['usuario' => 'nadie', 'clave' => 'x'])->assertUnauthorized();

    $a = ultimaAuditoria('login_fallido');
    expect($a?->usuario_id)->toBeNull()->and($a?->detalle)->toBe('usuario: nadie');
});

it('recorta a 60 caracteres el usuario auditado', function () {
    postJson('/login', ['usuario' => str_repeat('x', 80), 'clave' => 'x'])->assertUnauthorized();

    expect(ultimaAuditoria('login_fallido')?->detalle)->toBe('usuario: '.str_repeat('x', 60));
});

it('campos vacíos: 401 y auditoría con usuario vacío', function () {
    postJson('/login', [])->assertUnauthorized()
        ->assertExactJson(['error' => 'Usuario o contraseña incorrectos.']);

    expect(ultimaAuditoria('login_fallido')?->detalle)->toBe('usuario: ');
});

it('usuario inactivo se trata como inexistente', function () {
    $u = Usuario::factory()->inactivo()->create();

    postJson('/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertUnauthorized()
        ->assertExactJson(['error' => 'Usuario o contraseña incorrectos.']);

    expect(ultimaAuditoria('login_fallido')?->usuario_id)->toBeNull();
    assertGuest();
});

it('clave errada suma un intento y audita login_fallido del usuario', function () {
    $u = Usuario::factory()->create();

    postJson('/login', ['usuario' => $u->usuario, 'clave' => 'mala'])->assertUnauthorized();

    expect($u->refresh()->intentos_fallidos)->toBe(1)
        ->and(ultimaAuditoria('login_fallido')?->usuario_id)->toBe($u->id)
        ->and(ultimaAuditoria('login_fallido')?->detalle)->toBeNull();
});

it('bloquea la cuenta al 5.º intento por 15 minutos', function () {
    freezeTime();
    $u = Usuario::factory()->create();

    foreach (range(1, 4) as $_) {
        postJson('/login', ['usuario' => $u->usuario, 'clave' => 'mala'])
            ->assertExactJson(['error' => 'Usuario o contraseña incorrectos.']);
    }

    postJson('/login', ['usuario' => $u->usuario, 'clave' => 'mala'])
        ->assertUnauthorized()
        ->assertExactJson(['error' => 'Demasiados intentos. La cuenta quedó bloqueada 15 minutos.']);

    $u->refresh();
    expect($u->intentos_fallidos)->toBe(0)
        ->and($u->bloqueado_hasta?->getTimestamp())->toBe(now()->addMinutes(15)->getTimestamp())
        ->and(ultimaAuditoria('cuenta_bloqueada')?->usuario_id)->toBe($u->id);

    // Bloqueada: ni con la clave correcta (se evalúa antes de verificar la clave).
    postJson('/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])
        ->assertStatus(429)
        ->assertExactJson(['error' => 'La cuenta está bloqueada temporalmente por intentos fallidos. Intente más tarde.']);

    travel(15 * 60 + 1)->seconds();

    post('/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/');
});

it('limita a 30 intentos por IP cada 15 minutos', function () {
    foreach (range(1, 30) as $_) {
        postJson('/login', ['usuario' => 'nadie', 'clave' => 'x'])->assertUnauthorized();
    }

    postJson('/login', ['usuario' => 'nadie', 'clave' => 'x'])
        ->assertStatus(429)
        ->assertExactJson(['error' => 'Demasiados intentos desde esta conexión. Espere 15 minutos.']);

    withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->postJson('/login', ['usuario' => 'nadie', 'clave' => 'x'])
        ->assertUnauthorized();
});

it('en el formulario el error vuelve al login', function () {
    from('/login')->post('/login', ['usuario' => 'nadie', 'clave' => 'x'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['error' => 'Usuario o contraseña incorrectos.']);
});

it('con sesión abierta, /login y POST /login vuelven al inicio sin auditar', function () {
    $u = Usuario::factory()->create();

    actingAs($u)->get('/login')->assertRedirect('/');
    actingAs($u)->post('/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/');

    expect(Auditoria::query()->count())->toBe(0);
});

it('muestra el login con la prop mensaje', function () {
    get('/login')->assertInertia(fn (Assert $p) => $p->component('auth/login')->where('mensaje', null));
});
```

- [ ] **Paso 2: Ejecutar y verificar que falla**

Run: `php artisan test tests/Feature/Acceso/LoginTest.php tests/Feature/Paridad/AccesoTest.php`
Expected: FAIL — `POST /login` no existe ("Recurso no encontrado.").

- [ ] **Paso 3: `app/Services/Acceso.php`**

```php
<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ErrorNegocio;
use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Ingreso y cambio de contraseña (port de server/auth.js y routes/usuarios.js:69).
 */
final class Acceso
{
    public const MAX_INTENTOS = 5;

    public const MINUTOS_BLOQUEO = 15;

    private static ?string $hashRelleno = null;

    /**
     * auth.js:102 — el límite por IP lo aplica el middleware throttle:login-ip.
     *
     * @throws ErrorNegocio
     */
    public static function ingresar(string $usuarioTexto, string $clave, ?string $ip): Usuario
    {
        $usuario = Usuario::query()->porUsuario($usuarioTexto)->activos()->first();

        if ($usuario === null) {
            // Hash de relleno para igualar tiempos cuando el usuario no existe (auth.js:30).
            Hash::check($clave, self::$hashRelleno ??= Hash::make(Str::random(16)));
            Auditoria::registrar(null, 'login_fallido', 'usuario: '.mb_substr($usuarioTexto, 0, 60), $ip);

            throw new ErrorNegocio('Usuario o contraseña incorrectos.', 401);
        }

        if ($usuario->bloqueado_hasta !== null && $usuario->bloqueado_hasta->isFuture()) {
            throw new ErrorNegocio('La cuenta está bloqueada temporalmente por intentos fallidos. Intente más tarde.', 429);
        }

        if (! Hash::check($clave, $usuario->password)) {
            $intentos = $usuario->intentos_fallidos + 1;
            $bloquear = $intentos >= self::MAX_INTENTOS;

            $usuario->forceFill([
                'intentos_fallidos' => $bloquear ? 0 : $intentos,
                'bloqueado_hasta' => $bloquear ? now()->addMinutes(self::MINUTOS_BLOQUEO) : null,
            ])->save();

            Auditoria::registrar($usuario, $bloquear ? 'cuenta_bloqueada' : 'login_fallido', null, $ip);

            throw new ErrorNegocio($bloquear
                ? 'Demasiados intentos. La cuenta quedó bloqueada '.self::MINUTOS_BLOQUEO.' minutos.'
                : 'Usuario o contraseña incorrectos.', 401);
        }

        $usuario->forceFill([
            'intentos_fallidos' => 0,
            'bloqueado_hasta' => null,
            'ultimo_acceso' => now(),
        ])->save();

        return $usuario;
    }
}
```

> El usuario auditado es el texto **sin recortar** (`auth.js:107`); la búsqueda sí recorta (`porUsuario`). Por eso `ingresar()` recibe el texto crudo.

- [ ] **Paso 4: `app/Http/Requests/Auth/LoginRequest.php`**

```php
<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Sin reglas: como el legado, un campo vacío es solo un ingreso fallido (auth.js:104).
 */
final class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function usuarioTexto(): string
    {
        return Normalizador::cadena($this->input('usuario'));
    }

    public function clave(): string
    {
        return Normalizador::cadena($this->input('clave'));
    }
}
```

- [ ] **Paso 5: `SesionController`** — reemplazar `create` y agregar `store` (el `destroy` se rehace en la tarea 4):

```php
    public function create(Request $request): Response
    {
        return Inertia::render('auth/login', [
            'mensaje' => $request->session()->get('mensaje'),
        ]);
    }

    /** RF-AUT-01 (routes/usuarios.js:47). */
    public function store(LoginRequest $request): RedirectResponse
    {
        $usuario = Acceso::ingresar($request->usuarioTexto(), $request->clave(), $request->ip());

        Auth::login($usuario);
        $request->session()->regenerate();
        $request->session()->put('login_en', now()->getTimestamp());

        Auditoria::registrar($usuario, 'inicio_sesion', null, $request->ip());

        return redirect($usuario->cambiar_clave ? '/cambiar-clave' : '/');
    }
```

(imports: `App\Http\Requests\Auth\LoginRequest`, `App\Models\Auditoria`, `App\Services\Acceso`).

- [ ] **Paso 6: Límite por IP en `AppServiceProvider::boot()`** — después de `$this->configureDefaults();`:

```php
        // ADR-10 / auth.js:98 — 30 intentos cada 15 minutos por IP.
        RateLimiter::for('login-ip', fn (Request $request) => Limit::perMinutes(15, 30)
            ->by('login:'.$request->ip())
            ->response(fn () => throw new ErrorNegocio('Demasiados intentos desde esta conexión. Espere 15 minutos.', 429)));
```

(imports: `App\Exceptions\ErrorNegocio`, `Illuminate\Cache\RateLimiting\Limit`, `Illuminate\Http\Request`, `Illuminate\Support\Facades\RateLimiter`).

- [ ] **Paso 7: `routes/web.php`** — en el grupo `guest`:

```php
Route::middleware('guest')->group(function () {
    Route::get('/login', [SesionController::class, 'create'])->name('login');
    Route::post('/login', [SesionController::class, 'store'])->middleware('throttle:login-ip')->name('login.store');
});
```

- [ ] **Paso 8: Ejecutar y verificar que pasa**

Run: `php artisan test tests/Feature/Acceso tests/Feature/Paridad`
Expected: PASS (incluida la prueba pendiente de la tarea 2).

- [ ] **Paso 9: Calidad y commit**

```bash
./vendor/bin/pint && ./vendor/bin/phpstan analyse
git add app/Services/Acceso.php app/Http/Requests/Auth/LoginRequest.php app/Http/Controllers/Auth/SesionController.php app/Providers/AppServiceProvider.php routes/web.php tests/Feature/Acceso/LoginTest.php tests/Feature/Paridad/AccesoTest.php
git commit -m "feat(F2.2): inicio de sesión con bloqueo de cuenta y límite por IP" -m "Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

## Tarea 4: Sesión — salir, usuario activo, límite de 3 días, inactividad (RF-AUT-02, RF-AUT-03)

**Archivos:**
- Crear: `app/Services/Sesiones.php`, `app/Http/Middleware/UsuarioActivo.php`, `app/Http/Middleware/LimiteSesion.php`
- Modificar: `bootstrap/app.php` (alias), `routes/web.php`, `routes/console.php`, `app/Http/Controllers/Auth/SesionController.php` (`destroy`)
- Pruebas: `tests/Feature/Acceso/SesionTest.php`, `tests/Feature/Paridad/AccesoTest.php` (T-001), `tests/Feature/Paridad/CuentasTest.php` (T-105)

**Interfaces:**
- Produce: `App\Services\Sesiones::cerrarDe(Usuario $usuario, ?string $exceptoId = null): int` (borra filas de `sessions`; la usan cambio de clave, `campana:crear-admin`, y en F5/F11 desactivar usuario, "Cerrar sesiones" y retirar testigo); `Sesiones::terminar(Request $request): never` (logout + invalidar + `AuthenticationException`); `Sesiones::limpiarVencidas(): int`. Alias `usuario.activo`, `limite.sesion`.

- [ ] **Paso 1: Escribir las pruebas que fallan**

Agregar a `tests/Feature/Paridad/AccesoTest.php` (y los `use function` correspondientes arriba):

```php
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

it('T-001 sin sesión no hay datos', function () {
    getJson('/')->assertUnauthorized()->assertJson(['codigo' => 'sesion']);
    get('/')->assertRedirect('/login');
});
```

`tests/Feature/Paridad/CuentasTest.php`

```php
<?php

declare(strict_types=1);

use App\Models\Usuario;
use Database\Factories\UsuarioFactory;
use Tests\Support\Cliente;

it('T-105 usuario desactivado pierde la sesión al instante', function () {
    $u = Usuario::factory()->create();
    $c = new Cliente;
    $c->inertia('POST', '/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/');
    $c->json('GET', '/')->assertOk();

    $u->update(['activo' => false]);

    $c->json('GET', '/')->assertUnauthorized()
        ->assertExactJson(['error' => 'Su sesión terminó. Ingrese de nuevo.', 'codigo' => 'sesion']);
});
```

`tests/Feature/Acceso/SesionTest.php`

```php
<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Usuario;
use App\Services\Sesiones;
use Database\Factories\UsuarioFactory;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Tests\Support\Cliente;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\travel;

function clienteConSesion(Usuario $u): Cliente
{
    $c = new Cliente;
    $c->inertia('GET', '/login');
    $c->inertia('POST', '/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/');

    return $c;
}

it('salir borra la sesión, audita y vuelve al login', function () {
    $u = Usuario::factory()->create();
    $c = clienteConSesion($u);
    $id = $c->idSesion();

    $c->inertia('POST', '/logout')->assertRedirect('/login');

    expect(DB::table('sessions')->where('id', $id)->exists())->toBeFalse()
        ->and(Auditoria::query()->where('accion', 'cierre_sesion')->value('usuario_id'))->toBe($u->id);
    $c->json('GET', '/')->assertUnauthorized();
});

it('vence tras 8 horas sin actividad', function () {
    $c = clienteConSesion(Usuario::factory()->create());

    travel(7 * 60 + 59)->minutes();
    $c->json('GET', '/')->assertOk();

    travel(8 * 60 + 1)->minutes();
    $c->json('GET', '/')->assertUnauthorized()->assertJson(['codigo' => 'sesion']);
});

it('vence a los 3 días desde el ingreso aunque haya actividad', function () {
    $c = clienteConSesion(Usuario::factory()->create());

    foreach (range(1, 10) as $_) {           // 70 horas
        travel(7)->hours();
        $c->json('GET', '/')->assertOk();
    }

    travel(7)->hours();                       // 77 horas > 72
    $c->json('GET', '/')->assertUnauthorized()->assertJson(['codigo' => 'sesion']);
});

it('al vencer con la app abierta avisa en el login', function () {
    $u = Usuario::factory()->create();

    actingAs($u)->withSession(['login_en' => now()->subDays(3)->subSecond()->getTimestamp()])
        ->withHeader('X-Inertia', 'true')
        ->get('/')
        ->assertRedirect('/login')
        ->assertSessionHas('mensaje', 'Su sesión terminó. Ingrese de nuevo.');
});

it('a los 3 días exactos la sesión sigue válida', function () {
    $u = Usuario::factory()->create();

    actingAs($u)->withSession(['login_en' => now()->subDays(3)->getTimestamp()])
        ->getJson('/')->assertOk();
});

it('un envío Inertia con la sesión vencida vuelve al login con el mensaje', function () {
    $c = clienteConSesion(Usuario::factory()->create());
    travel(9)->hours();

    $c->inertia('POST', '/logout')->assertRedirect('/login');
    expect($c->inertia('GET', '/login')->json('props.mensaje'))->toBe('Su sesión terminó. Ingrese de nuevo.');
});

it('cerrarDe borra las sesiones del usuario salvo la indicada', function () {
    [$u, $otro] = Usuario::factory()->count(2)->create()->all();
    $fila = fn (string $id, int $usuario) => ['id' => $id, 'user_id' => $usuario, 'payload' => '', 'last_activity' => now()->getTimestamp()];
    DB::table('sessions')->insert([$fila('a', $u->id), $fila('b', $u->id), $fila('c', $otro->id)]);

    expect(Sesiones::cerrarDe($u, 'a'))->toBe(1)
        ->and(DB::table('sessions')->orderBy('id')->pluck('id')->all())->toBe(['a', 'c'])
        ->and(Sesiones::cerrarDe($u))->toBe(1)
        ->and(DB::table('sessions')->pluck('id')->all())->toBe(['c']);
});

it('limpia cada hora las sesiones vencidas', function () {
    $fila = fn (string $id, int $hace) => ['id' => $id, 'payload' => '', 'last_activity' => now()->subMinutes($hace)->getTimestamp()];
    DB::table('sessions')->insert([$fila('vieja', 481), $fila('viva', 479)]);

    expect(Sesiones::limpiarVencidas())->toBe(1)
        ->and(DB::table('sessions')->pluck('id')->all())->toBe(['viva'])
        ->and(collect(app(Schedule::class)->events())->contains(fn (Event $e) => $e->description === 'limpiar-sesiones'))->toBeTrue();
});
```

- [ ] **Paso 2: Ejecutar y verificar que falla**

Run: `php artisan test tests/Feature/Acceso/SesionTest.php tests/Feature/Paridad`
Expected: FAIL — `Class "App\Services\Sesiones" not found`, T-105 devuelve 200, 3 días devuelve 200.

- [ ] **Paso 3: `app/Services/Sesiones.php`**

```php
<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\Respuestas;
use App\Models\Usuario;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Sesiones en la tabla `sessions` (ADR-08; auth.js:130-144).
 */
final class Sesiones
{
    /** Cierra las sesiones del usuario en todos sus dispositivos, salvo $exceptoId (auth.js:135). */
    public static function cerrarDe(Usuario $usuario, ?string $exceptoId = null): int
    {
        return DB::table((string) config('session.table'))
            ->where('user_id', $usuario->id)
            ->when($exceptoId !== null, fn ($q) => $q->where('id', '<>', $exceptoId))
            ->delete();
    }

    /** Cierra la sesión actual y responde "Su sesión terminó. Ingrese de nuevo." (RF-AUT-02). */
    public static function terminar(Request $request): never
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        throw new AuthenticationException(Respuestas::SESION_TERMINADA);
    }

    /** Limpieza periódica de sesiones vencidas por inactividad (auth.js:139). */
    public static function limpiarVencidas(): int
    {
        $limite = now()->subMinutes((int) config('session.lifetime'))->getTimestamp();

        return DB::table((string) config('session.table'))->where('last_activity', '<', $limite)->delete();
    }
}
```

- [ ] **Paso 4: Middleware**

`app/Http/Middleware/UsuarioActivo.php`

```php
<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Usuario;
use App\Services\Sesiones;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** La sesión es inválida si el usuario quedó inactivo (auth.js:77, "AND u.activo = 1"). */
final class UsuarioActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof Usuario && ! $usuario->activo) {
            Sesiones::terminar($request);
        }

        return $next($request);
    }
}
```

`app/Http/Middleware/LimiteSesion.php`

```php
<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Sesiones;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Duración máxima de la sesión desde el ingreso: SESION_DIAS_MAXIMO (auth.js:85). */
final class LimiteSesion
{
    public function handle(Request $request, Closure $next): Response
    {
        $inicio = $request->session()->get('login_en');

        if (! is_int($inicio)) {
            // Solo ocurre con sesiones no creadas por SesionController@store (p. ej. actingAs en pruebas).
            $inicio = now()->getTimestamp();
            $request->session()->put('login_en', $inicio);
        }

        if (now()->getTimestamp() - $inicio > (int) config('campana.sesion_dias_maximo') * 86400) {
            Sesiones::terminar($request);
        }

        return $next($request);
    }
}
```

- [ ] **Paso 5: Alias en `bootstrap/app.php`** (dentro de `withMiddleware`):

```php
        $middleware->alias([
            'usuario.activo' => UsuarioActivo::class,
            'limite.sesion' => LimiteSesion::class,
        ]);
```

- [ ] **Paso 6: `SesionController@destroy`** (RF-AUT-03, usuarios.js:54):

```php
    public function destroy(Request $request): RedirectResponse
    {
        Auditoria::registrar($request->user(), 'cierre_sesion', null, $request->ip());

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
```

> `$request->user()` es `Usuario|null` para Larastan y `Auditoria::registrar` acepta `?Usuario`. Si PHPStan lo marca como `Authenticatable`, usar `/** @var Usuario $usuario */ $usuario = $request->user();`.

- [ ] **Paso 7: `routes/web.php`** — reemplazar el grupo `auth`:

```php
Route::middleware(['auth', 'usuario.activo', 'limite.sesion'])->group(function () {
    Route::post('/logout', [SesionController::class, 'destroy'])->name('logout');

    Route::inertia('/', 'dashboard')->name('inicio');
});
```

- [ ] **Paso 8: `routes/console.php`** — agregar:

```php
use App\Services\Sesiones;
use Illuminate\Support\Facades\Schedule;

// RF-AUT-02: limpieza periódica de sesiones vencidas (auth.js:139).
Schedule::call(fn () => Sesiones::limpiarVencidas())->hourly()->name('limpiar-sesiones');
```

- [ ] **Paso 9: Ejecutar y verificar que pasa** — `php artisan test tests/Feature/Acceso tests/Feature/Paridad` → PASS.

- [ ] **Paso 10: Calidad y commit**

```bash
./vendor/bin/pint && ./vendor/bin/phpstan analyse
git add app/Services/Sesiones.php app/Http/Middleware/UsuarioActivo.php app/Http/Middleware/LimiteSesion.php bootstrap/app.php routes app/Http/Controllers/Auth/SesionController.php tests/Feature
git commit -m "feat(F2.3, F2.4, F2.6): cierre de sesión, usuario activo y vencimiento de sesiones" -m "Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

## Tarea 5: Roles (*default deny*) y props compartidas `app` / `yo` (RN-05, RN-16, RF-AUT-06)

**Archivos:**
- Crear: `app/Http/Middleware/VerificarRol.php`
- Modificar: `bootstrap/app.php` (alias `rol`), `app/Http/Middleware/HandleInertiaRequests.php`
- Pruebas: `tests/Feature/Acceso/RolesTest.php`, `tests/Feature/Acceso/RutasTest.php`

**Interfaces:**
- Produce: alias `rol:<rol>,<rol>…` (valores de `App\Enums\Rol`). Página (GET con `X-Inertia` o `Accept` con `text/html`) ⇒ redirect `/` (F3: `InicioController` lleva a la primera vista del menú); JSON, mutación o descarga pedida por `fetch` ⇒ `ErrorNegocio(Respuestas::SIN_PERMISO, 403)`.
- Props compartidas: `app: { nombre: string }` (F3 agrega `registraduria_url`, `autorizacion_datos`) y `yo: { id, codigo, nombre, usuario, rol, cambiar_clave, coordinador: {codigo, nombre} | null } | null`. Se conservan `name`, `auth`, `sidebarOpen` del starter hasta que F3 reemplace el layout.
- Listas blancas usadas por la prueba de rutas (las rutas aún no existentes simplemente no aparecen): **todos los roles** `logout`, `clave.edit`, `clave.update`, `inicio`, `cuenta`, `candidatos.index`; **testigo** `mesas.index`, `mesas.datos`, `mesas.show`, `reportes.store`. Las fases siguientes **no** deben ampliar estas listas sin cambiar antes la spec (RN-16).

- [ ] **Paso 1: Escribir las pruebas que fallan**

`tests/Feature/Acceso/RolesTest.php`

```php
<?php

declare(strict_types=1);

use App\Models\Usuario;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    Route::middleware(['web', 'auth', 'usuario.activo', 'limite.sesion', 'rol:admin'])->group(function () {
        Route::get('/_prueba/solo-admin', fn () => 'ok');
        Route::post('/_prueba/solo-admin', fn () => 'ok');
    });
});

it('deja pasar al rol permitido', function () {
    actingAs(Usuario::factory()->admin()->create())->getJson('/_prueba/solo-admin')->assertOk();
});

it('responde 403 en JSON a un rol no permitido (RN-05)', function () {
    actingAs(Usuario::factory()->create())->getJson('/_prueba/solo-admin')
        ->assertForbidden()->assertExactJson(['error' => 'No tiene permiso para esta acción.']);
});

it('lleva al inicio una visita de página no permitida (paridad SPA)', function () {
    actingAs(Usuario::factory()->create())->get('/_prueba/solo-admin')->assertRedirect('/');
});

it('devuelve el error al formulario en una mutación no permitida', function () {
    actingAs(Usuario::factory()->create())->from('/')->post('/_prueba/solo-admin')
        ->assertRedirect('/')->assertSessionHasErrors(['error' => 'No tiene permiso para esta acción.']);
});

it('comparte yo con los datos del usuario y su coordinador (RF-AUT-06)', function () {
    $coord = Usuario::factory()->coordinador()->create(['nombre' => 'Coordinadora Uno']);
    $lider = Usuario::factory()->lider($coord)->create(['nombre' => 'Líder Uno']);

    actingAs($lider)->get('/')->assertInertia(fn (Assert $p) => $p
        ->where('yo', [
            'id' => $lider->id,
            'codigo' => $lider->codigo,
            'nombre' => 'Líder Uno',
            'usuario' => $lider->usuario,
            'rol' => 'lider',
            'cambiar_clave' => false,
            'coordinador' => ['codigo' => $coord->codigo, 'nombre' => 'Coordinadora Uno'],
        ])
        ->where('app.nombre', config('campana.nombre')));
});

it('sin sesión yo es null y app trae el nombre (RF-SIS-02)', function () {
    config(['campana.nombre' => 'Campaña Prueba']);

    get('/login')->assertInertia(fn (Assert $p) => $p->where('yo', null)->where('app.nombre', 'Campaña Prueba'));
});
```

`tests/Feature/Acceso/RutasTest.php`

```php
<?php

declare(strict_types=1);

use Illuminate\Routing\Route as Ruta;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

// doc 05 §1 "Regla de oro": toda ruta autenticada declara roles (default deny).
const RUTAS_DE_TODOS = ['logout', 'clave.edit', 'clave.update', 'inicio', 'cuenta', 'candidatos.index'];
const RUTAS_DEL_TESTIGO = ['mesas.index', 'mesas.datos', 'mesas.show', 'reportes.store'];

/** @return Collection<int, Ruta> */
function rutasAutenticadas(): Collection
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (Ruta $r) => in_array('auth', $r->gatherMiddleware(), true))
        ->values();
}

/** @return list<string>|null */
function rolesDe(Ruta $ruta): ?array
{
    foreach ($ruta->gatherMiddleware() as $m) {
        if (is_string($m) && str_starts_with($m, 'rol:')) {
            return explode(',', substr($m, 4));
        }
    }

    return null;
}

it('toda ruta autenticada declara roles o es común a todos', function () {
    $sinRoles = rutasAutenticadas()
        ->filter(fn (Ruta $r) => rolesDe($r) === null && ! in_array($r->getName(), RUTAS_DE_TODOS, true))
        ->map(fn (Ruta $r) => implode('|', $r->methods()).' /'.$r->uri())
        ->values()->all();

    expect($sinRoles)->toBe([]);
});

it('el testigo solo entra a sus rutas (RN-16)', function () {
    $abiertas = rutasAutenticadas()
        ->filter(fn (Ruta $r) => in_array('testigo', rolesDe($r) ?? [], true))
        ->reject(fn (Ruta $r) => in_array($r->getName(), RUTAS_DEL_TESTIGO, true))
        ->map(fn (Ruta $r) => '/'.$r->uri())
        ->values()->all();

    expect($abiertas)->toBe([]);
});

it('las rutas comunes no se bloquean por rol', function () {
    $conRol = rutasAutenticadas()
        ->filter(fn (Ruta $r) => in_array($r->getName(), RUTAS_DE_TODOS, true) && rolesDe($r) !== null)
        ->map(fn (Ruta $r) => (string) $r->getName())
        ->values()->all();

    expect($conRol)->toBe([]);
});
```

- [ ] **Paso 2: Ejecutar y verificar que falla** — `php artisan test tests/Feature/Acceso/RolesTest.php tests/Feature/Acceso/RutasTest.php` → FAIL (alias `rol` inexistente; `yo` ausente).

- [ ] **Paso 3: `app/Http/Middleware/VerificarRol.php`**

```php
<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ErrorNegocio;
use App\Exceptions\Respuestas;
use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * rol:admin,coordinador (doc 05 §1; index.js:217-218).
 * Página no permitida ⇒ al inicio (la SPA cambiaba a la primera vista del menú);
 * JSON, mutación o descarga pedida por fetch ⇒ 403.
 */
final class VerificarRol
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof Usuario && in_array($usuario->rol->value, $roles, true)) {
            return $next($request);
        }

        $esPagina = $request->isMethod('GET')
            && ($request->hasHeader('X-Inertia') || str_contains((string) $request->header('Accept'), 'text/html'));

        if ($esPagina) {
            return redirect('/');
        }

        throw new ErrorNegocio(Respuestas::SIN_PERMISO, 403);
    }
}
```

- [ ] **Paso 4: Alias** — en `bootstrap/app.php` agregar `'rol' => VerificarRol::class,` al arreglo de `alias`.

- [ ] **Paso 5: `HandleInertiaRequests::share()`**

```php
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            // Del starter kit; F3 los retira junto con su layout.
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // doc 03 §7 (F3 completa app, menu y flash).
            'app' => ['nombre' => config('campana.nombre')],
            'yo' => fn () => self::yo($request->user()),
        ];
    }

    /**
     * RF-AUT-06 (routes/usuarios.js:62).
     *
     * @return array{id: int, codigo: string, nombre: string, usuario: string, rol: string, cambiar_clave: bool, coordinador: array{codigo: string, nombre: string}|null}|null
     */
    private static function yo(?Usuario $usuario): ?array
    {
        if ($usuario === null) {
            return null;
        }

        $coordinador = $usuario->coordinador;

        return [
            'id' => $usuario->id,
            'codigo' => $usuario->codigo,
            'nombre' => $usuario->nombre,
            'usuario' => $usuario->usuario,
            'rol' => $usuario->rol->value,
            'cambiar_clave' => $usuario->cambiar_clave,
            'coordinador' => $coordinador === null ? null : ['codigo' => $coordinador->codigo, 'nombre' => $coordinador->nombre],
        ];
    }
```

(import `App\Models\Usuario`).

- [ ] **Paso 6: Ejecutar** `php artisan test tests/Feature/Acceso` → PASS.

- [ ] **Paso 7: Calidad y commit**

```bash
./vendor/bin/pint && ./vendor/bin/phpstan analyse
git add app/Http/Middleware bootstrap/app.php tests/Feature/Acceso/RolesTest.php tests/Feature/Acceso/RutasTest.php
git commit -m "feat(F2.4, F2.12): middleware de rol, default deny y props app/yo" -m "Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

## Tarea 6: Pantalla de ingreso (`AccesoLayout` + `auth/login`) — doc 06 §3, §5.1

**Archivos:**
- Crear: `resources/js/layouts/acceso-layout.tsx`, `resources/js/components/aviso-formulario.tsx`, `resources/js/types/compartido.ts`
- Modificar: `resources/js/app.tsx`, `resources/js/pages/auth/login.tsx`, `resources/js/types/global.d.ts`, `resources/js/types/index.ts`, `resources/js/types/ui.ts`
- Eliminar: `resources/js/layouts/auth-layout.tsx`, `resources/js/layouts/auth/` (3 archivos)

**Interfaces:**
- Consume: props compartidas `app.nombre` (tarea 5); prop de página `mensaje: string | null` (tarea 3); `errors.error` (tarea 2).
- Produce: `AccesoLayout({ children, titulo?: string })` — `app.tsx` lo aplica a toda página `auth/*`; una página fija el título con `Pagina.layout = { titulo: '…' }`. `AvisoFormulario({ tipo: 'error' | 'info', children })`. Tipos `Rol`, `Yo`, `AppInfo`.

- [ ] **Paso 1: Confirmar que los layouts del starter solo los usa `app.tsx`**

Run: `grep -rn "auth-layout\|layouts/auth/\|AuthLayoutProps" resources/js --include=*.tsx --include=*.ts`
Expected: solo `app.tsx`, los propios archivos de `layouts/auth*` y `types/ui.ts`. Si aparece otro uso, reemplazarlo por `AccesoLayout` antes de eliminar.

- [ ] **Paso 2: Tipos** — `resources/js/types/compartido.ts`

```ts
// Props compartidas por HandleInertiaRequests (doc 03 §7).
export type Rol = 'admin' | 'coordinador' | 'lider' | 'testigo';

export type Yo = {
    id: number;
    codigo: string;
    nombre: string;
    usuario: string;
    rol: Rol;
    cambiar_clave: boolean;
    coordinador: { codigo: string; nombre: string } | null;
};

export type AppInfo = {
    nombre: string;
};
```

En `types/index.ts` agregar `export type * from './compartido';`. En `types/global.d.ts`, dentro de `sharedPageProps`, agregar `app: AppInfo;` y `yo: Yo | null;` (con `import type { AppInfo, Yo } from '@/types/compartido';`). En `types/ui.ts` eliminar `AuthLayoutProps`.

- [ ] **Paso 3: `resources/js/components/aviso-formulario.tsx`**

```tsx
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Props = { tipo: 'error' | 'info'; children: ReactNode };

/** Mensaje dentro de un formulario (".mensaje error|info" del legado). */
export default function AvisoFormulario({ tipo, children }: Props) {
    return (
        <div
            role={tipo === 'error' ? 'alert' : 'status'}
            className={cn(
                'rounded-md border px-3 py-2.5 text-sm',
                tipo === 'error'
                    ? 'border-red-200 bg-red-50 text-red-800'
                    : 'border-sky-200 bg-sky-50 text-sky-900',
            )}
        >
            {children}
        </div>
    );
}
```

- [ ] **Paso 4: `resources/js/layouts/acceso-layout.tsx`**

```tsx
import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';

type Props = { children: ReactNode; titulo?: string };

/** Login y cambio obligatorio de contraseña (doc 06 §3, app.js:188). */
export default function AccesoLayout({ children, titulo }: Props) {
    const { app } = usePage().props;

    return (
        <div className="flex min-h-svh items-center justify-center bg-linear-160 from-[#16324f] to-[#0e2238] px-4 py-8">
            <main className="w-full max-w-[380px] rounded-2xl bg-card p-6 text-card-foreground shadow-xl">
                <div className="mb-6 flex items-center gap-3">
                    <img src="/icono.svg" alt="" className="size-9" />
                    <span className="text-lg font-semibold">
                        {titulo ?? app.nombre}
                    </span>
                </div>
                {children}
            </main>
        </div>
    );
}
```

- [ ] **Paso 5: `app.tsx`** — importar `AccesoLayout from '@/layouts/acceso-layout'` en lugar de `AuthLayout`, y en el `switch` devolver `AccesoLayout` para `name.startsWith('auth/')`.

- [ ] **Paso 6: `resources/js/pages/auth/login.tsx`** (reemplazo completo)

```tsx
import { Form, Head } from '@inertiajs/react';
import AvisoFormulario from '@/components/aviso-formulario';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

type Props = { mensaje: string | null };

// RF-AUT-01 · doc 06 §5.1 (app.js:170).
export default function Login({ mensaje }: Props) {
    return (
        <>
            <Head title="Ingresar" />

            <Form action="/login" method="post" className="grid gap-5">
                {({ processing, errors }) => {
                    const error = errors.error ?? mensaje;

                    return (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="usuario">Usuario</Label>
                                <Input
                                    id="usuario"
                                    name="usuario"
                                    required
                                    autoFocus
                                    autoComplete="username"
                                    autoCapitalize="none"
                                    autoCorrect="off"
                                    spellCheck={false}
                                    className="h-12 text-base"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="clave">Contraseña</Label>
                                <PasswordInput
                                    id="clave"
                                    name="clave"
                                    required
                                    autoComplete="current-password"
                                    className="h-12 text-base"
                                />
                            </div>

                            {error && (
                                <AvisoFormulario tipo="error">{error}</AvisoFormulario>
                            )}

                            <Button
                                type="submit"
                                className="h-12 w-full text-base"
                                disabled={processing}
                            >
                                {processing && <Spinner />}
                                Ingresar
                            </Button>
                        </>
                    );
                }}
            </Form>
        </>
    );
}
```

- [ ] **Paso 7: Eliminar los layouts del starter**

```bash
git rm resources/js/layouts/auth-layout.tsx resources/js/layouts/auth/auth-simple-layout.tsx resources/js/layouts/auth/auth-split-layout.tsx resources/js/layouts/auth/auth-card-layout.tsx
```

- [ ] **Paso 8: Verificar** (Wayfinder genera `resources/js/routes` al compilar; compilar antes de `types`):

```bash
npm run build && npm run types && npm run lint && php artisan test tests/Feature/ArranqueTest.php tests/Feature/Acceso
```

Expected: todo en verde.

- [ ] **Paso 9: Commit**

```bash
git add resources/js
git commit -m "feat(F2.11): AccesoLayout y pantalla de ingreso mobile first" -m "Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

## Tarea 7: Cambio de contraseña (RF-AUT-04, RF-AUT-05) y T-003

**Archivos:**
- Crear: `app/Http/Middleware/CambioClavePendiente.php`, `app/Http/Controllers/Auth/CambioClaveController.php`, `app/Http/Requests/Auth/CambioClaveRequest.php`, `resources/js/pages/auth/cambiar-clave.tsx`
- Modificar: `app/Services/Acceso.php` (`cambiarClave`), `app/Http/Controllers/Auth/SesionController.php` (redirect por nombre), `bootstrap/app.php` (alias `clave.cambiada`), `routes/web.php`, `tests/Support/Cliente.php` (`ingresar`)
- Pruebas: `tests/Feature/Acceso/CambioClaveTest.php`, `tests/Feature/Paridad/AccesoTest.php` (T-003)

**Interfaces:**
- Consume: `Sesiones::cerrarDe()` (tarea 4), `App\Rules\ClaveSegura` (F1), `AccesoLayout`/`AvisoFormulario` (tarea 6).
- Produce: `Acceso::cambiarClave(Usuario $usuario, string $actual, string $nueva, string $sesionActual, ?string $ip): void`; rutas `GET /cambiar-clave` (`clave.edit`), `PUT /cuenta/clave` (`clave.update`) — F3 reutiliza `clave.update` desde `Cuenta/Show`; alias `clave.cambiada`; `Cliente::ingresar(string $usuario, string $clave, ?string $nueva = null): self` (port de `ingresar()` de `scripts/prueba.js:36`; lo usarán las pruebas de paridad de F4–F12).

- [ ] **Paso 1: Escribir las pruebas que fallan**

Agregar a `tests/Feature/Paridad/AccesoTest.php` (con `use Tests\Support\Cliente;` arriba):

```php
it('T-003 admin cambia la clave inicial y entra', function () {
    Usuario::factory()->admin()->conClaveTemporal()->create(['usuario' => 'admin', 'password' => 'Inicial123']);
    $c = new Cliente;
    $c->inertia('GET', '/login');

    $c->inertia('POST', '/login', ['usuario' => 'admin', 'clave' => 'Inicial123'])->assertRedirect('/cambiar-clave');
    $c->json('GET', '/')->assertForbidden()
        ->assertExactJson(['error' => 'Debe cambiar su contraseña.', 'codigo' => 'cambiar_clave']);
    $c->inertia('GET', '/')->assertRedirect('/cambiar-clave');

    $c->inertia('PUT', '/cuenta/clave', ['actual' => 'Inicial123', 'nueva' => 'AdminNueva2026'])->assertRedirect('/');

    expect($c->inertia('GET', '/')->json('props.yo.rol'))->toBe('admin');
});
```

`tests/Feature/Acceso/CambioClaveTest.php`

```php
<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Usuario;
use Database\Factories\UsuarioFactory;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Cliente;

use function Pest\Laravel\actingAs;

it('rechaza con el mensaje del legado', function (array $datos, string $mensaje) {
    actingAs(Usuario::factory()->create())->putJson('/cuenta/clave', $datos)
        ->assertStatus(400)->assertExactJson(['error' => $mensaje]);
})->with([
    'actual incorrecta' => [['actual' => 'otra', 'nueva' => 'Nueva2026x'], 'La contraseña actual no es correcta.'],
    'la actual se revisa primero' => [['actual' => 'otra', 'nueva' => 'x'], 'La contraseña actual no es correcta.'],
    'corta' => [['actual' => UsuarioFactory::CLAVE, 'nueva' => 'Ab1'], 'La contraseña debe tener al menos 8 caracteres.'],
    'larga' => [['actual' => UsuarioFactory::CLAVE, 'nueva' => str_repeat('a1', 101)], 'La contraseña es demasiado larga.'],
    'sin números' => [['actual' => UsuarioFactory::CLAVE, 'nueva' => 'solamenteletras'], 'La contraseña debe combinar letras y números.'],
    'sin letras' => [['actual' => UsuarioFactory::CLAVE, 'nueva' => '1234567890'], 'La contraseña debe combinar letras y números.'],
    'igual a la actual' => [['actual' => UsuarioFactory::CLAVE, 'nueva' => UsuarioFactory::CLAVE], 'La nueva contraseña debe ser diferente a la actual.'],
]);

it('guarda la nueva clave, quita la obligación y audita', function () {
    $u = Usuario::factory()->conClaveTemporal()->create();

    actingAs($u)->put('/cuenta/clave', ['actual' => UsuarioFactory::CLAVE, 'nueva' => 'Ñandú2026x'])
        ->assertRedirect('/')->assertSessionHas('exito', 'Contraseña actualizada');

    $u->refresh();
    expect(Hash::check('Ñandú2026x', $u->password))->toBeTrue()
        ->and($u->cambiar_clave)->toBeFalse()
        ->and(Auditoria::query()->where('accion', 'cambio_clave')->value('usuario_id'))->toBe($u->id);

    (new Cliente)->ingresar($u->usuario, 'Ñandú2026x');
});

it('desde Mi cuenta vuelve a la misma página', function () {
    actingAs(Usuario::factory()->create())->from('/cuenta')
        ->put('/cuenta/clave', ['actual' => UsuarioFactory::CLAVE, 'nueva' => 'Nueva2026x'])
        ->assertRedirect('/cuenta');
});

it('cierra las demás sesiones y conserva la actual', function () {
    $u = Usuario::factory()->create();
    $celular = (new Cliente)->ingresar($u->usuario, UsuarioFactory::CLAVE);
    $computador = (new Cliente)->ingresar($u->usuario, UsuarioFactory::CLAVE);

    $celular->inertia('PUT', '/cuenta/clave', ['actual' => UsuarioFactory::CLAVE, 'nueva' => 'Nueva2026x'])->assertRedirect();

    $celular->json('GET', '/')->assertOk();
    $computador->json('GET', '/')->assertUnauthorized()->assertJson(['codigo' => 'sesion']);
});

it('muestra la pantalla solo si el cambio está pendiente', function () {
    actingAs(Usuario::factory()->conClaveTemporal()->create())->get('/cambiar-clave')
        ->assertInertia(fn (Assert $p) => $p->component('auth/cambiar-clave'));

    actingAs(Usuario::factory()->create())->get('/cambiar-clave')->assertRedirect('/');
});

it('permite salir con el cambio pendiente', function () {
    $u = Usuario::factory()->conClaveTemporal()->create();
    $c = new Cliente;
    $c->inertia('POST', '/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE]);

    $c->inertia('POST', '/logout')->assertRedirect('/login');
});
```

- [ ] **Paso 2: Ejecutar y verificar que falla** — `php artisan test tests/Feature/Acceso/CambioClaveTest.php tests/Feature/Paridad` → FAIL (`/cuenta/clave` inexistente; `ingresar` no definido).

- [ ] **Paso 3: `Acceso::cambiarClave()`** — agregar a `app/Services/Acceso.php`:

```php
    /**
     * routes/usuarios.js:69 — mismo orden de validación que el legado.
     *
     * @throws ErrorNegocio
     */
    public static function cambiarClave(Usuario $usuario, string $actual, string $nueva, string $sesionActual, ?string $ip): void
    {
        if (! Hash::check($actual, $usuario->password)) {
            throw new ErrorNegocio('La contraseña actual no es correcta.');
        }

        (new ClaveSegura)->validate('nueva', $nueva, function (string $mensaje): never {
            throw new ErrorNegocio($mensaje);
        });

        if ($nueva === $actual) {
            throw new ErrorNegocio('La nueva contraseña debe ser diferente a la actual.');
        }

        $usuario->forceFill(['password' => $nueva, 'cambiar_clave' => false])->save();

        Sesiones::cerrarDe($usuario, $sesionActual);
        Auditoria::registrar($usuario, 'cambio_clave', null, $ip);
    }
```

(import `App\Rules\ClaveSegura`; el *cast* `hashed` de `Usuario` cifra `password`).

- [ ] **Paso 4: `app/Http/Requests/Auth/CambioClaveRequest.php`**

```php
<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Sin reglas: Acceso::cambiarClave valida en el orden del legado (primero la actual).
 * "repetir" solo se compara en el cliente (app.js:198).
 */
final class CambioClaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function actual(): string
    {
        return Normalizador::cadena($this->input('actual'));
    }

    public function nueva(): string
    {
        return Normalizador::cadena($this->input('nueva'));
    }
}
```

- [ ] **Paso 5: `app/Http/Controllers/Auth/CambioClaveController.php`**

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CambioClaveRequest;
use App\Models\Usuario;
use App\Services\Acceso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CambioClaveController extends Controller
{
    /** Pantalla obligatoria "Cambiar contraseña" (RF-AUT-04, app.js:218). */
    public function edit(Request $request): Response|RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return $usuario->cambiar_clave ? Inertia::render('auth/cambiar-clave') : to_route('inicio');
    }

    /** RF-AUT-05. */
    public function update(CambioClaveRequest $request): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $obligatorio = $usuario->cambiar_clave;

        Acceso::cambiarClave($usuario, $request->actual(), $request->nueva(), $request->session()->getId(), $request->ip());

        return ($obligatorio ? to_route('inicio') : back())->with('exito', 'Contraseña actualizada');
    }
}
```

- [ ] **Paso 6: `app/Http/Middleware/CambioClavePendiente.php`**

```php
<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ErrorNegocio;
use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** RF-AUT-04 (index.js:215): con contraseña temporal solo se permite cambiarla o salir. */
final class CambioClavePendiente
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof Usuario && $usuario->cambiar_clave) {
            if ($request->expectsJson()) {
                throw new ErrorNegocio('Debe cambiar su contraseña.', 403, 'cambiar_clave');
            }

            return to_route('clave.edit');
        }

        return $next($request);
    }
}
```

- [ ] **Paso 7: Alias y rutas** — en `bootstrap/app.php` agregar `'clave.cambiada' => CambioClavePendiente::class,`. `routes/web.php`, grupo autenticado (estructura de doc 05 §6):

```php
Route::middleware(['auth', 'usuario.activo', 'limite.sesion'])->group(function () {
    Route::post('/logout', [SesionController::class, 'destroy'])->name('logout');
    Route::get('/cambiar-clave', [CambioClaveController::class, 'edit'])->name('clave.edit');
    Route::put('/cuenta/clave', [CambioClaveController::class, 'update'])->name('clave.update');

    Route::middleware('clave.cambiada')->group(function () {
        // F3 reemplaza por InicioController (primera vista del menú).
        Route::inertia('/', 'dashboard')->name('inicio');
    });
});
```

En `SesionController@store` cambiar el `return` por `return to_route($usuario->cambiar_clave ? 'clave.edit' : 'inicio');`.

- [ ] **Paso 8: `Cliente::ingresar()`** — agregar a `tests/Support/Cliente.php` (import `PHPUnit\Framework\Assert`):

```php
    /**
     * Ingresa y, si la clave es temporal, verifica el bloqueo y la cambia (scripts/prueba.js:36).
     */
    public function ingresar(string $usuario, string $clave, ?string $nueva = null): self
    {
        $this->inertia('GET', '/login');
        $login = $this->inertia('POST', '/login', ['usuario' => $usuario, 'clave' => $clave]);
        $login->assertRedirect();

        if (str_ends_with((string) $login->headers->get('Location'), '/cambiar-clave')) {
            Assert::assertNotNull($nueva, "«{$usuario}» tiene contraseña temporal: indique la nueva.");
            $this->json('GET', '/')->assertForbidden();
            $this->inertia('PUT', '/cuenta/clave', ['actual' => $clave, 'nueva' => $nueva])->assertRedirect('/');
        }

        return $this;
    }
```

- [ ] **Paso 9: `resources/js/pages/auth/cambiar-clave.tsx`**

```tsx
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import AvisoFormulario from '@/components/aviso-formulario';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

// RF-AUT-04/05 · doc 06 §5.2 (app.js:193-224).
export default function CambiarClave() {
    const { errors } = usePage().props;
    const form = useForm({ actual: '', nueva: '', repetir: '' });
    const [noCoinciden, setNoCoinciden] = useState(false);

    const enviar = (e: FormEvent) => {
        e.preventDefault();

        if (form.data.nueva !== form.data.repetir) {
            setNoCoinciden(true);
            return;
        }

        setNoCoinciden(false);
        form.put('/cuenta/clave');
    };

    const error = noCoinciden
        ? 'Las contraseñas nuevas no coinciden.'
        : errors.error;

    return (
        <>
            <Head title="Cambiar contraseña" />

            <form onSubmit={enviar} className="grid gap-5">
                <AvisoFormulario tipo="info">
                    Por seguridad, cree una contraseña personal antes de
                    continuar.
                </AvisoFormulario>

                <div className="grid gap-2">
                    <Label htmlFor="actual">Contraseña temporal</Label>
                    <PasswordInput
                        id="actual"
                        autoFocus
                        required
                        autoComplete="current-password"
                        value={form.data.actual}
                        onChange={(e) => form.setData('actual', e.target.value)}
                        className="h-12 text-base"
                    />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="nueva">Nueva contraseña</Label>
                    <PasswordInput
                        id="nueva"
                        required
                        minLength={8}
                        autoComplete="new-password"
                        aria-describedby="nota-nueva"
                        value={form.data.nueva}
                        onChange={(e) => form.setData('nueva', e.target.value)}
                        className="h-12 text-base"
                    />
                    <p id="nota-nueva" className="text-sm text-muted-foreground">
                        Mínimo 8 caracteres, con letras y números.
                    </p>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="repetir">Repita la nueva contraseña</Label>
                    <PasswordInput
                        id="repetir"
                        required
                        autoComplete="new-password"
                        value={form.data.repetir}
                        onChange={(e) => form.setData('repetir', e.target.value)}
                        className="h-12 text-base"
                    />
                </div>

                {error && <AvisoFormulario tipo="error">{error}</AvisoFormulario>}

                <Button
                    type="submit"
                    className="h-12 w-full text-base"
                    disabled={form.processing}
                >
                    {form.processing && <Spinner />}
                    Guardar contraseña
                </Button>

                <Link
                    href="/logout"
                    method="post"
                    as="button"
                    className="mx-auto min-h-11 px-4 text-sm text-muted-foreground underline underline-offset-4"
                >
                    Salir
                </Link>
            </form>
        </>
    );
}

CambiarClave.layout = { titulo: 'Cambiar contraseña' };
```

> Si `errors.error` no tipa como `string | undefined`, usar `(errors as Record<string, string | undefined>).error`.

- [ ] **Paso 10: Ejecutar y verificar que pasa**

```bash
php artisan test tests/Feature
npm run build && npm run types && npm run lint
```

Expected: todo en verde.

- [ ] **Paso 11: Calidad y commit**

```bash
./vendor/bin/pint && ./vendor/bin/phpstan analyse
git add app bootstrap/app.php routes/web.php tests resources/js/pages/auth/cambiar-clave.tsx
git commit -m "feat(F2.5, F2.11): cambio de contraseña obligatorio y voluntario" -m "Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

## Tarea 8: Cabeceras, CSP con nonce, proxies y CSRF por origen (RNF-04, RF-SIS-03, T-004)

**Archivos:**
- Crear: `app/Http/Middleware/CabecerasSeguridad.php`, `app/Support/PoliticaCsp.php`, `config/csp.php`
- Modificar: `bootstrap/app.php` (globales + `trustProxies`), `resources/views/app.blade.php`, `resources/js/app.tsx`
- Pruebas: `tests/Feature/Acceso/CabecerasTest.php`, `tests/Feature/Paridad/AccesoTest.php` (T-004)

**Interfaces:**
- Produce: cabeceras de `index.js:179` en **todas** las respuestas (incluidos errores y `/salud`); CSP: `default-src 'self'; script-src 'self' 'nonce-…'; style-src 'self' 'nonce-…'; img-src 'self' data: blob:; connect-src 'self'; font-src 'self'; worker-src 'self'; manifest-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'`. `Permissions-Policy: microphone=(), geolocation=(), payment=()` (lista de RNF-04; **sin** `camera=()`, que el legado sí tenía, porque el E-14 y la ficha usan la cámara). HSTS solo en producción. IP real solo detrás de `127.0.0.1`.

- [ ] **Paso 1: Escribir las pruebas que fallan**

`tests/Feature/Acceso/CabecerasTest.php`

```php
<?php

declare(strict_types=1);

use App\Models\Auditoria;

use function Pest\Laravel\get;
use function Pest\Laravel\withServerVariables;

beforeEach(function () {
    // La CSP se omite con `npm run dev` corriendo (APP_DEBUG + public/hot); en la prueba se fuerza.
    config(['csp.enabled_while_hot_reloading' => true]);
});

it('envía las cabeceras de seguridad en todas las respuestas', function (string $uri) {
    $r = get($uri);

    expect($r->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($r->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($r->headers->get('Referrer-Policy'))->toBe('no-referrer')
        ->and($r->headers->get('Permissions-Policy'))->toBe('microphone=(), geolocation=(), payment=()')
        ->and($r->headers->get('Cross-Origin-Opener-Policy'))->toBe('same-origin')
        ->and($r->headers->get('Cross-Origin-Resource-Policy'))->toBe('same-origin')
        ->and($r->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
        ->and($r->headers->has('Strict-Transport-Security'))->toBeFalse();
})->with(['/login', '/salud', '/no-existe']);

it('aplica una CSP sin unsafe-inline con el mismo nonce que el HTML', function () {
    $r = get('/login');
    $csp = (string) $r->headers->get('Content-Security-Policy');

    expect($csp)->toContain("default-src 'self'")
        ->toContain("object-src 'none'")
        ->toContain("base-uri 'none'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("img-src 'self' data: blob:")
        ->not->toContain('unsafe-inline');

    preg_match("/script-src 'self' 'nonce-([^']+)'/", $csp, $m);
    expect($m[1] ?? null)->not->toBeNull()
        ->and((string) $r->getContent())->toContain('nonce="'.($m[1] ?? '').'"');
});

it('envía HSTS en producción', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(get('/salud')->headers->get('Strict-Transport-Security'))->toBe('max-age=31536000; includeSubDomains');
});

it('toma la IP real solo detrás del proxy local', function () {
    withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->withHeader('X-Forwarded-For', '203.0.113.9')
        ->postJson('/login', ['usuario' => 'nadie', 'clave' => 'x']);
    withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->withHeader('X-Forwarded-For', '203.0.113.9')
        ->postJson('/login', ['usuario' => 'nadie', 'clave' => 'x']);

    expect(Auditoria::query()->orderBy('id')->pluck('ip')->all())->toBe(['203.0.113.9', '198.51.100.7']);
});
```

> Si el orden de directivas que genera `spatie/laravel-csp` difiere (p. ej. `'nonce-…'` antes de `'self'`), ajustar la expresión regular de la prueba para tomar el nonce de `script-src` sin depender del orden.

Agregar a `tests/Feature/Paridad/AccesoTest.php` (con `use Database\Factories\UsuarioFactory;` y `use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;` arriba):

```php
it('T-004 petición desde otro sitio bloqueada', function () {
    Usuario::factory()->create(['usuario' => 'L-001']);
    $c = (new Cliente)->ingresar('L-001', UsuarioFactory::CLAVE);

    // En pruebas Laravel omite la verificación CSRF; aquí se activa la real.
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });

    $c->json('POST', '/logout', [], ['Origin' => 'https://malicioso.com', 'Sec-Fetch-Site' => 'cross-site'])
        ->assertForbidden()->assertExactJson(['error' => 'Origen no permitido.']);

    $c->json('POST', '/logout', [], ['Sec-Fetch-Site' => 'same-origin'])->assertRedirect('/login');
});
```

- [ ] **Paso 2: Ejecutar y verificar que falla** — `php artisan test tests/Feature/Acceso/CabecerasTest.php tests/Feature/Paridad` → FAIL (cabeceras ausentes; IP `127.0.0.1` en lugar de la reenviada).

- [ ] **Paso 3: `app/Support/PoliticaCsp.php`**

```php
<?php

declare(strict_types=1);

namespace App\Support;

use Spatie\Csp\Directive;
use Spatie\Csp\Keyword;
use Spatie\Csp\Policy;
use Spatie\Csp\Preset;

/**
 * CSP del legado (index.js:180) + doc 06 §7 (blob:, worker, manifest) y nonce para Vite.
 */
final class PoliticaCsp implements Preset
{
    public function configure(Policy $policy): void
    {
        $policy
            ->add(Directive::DEFAULT, Keyword::SELF)
            ->add(Directive::SCRIPT, Keyword::SELF)
            ->add(Directive::STYLE, Keyword::SELF)
            ->add(Directive::IMG, [Keyword::SELF, 'data:', 'blob:'])
            ->add(Directive::CONNECT, Keyword::SELF)
            ->add(Directive::FONT, Keyword::SELF)
            ->add(Directive::WORKER, Keyword::SELF)
            ->add(Directive::MANIFEST, Keyword::SELF)
            ->add(Directive::OBJECT, Keyword::NONE)
            ->add(Directive::BASE, Keyword::NONE)
            ->add(Directive::FORM_ACTION, Keyword::SELF)
            ->add(Directive::FRAME_ANCESTORS, Keyword::NONE)
            ->addNonce(Directive::SCRIPT)
            ->addNonce(Directive::STYLE);
    }
}
```

- [ ] **Paso 4: `config/csp.php`**

```bash
php artisan vendor:publish --tag=csp-config
```

En el archivo publicado: agregar `declare(strict_types=1);`, `use App\Support\PoliticaCsp;`, y dejar `'presets' => [PoliticaCsp::class],` (quitar `Basic` y su `use`). El resto queda igual. Si la etiqueta de publicación no existe, copiar `vendor/spatie/laravel-csp/config/csp.php` a `config/csp.php` y aplicar el mismo cambio.

- [ ] **Paso 5: `app/Http/Middleware/CabecerasSeguridad.php`**

```php
<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** Cabeceras de seguridad del legado (index.js:179) en todas las respuestas (RNF-04, RF-SIS-03). */
final class CabecerasSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        // Mismo nonce para las etiquetas de Vite y para la cabecera CSP (spatie/laravel-csp).
        Vite::useCspNonce((string) app('csp-nonce'));

        $response = $next($request);

        $response->headers->add([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
            'Permissions-Policy' => 'microphone=(), geolocation=(), payment=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);

        if (app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
```

- [ ] **Paso 6: `bootstrap/app.php`** — dentro de `withMiddleware`:

```php
        // Forge: Nginx local delante de PHP-FPM (ADR-10). Solo se confía en X-Forwarded-* desde 127.0.0.1.
        $middleware->trustProxies(at: ['127.0.0.1']);

        $middleware->append([
            CabecerasSeguridad::class,
            AddCspHeaders::class,
        ]);
```

(imports `App\Http\Middleware\CabecerasSeguridad`, `Spatie\Csp\AddCspHeaders`).

- [ ] **Paso 7: `resources/views/app.blade.php`** — agregar `@cspNonce` a la etiqueta `<script>` en línea y a la `<style>` en línea:

```blade
        <script @cspNonce>
```

```blade
        <style @cspNonce>
```

- [ ] **Paso 8: `resources/js/app.tsx`**
  - Antes de `createInertiaApp`:

```ts
// Nonce de la CSP (doc 06 §7): el navegador oculta el atributo pero lo expone en la propiedad.
const nonce =
    document.querySelector<HTMLScriptElement>('script[nonce]')?.nonce ||
    undefined;
```

  - Pasar `nonce,` en las opciones de `createInertiaApp` (lo usan la barra de progreso y el diálogo de errores de Inertia).
  - Quitar `import { Toaster } from '@/components/ui/sonner';` y `<Toaster />` (ver "Fuera de esta fase").

- [ ] **Paso 9: Ejecutar y verificar que pasa**

```bash
php artisan test
npm run build && npm run types && npm run lint
```

- [ ] **Paso 10: Verificación manual de la CSP (sin `npm run dev`)**

```bash
rm -f public/hot && npm run build && php artisan serve --port=8000
```

En Chrome (DevTools → modo dispositivo 360 × 740) abrir `http://localhost:8000/login`: en *Console* **cero** errores "Refused to … Content Security Policy"; en *Network* la respuesta trae `Content-Security-Policy` con `nonce-`. Si la fuente de Bunny (`@fonts`) se carga desde un dominio externo, la CSP la bloqueará: revisar si `laravel-vite-plugin/fonts` la auto-hospeda en `public/build`; si no, quitar `fonts: [...]` de `vite.config.ts` y `@fonts` de `app.blade.php` (fuente del sistema) y anotarlo en el commit.

- [ ] **Paso 11: Calidad y commit**

```bash
./vendor/bin/pint && ./vendor/bin/phpstan analyse
git add app/Http/Middleware/CabecerasSeguridad.php app/Support/PoliticaCsp.php config/csp.php bootstrap/app.php resources/views/app.blade.php resources/js/app.tsx tests
git commit -m "feat(F2.8, F2.10): cabeceras de seguridad, CSP con nonce, proxies y CSRF por origen" -m "Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

## Tarea 9: Comandos `campana:instalar` y `campana:crear-admin` (RF-AUT-08, RF-AUT-09)

**Archivos:**
- Crear: `app/Console/Commands/CampanaInstalar.php`, `app/Console/Commands/CampanaCrearAdmin.php`
- Pruebas: `tests/Feature/Consola/CampanaInstalarTest.php`, `tests/Feature/Consola/CampanaCrearAdminTest.php`

**Interfaces:**
- Consume: `ClaveTemporal::generar()`, `Codigos::siguiente(Rol::Admin)`, `Sesiones::cerrarDe()`, `Auditoria::registrar()`, `Normalizador::cadena()`, scopes `deRol`, `porUsuario`.

- [ ] **Paso 1: Escribir las pruebas que fallan**

`tests/Feature/Consola/CampanaInstalarTest.php`

```php
<?php

declare(strict_types=1);

use App\Enums\Rol;
use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\artisan;

it('crea el administrador inicial con la clave configurada', function () {
    config(['campana.admin_clave_inicial' => 'Inicial123']);

    artisan('campana:instalar')
        ->expectsOutputToContain('ADMINISTRADOR INICIAL CREADO')
        ->expectsOutputToContain('Contraseña: Inicial123')
        ->expectsOutputToContain('Guárdela. Se pedirá cambiarla al primer ingreso.')
        ->assertSuccessful();

    $admin = Usuario::query()->sole();
    expect($admin->codigo)->toBe('A-001')
        ->and($admin->nombre)->toBe('Administrador')
        ->and($admin->usuario)->toBe('admin')
        ->and($admin->rol)->toBe(Rol::Admin)
        ->and($admin->cambiar_clave)->toBeTrue()
        ->and(Hash::check('Inicial123', $admin->password))->toBeTrue();

    $a = Auditoria::query()->sole();
    expect($a->accion)->toBe('admin_inicial_creado')->and($a->detalle)->toBe('usuario admin')->and($a->usuario_id)->toBeNull();
});

it('sin clave configurada genera una temporal y la muestra una vez', function () {
    config(['campana.admin_clave_inicial' => '']);

    Artisan::call('campana:instalar');
    preg_match('/Contraseña: ([A-Za-z0-9]{5}-[A-Za-z0-9]{5})/', Artisan::output(), $m);

    expect($m[1] ?? null)->not->toBeNull()
        ->and(Hash::check($m[1] ?? '', Usuario::query()->sole()->password))->toBeTrue();
});

it('no hace nada si ya existe un administrador', function () {
    Usuario::factory()->admin()->inactivo()->create();

    artisan('campana:instalar')->assertSuccessful();

    expect(Usuario::query()->count())->toBe(1)->and(Auditoria::query()->count())->toBe(0);
});

it('falla sin tocar nada si "admin" ya lo usa otra cuenta', function () {
    Usuario::factory()->create(['usuario' => 'ADMIN']);

    artisan('campana:instalar')->assertFailed();

    expect(Usuario::query()->count())->toBe(1);
});
```

`tests/Feature/Consola/CampanaCrearAdminTest.php`

```php
<?php

declare(strict_types=1);

use App\Enums\Rol;
use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

function claveImpresa(): string
{
    preg_match('/Contraseña temporal: ([A-Za-z0-9]{5}-[A-Za-z0-9]{5})/', Artisan::output(), $m);

    return $m[1] ?? '';
}

it('crea un administrador nuevo con el siguiente código', function () {
    Usuario::factory()->admin()->create(['codigo' => 'A-001']);

    Artisan::call('campana:crear-admin', ['usuario' => 'jefa', 'nombre' => 'Jefa de Campaña']);

    expect(Artisan::output())->toContain('Administrador "jefa" creado con código A-002.')
        ->toContain('Se pedirá cambiarla al primer ingreso.');
    $u = Usuario::query()->where('usuario', 'jefa')->sole();
    expect($u->codigo)->toBe('A-002')->and($u->nombre)->toBe('Jefa de Campaña')
        ->and($u->rol)->toBe(Rol::Admin)->and($u->cambiar_clave)->toBeTrue()
        ->and(Hash::check(claveImpresa(), $u->password))->toBeTrue()
        ->and(Auditoria::query()->where('accion', 'admin_creado_consola')->value('detalle'))->toBe('jefa');
});

it('sin argumentos usa admin y Administrador', function () {
    Artisan::call('campana:crear-admin');

    expect(Usuario::query()->where('usuario', 'admin')->value('nombre'))->toBe('Administrador');
});

it('restablece una cuenta existente, la vuelve admin y cierra sus sesiones', function () {
    $coord = Usuario::factory()->coordinador()->create();
    $u = Usuario::factory()->lider($coord)->inactivo()->create([
        'usuario' => 'L-001', 'intentos_fallidos' => 3, 'bloqueado_hasta' => now()->addMinutes(10),
    ]);
    DB::table('sessions')->insert(['id' => 'x', 'user_id' => $u->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);

    Artisan::call('campana:crear-admin', ['usuario' => 'l-001']);

    expect(Artisan::output())->toContain('Contraseña restablecida para "l-001" (ahora es administrador).');
    $u->refresh();
    expect($u->rol)->toBe(Rol::Admin)->and($u->activo)->toBeTrue()->and($u->cambiar_clave)->toBeTrue()
        ->and($u->intentos_fallidos)->toBe(0)->and($u->bloqueado_hasta)->toBeNull()
        ->and($u->coordinador_id)->toBeNull()
        ->and(Hash::check(claveImpresa(), $u->password))->toBeTrue()
        ->and(DB::table('sessions')->count())->toBe(0)
        ->and(Auditoria::query()->where('accion', 'admin_restablecido_consola')->value('detalle'))->toBe('l-001');
});
```

- [ ] **Paso 2: Ejecutar y verificar que falla** — `php artisan test tests/Feature/Consola` → FAIL ("The command "campana:instalar" does not exist.").

- [ ] **Paso 3: `app/Console/Commands/CampanaInstalar.php`**

```php
<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Rol;
use App\Models\Auditoria;
use App\Models\Usuario;
use App\Services\ClaveTemporal;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Administrador inicial: se crea una sola vez y su clave se muestra una sola vez (RF-AUT-08, index.js:280).
 */
#[Signature('campana:instalar')]
#[Description('Crea el administrador inicial si no existe ninguno')]
final class CampanaInstalar extends Command
{
    public function handle(): int
    {
        if (Usuario::query()->deRol(Rol::Admin)->exists()) {
            $this->info('Ya existe un administrador. No se hizo ningún cambio.');

            return self::SUCCESS;
        }

        if (Usuario::query()->where('codigo', 'A-001')->orWhere(fn (Builder $q) => $q->porUsuario('admin'))->exists()) {
            $this->error('Ya existe una cuenta con el código A-001 o el usuario "admin". Use: php artisan campana:crear-admin');

            return self::FAILURE;
        }

        $configurada = config('campana.admin_clave_inicial');
        $clave = is_string($configurada) && $configurada !== '' ? $configurada : ClaveTemporal::generar();

        DB::transaction(function () use ($clave): void {
            Usuario::query()->create([
                'codigo' => 'A-001',
                'nombre' => 'Administrador',
                'usuario' => 'admin',
                'password' => $clave,
                'rol' => Rol::Admin,
                'activo' => true,
                'cambiar_clave' => true,
            ]);
            Auditoria::registrar(null, 'admin_inicial_creado', 'usuario admin');
        });

        $this->newLine();
        $this->line('==================================================');
        $this->line(' ADMINISTRADOR INICIAL CREADO');
        $this->line('   Usuario:    admin');
        $this->line("   Contraseña: {$clave}");
        $this->line(' Guárdela. Se pedirá cambiarla al primer ingreso.');
        $this->line('==================================================');
        $this->newLine();

        return self::SUCCESS;
    }
}
```

- [ ] **Paso 4: `app/Console/Commands/CampanaCrearAdmin.php`**

```php
<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Rol;
use App\Models\Auditoria;
use App\Models\Usuario;
use App\Services\ClaveTemporal;
use App\Services\Codigos;
use App\Services\Sesiones;
use App\Support\Normalizador;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Crea un administrador o restablece su contraseña (RF-AUT-09, scripts/crear-admin.js).
 */
#[Signature('campana:crear-admin {usuario=admin} {nombre=Administrador}')]
#[Description('Crea un administrador o restablece su contraseña')]
final class CampanaCrearAdmin extends Command
{
    public function handle(): int
    {
        $usuario = trim(Normalizador::cadena($this->argument('usuario'))) ?: 'admin';
        $nombre = trim(Normalizador::cadena($this->argument('nombre'))) ?: 'Administrador';
        $clave = ClaveTemporal::generar();

        $existente = Usuario::query()->porUsuario($usuario)->first();

        if ($existente !== null) {
            DB::transaction(function () use ($existente, $clave, $usuario): void {
                $existente->forceFill([
                    'password' => $clave,
                    'rol' => Rol::Admin,
                    'activo' => true,
                    'cambiar_clave' => true,
                    'intentos_fallidos' => 0,
                    'bloqueado_hasta' => null,
                    'coordinador_id' => null,
                ])->save();
                Sesiones::cerrarDe($existente);
                Auditoria::registrar(null, 'admin_restablecido_consola', $usuario);
            });

            $this->info("Contraseña restablecida para \"{$usuario}\" (ahora es administrador).");
        } else {
            $codigo = Codigos::siguiente(Rol::Admin);

            DB::transaction(function () use ($codigo, $nombre, $usuario, $clave): void {
                Usuario::query()->create([
                    'codigo' => $codigo,
                    'nombre' => $nombre,
                    'usuario' => $usuario,
                    'password' => $clave,
                    'rol' => Rol::Admin,
                    'activo' => true,
                    'cambiar_clave' => true,
                ]);
                Auditoria::registrar(null, 'admin_creado_consola', $usuario);
            });

            $this->info("Administrador \"{$usuario}\" creado con código {$codigo}.");
        }

        $this->line("Contraseña temporal: {$clave}");
        $this->line('Se pedirá cambiarla al primer ingreso.');

        return self::SUCCESS;
    }
}
```

- [ ] **Paso 5: Ejecutar y verificar que pasa** — `php artisan test tests/Feature/Consola` → PASS.

- [ ] **Paso 6: Calidad y commit**

```bash
./vendor/bin/pint && ./vendor/bin/phpstan analyse
git add app/Console/Commands tests/Feature/Consola
git commit -m "feat(F2.7): comandos campana:instalar y campana:crear-admin" -m "Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

## Tarea 10: Cierre de fase (documentación, DoD y verificación en vivo)

**Archivos:**
- Modificar: `doc/07-plan-de-desarrollo.md`, `doc/03-arquitectura-y-stack.md`, `CLAUDE.md` (§3 versiones)

- [ ] **Paso 1: Documentación**
  - doc 07, F2, línea "Pruebas": quitar T-104 y agregar "(T-104 pasa a F5: requiere restablecer clave; T-105 se cubre por `UsuarioActivo` y F5 la repite vía `UsuarioController@update`)".
  - doc 03 §2 y `CLAUDE.md` §3: "Laravel 13 (13.35 instalado)", "Inertia.js 3". En doc 03 ADR-08 agregar: "Inactividad: la aplica el *handler* de sesión de Laravel (`last_activity` + `SESSION_LIFETIME`); limpieza horaria con `Sesiones::limpiarVencidas` en el *scheduler*."

- [ ] **Paso 2: Puerta de calidad completa**

```bash
./vendor/bin/pint --test && ./vendor/bin/phpstan analyse && npm run lint && npm run types && npm run build && php artisan test
```

Expected: todo en verde. Registrar el número de pruebas.

- [ ] **Paso 3: Flujo en vivo (DoD extra de doc 07)**

```bash
php artisan migrate:fresh --seed
php artisan campana:instalar      # anotar la clave temporal impresa
rm -f public/hot && npm run build && php artisan serve --host=0.0.0.0 --port=8000
```

Verificar a 360 × 740 y en escritorio:
1. `/` sin sesión ⇒ login **sin** mensaje; foco en "Usuario".
2. Clave errada ⇒ "Usuario o contraseña incorrectos." dentro del formulario.
3. Clave temporal ⇒ "Cambiar contraseña" con el aviso informativo; nuevas que no coinciden ⇒ "Las contraseñas nuevas no coinciden." sin petición al servidor.
4. Guardar ⇒ queda en `/` (dashboard provisional).
5. "Salir" desde la pantalla de cambio funciona.
6. Consola del navegador: cero violaciones de CSP; inputs de 48 px y fuente de 16 px (sin zoom en iOS).
7. Celular real en la misma red — repetir 1–4. Si WSL no es accesible desde la red local, dejar esta verificación para staging (F16) y anotarlo en el PR.

- [ ] **Paso 4: Commit de cierre**

```bash
git add doc CLAUDE.md
git commit -m "docs(F2): versiones reales, convención de errores y T-104 en F5" -m "Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

- [ ] **Paso 5:** usar superpowers:finishing-a-development-branch para decidir merge a `main` o PR.

---

## Autorrevisión (hecha al redactar)

- **Cobertura de la spec:** RF-AUT-01 → T3 · RF-AUT-02 → T2 (401/redirect), T4 (inactividad, 3 días, usuario activo, limpieza) · RF-AUT-03 → T4 · RF-AUT-04/05 → T7 · RF-AUT-06 → T5 · RF-AUT-07 → ya en F1 (`ClaveTemporal`), usado en T9 · RF-AUT-08/09 → T9 · RN-05 → T2, T5 · RN-16 → T5 · RN-17 → T2 · RNF-04 → T1 (Argon2id), T8 · doc 07 F2 tareas 1–12 → T1–T9 (la 1 ya estaba hecha en F0/F1: `config/auth.php` con provider `usuarios`, `HASH_DRIVER=argon2id` en `.env.example`). T-001 T4 · T-002 T3 · T-003 T7 · T-004 T8 · T-105 T4 · T-104 → F5 (decidido).
- **Nombres consistentes:** `Acceso::ingresar/cambiarClave`, `Sesiones::cerrarDe/terminar/limpiarVencidas`, `Respuestas::SESION_TERMINADA/SIN_PERMISO/ERROR_INESPERADO/json`, alias `usuario.activo`, `limite.sesion`, `clave.cambiada`, `rol`, rutas `login`, `login.store`, `logout`, `clave.edit`, `clave.update`, `inicio`, clave de sesión `login_en`, prop `mensaje`, props compartidas `app`, `yo`.
- **Foco de revisión → pruebas:** 1 → T2 "vuelve a la página de la visita Inertia…" · 2 → T2 "sin sesión una visita Inertia…/carga completa…", T4 "un envío Inertia con la sesión vencida…" · 3 → T8 "toma la IP real solo detrás del proxy local" · 4 → T3 "ingresa sin distinguir mayúsculas…", "campos vacíos…" · 5 → T7 "guarda la nueva clave…" (Ñandú2026x).
