<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Listas\AgregarElementos;
use App\Actions\Listas\EliminarElemento;
use App\Http\Controllers\Concerns\RespondeListas;
use App\Http\Requests\Listas\ActualizarBarrioRequest;
use App\Http\Requests\Listas\AgregarDeMunicipioRequest;
use App\Models\Barrio;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;

/** Barrios y veredas (RF-LIS-02 a RF-LIS-04). */
final class BarrioController extends Controller
{
    use RespondeListas;

    public function store(AgregarDeMunicipioRequest $request, AgregarElementos $agregar): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return $this->agregados($agregar->handle($usuario, Barrio::class, $request->nombres(), [
            'municipio_id' => $request->integer('municipio_id'),
        ]));
    }

    public function update(ActualizarBarrioRequest $request, Barrio $barrio): RedirectResponse
    {
        $barrio->update($request->validated());

        return $this->aviso(__('listas.guardado'));
    }

    public function destroy(Barrio $barrio, EliminarElemento $eliminar): RedirectResponse
    {
        $eliminar->handle($barrio);

        return $this->aviso(__('listas.eliminado', ['nombre' => $barrio->nombre]));
    }
}
