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
    'exportacion' => 'día E (:n reportes)',
    'hojas' => ['consolidado' => 'Consolidado', 'mesas' => 'Mesas', 'avance' => 'Avance por puesto'],
    'titulos' => [
        'consolidado' => 'Consolidado E-14 — :reportadas de :total mesas — :fecha',
        'mesas' => 'Reportes por mesa — :fecha',
        'avance' => 'Avance por puesto — :fecha',
    ],
    'columnas' => [
        'candidato' => 'Candidato o lista', 'votos' => 'Votos', 'porcentaje' => '% de votos válidos',
        'municipio' => 'Municipio', 'puesto' => 'Puesto', 'mesa' => 'Mesa', 'testigo' => 'Testigo', 'telefono' => 'Teléfono',
        'hora' => 'Hora', 'sufragantes' => 'Sufragantes E-11', 'votos_urna' => 'Votos en la urna', 'blanco' => 'Blanco',
        'nulos' => 'Nulos', 'no_marcados' => 'No marcados', 'principal' => 'Cuenta en consolidado', 'alertas' => 'Alertas',
        'observaciones' => 'Observaciones', 'mesas' => 'Mesas', 'reportadas' => 'Reportadas', 'pendientes' => 'Mesas pendientes',
    ],
    'filas' => [
        'blanco' => 'Votos en blanco', 'nulos' => 'Votos nulos', 'no_marcados' => 'No marcados', 'urna' => 'Total votos en la urna',
        'si' => 'Sí', 'no' => 'No (hay un reporte más reciente)', 'sin_pendientes' => '—', 'sin_mesas' => 'Defina las mesas del puesto',
    ],
    'alertas' => [
        'suma' => 'La suma de votos (:suma) no coincide con los votos en la urna (:urna).',
        'sufragantes' => 'Hay más votos en la urna (:urna) que sufragantes (:sufragantes).',
        'distinto' => 'Otro testigo reportó cifras distintas para esta misma mesa.',
    ],
];
