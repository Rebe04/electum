<?php

declare(strict_types=1);

use Tests\Support\Entorno;

const VARIABLES_CAMPANA = [
    'MUNICIPIO_PREDETERMINADO', 'AUTORIZACION_DATOS', 'REGISTRADURIA_URL', 'SESION_DIAS_MAXIMO',
    'RESPALDO_CADA_HORAS', 'RESPALDOS_CONSERVAR', 'ADMIN_CLAVE_INICIAL', 'ZONA_HORARIA_LOCAL',
];

/**
 * @param  array<string, string|null>  $variables
 * @return array<string, mixed>
 */
function campanaCon(array $variables = []): array
{
    return Entorno::config('campana', $variables + array_fill_keys(VARIABLES_CAMPANA, null));
}

it('AUTORIZACION_DATOS=false desactiva la casilla', function () {
    expect(campanaCon(['AUTORIZACION_DATOS' => 'false'])['autorizacion_datos'])->toBeFalse()
        ->and(campanaCon(['AUTORIZACION_DATOS' => 'true'])['autorizacion_datos'])->toBeTrue();
});

it('sin variables usa los valores por defecto', function () {
    expect(campanaCon())->toBe([
        'municipio_predeterminado' => 'Meta/San Martín',
        'autorizacion_datos' => true,
        'registraduria_url' => 'https://wsp.registraduria.gov.co/censo/consultar/',
        'sesion_dias_maximo' => 3,
        'respaldo_cada_horas' => 24,
        'respaldos_conservar' => 30,
        'admin_clave_inicial' => '',
        'zona_horaria' => 'America/Bogota',
    ]);
});

it('convierte los números con (int)', function () {
    expect(campanaCon(['SESION_DIAS_MAXIMO' => '5'])['sesion_dias_maximo'])->toBe(5);
});

it('el nombre y la inactividad ya no viven en campana', function () {
    expect(campanaCon())->not->toHaveKeys(['nombre', 'sesion_horas_inactividad']);
});
