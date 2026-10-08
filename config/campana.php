<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Configuración de la campaña (doc 03 §6)
|--------------------------------------------------------------------------
|
| Se conservan los nombres de variables del legado para que la operación sea
| idéntica (legacy/referenciados-app/server/config.js). Como en el legado, una
| variable vacía o inválida toma el valor por defecto.
|
*/

$numero = static function (string $clave, int $defecto): int {
    $valor = env($clave);

    return is_numeric($valor) ? (int) $valor : $defecto;
};

// config.js:7 — acepta 1/true/si/sí/yes (sin distinguir mayúsculas).
$booleano = static function (string $clave, bool $defecto): bool {
    $valor = env($clave);

    if ($valor === null || $valor === '') {
        return $defecto;
    }

    if (is_bool($valor)) {
        return $valor;
    }

    return in_array(mb_strtolower((string) $valor), ['1', 'true', 'si', 'sí', 'yes'], true);
};

$texto = static function (string $clave, string $defecto): string {
    $valor = env($clave);

    return is_string($valor) && $valor !== '' ? $valor : $defecto;
};

return [

    'nombre' => $texto('APP_NOMBRE', 'Referenciados'),

    // Formato "Departamento/Municipio". Se valida contra la tabla municipios al arrancar (db.js:123).
    'municipio_predeterminado' => $texto('MUNICIPIO_PREDETERMINADO', 'Meta/San Martín'),

    // Casilla obligatoria de autorización de tratamiento de datos (Ley 1581 de 2012, RN-12).
    'autorizacion_datos' => $booleano('AUTORIZACION_DATOS', true),

    // Consulta oficial del lugar de votación (RF-REF-10); la app no consulta por su cuenta.
    'registraduria_url' => $texto('REGISTRADURIA_URL', 'https://wsp.registraduria.gov.co/censo/consultar/'),

    'sesion_horas_inactividad' => $numero('SESION_HORAS_INACTIVIDAD', 8),

    'sesion_dias_maximo' => $numero('SESION_DIAS_MAXIMO', 3),

    'respaldo_cada_horas' => $numero('RESPALDO_CADA_HORAS', 24),

    'respaldos_conservar' => $numero('RESPALDOS_CONSERVAR', 30),

    'admin_clave_inicial' => $texto('ADMIN_CLAVE_INICIAL', ''),

    // Reemplaza DESFASE_HORAS del legado. Colombia: UTC-5 todo el año.
    'zona_horaria' => $texto('ZONA_HORARIA_LOCAL', 'America/Bogota'),

];
