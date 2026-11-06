<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Consultas\RegistrarRespuesta;
use App\Http\Requests\Consultas\RegistrarRespuestaRequest;
use App\Models\ConsultaRevision;
use Illuminate\Http\JsonResponse;

/**
 * Respuesta de una consulta desde el celular del encuestador (RF-CON-12), con o sin señal: 201 al
 * crear; 200 con `repetida` en un reintento y con `por_revisar` y su motivo si no se pudo contar
 * (RF-CON-13). En todos los casos, sus respuestas válidas en ese barrio: el celular ya la puede borrar.
 */
final class RespuestaConsultaController extends Controller
{
    public function store(RegistrarRespuestaRequest $request, RegistrarRespuesta $registrar): JsonResponse
    {
        $previa = $request->repetida();
        ['guardada' => $guardada, 'repetida' => $repetida] = $previa !== null
            ? ['guardada' => $previa, 'repetida' => true]
            : $registrar->handle($request->encuestador(), $request->datos());
        $cuerpo = ['hechas' => $registrar->hechas($guardada)];

        if ($repetida) {
            $cuerpo['repetida'] = true;
        }

        if ($guardada instanceof ConsultaRevision) {
            return response()->json([...$cuerpo, 'por_revisar' => true, 'motivo' => $guardada->motivo]);
        }

        return response()->json($cuerpo, $repetida ? 200 : 201);
    }
}
