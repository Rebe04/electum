<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\MisBarriosResource;
use App\Models\Usuario;
use App\Queries\MisBarrios;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Mis barrios del encuestador (RF-CON-11, RN-18). */
final class MisBarriosController extends Controller
{
    public function __construct(private readonly MisBarrios $misBarrios) {}

    /** La página; el flujo de la consulta es un estado interno (funciona sin señal). */
    public function index(Request $request): Response
    {
        return Inertia::render('MisBarrios/Index', ['datos' => $this->recurso($request)->resolve($request)]);
    }

    /** Lo mismo en JSON: refresco tras enviar y última información para sin señal. */
    public function datos(Request $request): MisBarriosResource
    {
        return $this->recurso($request);
    }

    private function recurso(Request $request): MisBarriosResource
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return new MisBarriosResource($this->misBarrios->de($usuario));
    }
}
