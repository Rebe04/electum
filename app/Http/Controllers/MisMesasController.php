<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\MisMesasResource;
use App\Http\Resources\ReportePropioResource;
use App\Models\Testigo;
use App\Models\Usuario;
use App\Queries\DiaE;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Mis mesas del testigo (RF-DIA-01…03). El Gate `reportar-e14` exige su testigo activo. */
final class MisMesasController extends Controller
{
    public function __construct(private readonly DiaE $diaE) {}

    /** La página, con el formulario E-14 como estado interno (funciona sin señal). */
    public function index(Request $request): Response
    {
        return Inertia::render('Mesas/Index', $this->misMesas($request)->resolve($request));
    }

    /** Lo mismo en JSON: refresco tras enviar y última información para sin señal (RF-DIA-05). */
    public function datos(Request $request): MisMesasResource
    {
        return $this->misMesas($request);
    }

    public function show(Request $request, int $mesa): JsonResponse
    {
        $reporte = $this->diaE->reporteDeMesa($this->testigo($request), $mesa);

        return response()->json(['reporte' => $reporte === null ? null : ReportePropioResource::make($reporte)->resolve($request)]);
    }

    private function misMesas(Request $request): MisMesasResource
    {
        $testigo = $this->testigo($request);

        return new MisMesasResource(
            $testigo,
            $this->diaE->mesasPermitidas($testigo),
            $this->diaE->reportesPropios($testigo),
            $this->diaE->candidatosActivos(),
        );
    }

    private function testigo(Request $request): Testigo
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return $this->diaE->testigoDe($usuario) ?? abort(403);
    }
}
