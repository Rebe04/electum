<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Migracion\ImportarLegado;
use App\Exceptions\LegadoInvalido;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * RF-SIS-09 (doc 10): importa la campaña del sistema anterior. Correr primero con `--simular` para
 * revisar el informe antes de la ventana de corte.
 */
#[Signature('legado:importar
    {base : Respaldo de la base del sistema anterior (datos/referenciados.db)}
    {archivos : Carpeta de fotos del sistema anterior (datos/archivos)}
    {--simular : Revisa todo e informa, sin guardar nada ni copiar fotos}')]
#[Description('Importa los datos del sistema anterior (ELECTUM DATA 2.0.0, SQLite)')]
final class LegadoImportar extends Command
{
    public function handle(ImportarLegado $importar): int
    {
        $simular = (bool) $this->option('simular');

        try {
            $informe = $importar->handle($this->input()->string('base')->value(), $this->input()->string('archivos')->value(), $simular);
        } catch (LegadoInvalido $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info(__($simular ? 'legado.informe.simulacion' : 'legado.informe.listo'));

        $this->table(
            [__('legado.informe.tabla'), __('legado.informe.anterior'), __('legado.informe.aqui')],
            collect($informe->conteos)->map(fn (array $par, string $tabla): array => [__('legado.tablas.'.$tabla), ...$par])->values()->all(),
        );

        $this->line(__('legado.informe.cifras'));
        $this->table(
            ['', __('legado.informe.anterior'), __('legado.informe.aqui')],
            collect($informe->cifras)->map(fn (array $par, string $cifra): array => [__('legado.cifras.'.$cifra), ...$par])->values()->all(),
        );
        $this->info(__('legado.informe.coinciden'));

        $this->line(__('legado.informe.fotos', ['copiadas' => $informe->fotosCopiadas, 'total' => $informe->fotos]));
        $this->line(__('legado.informe.claves'));

        $this->newLine();
        $this->line(__('legado.informe.avisos'));
        $avisos = $informe->todosLosAvisos();

        foreach ($avisos === [] ? [__('legado.informe.sin_avisos')] : $avisos as $aviso) {
            $this->warn('  · '.$aviso);
        }

        return self::SUCCESS;
    }
}
