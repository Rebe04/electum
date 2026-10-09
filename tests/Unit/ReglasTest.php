<?php

declare(strict_types=1);

use App\Concerns\ReglasDeClave;
use App\Concerns\ReglasDePersona;
use App\Rules\ClaveSegura;
use App\Rules\Mesas;
use Illuminate\Support\Facades\Validator;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\PotentiallyTranslatedString;
use Illuminate\Translation\Translator;
use Tests\TestCase;

uses(TestCase::class);

/**
 * @param  array<int, mixed>  $reglas
 * @return array<int, mixed> mensajes de error de un campo
 */
function erroresDe(string $campo, mixed $valor, array $reglas): array
{
    return Validator::make([$campo => $valor], [$campo => $reglas])->errors()->get($campo);
}

function conReglas(): ReglasDePrueba
{
    return new ReglasDePrueba;
}

final class ReglasDePrueba
{
    use ReglasDeClave;
    use ReglasDePersona;

    /** @return array<int, mixed> */
    public function cedula(): array
    {
        return $this->reglasCedula();
    }

    /** @return array<int, mixed> */
    public function telefono(bool $requerido = true): array
    {
        return $this->reglasTelefono($requerido);
    }

    /** @return array<int, mixed> */
    public function nombre(): array
    {
        return $this->reglasNombre();
    }

    /** @return array<int, mixed> */
    public function clave(): array
    {
        return $this->reglasClave();
    }
}

it('valida la cédula con reglas nativas (RN-06)', function (mixed $valor, bool $valida) {
    expect(erroresDe('cedula', $valor, conReglas()->cedula()) === [])->toBe($valida);
})->with([
    ['1122334455', true],
    ['123', true],
    ['12', false],
    ['123456789012', false],
    ['12a45', false],
    ['', false],
]);

it('valida el teléfono con reglas nativas (RN-07)', function (mixed $valor, bool $requerido, bool $valida) {
    expect(erroresDe('telefono', $valor, conReglas()->telefono($requerido)) === [])->toBe($valida);
})->with([
    ['3105551234', true, true],
    ['1234567', true, true],
    ['123456', true, false],
    ['31055512345', false, false],
    ['', true, false],
    ['', false, true],
]);

it('valida el nombre con reglas nativas (RN-08)', function (mixed $valor, bool $valida) {
    expect(erroresDe('nombre_completo', $valor, conReglas()->nombre()) === [])->toBe($valida);
})->with([
    ['Ana María', true],
    ['Ana', false],
    ['', false],
    [str_repeat('a', 121), false],
]);

it('usa el nombre en español del campo en los mensajes', function () {
    expect(erroresDe('cedula', '', conReglas()->cedula())[0])->toContain('cédula');
});

it('entrega las reglas de clave nueva', function () {
    expect(erroresDe('nueva', 'AdminNueva2026', conReglas()->clave()))->toBe([])
        ->and(erroresDe('nueva', '', conReglas()->clave()))->not->toBe([]);
});

it('valida las mesas "1, 2, 5-7" (RF-TES-02)', function (string $texto, ?int $puesto, ?string $mensaje) {
    $errores = erroresDe('mesas', $texto, [new Mesas(mesasDelPuesto: $puesto)]);

    expect($errores === [] ? null : $errores[0])->toBe($mensaje);
})->with([
    ['1, 2, 5-7', 10, null],
    ['', 10, null],
    ['1, a', 10, 'Mesas: "a" no es válido. Use números separados por coma, por ejemplo 1, 2, 5-7.'],
    ['0', 10, 'Mesas: el rango "0" no es válido.'],
    ['3-1', 10, 'Mesas: el rango "3-1" no es válido.'],
    ['11', 10, 'Este puesto tiene 10 mesas. Revise los números de mesa.'],
    ['1-61', null, 'Demasiadas mesas para un solo testigo.'],
]);

// Desaparece en la Tarea 8 junto con Acceso::cambiarClave.
function errorDeClaveSegura(mixed $valor): ?string
{
    $error = null;
    (new ClaveSegura)->validate('campo', $valor, function (string $mensaje) use (&$error): PotentiallyTranslatedString {
        $error = $mensaje;

        return new PotentiallyTranslatedString($mensaje, new Translator(new ArrayLoader, 'es'));
    });

    return $error;
}

it('valida la contraseña nueva', function (string $valor, ?string $error) {
    expect(errorDeClaveSegura($valor))->toBe($error);
})->with([
    ['AdminNueva2026', null],
    ['ñandú2026', null],
    ['Corta1', 'La contraseña debe tener al menos 8 caracteres.'],
    [str_repeat('a1', 101), 'La contraseña es demasiado larga.'],
    ['solamenteletras', 'La contraseña debe combinar letras y números.'],
    ['12345678', 'La contraseña debe combinar letras y números.'],
]);
