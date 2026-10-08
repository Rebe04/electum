<?php

declare(strict_types=1);

// Paridad con legacy/referenciados-app/server/config.js: vacío o inválido ⇒ valor por defecto.

/**
 * @param  array<string, string>  $variables
 * @return array<string, mixed>
 */
function cargarCampana(array $variables): array
{
    $anteriores = [];

    foreach ($variables as $clave => $valor) {
        $anteriores[$clave] = $_SERVER[$clave] ?? null;
        $_SERVER[$clave] = $valor;
    }

    try {
        return require __DIR__.'/../../config/campana.php';
    } finally {
        foreach ($anteriores as $clave => $valor) {
            if ($valor === null) {
                unset($_SERVER[$clave]);
            } else {
                $_SERVER[$clave] = $valor;
            }
        }
    }
}

it('interpreta AUTORIZACION_DATOS como el legado', function (string $valor, bool $esperado) {
    expect(cargarCampana(['AUTORIZACION_DATOS' => $valor])['autorizacion_datos'])->toBe($esperado);
})->with([
    ['1', true],
    ['si', true],
    ['Sí', true],
    ['YES', true],
    ['true', true],
    ['', true],
    ['0', false],
    ['no', false],
    ['false', false],
]);

it('usa el valor por defecto si un número es inválido', function () {
    $campana = cargarCampana(['SESION_DIAS_MAXIMO' => 'abc', 'SESION_HORAS_INACTIVIDAD' => '12']);

    expect($campana['sesion_dias_maximo'])->toBe(3)
        ->and($campana['sesion_horas_inactividad'])->toBe(12);
});

it('usa el municipio predeterminado del legado si la variable está vacía', function () {
    expect(cargarCampana(['MUNICIPIO_PREDETERMINADO' => ''])['municipio_predeterminado'])->toBe('Meta/San Martín');
});
