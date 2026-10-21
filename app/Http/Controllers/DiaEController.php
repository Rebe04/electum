<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\DiaE\ExportarDiaE;
use App\Enums\Rol;
use App\Models\ReporteMesa;
use App\Models\Usuario;
use App\Queries\TableroDiaE;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Tablero del Día E para admin y coordinador (RF-DIA-07…09), con el alcance de RN-04. */
final class DiaEController extends Controller
{
    /** Tipo de cada foto según su extensión (la del tipo verificado al recibirla). */
    private const array TIPOS = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    /**
     * La página se refresca cada 30 s (recarga parcial de `tablero`); el detalle de un reporte se
     * pide con `?reporte={id}` (recarga parcial de `reporte`).
     */
    public function index(Request $request, TableroDiaE $tablero): Response
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $reporte = filter_var($request->query('reporte'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return Inertia::render('DiaE/Index', [
            // Solo para el aviso con el enlace a Listas: el candidato no entra a Listas (RN-23).
            'admin' => $quien->rol === Rol::Admin,
            'tablero' => fn (): array => $tablero->calcular($quien),
            'reporte' => fn (): ?array => $reporte === false ? null : $tablero->detalle($quien, $reporte),
        ]);
    }

    /** RF-DIA-09: el Excel con todos los reportes visibles (sin el límite de la lista). */
    public function exportar(Request $request, ExportarDiaE $exportar): StreamedResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();

        return $exportar->handle($quien);
    }

    /** La foto del E-14 nunca es pública: fuera del alcance (o sin archivo) no existe. */
    public function foto(Request $request, int $reporte): StreamedResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $foto = ReporteMesa::query()->visiblePara($quien)->findOrFail($reporte)->foto;
        abort_unless(Storage::disk('local')->exists($foto), 404);

        return Storage::disk('local')->response($foto, null, [
            'Content-Type' => self::TIPOS[pathinfo($foto, PATHINFO_EXTENSION)] ?? 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
