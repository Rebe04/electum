<?php

declare(strict_types=1);

// Consultas de intención de voto (RF-CON). Uso interno (RN-19).
return [
    'listas' => [
        'candidatos' => 'Candidatos',
        'problemas' => 'Problemas',
    ],
    'min_opciones' => 'Escriba al menos 2 opciones en ":lista".',
    'max_opciones' => 'Máximo 15 opciones en ":lista".',
    'opcion_larga' => 'Cada opción de ":lista" admite como máximo 60 caracteres.',
    'opcion_repetida' => 'La opción ":opcion" está repetida en ":lista".',
    'ninguna_reservada' => '"Ninguna" ya es una opción de la segunda pregunta: no la escriba como candidato.',
    'propio_fuera' => 'El candidato de la campaña debe estar en la lista de candidatos.',
    'con_respuestas_opciones' => 'La consulta ya tiene respuestas: puede agregar opciones, pero no quitar ni renombrar las existentes.',
    'con_respuestas_eliminar' => 'La consulta ya tiene respuestas. Ciérrela en lugar de eliminarla.',
    'creada' => 'Consulta creada',
    'guardada' => 'Consulta guardada',
    'cerrada' => 'Consulta cerrada',
    'reabierta' => 'Consulta reabierta',
    'eliminada' => 'Consulta eliminada',
    'asignaciones' => [
        'incompletas' => 'Complete el encuestador y el barrio de cada fila, o quite las filas vacías.',
        'no_encuestador' => 'Uno de los usuarios asignados no es encuestador.',
        'sin_barrio' => 'Uno de los barrios no existe.',
        'meta' => 'La meta debe ser un número entre 0 y 5.000.',
        'demasiadas' => 'Máximo 2.000 asignaciones por consulta.',
        'guardadas' => ':n asignaciones guardadas',
        'detalle' => ':nombre: :n asignaciones',
    ],
    // RF-CON-01: las 5 preguntas fijas (título en pantalla y nombre corto en los errores y el Excel).
    'preguntas' => [
        'intencion' => ['titulo' => 'Si las elecciones fueran hoy, ¿por quién votaría?', 'corto' => 'Intención de voto'],
        'segunda' => ['titulo' => '¿Y su segunda opción?', 'corto' => 'Segunda opción'],
        'decision' => ['titulo' => '¿Qué tan decidido está?', 'corto' => 'Qué tan decidido está'],
        'problema' => ['titulo' => '¿Cuál es el problema más importante del municipio?', 'corto' => 'Problema principal'],
        'edad' => ['titulo' => 'Rango de edad', 'corto' => 'Rango de edad'],
    ],
    'ninguna' => 'Ninguna',
    // RF-CON-12.
    'demasiados_envios' => 'Demasiados envíos seguidos. Espere un momento.',
    'consulta_cerrada' => 'Esta consulta ya fue cerrada por el administrador.',
    'barrio_no_asignado' => 'Ese barrio no está asignado a usted en esta consulta.',
    'respuesta_invalida' => 'Respuesta no válida en ":pregunta".',
    'cliente_ajeno' => 'Este envío ya lo registró otro usuario.',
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
        'adelante_por' => ':lider adelante por :puntos puntos',
        'empate' => 'empate técnico (ventaja dentro del margen)',
    ],
    // RF-CON-10.
    'excel' => [
        'archivo' => 'USO-INTERNO-NO-PUBLICAR-consulta-:id-:fecha.xlsx',
        'titulo' => 'USO INTERNO — NO PUBLICAR · :hoja · :consulta (:filtros) · :campana · generado :fecha por :codigo',
        'hojas' => ['respuestas' => 'Respuestas', 'resumen' => 'Resumen', 'avance' => 'Avance'],
        'titulos' => [
            'respuestas' => 'Respuestas (anónimas)',
            'resumen' => 'Resumen (sin anuladas)',
            'avance' => 'Avance del trabajo de campo',
        ],
        'columnas' => [
            'numero' => 'N.º', 'hora' => 'Fecha y hora', 'barrio' => 'Barrio / vereda', 'encuestador' => 'Encuestador',
            'intencion' => '1. Intención de voto', 'segunda' => '2. Segunda opción', 'decision' => '3. Decisión',
            'problema' => '4. Problema principal', 'edad' => '5. Rango de edad', 'anulada' => 'Anulada',
            'motivo' => 'Motivo de anulación', 'alerta' => 'Alerta de calidad',
            'pregunta' => 'Pregunta', 'opcion' => 'Opción', 'cantidad' => 'Cantidad', 'porcentaje' => 'Porcentaje', 'adelante' => 'Quién va adelante',
            'tipo' => 'Tipo', 'nombre' => 'Nombre', 'barrios' => 'Barrios asignados', 'meta' => 'Meta', 'hechas' => 'Hechas', 'avance' => 'Avance %', 'alertas' => 'Alertas',
        ],
        'filas' => [
            'si' => 'Sí', 'no' => 'No',
            'validas' => 'Consultas válidas',
            'margen' => 'Margen de error (95 % de confianza)',
            'margen_valor' => '± :margen puntos',
            'preguntas' => [
                'intencion' => '1. Intención de voto', 'segunda' => '2. Segunda opción', 'decision' => '3. Qué tan decidido está',
                'problema' => '4. Problema principal', 'edad' => '5. Rango de edad',
            ],
            'blando' => 'Voto blando (puede cambiar o no ha decidido)',
            'por_barrio' => 'Por barrio',
            'adelante' => ':lider (ventaja :ventaja pts, margen ± :margen)',
            'pocas' => 'Pocas consultas (mínimo :minimo)',
            'encuestador' => 'Encuestador',
            'barrio' => 'Barrio',
        ],
        'detalle' => ':nombre (:filtros): :n filas',
    ],
    // RF-CON-03: valores iniciales al crear.
    'en_blanco' => 'En blanco',
    'no_sabe' => 'No sabe / No responde',
    'problemas_iniciales' => ['Empleo', 'Vías', 'Seguridad', 'Salud', 'Educación', 'Servicios públicos', 'Otro'],
];
