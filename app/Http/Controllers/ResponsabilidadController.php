<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Listas\AgregarElementos;
use App\Actions\Listas\EliminarElemento;
use App\Http\Controllers\Concerns\RespondeListas;
use App\Http\Requests\Listas\ActualizarElementoRequest;
use App\Http\Requests\Listas\AgregarElementosRequest;
use App\Models\Responsabilidad;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;

/** Responsabilidades de testigos (RF-LIS-02 a RF-LIS-05). */
final class ResponsabilidadController extends Controller
{
    use RespondeListas;

    public function store(AgregarElementosRequest $request, AgregarElementos $agregar): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return $this->agregados($agregar->handle($usuario, Responsabilidad::class, $request->nombres()));
    }

    public function update(ActualizarElementoRequest $request, Responsabilidad $responsabilidad): RedirectResponse
    {
        $responsabilidad->update($request->validated());

        return $this->aviso(__('listas.guardado'));
    }

    public function destroy(Responsabilidad $responsabilidad, EliminarElemento $eliminar): RedirectResponse
    {
        $eliminar->handle($responsabilidad);

        return $this->aviso(__('listas.eliminado', ['nombre' => $responsabilidad->nombre]));
    }
}
