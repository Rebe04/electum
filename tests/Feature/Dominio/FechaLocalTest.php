<?php

declare(strict_types=1);

use App\Support\FechaLocal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\travelTo;

// RN-10: se guarda en UTC, se muestra en America/Bogota (UTC-5, sin horario de verano).

it('muestra una fecha UTC en hora de Colombia', function () {
    expect(FechaLocal::formato(CarbonImmutable::parse('2026-03-01 03:30:00', 'UTC')))->toBe('2026-02-28 22:30:00')
        ->and(FechaLocal::formato(null))->toBeNull();
});

it('calcula "hoy" con la fecha local', function () {
    travelTo(CarbonImmutable::parse('2026-03-01 04:59:59', 'UTC'));
    expect(FechaLocal::hoy())->toBe('2026-02-28');

    travelTo(CarbonImmutable::parse('2026-03-01 05:00:00', 'UTC'));
    expect(FechaLocal::hoy())->toBe('2026-03-01');
});

it('agrupa por día local en PostgreSQL', function () {
    $dia = DB::selectOne('select '.FechaLocal::diaSql("timestamptz '2026-03-01 03:00:00+00'").' as dia');

    expect($dia->dia)->toBe('2026-02-28');
});
