<?php

declare(strict_types=1);

// Agenda del candidato (RF-AGE).
return [
    'tipos' => [
        'reunion' => 'Reunión', 'recorrido' => 'Recorrido', 'evento_publico' => 'Evento público',
        'medios' => 'Medios', 'institucional' => 'Institucional',
    ],
    'estados' => ['programada' => 'Programada', 'reprogramada' => 'Reprogramada', 'realizada' => 'Realizada', 'cancelada' => 'Cancelada'],
    'prioridades' => ['baja' => 'Baja', 'normal' => 'Normal', 'alta' => 'Alta'],

    'creado' => 'Evento creado',
    'actualizado' => 'Evento actualizado',
    'reprogramado' => 'Evento reprogramado',
    'cerrado' => 'Evento cerrado',
    'cancelado' => 'Evento cancelado',
    'ajustes_guardados' => 'Ajustes guardados',
    'recordatorios_guardados' => 'Datos guardados',

    'en_el_pasado' => 'El evento no puede empezar en el pasado.',
    'fin_mismo_dia' => 'El fin debe ser después del inicio y el mismo día.',
    'aun_no_empieza' => 'El evento aún no ha empezado.',
    'no_pendiente' => 'Este evento ya fue :estado: no se puede cambiar.',
    'cruce' => 'Se cruza con ":titulo" (:desde–:hasta). ¿Guardar de todos modos?',
    'responsable_invalido' => 'El responsable debe ser un líder o coordinador activo.',

    'auditoria' => [
        'creado' => ':titulo (:fecha)',
        'reprogramado' => ':titulo: :antes → :despues',
        'realizado' => ':titulo: :n asistentes',
        'cancelado' => ':titulo: :motivo',
        'ajustes' => 'recordatorios: :estado',
        'activados' => 'activados',
        'desactivados' => 'desactivados',
        'recordatorio' => ':titulo: :n correo(s)',
        'exportacion' => ':filtros: :n eventos',
        'sin_filtros' => 'sin filtros',
    ],

    'whatsapp' => 'Hola :nombre, le recordamos: :titulo, :fecha a las :hora, en :lugar.',

    'correo' => [
        'asunto' => 'Recordatorio: :titulo a las :hora',
        'saludo' => 'Recordatorio de la agenda',
        'cuando' => ':fecha a las :hora',
        'avise' => 'Avise al responsable antes de que empiece.',
        'boton' => 'Avisar por WhatsApp',
        'responsable' => 'Responsable',
        'solicitante' => 'Solicitante',
        'lugar' => 'Lugar',
        'tipo' => 'Tipo',
        'sin_responsable' => 'Sin responsable asignado.',
        'objetivo' => 'Objetivo',
        'prioridad_alta' => 'Prioridad alta',
        'empieza' => 'Empieza en :tiempo',
        'pie' => 'Le llega porque recibe los recordatorios de la agenda. Puede dejar de recibirlos en Mi cuenta.',
    ],

    'excel' => [
        'archivo' => 'agenda-:fecha.xlsx',
        'titulo' => ':hoja · :campana · generado :fecha por :codigo',
        'hojas' => ['detalle' => 'Detalle', 'resumen' => 'Resumen', 'sin_programar' => 'Sin programar'],
        'columnas' => [
            'fecha' => 'Fecha', 'hora' => 'Hora', 'tipo' => 'Tipo', 'titulo' => 'Título', 'lugar' => 'Lugar',
            'responsable' => 'Responsable', 'rol' => 'Rol', 'solicitante' => 'Solicitante', 'estado' => 'Estado',
            'reprogramaciones' => 'Reprogramaciones', 'estimados' => 'Asistentes estimados', 'reales' => 'Asistentes reales',
            'prioridad' => 'Prioridad', 'motivo' => 'Motivo de cancelación', 'eventos' => 'Eventos', 'realizadas' => 'Realizadas',
            'canceladas' => 'Canceladas', 'pendientes' => 'Pendientes', 'ultimo' => 'Último evento', 'codigo' => 'Código', 'nombre' => 'Nombre',
        ],
        'sin_responsable' => 'Sin responsable',
    ],
];
