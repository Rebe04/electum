<?php

declare(strict_types=1);

// Textos de Usuarios (RF-USU-02…09, RN-20).
return [
    'creado' => 'Usuario :codigo creado',
    'actualizado' => 'Usuario actualizado',
    'clave_restablecida' => 'Nueva contraseña temporal de :codigo',
    'sesiones_cerradas' => 'Sesiones cerradas',
    'activado' => 'Usuario activado',
    'desactivado' => 'Usuario desactivado',
    'codigo_repetido' => 'El código :codigo ya existe.',
    'propio_coordinador' => 'Un usuario no puede ser su propio coordinador.',
    'no_quitarse_admin' => 'No puede quitarse el rol de administrador.',
    'no_desactivarse' => 'No puede desactivar su propio usuario.',
    'ultimo_admin' => 'Debe quedar al menos un administrador activo.',
    'encuestador_con_registros' => 'Este usuario tiene registros a su nombre; no puede ser encuestador.',
    'almacenista_con_registros' => 'Este usuario tiene registros a su nombre; no puede ser almacenista.',
    'agenda_con_registros' => 'Este usuario tiene registros a su nombre; no puede ser coordinador de agenda.',
    'candidato_con_registros' => 'Este usuario tiene registros a su nombre; no puede ser candidato.',
    'encuestador_con_respuestas' => 'Este encuestador tiene respuestas de consultas; no puede cambiar de rol.',
    // RF-USU-04: carga masiva.
    'carga' => [
        'minimo' => 'Pegue al menos una línea.',
        'maximo' => 'Máximo :maximo líneas por carga.',
        'sin_crear' => 'No se creó ningún usuario. Corrija estas líneas:',
        'linea' => 'Línea :linea: :motivo',
        'rol' => 'el rol debe ser "lider" o "coordinador"',
        'codigo_formato' => 'el código :codigo no es válido',
        'codigo_repetido' => 'el código :codigo ya existe',
        'nombre_falta' => 'falta el nombre',
        'nombre_largo' => 'el nombre debe tener entre 3 y 100 caracteres',
        'telefono' => 'el teléfono debe tener entre 7 y 10 dígitos',
        'coordinador' => 'no existe el coordinador :codigo',
        'choque' => 'Otro usuario tomó uno de estos códigos mientras se guardaban. Intente de nuevo.',
    ],
    'detalle' => [
        'codigo' => 'código',
        'rol' => 'rol',
        'coordinador' => 'coordinador',
        'estado' => 'estado',
        'nombre' => 'nombre',
        'telefono' => 'teléfono',
        'correo' => 'correo',
        'activo' => 'activo',
        'inactivo' => 'inactivo',
        'sin_cambios' => 'sin cambios',
    ],
    // Ficha del líder (RF-FIC-01…05).
    'ficha' => [
        'autorizacion' => 'Debe confirmar que el líder autorizó el tratamiento de sus datos y su foto.',
        'guardada' => 'Ficha guardada',
        'foto_guardada' => 'Foto guardada',
        'foto_eliminada' => 'Foto eliminada',
        'foto_invalida' => 'La foto no se pudo abrir o es demasiado grande. Tómela o súbala de nuevo.',
        'exportacion' => 'fichas de líderes (:n filas)',
        'titulo_excel' => 'Fichas de líderes y coordinadores — :campana',
        'hoja' => 'Líderes',
        'si' => 'Sí',
        'no' => 'No',
        'columnas' => [
            'codigo' => 'Código', 'nombre' => 'Nombre', 'rol' => 'Rol', 'cedula' => 'Cédula', 'telefono' => 'Teléfono',
            'departamento' => 'Departamento', 'municipio' => 'Municipio de votación', 'puesto' => 'Puesto', 'mesa' => 'Mesa',
            'barrio' => 'Barrio / vereda', 'coordinador' => 'Coordinador', 'registros' => 'Registros', 'foto' => 'Foto', 'estado' => 'Estado',
        ],
    ],
];
