<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** RF-SIS-11: la guía de uso del rol de quien la abre (lang/es/ayuda.php) y, al final, lo común. */
final class AyudaController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        /** @var list<array{titulo: string, texto?: string, pasos?: list<string>}> $propias */
        $propias = __("ayuda.{$usuario->rol->value}");
        /** @var list<array{titulo: string, texto?: string, pasos?: list<string>}> $comunes */
        $comunes = __('ayuda.comun');

        return Inertia::render('Ayuda/Index', [
            'intro' => __('ayuda.intro', ['rol' => $usuario->rol->etiqueta()]),
            'secciones' => array_map(fn (array $seccion): array => [
                'titulo' => $seccion['titulo'],
                'texto' => $seccion['texto'] ?? null,
                'pasos' => $seccion['pasos'] ?? [],
            ], [...$propias, ...$comunes]),
        ]);
    }
}
