<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Listas\GuardarPuestos;
use App\Actions\Listas\PlantillaPuestos;
use App\Actions\Listas\RevisarPuestos;
use App\Exceptions\ArchivoInvalido;
use App\Http\Requests\Listas\ImportarPuestosRequest;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Cargar puestos desde Excel (RF-LIS-08). */
final class ImportacionPuestoController extends Controller
{
    public function plantilla(PlantillaPuestos $plantilla): StreamedResponse
    {
        return $plantilla->handle();
    }

    /**
     * Revisa el archivo y devuelve la vista previa (flash `importacion_puestos`) o, con `guardar`,
     * lo guarda. El archivo se lee de nuevo en cada paso: nada queda guardado entre ellos.
     */
    public function store(ImportarPuestosRequest $request, RevisarPuestos $revisar, GuardarPuestos $guardar): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $archivo = $request->archivo();

        try {
            $revision = $revisar->handle($archivo->getRealPath(), $archivo->getClientOriginalName());
        } catch (ArchivoInvalido $e) {
            throw ValidationException::withMessages(['archivo' => $e->getMessage()]);
        }

        if (! $request->guardar()) {
            Inertia::flash('importacion_puestos', $revision->paraPantalla());

            return back();
        }

        if ($revision->aGuardar() === 0) {
            throw ValidationException::withMessages(['archivo' => __('listas.importar.nada_que_guardar')]);
        }

        $resultado = $guardar->handle($usuario, $revision, $archivo->getClientOriginalName());
        Inertia::flash('importacion_puestos', $resultado);
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('listas.importar.guardados', $resultado)]);

        return back();
    }
}
