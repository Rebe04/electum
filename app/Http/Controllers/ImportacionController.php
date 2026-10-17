<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Importacion\GuardarImportacion;
use App\Actions\Importacion\PlantillaReferidos;
use App\Actions\Importacion\RevisarArchivo;
use App\Exceptions\ArchivoInvalido;
use App\Http\Requests\Importacion\ImportarReferidosRequest;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ImportacionController extends Controller
{
    /** RF-IMP-01: plantilla con las listas de puestos y barrios activos. */
    public function plantilla(PlantillaReferidos $plantilla): StreamedResponse
    {
        return $plantilla->handle();
    }

    /**
     * RF-IMP-02…06: revisa el archivo y devuelve la vista previa (flash `importacion`) o, con
     * `guardar`, lo guarda. El archivo se lee de nuevo en cada paso: nada queda guardado entre ellos.
     */
    public function store(ImportarReferidosRequest $request, RevisarArchivo $revisar, GuardarImportacion $guardar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $archivo = $request->archivo();
        $lider = $request->liderDestino();

        try {
            $revision = $revisar->handle($archivo->getRealPath(), $archivo->getClientOriginalName(), $lider);
        } catch (ArchivoInvalido $e) {
            throw ValidationException::withMessages(['archivo' => $e->getMessage()]);
        }

        if (! $request->guardar()) {
            Inertia::flash('importacion', $revision->paraPantalla($request->marcarDuplicados()));

            return back();
        }

        if ($revision->aGuardar($request->marcarDuplicados()) === []) {
            throw ValidationException::withMessages(['archivo' => __('importacion.nada_que_guardar')]);
        }

        $guardados = $guardar->handle($quien, $lider, $revision, $request->marcarDuplicados(), $request->autorizoDatos(), $archivo->getClientOriginalName());
        Inertia::flash('importacion', ['guardados' => $guardados]);
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('importacion.guardados', ['n' => $guardados])]);

        return back();
    }
}
