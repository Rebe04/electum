<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Listas\AgregarCandidatos;
use App\Actions\Listas\EliminarElemento;
use App\Actions\Listas\MoverCandidato;
use App\Http\Controllers\Concerns\RespondeListas;
use App\Http\Requests\Listas\ActualizarCandidatoRequest;
use App\Http\Requests\Listas\AgregarCandidatosRequest;
use App\Models\Candidato;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;

/** Candidatos y listas del formulario E-14 (RF-LIS-06). */
final class CandidatoController extends Controller
{
    use RespondeListas;

    public function store(AgregarCandidatosRequest $request, AgregarCandidatos $agregar): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return $this->agregados($agregar->handle($usuario, $request->nombres()));
    }

    public function update(ActualizarCandidatoRequest $request, Candidato $candidato, MoverCandidato $mover): RedirectResponse
    {
        $candidato->update($request->safe()->except('mover'));

        if ($request->direccion() !== null) {
            $mover->handle($candidato, $request->direccion());
        }

        return $this->aviso(__('listas.guardado'));
    }

    public function destroy(Candidato $candidato, EliminarElemento $eliminar): RedirectResponse
    {
        $eliminar->handle($candidato);

        return $this->aviso(__('listas.eliminado', ['nombre' => $candidato->nombre]));
    }
}
