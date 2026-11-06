<?php

declare(strict_types=1);

// Consultas internas (RF-CON). Uso interno (RN-19).
return [
    // RF-CON-03. :position es el número de la pregunta en la lista (lo pone el validador).
    'min_preguntas' => 'Escriba al menos una pregunta.',
    'max_preguntas' => 'Máximo 50 preguntas.',
    'pregunta_vacia' => 'Escriba el texto de la pregunta :position.',
    'pregunta_larga' => 'El texto de la pregunta :position admite como máximo 200 caracteres.',
    'pregunta_repetida' => 'La pregunta :n está repetida.',
    'pregunta_duplicada' => 'Una pregunta llegó dos veces. Recargue la página y vuelva a intentarlo.',
    'min_opciones' => 'Escriba al menos 2 opciones en la pregunta :position.',
    'max_opciones' => 'Máximo 50 opciones en la pregunta :position.',
    'opcion_larga' => 'Una opción de la pregunta :n supera los 120 caracteres.',
    'opcion_repetida' => 'La opción ":opcion" está repetida en la pregunta :n.',
    'una_principal' => 'Solo una pregunta puede ser la principal.',
    'propio_fuera' => 'La opción de la campaña debe estar en la pregunta principal.',
    'con_respuestas_opciones' => 'La consulta ya tiene respuestas: puede agregar opciones y reordenar, pero no cambiar ni quitar lo existente, ni agregar preguntas.',
    'con_respuestas_eliminar' => 'La consulta ya tiene respuestas. Ciérrela en lugar de eliminarla.',
    'creada' => 'Consulta creada',
    'guardada' => 'Consulta guardada',
    'cerrada' => 'Consulta cerrada',
    'reabierta' => 'Consulta reabierta',
    'eliminada' => 'Consulta eliminada',
    'restaurada' => 'Consulta restaurada',
    'asignaciones' => [
        'incompletas' => 'Complete el encuestador y el barrio de cada fila, o quite las filas vacías.',
        'no_encuestador' => 'Uno de los usuarios asignados no es encuestador.',
        'sin_barrio' => 'Uno de los barrios no existe.',
        'meta' => 'La meta debe ser un número entre 0 y 5.000.',
        'demasiadas' => 'Máximo 2.000 asignaciones por consulta.',
        'guardadas' => ':n asignaciones guardadas',
        'detalle' => ':nombre: :n asignaciones',
    ],
    // RF-CON-01: lo que trae lleno el formulario al crear.
    'plantilla' => [
        'intencion' => 'Si las elecciones fueran hoy, ¿por quién votaría?',
        'segunda' => '¿Y su segunda opción?',
        'decision' => '¿Qué tan decidido está?',
        'problema' => '¿Cuál es el problema más importante del municipio?',
        'edad' => 'Rango de edad',
        'en_blanco' => 'En blanco',
        'no_sabe' => 'No sabe / No responde',
        'ninguna' => 'Ninguna',
        'decisiones' => ['Totalmente decidido', 'Puede cambiar', 'No ha decidido'],
        'problemas' => ['Empleo', 'Vías', 'Seguridad', 'Salud', 'Educación', 'Servicios públicos', 'Otro'],
        'edades' => ['18–29', '30–44', '45–59', '60 o más'],
    ],
    // RF-CON-12.
    'demasiados_envios' => 'Demasiados envíos seguidos. Espere un momento.',
    'consulta_cerrada' => 'Esta consulta ya fue cerrada por el administrador.',
    'barrio_no_asignado' => 'Ese barrio no está asignado a usted en esta consulta.',
    'respuesta_invalida' => 'Respuesta no válida en ":pregunta".',
    'no_coincide' => 'Las respuestas no coinciden con las preguntas actuales.',
    'envio_invalido' => 'El envío de la consulta no es válido.',
    'cliente_ajeno' => 'Este envío ya lo registró otro usuario.',
    // RF-CON-13.
    'revision' => [
        'aceptada' => 'Respuesta aceptada',
        'descartada' => 'Respuesta descartada',
        'ya_revisada' => 'Esta respuesta ya se revisó.',
        'no_coincide' => 'Esta respuesta no coincide con las preguntas actuales: no se puede aceptar.',
        'campo_motivo' => 'motivo',
        'detalle_aceptada' => ':nombre: respuesta :id',
        'detalle_descartada' => ':nombre: respuesta :id. :motivo',
    ],
    // RF-CON-07.
    'alertas' => [
        'rapidas' => ':n o más consultas en :minutos minutos',
        'identicas' => ':n respuestas idénticas seguidas',
        'identicas_resumen' => 'respuestas idénticas seguidas (:n o más)',
    ],
    'anulacion' => [
        'ninguna' => 'Ninguna de esas respuestas se puede anular: ya estaban anuladas o no son de esta consulta.',
        'anuladas' => 'Respuestas anuladas',
        'restaurada' => 'Respuesta restaurada',
        'detalle_anuladas' => ':nombre: :n respuestas. :motivo',
        'detalle_restaurada' => ':nombre: respuesta :id',
    ],
    // RF-CON-08…10.
    'filtros' => [
        'todos' => 'todos los barrios',
        'barrio' => 'barrio: :barrio',
        'desde' => 'desde :fecha',
        'hasta' => 'hasta :fecha',
    ],
    'resultados' => [
        'detalle_vistos' => ':nombre (:filtros)',
        'detalle_cruce' => 'cruce: :pregunta',
        'adelante_por' => ':lider adelante por :puntos puntos',
        'empate' => 'empate técnico (ventaja dentro del margen)',
    ],
    // RF-CON-10.
    'excel' => [
        'archivo' => 'USO-INTERNO-NO-PUBLICAR-consulta-:id-:fecha.xlsx',
        'titulo' => 'USO INTERNO — NO PUBLICAR · :hoja · :consulta (:filtros) · :campana · generado :fecha por :codigo',
        'hojas' => ['respuestas' => 'Respuestas', 'resumen' => 'Resumen', 'avance' => 'Avance', 'revisiones' => 'Por revisar'],
        'titulos' => [
            'respuestas' => 'Respuestas (anónimas)',
            'resumen' => 'Resumen (sin anuladas)',
            'avance' => 'Avance del trabajo de campo',
            'revisiones' => 'Respuestas por revisar',
        ],
        'columnas' => [
            'numero' => 'N.º', 'hora' => 'Fecha y hora', 'barrio' => 'Barrio / vereda', 'encuestador' => 'Encuestador',
            'anulada' => 'Anulada', 'motivo' => 'Motivo de anulación', 'alerta' => 'Alerta de calidad',
            'pregunta' => 'Pregunta', 'opcion' => 'Opción', 'cantidad' => 'Cantidad', 'porcentaje' => 'Porcentaje', 'adelante' => 'Quién va adelante',
            'tipo' => 'Tipo', 'nombre' => 'Nombre', 'barrios' => 'Barrios asignados', 'meta' => 'Meta', 'hechas' => 'Hechas', 'avance' => 'Avance %', 'alertas' => 'Alertas',
            'motivo_revision' => 'Motivo', 'estado' => 'Estado', 'respuestas' => 'Respuestas',
        ],
        'filas' => [
            'si' => 'Sí', 'no' => 'No',
            'validas' => 'Consultas válidas',
            'margen' => 'Margen de error (95 % de confianza)',
            'margen_valor' => '± :margen puntos',
            'por_barrio' => 'Por barrio',
            'adelante' => ':lider (ventaja :ventaja pts, margen ± :margen)',
            'pocas' => 'Pocas consultas (mínimo :minimo)',
            'encuestador' => 'Encuestador',
            'barrio' => 'Barrio',
        ],
        'detalle' => ':nombre (:filtros): :n filas',
    ],
];
