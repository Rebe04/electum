<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Consultas\RegistrarRespuesta;
use App\Http\Requests\Consultas\RegistrarRespuestaRequest;
use Illuminate\Http\JsonResponse;

/**
 * Respuesta de una consulta desde el celular del encuestador (RF-CON-12), con o sin señal: 201 al
 * crear; 200 con `repetida` en un reintento. En ambos casos, sus respuestas válidas en ese barrio.
 */
final class RespuestaConsultaController extends Controller
{
    public function store(RegistrarRespuestaRequest $request, RegistrarRespuesta $registrar): JsonResponse
    {
        $previa = $request->repetida();

        if ($previa !== null) {
            return response()->json(['repetida' => true, 'hechas' => $registrar->hechas($previa)]);
        }

        ['respuesta' => $respuesta, 'repetida' => $repetida] = $registrar->handle($request->encuestador(), $request->datos());

        return $repetida
            ? response()->json(['repetida' => true, 'hechas' => $registrar->hechas($respuesta)])
            : response()->json(['hechas' => $registrar->hechas($respuesta)], 201);
    }
}
