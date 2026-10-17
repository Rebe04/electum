<?php

declare(strict_types=1);

namespace App\Actions\Informes;

use App\Enums\TipoInforme;
use App\Events\ExportacionGenerada;
use App\Models\Barrio;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Usuario;
use App\Queries\Informes;
use App\Support\Excel\LibroExcel;
use App\Support\FechaLocal;
use App\Support\FiltrosInforme;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exporta un informe o todos (`completo`) a Excel con los filtros (RF-INF-04): una hoja por informe,
 * con las mismas filas y el mismo orden que la pantalla, y el título con la campaña, la hora local y
 * quien la generó. Al terminar la descarga se audita (evento ExportacionGenerada).
 */
final class ExportarInforme
{
    /** Si la descarga no termina (p. ej. el proceso muere), el bloqueo se suelta solo después de esto. */
    private const int SEGUNDOS_MAXIMOS = 300;

    public function __construct(
        private readonly Informes $informes,
        private readonly LibroExcel $libro,
    ) {}

    /** @param  TipoInforme|null  $tipo  null = todos los que el rol puede exportar */
    public function handle(Usuario $quien, ?TipoInforme $tipo, FiltrosInforme $filtros): StreamedResponse
    {
        $ahora = CarbonImmutable::now(FechaLocal::zona());
        $nombre = $tipo->value ?? 'completo';
        $tipos = $tipo === null ? TipoInforme::exportablesPara($quien) : [$tipo];
        $detalleFiltros = $this->describir($filtros);

        $hojas = (function () use ($tipos, $quien, $filtros, $ahora) {
            foreach ($tipos as $informe) {
                yield $this->informes->tabla($informe, $quien, $filtros)->hoja(__('informes.titulo_hoja', [
                    'titulo' => $informe->titulo(),
                    'campana' => config('app.name'),
                    'fecha' => $ahora->format('Y-m-d H:i'),
                    'codigo' => $quien->codigo,
                ]));
            }
        })();

        // Una descarga a la vez por usuario: cada una puede leer toda la base.
        $candado = Cache::lock("exportacion:{$quien->id}", self::SEGUNDOS_MAXIMOS);
        abort_unless($candado->get(), 429, __('informes.exportacion_en_curso'));

        return $this->libro->descargar(
            "referenciados-{$nombre}-{$ahora->toDateString()}.xlsx",
            $hojas,
            fn (int $filas) => ExportacionGenerada::dispatch($quien, "{$nombre}: {$filas} filas; {$detalleFiltros}"),
            function () use ($candado): void {
                $candado->release();
            },
        );
    }

    /** "filtros: municipio=Granada (Meta), líder=L-003" o "sin filtros" (RF-INF-04). */
    private function describir(FiltrosInforme $filtros): string
    {
        $partes = array_filter([
            'municipio' => $filtros->municipio === null ? null : (Municipio::query()->find($filtros->municipio)->etiqueta ?? "#{$filtros->municipio}"),
            'barrio' => $filtros->barrio === null ? null : (Barrio::query()->whereKey($filtros->barrio)->value('nombre') ?? "#{$filtros->barrio}"),
            'puesto' => $filtros->puesto === null ? null : (Puesto::query()->whereKey($filtros->puesto)->value('nombre') ?? "#{$filtros->puesto}"),
            'líder' => $filtros->lider === null ? null : (Usuario::query()->whereKey($filtros->lider)->value('codigo') ?? "#{$filtros->lider}"),
            'coordinador' => $filtros->coordinador === null ? null : (Usuario::query()->whereKey($filtros->coordinador)->value('codigo') ?? "#{$filtros->coordinador}"),
        ], fn (?string $valor): bool => $valor !== null);

        if ($partes === []) {
            return 'sin filtros';
        }

        return 'filtros: '.implode(', ', array_map(fn (string $clave, string $valor): string => "{$clave}={$valor}", array_keys($partes), $partes));
    }
}
