<?php

declare(strict_types=1);

// Textos del Día de la elección (RF-DIA-01…09).
return [
    'sin_testigo' => 'Su usuario no tiene un testigo activo. Comuníquese con la coordinación.',
    'mesa_no_permitida' => 'La mesa :input no está entre sus mesas.',
    'sin_candidatos' => 'La coordinación aún no ha cargado los candidatos del E-14.',
    'detalle' => ':puesto mesa :mesa',
    'campos' => [
        'mesa' => 'mesa',
        'cliente_id' => 'identificador del envío',
        'sufragantes' => 'el total de sufragantes (E-11)',
        'votos_urna' => 'el total de votos en la urna',
        'blanco' => 'los votos en blanco',
        'nulos' => 'los votos nulos',
        'no_marcados' => 'los votos no marcados',
        'votos_de' => 'los votos de :candidato',
        'observaciones' => 'observaciones',
        'foto' => 'foto',
    ],
    'alertas' => [
        'suma' => 'La suma de votos (:suma) no coincide con los votos en la urna (:urna).',
        'sufragantes' => 'Hay más votos en la urna (:urna) que sufragantes (:sufragantes).',
        'distinto' => 'Otro testigo reportó cifras distintas para esta misma mesa.',
    ],
];
