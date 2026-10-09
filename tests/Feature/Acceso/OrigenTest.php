<?php

declare(strict_types=1);

use App\Models\Usuario;

use function Pest\Laravel\assertGuest;
use function Pest\Laravel\withHeaders;

describe('RNF-04 Peticiones desde otro sitio', function () {
    beforeEach(fn () => activarCsrf());

    it('rechaza con 419 un envío cuyo origen es otro sitio', function () {
        ingresarComo(Usuario::factory()->create());

        withHeaders(['Origin' => 'https://malicioso.com', 'Sec-Fetch-Site' => 'cross-site'])
            ->postJson(route('logout'))
            ->assertStatus(419);
    });

    it('acepta un envío del mismo origen', function () {
        ingresarComo(Usuario::factory()->create());

        withHeaders(['Sec-Fetch-Site' => 'same-origin'])
            ->postJson(route('logout'))
            ->assertRedirect(route('login'));

        assertGuest();
    });
});
