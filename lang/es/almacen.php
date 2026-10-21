<?php

declare(strict_types=1);

// Almacén (RF-ALM): solo cantidades, nunca dinero.
return [
    'tipos' => ['entrada' => 'Entrada', 'entrega' => 'Entrega', 'devolucion' => 'Devolución'],
    'personas' => ['usuario' => 'Usuario', 'referido' => 'Referido', 'externa' => 'Persona externa'],

    'insumos' => [
        'creado' => 'Insumo creado',
        'actualizado' => 'Insumo actualizado',
        'repetido' => 'Ya existe un insumo con ese nombre.',
        'activo' => 'activo',
        'inactivo' => 'inactivo',
        'campos' => ['nombre' => 'nombre', 'unidad' => 'unidad', 'minimo_alerta' => 'mínimo', 'activo' => 'estado'],
        'sin_cambios' => ':nombre: sin cambios',
    ],

    'lineas' => [
        'repetido' => 'El insumo :insumo está repetido.',
        'inactivo' => 'El insumo :insumo está inactivo.',
        'sin_existencia' => 'Solo quedan :n :unidad de :insumo.',
        'sin_tenencia' => ':nombre solo tiene :n :unidad de :insumo.',
    ],

    'fecha_futura' => 'La fecha no puede ser futura.',
    'demasiadas_busquedas' => 'Demasiadas búsquedas seguidas. Espere un momento.',
    'nada_por_devolver' => 'Esta persona no tiene insumos por devolver.',
    'busque_la_cedula' => 'Busque primero a la persona por su cédula.',

    'entrada_registrada' => 'Entrada registrada',
    'entrega_registrada' => 'Entrega registrada',
    'devolucion_registrada' => 'Devolución registrada',
    'anulado' => 'Movimiento anulado',
    'confirmado' => 'Entrega confirmada',

    'anular' => [
        'ya_anulado' => 'Este movimiento ya está anulado.',
        'sin_existencia' => 'No se puede anular: la bodega ya no tiene esas unidades.',
        'devoluciones_primero' => 'Primero anule las devoluciones de esta persona.',
    ],

    'auditoria' => [
        'linea' => ':cantidad :insumo',
        'entrada' => ':n insumo(s): :lineas',
        'acta' => '; acta :acta',
        'persona' => ':nombre (C.C. :cedula): :lineas',
        'anulacion' => ':tipo :id: :motivo',
        'cedula_usuario' => 'cédula :cedula: usuario :codigo',
        'cedula_referido' => 'cédula :cedula: referido',
        'cedula_no_encontrada' => 'cédula :cedula: no encontrada',
        'recibido' => ':tipo :id',
        'exportacion' => ':filtros: :n filas',
        'sin_filtros' => 'sin filtros',
    ],

    'excel' => [
        'archivo' => 'almacen-movimientos-:fecha.xlsx',
        'titulo' => ':hoja · :campana · generado :fecha por :codigo',
        'hojas' => ['movimientos' => 'Movimientos', 'existencias' => 'Existencias'],
        'columnas' => [
            'fecha' => 'Fecha', 'tipo' => 'Tipo', 'insumo' => 'Insumo', 'cantidad' => 'Cantidad', 'unidad' => 'Unidad',
            'persona' => 'Persona', 'cedula' => 'Cédula', 'persona_tipo' => 'Tipo de persona', 'telefono' => 'Teléfono',
            'municipio' => 'Municipio', 'barrio' => 'Barrio o vereda', 'acta' => 'Acta', 'nota' => 'Nota',
            'registro' => 'Registró', 'anulado' => 'Anulado', 'motivo' => 'Motivo de anulación', 'recibido' => 'Recibido',
            'existencia' => 'Existencia', 'minimo' => 'Mínimo', 'entregadas' => 'Entregadas', 'estado' => 'Estado',
        ],
        'si' => 'Sí',
        'no' => 'No',
        'estados' => ['agotado' => 'Agotado', 'pocas' => 'Quedan pocas', 'normal' => 'Normal', 'inactivo' => 'Inactivo'],
    ],
];
