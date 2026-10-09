<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\Support\Cliente;
use Tests\Support\Entorno;

beforeEach(function () {
    Route::middleware('web')->get('/_prueba/contar', function () {
        $n = (int) session('n', 0) + 1;
        session(['n' => $n]);

        return response((string) $n);
    });
});

it('cada cliente conserva su propia sesión en la base de datos', function () {
    $a = new Cliente;
    $b = new Cliente;

    expect($a->pagina('/_prueba/contar')->getContent())->toBe('1')
        ->and($a->pagina('/_prueba/contar')->getContent())->toBe('2')
        ->and($b->pagina('/_prueba/contar')->getContent())->toBe('1')
        ->and($a->idSesion())->not->toBe($b->idSesion())
        ->and(DB::table('sessions')->count())->toBe(2);
});

it('cifra las contraseñas con Argon2id (ADR-09)', function () {
    expect(Hash::make('Clave12345'))->toStartWith('$argon2id$');
});

it('usa Argon2id aunque el entorno no defina HASH_DRIVER (ADR-09)', function () {
    expect(Entorno::config('hashing', ['HASH_DRIVER' => null])['driver'])->toBe('argon2id');
});
