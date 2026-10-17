<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Referidos\RevisarCedula;
use App\Http\Requests\Referidos\VerificarCedulaRequest;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;

final class VerificarCedulaController extends Controller
{
    /**
     * RF-REF-04: solo el estado (nuevo, duplicado o propio), nunca quién tiene la cédula. Al
     * editar se excluye el registro y se evalúa contra su líder; un registro fuera del alcance
     * responde 404 (RN-05).
     */
    public function __invoke(VerificarCedulaRequest $request, RevisarCedula $revisarCedula): JsonResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $excluido = $request->excluir() === null
            ? null
            : Referido::query()->visiblePara($quien)->findOrFail($request->excluir());

        $estado = $revisarCedula->handle($request->cedula(), $excluido->lider_id ?? $quien->id, $excluido?->id);

        return response()->json(['estado' => $estado]);
    }
}
