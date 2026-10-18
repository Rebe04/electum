<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Mapas;
use App\Support\Mapas\ValidadorMapa;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Revisa los archivos de mapa antes de publicarlos (RF-MAP-04, doc 04 §7.4). Sin argumento,
 * revisa todos los de public/geo. Termina con error si alguno tiene problemas.
 */
#[Signature('mapas:validar {archivo? : Archivo de mapa; sin él se revisan todos los de public/geo}')]
#[Description('Valida los archivos de mapa de la campaña (formato de doc 04 §7)')]
class MapasValidar extends Command
{
    public function handle(Mapas $mapas, ValidadorMapa $validador): int
    {
        $archivo = $this->argument('archivo');

        if (is_string($archivo)) {
            $ruta = is_file($archivo) ? $archivo : $mapas->carpeta().'/'.ltrim($archivo, '/');

            if (! is_file($ruta)) {
                $this->error(__('mapas.validar.no_existe', ['ruta' => $archivo]));

                return self::FAILURE;
            }

            $rutas = [$archivo => $ruta];
        } else {
            $rutas = collect($mapas->archivos())
                ->mapWithKeys(fn (string $relativa): array => [$relativa => $mapas->carpeta().'/'.$relativa])
                ->all();

            if ($rutas === []) {
                $this->warn(__('mapas.validar.sin_archivos', ['carpeta' => $mapas->carpeta()]));

                return self::SUCCESS;
            }
        }

        $problemas = 0;

        foreach ($rutas as $nombre => $ruta) {
            ['errores' => $errores, 'avisos' => $avisos] = $validador->validar($ruta);

            if ($errores === []) {
                $this->info(__('mapas.validar.sin_problemas', ['archivo' => $nombre]));
            } else {
                $this->error(__('mapas.validar.con_problemas', ['archivo' => $nombre, 'total' => count($errores)]));
            }

            foreach ($errores as $error) {
                $this->line("  ✗ {$error}");
            }

            foreach ($avisos as $aviso) {
                $this->warn("  ! {$aviso}");
            }

            $problemas += count($errores);
        }

        return $problemas === 0 ? self::SUCCESS : self::FAILURE;
    }
}
