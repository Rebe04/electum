<?php

declare(strict_types=1);

// Archivos de mapa (RF-MAP-04, doc 04 §7) y su validación con `mapas:validar`.
return [
    'niveles' => [
        'municipios' => 'Municipios',
        'veredas' => 'Veredas',
        'barrios' => 'Barrios',
    ],
    'casco' => 'Casco urbano',
    'borde' => 'Borde',
    'zona_numero' => 'zona :numero',

    'validar' => [
        'sin_archivos' => 'No hay archivos de mapa en :carpeta.',
        'sin_problemas' => ':archivo: sin problemas.',
        'con_problemas' => ':archivo: :total problema(s).',
        'no_existe' => 'No se encontró el archivo :ruta.',
    ],

    'archivo' => [
        'json' => 'El archivo no es un JSON válido.',
        'peso' => 'El archivo pesa :kb KB; el máximo es :maximo KB.',
        'formato' => 'El formato :formato no es una versión conocida (se espera :esperado).',
        'falta' => 'Falta ":campo".',
        'nombre' => 'El archivo debe llamarse :esperado.',
        'departamento' => 'El departamento ":departamento" no existe en la tabla de municipios.',
        'municipio' => 'El municipio ":municipio" no existe en la tabla de municipios.',
        'sin_niveles' => 'El archivo del municipio debe traer "veredas", "barrios" o ambos.',
        'municipios_sin_zona' => ':departamento tiene municipios sin zona: :lista.',
    ],

    'nivel' => [
        'falta' => ':nivel: falta ":campo".',
        'lienzo' => ':nivel: "lienzo" debe ser [ancho, alto] en enteros mayores que cero.',
        'zonas' => ':nivel: "zonas" debe ser una lista con al menos una zona.',
        'texto' => ':nivel: ":campo" debe ser un texto.',
    ],

    'fondo' => [
        'nombre' => ':nivel: el fondo ":fondo" debe ser un archivo JPG, PNG o WebP junto al JSON.',
        'no_existe' => ':nivel: el fondo ":fondo" no existe junto al archivo.',
        'imagen' => ':nivel: el fondo ":fondo" no es una imagen válida.',
        'medidas' => ':nivel: el fondo mide :ancho × :alto y el lienzo :lienzo_ancho × :lienzo_alto.',
        'peso' => ':nivel: el fondo pesa :kb KB; el máximo es :maximo KB.',
    ],

    'zona' => [
        'nombre' => ':zona: falta "nombre".',
        'repetido' => ':zona: el nombre se repite con ":otro".',
        'alias' => ':zona: "alias" debe ser una lista de nombres.',
        'alias_repetido' => ':zona: el alias ":alias" se repite con ":otro".',
        'rotulo_invalido' => ':zona: "rotulo" debe ser [x, y].',
        'rotulo' => ':zona: el rótulo no cae dentro de la zona.',
        'largo' => ':zona: el nombre pasa de :maximo caracteres.',
        'no_es_municipio' => ':zona: no es un municipio de :departamento.',
    ],

    'importar' => [
        'geojson' => ':archivo no es un GeoJSON válido (se espera una FeatureCollection).',
        'sin_propiedad' => 'Ninguna geometría de :archivo tiene la propiedad ":propiedad".',
        'sin_poligonos' => ':archivo no trae polígonos.',
        'sin_zonas' => ':archivo no tiene zonas con nombre.',
        'falta_fuente' => 'Falta --fuente.',
        'falta_municipio' => 'Indique el municipio, o --municipios para el departamento.',
        'sin_capas' => 'Indique --veredas, --barrios o ambos.',
        'falta_borde' => 'Con veredas, --borde es obligatorio.',
        'falta_casco' => 'Con veredas, --casco es obligatorio: el nombre de la zona del casco urbano.',
        'casco_inexistente' => 'No hay ninguna zona ":casco" en :archivo para el casco urbano.',
        'casco_vacio' => 'La zona ":casco" es tan pequeña que no queda forma en el lienzo: aumente --lado.',
        'lado' => '--lado debe ser un entero entre 300 y 4000.',
        'existe' => 'Ya existe :archivo. Use --forzar para reemplazarlo.',
        'nivel' => ':nivel: :zonas zonas.',
        'nivel_unidas' => ':nivel: :zonas zonas, :unidas parte(s) unida(s).',
        'casco' => 'Casco urbano: ":casco".',
        'descartadas' => ':total geometría(s) sin nombre o descartada(s).',
        'escrito' => 'Archivo escrito: :archivo',
    ],

    'trazado' => [
        'falta' => ':zona: falta "trazado".',
        'comando' => ':zona: el trazado usa el comando ":comando"; solo se admiten M, L, H, V y Z.',
        'abierto' => ':zona: el trazado tiene un contorno sin cerrar con Z.',
        'decimales' => ':zona: el trazado tiene coordenadas con más de un decimal.',
        'sintaxis' => ':zona: el trazado no es válido.',
        'fuera' => ':zona: el trazado tiene coordenadas fuera del lienzo (:ancho × :alto).',
    ],
];
