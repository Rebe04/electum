<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Listas\AgregarElementos;
use App\Actions\Listas\EliminarElemento;
use App\Http\Controllers\Concerns\RespondeListas;
use App\Http\Requests\Listas\ActualizarPuestoRequest;
use App\Http\Requests\Listas\AgregarDeMunicipioRequest;
use App\Models\Puesto;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;

/** Puestos de votación (RF-LIS-02 a RF-LIS-04). */
final class PuestoController extends Controller
{
    use RespondeListas;

    public function store(AgregarDeMunicipioRequest $request, AgregarElementos $agregar): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return $this->agregados($agregar->handle($usuario, Puesto::class, $request->nombres(), [
            'municipio_id' => $request->integer('municipio_id'),
        ]));
    }

    public function update(ActualizarPuestoRequest $request, Puesto $puesto): RedirectResponse
    {
        $puesto->update($request->validated());

        return $this->aviso(__('listas.guardado'));
    }

    public function destroy(Puesto $puesto, EliminarElemento $eliminar): RedirectResponse
    {
        $eliminar->handle($puesto);

        return $this->aviso(__('listas.eliminado', ['nombre' => $puesto->nombre]));
    }
}
