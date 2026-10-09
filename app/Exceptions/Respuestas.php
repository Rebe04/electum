<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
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
            ? self::json((string) (Arr::first(Arr::flatten($e->errors())) ?? self::ERROR_INESPERADO), 400)
            : null);

        $exceptions->render(fn (HttpExceptionInterface $e, Request $request) => $request->expectsJson()
            ? self::json(self::mensajeHttp($e->getStatusCode()), $e->getStatusCode())
            : null);

        $exceptions->render(fn (Throwable $e, Request $request) => match (true) {
            // Una respuesta ya construida (p. ej. desde un middleware) se respeta tal cual.
            $e instanceof HttpResponseException => $e->getResponse(),
            $request->expectsJson() && ! config('app.debug') => self::json(self::ERROR_INESPERADO, 500),
            default => null,
        });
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

        if (in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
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

        // Toda sesión terminada (inactividad, terminar(), auth) descarta el historial cifrado (doc 03 §8).
        Inertia::clearHistory();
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
