<?php

declare(strict_types=1);

// Textos de Testigos electorales (RF-TES-01…09).
return [
    'puesto' => 'El puesto de votación no es válido.',
    'responsabilidad' => 'La responsabilidad no es válida.',
    'correo' => 'El correo no es válido.',
    'guardado' => 'Testigo guardado',
    'guardado_con_avisos' => 'Guardado. Atención: :avisos',
    'aviso_mesas' => 'Mesa(s) :mesas también asignada(s) a :nombre.',
    'retirado' => 'Testigo retirado',
    'reactivado' => 'Testigo reactivado',
    'eliminado' => 'Testigo eliminado',
    'con_reportes' => 'Este testigo ya envió reportes: no se puede eliminar. Retírelo.',
    'retirado_sin_acceso' => 'El testigo está retirado: reactívelo antes de darle acceso.',
    'acceso_titulo' => 'Acceso del testigo',
    'detalle' => 'testigo #:id, cédula :cedula',
    'acceso_creado' => ':codigo para testigo #:id',
    'clave_restablecida' => 'testigo :usuario',
    'activo' => 'Activo',
    'retirado_estado' => 'Retirado',
    'exportacion' => 'testigos (:n filas)',
    'hojas' => ['testigos' => 'Testigos', 'cobertura' => 'Cobertura de mesas'],
    'titulos' => [
        'testigos' => 'Testigos electorales — :campana — generado :fecha por :codigo',
        'cobertura' => 'Cobertura de mesas — :campana — generado :fecha por :codigo',
    ],
    'columnas' => [
        'nombre_completo' => 'Nombre completo', 'cedula' => 'Cédula', 'telefono' => 'Teléfono', 'correo' => 'Correo',
        'municipio' => 'Municipio', 'puesto' => 'Puesto de votación', 'mesas' => 'Mesa(s)', 'responsabilidad' => 'Responsabilidad',
        'observaciones' => 'Observaciones', 'registrado_por' => 'Registrado por', 'estado' => 'Estado',
        'mesas_puesto' => 'Mesas del puesto', 'testigos' => 'Testigos', 'cubiertas' => 'Mesas cubiertas',
        'sin_testigo' => 'Mesas sin testigo', 'cobertura' => 'Cobertura %', 'lista_sin_testigo' => 'Mesas sin testigo (números)',
        'repetidas' => 'Mesas con más de un testigo',
    ],
];
