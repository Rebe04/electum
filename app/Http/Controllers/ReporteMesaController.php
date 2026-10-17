<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\DiaE\ReportarMesa;
use App\Http\Requests\DiaE\ReporteMesaRequest;
use App\Http\Resources\ReporteEnviadoResource;
use App\Models\Usuario;

/** Envío del E-14 desde el celular del testigo (RF-DIA-04), con o sin señal (cola RF-DIA-05). */
final class ReporteMesaController extends Controller
{
    public function store(ReporteMesaRequest $request, ReportarMesa $reportar): ReporteEnviadoResource
    {
        $reporte = $request->repetido();
        $repetido = $reporte !== null;

        if ($reporte === null) {
            /** @var Usuario $usuario */
            $usuario = $request->user();
            [$reporte, $repetido] = $reportar->handle($usuario, $request->testigo(), $request->datos(), $request->votos(), $request->foto());
        }

        return new ReporteEnviadoResource($reporte->load('votos'), $repetido);
    }
}
