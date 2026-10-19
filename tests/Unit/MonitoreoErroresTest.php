<?php

declare(strict_types=1);

use App\Support\MonitoreoErrores;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\UserDataBag;

// RNF-11: nada de datos personales hacia Sentry.

test('enmascara cédulas, teléfonos, correos y los valores de SQL', function (string $texto, string $esperado) {
    expect(MonitoreoErrores::enmascarar($texto))->toBe($esperado);
})->with([
    'cédula y teléfono' => ['Cédula 1023456789, tel 3001234567', 'Cédula [número], tel [número]'],
    'cédula con puntos' => ['Cédula 1.023.456.789 repetida', 'Cédula [número] repetida'],
    'teléfono con guiones y espacios' => ['Tel 300-123-4567 o 300 123 4567', 'Tel [número] o [número]'],
    'correo' => ['Avisar a ana.perez@correo.co', 'Avisar a [correo]'],
    'números cortos' => ['Mesa 12 del puesto 3', 'Mesa 12 del puesto 3'],
    'SQL de Laravel' => [
        'SQLSTATE[23505]: Unique violation (Connection: pgsql, SQL: insert into referidos (nombre_completo, cedula) values (Ana Pérez, 1023456789))',
        'SQLSTATE[23505]: Unique violation (SQL omitido)',
    ],
    'detalle de PostgreSQL' => [
        'DETAIL:  Key (lider_id, cedula)=(7, 1023456789) already exists.',
        'DETAIL:  Key (lider_id, cedula)=(…) already exists.',
    ],
]);

test('el evento sale sin usuario, extras, cuerpo, cabeceras ni parámetros', function () {
    $evento = Event::createEvent();
    $evento->setUser(UserDataBag::createFromUserIdentifier(7));
    $evento->setExtra(['cedula' => '1023456789']);
    $evento->setRequest([
        'method' => 'POST',
        'url' => 'https://campana.co/registros?buscar=1023456789',
        'headers' => ['cookie' => ['sesion=x']],
        'data' => ['cedula' => '1023456789'],
        'query_string' => 'buscar=1023456789',
    ]);
    $evento->setExceptions([new ExceptionDataBag(new RuntimeException('Falló la cédula 1023456789'))]);
    $evento->setMessage('Cédula %s', ['1023456789'], 'Cédula 1023456789');

    $limpio = MonitoreoErrores::evento($evento);

    expect($limpio->getUser())->toBeNull()
        ->and($limpio->getExtra())->toBe([])
        ->and($limpio->getRequest())->toBe(['method' => 'POST', 'url' => 'https://campana.co/registros'])
        ->and($limpio->getExceptions()[0]->getValue())->toBe('Falló la cédula [número]')
        ->and($limpio->getMessageParams())->toBe([])
        ->and($limpio->getMessageFormatted())->toBe('Cédula [número]');
});

test('las migas de caché se descartan y las demás salen sin valores', function () {
    expect(MonitoreoErrores::miga(new Breadcrumb(Breadcrumb::LEVEL_INFO, Breadcrumb::TYPE_DEFAULT, 'cache', 'Cache hit: login|l-001')))->toBeNull();

    $sql = MonitoreoErrores::miga(new Breadcrumb(
        Breadcrumb::LEVEL_INFO,
        Breadcrumb::TYPE_DEFAULT,
        'db.sql.query',
        'select * from referidos where cedula = ?',
        ['bindings' => ['1023456789'], 'connectionName' => 'pgsql'],
    ));
    $http = MonitoreoErrores::miga(new Breadcrumb(
        Breadcrumb::LEVEL_INFO,
        Breadcrumb::TYPE_HTTP,
        'http',
        null,
        ['url' => 'https://otro.co/consulta?cedula=1023456789', 'nota' => 'tel 3001234567'],
    ));

    expect($sql?->getMetadata())->toBe(['connectionName' => 'pgsql'])
        ->and($http?->getMetadata())->toBe(['url' => 'https://otro.co/consulta', 'nota' => 'tel [número]']);
});

test('las migas de los logs salen sin su contexto y las HTTP sin la consulta', function () {
    $log = MonitoreoErrores::miga(new Breadcrumb(
        Breadcrumb::LEVEL_WARNING,
        Breadcrumb::TYPE_DEFAULT,
        'log.warning',
        'No se pudo verificar la cédula 1023456789',
        ['cedula' => '1023456789', 'datos' => ['telefono' => '3001234567']],
    ));
    $http = MonitoreoErrores::miga(new Breadcrumb(
        Breadcrumb::LEVEL_INFO,
        Breadcrumb::TYPE_HTTP,
        'http',
        null,
        ['url' => 'https://otro.co/x', 'http.query' => 'cedula=1023456789', 'http.fragment' => 'a', 'status_code' => 200, 'id' => 1023456789, 'datos' => ['x' => 1]],
    ));

    expect($log?->getMetadata())->toBe([])
        ->and($log?->getMessage())->toBe('No se pudo verificar la cédula [número]')
        ->and($http?->getMetadata())->toBe(['url' => 'https://otro.co/x', 'status_code' => '200', 'id' => '[número]']);
});

test('solo salen los contextos técnicos', function () {
    $evento = Event::createEvent();
    $evento->setContext('runtime', ['name' => 'php']);
    $evento->setContext('laravel', ['cedula' => '1023456789']);

    $contextos = MonitoreoErrores::evento($evento)->getContexts();

    expect($contextos['runtime'])->toBe(['name' => 'php'])
        ->and($contextos['laravel'])->toBe(['omitido' => true]);
});
