<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Agenda\ExportarAgenda;
use App\Models\Usuario;
use App\Queries\InformeAgenda;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class InformeAgendaController extends Controller
{
    /** RF-AGE-09: por responsable y sin programar; ver no se audita. */
    public function index(Request $request, InformeAgenda $informe): Response
    {
        $filtros = InformeAgenda::filtros($request);

        return Inertia::render('Agenda/Informe', ['filtros' => $filtros, ...$informe->datos($filtros)]);
    }

    /** RF-AGE-09: Excel con los filtros, auditado. */
    public function excel(Request $request, ExportarAgenda $exportar): StreamedResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();

        return $exportar->handle($quien, InformeAgenda::filtros($request));
    }
}
