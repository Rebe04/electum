<?php

declare(strict_types=1);

namespace App\Actions\DiaE;

use App\Events\ReporteMesaEnviado;
use App\Models\ReporteMesa;
use App\Models\ReporteVoto;
use App\Models\Testigo;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Guarda el E-14 de una mesa (RF-DIA-04): uno por testigo, puesto y mesa; una corrección lo
 * reemplaza con sus votos. La foto queda en el disco privado tal como llega (el celular ya la
 * redujo y le quitó los metadatos); la anterior se borra al confirmar y la nueva, si algo falla.
 */
final class ReportarMesa
{
    public const string CARPETA = 'e14';

    /**
     * @param  array{mesa: int, cliente_id: string, sufragantes: int|null, votos_urna: int, blanco: int, nulos: int, no_marcados: int, observaciones: string|null}  $datos
     * @param  array<int, int>  $votos  votos por id de candidato
     * @return array{0: ReporteMesa, 1: bool} el reporte (`wasRecentlyCreated` si es nuevo) y si era un reintento
     *
     * @throws ValidationException si es el primer reporte de la mesa y no trae foto
     */
    public function handle(Usuario $por, Testigo $testigo, array $datos, array $votos, ?UploadedFile $foto): array
    {
        $ruta = $foto === null ? null : $this->guardarFoto($foto);

        try {
            [$reporte, $anterior, $repetido] = DB::transaction(fn (): array => $this->guardar($por, $testigo, $datos, $votos, $ruta));
        } catch (Throwable $e) {
            $this->borrar($ruta);

            throw $e;
        }

        if ($repetido) {
            $this->borrar($ruta);

            return [$reporte, true];
        }

        $this->borrar($anterior);

        return [$reporte, false];
    }

    /**
     * @param  array{mesa: int, cliente_id: string, sufragantes: int|null, votos_urna: int, blanco: int, nulos: int, no_marcados: int, observaciones: string|null}  $datos
     * @param  array<int, int>  $votos
     * @return array{0: ReporteMesa, 1: string|null, 2: bool} el reporte, la foto que reemplazó y si era un reintento
     */
    private function guardar(Usuario $por, Testigo $testigo, array $datos, array $votos, ?string $ruta): array
    {
        // Con el testigo bloqueado, sus envíos van de uno en uno: dos reintentos simultáneos del
        // mismo reporte no lo duplican y dos primeros envíos de la misma mesa no chocan.
        Testigo::query()->whereKey($testigo->id)->lockForUpdate()->firstOrFail();

        $previo = ReporteMesa::query()->where('testigo_id', $testigo->id)->where('cliente_id', $datos['cliente_id'])->first();

        if ($previo !== null) {
            return [$previo, null, true];
        }

        $reporte = ReporteMesa::query()
            ->where('testigo_id', $testigo->id)
            ->where('puesto_id', $testigo->puesto_id)
            ->where('mesa', $datos['mesa'])
            ->first();
        $anterior = null;

        if ($reporte === null) {
            if ($ruta === null) {
                throw ValidationException::withMessages(['foto' => __('validation.required', ['attribute' => __('dia.campos.foto')])]);
            }

            $reporte = ReporteMesa::query()->create([
                ...$datos,
                'testigo_id' => $testigo->id,
                'puesto_id' => $testigo->puesto_id,
                'foto' => $ruta,
                'enviado_por' => $por->id,
            ]);
        } else {
            $anterior = $ruta === null ? null : $reporte->foto;
            $reporte->update([...$datos, 'foto' => $ruta ?? $reporte->foto, 'enviado_por' => $por->id, 'actualizado_en' => now()]);
            $reporte->votos()->delete();
        }

        ReporteVoto::query()->insert(array_map(
            fn (int $candidato, int $cantidad): array => ['reporte_id' => $reporte->id, 'candidato_id' => $candidato, 'votos' => $cantidad],
            array_keys($votos),
            $votos,
        ));

        // La auditoría va en la misma transacción: si no se puede escribir, el reporte tampoco queda
        // y el reintento de la cola lo vuelve a intentar completo.
        ReporteMesaEnviado::dispatch($por, $reporte, ! $reporte->wasRecentlyCreated);

        return [$reporte, $anterior, false];
    }

    /** Nombre al azar con la extensión del tipo real del archivo (jpg, png o webp). */
    private function guardarFoto(UploadedFile $foto): string
    {
        $extension = match ($foto->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
        $nombre = bin2hex(random_bytes(16)).'.'.$extension;
        Storage::disk('local')->putFileAs(self::CARPETA, $foto, $nombre);

        return self::CARPETA.'/'.$nombre;
    }

    private function borrar(?string $ruta): void
    {
        if ($ruta !== null) {
            Storage::disk('local')->delete($ruta);
        }
    }
}
