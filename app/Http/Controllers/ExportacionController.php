<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Informes\ExportarInforme;
use App\Enums\TipoInforme;
use App\Models\Usuario;
use App\Support\FiltrosInforme;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportacionController extends Controller
{
    /** RF-INF-04: un informe o `completo` (sup.); un tipo no permitido para el rol no existe (404). */
    public function __invoke(Request $request, string $tipo, ExportarInforme $exportar): StreamedResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $informe = $tipo === 'completo' ? null : TipoInforme::tryFrom($tipo);

        abort_if($tipo !== 'completo' && ($informe === null || ! $informe->permitidoPara($quien)), 404);

        return $exportar->handle($quien, $informe, FiltrosInforme::desde($request, $quien));
    }
}
