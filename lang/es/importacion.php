<?php

declare(strict_types=1);

// Textos de la importación desde Excel/CSV (RF-IMP-01…06).
return [
    'campos' => [
        'nombre' => 'Nombre completo',
        'cedula' => 'Cédula',
        'telefono' => 'Teléfono',
        'departamento' => 'Departamento',
        'municipio' => 'Municipio',
        'puesto' => 'Puesto de votación',
        'mesa' => 'Mesa',
        'barrio' => 'Barrio o vereda',
    ],
    'fila' => [
        'falta' => 'falta :campo',
        'nombre' => 'el nombre debe tener entre 5 y 120 caracteres',
        'cedula_numeros' => 'la cédula solo puede tener números',
        'cedula_largo' => 'la cédula debe tener entre 3 y 11 dígitos',
        'telefono_numeros' => 'el teléfono solo puede tener números',
        'telefono_largo' => 'el teléfono debe tener entre 7 y 10 dígitos',
        'municipio_homonimos' => 'hay varios municipios llamados ":municipio"; agregue la columna Departamento',
        'municipio_no_existe' => 'el municipio ":municipio" no existe',
        'municipio_no_existe_en' => 'el municipio ":municipio" no existe en el departamento ":departamento"',
        'puesto_largo' => 'el puesto debe tener entre 2 y 120 caracteres',
        'puesto_no_esta' => 'el puesto ":puesto" no está en la lista de puestos de :municipio',
        'mesa_larga' => 'la mesa no puede tener más de 10 caracteres',
        'barrio_no_esta' => 'el barrio o vereda ":barrio" no está en la lista de la campaña',
        'cedula_repetida' => 'la cédula :cedula está repetida en el archivo (fila :fila)',
    ],
    'nada_que_guardar' => 'No hay registros para guardar.',
    'auditoria' => ':n registros desde :archivo a nombre de :codigo (:errores con error, :duplicados duplicados :como)',
    'marcados' => 'marcados',
    'omitidos' => 'omitidos',
    'guardados' => ':n registros cargados',
    'lider_id' => 'Elija un líder de la lista.',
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
        'filas_con_formato' => 'El archivo tiene filas con formato más allá de la fila :fila. Borre las filas vacías del final (o copie solo los datos a un libro nuevo) y vuelva a cargarlo.',
        'faltan_columnas' => 'Faltan las columnas: :columnas. Use la plantilla de Excel.',
    ],
    'plantilla' => [
        'instrucciones' => [
            'Escriba una persona por fila en la hoja "Referidos", debajo del encabezado. No cambie los nombres de las columnas.',
            'Son obligatorios: nombre completo, cédula, teléfono, municipio, puesto de votación y barrio o vereda. La mesa es opcional.',
            'Departamento: solo hace falta si el municipio no es :municipio (:departamento) y su nombre se repite en otro departamento.',
            'Puesto de votación: si el municipio tiene puestos cargados en la aplicación, escríbalo igual que en la hoja "Puestos". Si no, escriba el nombre del puesto.',
            'Barrio o vereda: escríbalo igual que en la hoja "Barrios".',
            'Escriba la cédula sin puntos. Si una cédula ya está registrada, la aplicación se lo indicará antes de guardar.',
        ],
        'hojas' => ['referidos' => 'Referidos', 'instrucciones' => 'Instrucciones', 'puestos' => 'Puestos', 'barrios' => 'Barrios'],
        'columnas' => ['numero' => '#', 'instruccion' => 'Instrucción', 'mesas' => 'Mesas'],
    ],
];
