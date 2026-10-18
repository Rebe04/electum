<?php

declare(strict_types=1);

use App\Support\ClaveHeredada;
use App\Support\Scrypt;

describe('RF-SIS-10 Claves del sistema anterior', function () {
    it('deriva el vector 1 de la RFC 7914', function () {
        expect(bin2hex(Scrypt::derivar('', '', 16, 1, 1, 64)))->toBe(
            '77d6576238657b203b19ca42c18a0497f16b4844e3074ae8dfdffa3fede21442fcd0069ded0948f8326a753a0fc81f17e8d3e0fb2e0d3628cf35e20c38d18906',
        );
    });

    it('verifica una clave hecha por el sistema anterior, también con tildes y emoji', function () {
        expect(ClaveHeredada::verificar('ClaveVieja2026', HEREDADA_CLAVE))->toBeTrue()
            ->and(ClaveHeredada::verificar('ñandú Ü 🗳️', HEREDADA_UNICODE))->toBeTrue()
            ->and(ClaveHeredada::verificar('ClaveVieja2025', HEREDADA_CLAVE))->toBeFalse();
    });

    it('reconoce el formato anterior y nunca acepta uno mal formado', function (string $hash) {
        expect(ClaveHeredada::verificar('ClaveVieja2026', $hash))->toBeFalse();
    })->with([
        'sin partes' => 'scrypt$',
        'sal corta' => 'scrypt$AAECAwQFBgcICQoLDA0O$4qvw1JhLou0tN1PNWnJHYEtCnfMn3klFD4XH9lt6pMHyqaOaH9NFKgMTq2blhZnXMiduH4jP6GmUUukXVUJYNg==',
        'clave derivada corta' => 'scrypt$AAECAwQFBgcICQoLDA0ODw==$4qvw1JhLou0tN1PNWnJHYEtCnfMn3klFD4XH9lt6pMHy',
        'base64 inválido' => 'scrypt$AAECAwQFBgcICQoLDA0ODw==$***',
        'parte de más' => HEREDADA_CLAVE.'$x',
        'otro algoritmo' => '$argon2id$v=19$m=65536,t=4,p=1$abc$def',
    ]);

    it('distingue el formato anterior de un hash de Laravel', function () {
        expect(ClaveHeredada::esHeredada(HEREDADA_CLAVE))->toBeTrue()
            ->and(ClaveHeredada::esHeredada(password_hash('x', PASSWORD_ARGON2ID)))->toBeFalse();
    });
});
