<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Referidos\RevisarTelefono;
use App\Http\Requests\Referidos\VerificarTelefonoRequest;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;

final class VerificarTelefonoController extends Controller
{
    /**
     * RF-REF-12: solo si el teléfono está repetido, nunca con quién. Un registro a excluir fuera
     * del alcance responde 404 (RN-05).
     */
    public function __invoke(VerificarTelefonoRequest $request, RevisarTelefono $revisar): JsonResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $excluido = $request->excluir() === null
            ? null
            : Referido::query()->visiblePara($quien)->findOrFail($request->excluir());

        return response()->json(['repetido' => $revisar->handle($request->telefono(), $request->cedula(), $excluido?->id)]);
    }
}
