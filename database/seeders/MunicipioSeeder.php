<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use JsonException;

/**
 * 33 departamentos y 1.105 municipios de Colombia (doc 04 §2.1). Idempotente.
 *
 * Datos: database/data/municipios.json, copiado de legacy/referenciados-app/server/municipios.json.
 * Origen: colombia-json de Marco Vega, licencia MIT.
 */
class MunicipioSeeder extends Seeder
{
    /**
     * @throws JsonException
     */
    public function run(): void
    {
        /** @var list<array{0: string, 1: list<string>}> $datos */
        $datos = json_decode((string) file_get_contents(database_path('data/municipios.json')), true, 512, JSON_THROW_ON_ERROR);

        $filas = [];

        foreach ($datos as [$departamento, $municipios]) {
            foreach ($municipios as $nombre) {
                $filas[] = ['departamento' => $departamento, 'nombre' => $nombre];
            }
        }

        foreach (array_chunk($filas, 500) as $lote) {
            DB::table('municipios')->insertOrIgnore($lote);
        }
    }
}
