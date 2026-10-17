<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Referidos\RegistrarReferido;
use App\Http\Requests\Referidos\RegistrarReferidoRequest;
use App\Models\Barrio;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Usuario;
use App\Support\Colacion;
use App\Support\MunicipioPredeterminado;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class ReferidoController extends Controller
{
    /**
     * RF-REF-03, RF-REF-11: formulario con los puestos y barrios activos. La lista completa de
     * municipios llega diferida y el navegador la conserva entre visitas. La URL de la
     * Registraduría y la autorización de datos son props compartidas (`app`).
     */
    public function create(): Response
    {
        return Inertia::render('Registrar/Create', [
            'catalogos' => [
                'puestos' => Puesto::query()->activos()->orderByRaw(Colacion::es('nombre'))
                    ->get(['id', 'nombre', 'municipio_id', 'mesas']),
                'barrios' => Barrio::query()->activos()->orderByRaw(Colacion::es('nombre'))->get(['id', 'nombre']),
                'municipio_predeterminado' => MunicipioPredeterminado::id(),
            ],
            'municipios' => Inertia::defer(fn () => Municipio::query()->alfabetico()->get(['id', 'departamento', 'nombre']))->once(),
        ]);
    }

    /** RF-REF-03: a nombre de quien registra; el formulario se limpia al volver. */
    public function store(RegistrarReferidoRequest $request, RegistrarReferido $registrar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        ['duplicado' => $duplicado] = $registrar->handle($quien, $request->datos(), $request->autorizoDatos(), $request->confirmaDuplicado());

        Inertia::flash('toast', $duplicado
            ? ['tipo' => 'aviso', 'mensaje' => __('referidos.registrado_duplicado')]
            : ['tipo' => 'exito', 'mensaje' => __('referidos.registrado')]);

        return back();
    }
}
