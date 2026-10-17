<?php

declare(strict_types=1);

// Textos de la importación desde Excel/CSV (RF-IMP-01…06).
return [
    'archivo' => [
        'vacio' => 'El archivo está vacío.',
        'xls' => 'Ese es un Excel antiguo (.xls). Ábralo en Excel y guárdelo como "Libro de Excel (.xlsx)" o como CSV.',
        'danado' => 'El archivo está dañado o no se pudo abrir. Vuelva a guardarlo desde Excel.',
        'no_compatible' => 'El formato del archivo no es compatible. Use un Libro de Excel (.xlsx) o un CSV.',
        'sin_hoja' => 'El libro no tiene ninguna hoja con datos.',
        'muy_grande' => 'El archivo es demasiado grande. Divídalo en varios.',
        'sin_encabezado' => 'El archivo no tiene datos.',
        'sin_filas' => 'El archivo no tiene filas debajo del encabezado.',
        'demasiadas_filas' => 'El archivo tiene más de :maximo filas. Divídalo en varios.',
        'faltan_columnas' => 'Faltan las columnas: :columnas. Use la plantilla de Excel.',
    ],
];
