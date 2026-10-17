<?php

declare(strict_types=1);

// Textos de Referenciados (RF-REF-01…11).
return [
    'registrado' => 'Persona registrada',
    'registrado_duplicado' => 'Registrado (marcado como duplicado)',
    'cedula_propia' => 'Usted ya tiene registrada a esta persona (misma cédula).',
    'confirmar_duplicado' => 'Esta persona ya fue registrada por otro líder. Si continúa, el registro quedará marcado como DUPLICADO para que la coordinación resuelva el cruce.',
    'confirmar_invalido' => 'La confirmación del duplicado no es válida.',
    'autorizacion' => 'Debe confirmar que la persona autorizó el tratamiento de sus datos.',
    'cedula_del_lider' => 'El líder responsable ya tiene registrada a esta persona (misma cédula).',
    'guardado' => 'Cambios guardados',
    'editar_descartado' => 'Este registro está descartado: restáurelo antes de editarlo.',
    'descartado' => 'Registro descartado',
    'ya_descartado' => 'Este registro ya está descartado.',
    'motivo_predeterminado' => 'Descartado manualmente',
    'restaurado' => 'Registro restaurado',
    'ya_activo' => 'Este registro ya está activo.',
    'restaurar_conflicto' => 'El líder ya tiene otro registro activo de esta persona: no se puede restaurar.',
    'eliminado' => 'Registro eliminado',
    // Detalle de la auditoría de la edición (RF-REF-06).
    'detalle' => [
        'nombre' => 'nombre',
        'cedula' => 'cédula',
        'telefono' => 'teléfono',
        'municipio' => 'municipio',
        'puesto' => 'puesto',
        'mesa' => 'mesa',
        'barrio' => 'barrio',
        'lider' => 'líder',
        'sin_cambios' => 'sin cambios',
    ],
];
