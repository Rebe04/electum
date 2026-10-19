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

it('interpreta AUTORIZACION_DATOS (solo 0/false/no/off la desactivan)', function (?string $valor, bool $esperado) {
    expect(campanaCon(['AUTORIZACION_DATOS' => $valor])['autorizacion_datos'])->toBe($esperado);
})->with([
    [null, true], ['', true], ['0', false], ['false', false], ['FALSE', false], ['no', false], ['off', false],
    ['1', true], ['true', true], ['yes', true], ['on', true], ['si', true], ['sí', true], ['cualquiera', true],
]);

it('sin variables usa los valores por defecto', function () {
    expect(campanaCon())->toBe([
        'municipio_predeterminado' => 'Meta/San Martín',
        'autorizacion_datos' => true,
        'registraduria_url' => 'https://wsp.registraduria.gov.co/censo/consultar/',
        'sesion_dias_maximo' => 3,
        'respaldo_cada_horas' => 24,
        'respaldos_conservar' => 30,
        'respaldos_conservar_local' => 7,
        'admin_clave_inicial' => '',
        'detras_de_cloudflare' => false,
        'sentry_navegador' => null,
        'zona_horaria' => 'America/Bogota',
    ]);
});

it('los enteros inválidos, vacíos o menores que 1 usan el valor por defecto', function (string $valor, int $esperado) {
    expect(campanaCon(['SESION_DIAS_MAXIMO' => $valor, 'RESPALDO_CADA_HORAS' => $valor])['sesion_dias_maximo'])->toBe($esperado)
        ->and(campanaCon(['RESPALDO_CADA_HORAS' => $valor])['respaldo_cada_horas'])->toBe($valor === '5' ? 5 : 24);
})->with([['', 3], ['abc', 3], ['0', 3], ['-2', 3], ['5', 5]]);

it('el nombre y la inactividad ya no viven en campana', function () {
    expect(campanaCon())->not->toHaveKeys(['nombre', 'sesion_horas_inactividad']);
});

it('usa Argon2id aunque el entorno no defina HASH_DRIVER (ADR-09)', function () {
    expect(Entorno::config('hashing', ['HASH_DRIVER' => null])['driver'])->toBe('argon2id');
});
