<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Pest\TestSuite;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * Navegador simulado con su propia cookie de sesión.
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
     * @return TestResponse<Response>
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
     * @return TestResponse<Response>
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
     * @return TestResponse<Response>
     */
    public function pagina(string $uri): TestResponse
    {
        return $this->enviar('GET', $uri, [], ['Accept' => 'text/html,application/xhtml+xml']);
    }

    /**
     * Ingresa y, si la clave es temporal, verifica el bloqueo y la cambia.
     */
    public function ingresar(string $usuario, string $clave, ?string $nueva = null): self
    {
        $this->inertia('GET', '/login');
        $login = $this->inertia('POST', '/login', ['usuario' => $usuario, 'password' => $clave]);
        Assert::assertSame('/', self::ruta($login), "El ingreso de «{$usuario}» falló.");

        // Con clave temporal, el inicio lleva a cambiarla.
        if (self::ruta($this->inertia('GET', '/')) === '/cambiar-clave') {
            Assert::assertNotNull($nueva, "«{$usuario}» tiene contraseña temporal: indique la nueva.");
            $this->json('GET', '/')->assertForbidden();
            $this->inertia('PUT', '/cuenta/clave', [
                'current_password' => $clave,
                'password' => $nueva,
                'password_confirmation' => $nueva,
            ])->assertRedirect('/');
        }

        $this->json('GET', '/')->assertOk();

        return $this;
    }

    /**
     * Ruta del redirect («http://host» sin ruta es la raíz); null si la respuesta no redirige.
     *
     * @param  TestResponse<Response>  $respuesta
     */
    private static function ruta(TestResponse $respuesta): ?string
    {
        if (! $respuesta->isRedirect()) {
            return null;
        }

        $ruta = (string) parse_url((string) $respuesta->headers->get('Location'), PHP_URL_PATH);

        return $ruta === '' ? '/' : $ruta;
    }

    public function idSesion(): ?string
    {
        return $this->sesion;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  array<string, string>  $cabeceras
     * @return TestResponse<Response>
     */
    private function enviar(string $metodo, string $uri, array $datos, array $cabeceras): TestResponse
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('auth.driver');
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        app()->forgetInstance('redirect');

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
