<?php

declare(strict_types=1);

// Listas: puestos, barrios, responsabilidades y candidatos del E-14 (RF-LIS-01 a RF-LIS-08).
return [
    'agregados' => ':creados agregado(s)',
    'agregados_repetidos' => ':creados agregado(s), :repetidos ya existían',
    'nombres_requeridos' => 'Escriba al menos un nombre (uno por línea).',
    'candidatos_requeridos' => 'Escriba al menos un candidato o lista (uno por línea).',
    'nombre_largo' => 'Cada nombre puede tener hasta :max caracteres: revise ":nombre".',
    'nombre_repetido' => 'Ya hay otro elemento con ese nombre en esta lista.',
    'guardado' => 'Cambios guardados',
    'eliminado' => '":nombre" eliminado',
    'oficiales_agregados' => ':creados agregado(s) de :total',
    'sin_mapa_oficial' => 'No hay mapa oficial para ese municipio.',
    'en_uso' => '":nombre" está en uso: desactívelo para que no aparezca más.',
    // RF-LIS-08: cargar puestos desde Excel.
    'importar' => [
        'puesto_largo' => 'el puesto debe tener hasta :max caracteres',
        'mesas' => 'las mesas deben ser un número entero de 1 a 500',
        'repetido' => 'el puesto ":puesto" de :municipio está repetido en el archivo (fila :fila)',
        'nada_que_guardar' => 'No hay puestos para guardar.',
        'guardados' => ':creados puesto(s) nuevo(s) y :actualizados con mesas actualizadas',
        'auditoria' => ':creados nuevos y :actualizados con mesas actualizadas desde :archivo (:errores con error)',
        'plantilla' => [
            'archivo' => 'plantilla-puestos.xlsx',
            'hojas' => ['puestos' => 'Puestos', 'instrucciones' => 'Instrucciones'],
            'instrucciones' => [
                'Escriba un puesto por fila en la hoja "Puestos", debajo del encabezado.',
                'Son obligatorios el municipio y el puesto de votación. El número de mesas es opcional (de 1 a 500).',
                'Departamento: solo hace falta si el municipio no es :municipio (:departamento) y su nombre se repite en otro departamento.',
                'Si el puesto ya está cargado, se actualiza su número de mesas. No se cambia su nombre ni se borra ningún puesto.',
            ],
        ],
    ],
];
