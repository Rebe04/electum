<?php

declare(strict_types=1);

use App\Rules\Cedula;
use App\Rules\ClaveSegura;
use App\Rules\CodigoUsuario;
use App\Rules\Telefono;
use App\Rules\TextoNormalizado;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\PotentiallyTranslatedString;
use Illuminate\Translation\Translator;

// Mensajes literales de doc 02 (RN-06…RN-08, RF-USU-01, RF-AUT-05).

function errorDe(ValidationRule $regla, mixed $valor): ?string
{
    $error = null;
    $regla->validate('campo', $valor, function (string $mensaje) use (&$error): PotentiallyTranslatedString {
        $error = $mensaje;

        return new PotentiallyTranslatedString($mensaje, new Translator(new ArrayLoader, 'es'));
    });

    return $error;
}

it('valida la cédula', function (mixed $valor, ?string $error) {
    expect(errorDe(new Cedula, $valor))->toBe($error);
})->with([
    ['1.122.334.455', null],
    ['0012', null],
    ['', 'El campo "Cédula" es obligatorio.'],
    [' . - ', 'El campo "Cédula" es obligatorio.'],
    ['12', 'La cédula debe tener solo números (entre 3 y 11 dígitos).'],
    ['123456789012', 'La cédula debe tener solo números (entre 3 y 11 dígitos).'],
    ['12a45', 'La cédula debe tener solo números (entre 3 y 11 dígitos).'],
]);

it('valida el teléfono', function (mixed $valor, bool $requerido, ?string $error) {
    expect(errorDe(new Telefono($requerido), $valor))->toBe($error);
})->with([
    ['310 555 1234', true, null],
    ['+57 300 123 4567', true, null],
    ['', true, 'El campo "Teléfono" es obligatorio.'],
    ['', false, null],
    ['123456', true, 'El teléfono debe tener entre 7 y 10 dígitos.'],
    ['31055512345', false, 'El teléfono debe tener entre 7 y 10 dígitos.'],
]);

it('valida el texto normalizado', function (mixed $valor, ?string $error) {
    expect(errorDe(new TextoNormalizado('Nombre completo', 120, 5), $valor))->toBe($error);
})->with([
    ['  Ana   María ', null],
    ['   ', 'El campo "Nombre completo" es obligatorio.'],
    ['Ana', 'El campo "Nombre completo" es demasiado corto.'],
    [str_repeat('a', 121), 'El campo "Nombre completo" es demasiado largo (máximo 120 caracteres).'],
]);

it('permite texto opcional vacío', function () {
    expect(errorDe(TextoNormalizado::opcional('Mesa', 10), ''))->toBeNull()
        ->and(errorDe(TextoNormalizado::opcional('Mesa', 10), '12345678901'))
        ->toBe('El campo "Mesa" es demasiado largo (máximo 10 caracteres).');
});

it('valida el código de usuario en mayúsculas', function (string $valor, ?string $error) {
    expect(errorDe(new CodigoUsuario, $valor))->toBe($error);
})->with([
    ['l-001', null],
    ['ABC123', null],
    ['-L1', 'El código solo puede tener letras, números y guiones (máximo 20).'],
    ['L 001', 'El código solo puede tener letras, números y guiones (máximo 20).'],
    [str_repeat('A', 21), 'El código solo puede tener letras, números y guiones (máximo 20).'],
]);

it('normaliza el código a mayúsculas', function () {
    expect(CodigoUsuario::normalizar('  l-002 '))->toBe('L-002');
});

it('valida la contraseña nueva', function (string $valor, ?string $error) {
    expect(errorDe(new ClaveSegura, $valor))->toBe($error);
})->with([
    ['AdminNueva2026', null],
    ['ñandú2026', null],
    ['Corta1', 'La contraseña debe tener al menos 8 caracteres.'],
    [str_repeat('a1', 101), 'La contraseña es demasiado larga.'],
    ['solamenteletras', 'La contraseña debe combinar letras y números.'],
    ['12345678', 'La contraseña debe combinar letras y números.'],
]);
