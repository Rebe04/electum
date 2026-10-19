<?php

declare(strict_types=1);

// RF-SIS-09 (doc 10): textos de `php artisan legado:importar`.
return [
    'sin_motivo' => 'Anulada en el sistema anterior (sin motivo registrado)',

    'error' => [
        'no_existe' => 'No se encontró el archivo :ruta.',
        'no_es_base' => ':ruta no es una base de datos SQLite.',
        'carpeta' => 'No se encontró la carpeta de fotos :ruta.',
        'version' => 'La base es de la versión :version del sistema anterior y aquí se importa la versión :esperada (ELECTUM DATA 2.0.0). Actualice primero el sistema anterior: sus migraciones corren al arrancar.',
        'tabla' => 'A la base le falta la tabla :tabla.',
        'integridad' => 'La base del sistema anterior está dañada (PRAGMA quick_check): :detalle',
        'llaves' => 'La base del sistema anterior tiene referencias rotas: :detalle',
        'destino' => 'Esta instalación ya tiene datos de campaña (:tablas). La importación solo corre sobre una base recién creada: php artisan migrate:fresh --seed, sin campana:instalar.',
        'municipios' => 'Estos municipios del sistema anterior no existen aquí: :nombres.',
        'repetidos' => 'Estas cuentas serían la misma aquí, porque no se distinguen mayúsculas (:campo): :valores. Cambie una en el sistema anterior y vuelva a respaldar.',
        'largo' => ':donde #:id tiene :campo de :largo caracteres y aquí el máximo es :maximo.',
        'fecha' => ':donde #:id tiene una fecha que no se entiende en :campo: ":valor".',
        'valor' => ':donde #:id tiene un valor no válido en :campo: ":valor".',
        'lista' => ':donde #:id apunta a :campo #:lista, que no es de ese tipo en el sistema anterior.',
        'mesas' => 'El testigo #:id tiene mesas que no se entienden: ":valor".',
        'json' => 'La consulta #:id tiene :campo que no es una lista válida.',
        'foto' => 'La ruta de foto ":valor" (:donde #:id) no es válida.',
        'copia' => 'No se pudo copiar la foto :ruta.',
        'cifras' => 'Las cifras del resumen no coinciden después de importar (:detalle). No se guardó nada.',
    ],

    'aviso' => [
        'puesto_unido' => 'Se unió el puesto «:nombre» con «:con» (:municipio): aquí no se distinguen mayúsculas.',
        'barrio_unido' => 'Se unió el barrio «:nombre» con «:con»: aquí no se distinguen mayúsculas.',
        'candidato_unido' => 'Se unió el candidato «:nombre» con «:con» y se sumaron sus votos.',
        'responsabilidad_unida' => 'La responsabilidad «:nombre» quedó como «:con».',
        'reporte_descartado' => 'El testigo #:testigo reportó la mesa :mesa en dos puestos que se unieron: queda el reporte #:queda (el más reciente) y se descarta el #:descartado.',
        'metas_sumadas' => 'Se sumaron las metas del encuestador #:encuestador en el barrio «:barrio» (consulta #:consulta).',
        'meta_maxima' => 'La meta del encuestador #:encuestador en la consulta #:consulta pasaba de 5.000: quedó en 5.000.',
        'mesas_puesto' => 'El puesto «:nombre» tenía :mesas mesas (fuera de 1 a 500): quedó sin número de mesas.',
        'recortado' => 'Se recortó :campo a :maximo caracteres',
        'nulo' => 'Se quitaron caracteres nulos (\\0) de :campo',
        'mesa_vacia' => 'La mesa vacía de :campo quedó sin mesa',
        'sin_motivo' => 'Respuestas anuladas sin motivo: quedaron con «Anulada en el sistema anterior»',
        'foto_falta' => 'Fotos que faltan (:donde)',
        'foto_no_imagen' => 'Fotos que no son una imagen JPG, PNG o WebP (:donde): no se copiaron',
        'municipios_sin_uso' => 'Municipios del sistema anterior que no existen aquí y nadie usa (se ignoran): :nombres.',
        'filas' => ':cuantas fila(s): :ids',
    ],

    'informe' => [
        'simulacion' => 'Simulación: se revisó todo y no se guardó nada.',
        'listo' => 'Importación terminada.',
        'conteos' => 'Conteos',
        'tabla' => 'Tabla',
        'anterior' => 'Sistema anterior',
        'aqui' => 'Aquí',
        'cifras' => 'Cifras del resumen (registros activos)',
        'coinciden' => 'Las cifras coinciden.',
        'avisos' => 'Avisos',
        'sin_avisos' => 'Sin avisos.',
        'fotos' => 'Fotos copiadas: :copiadas de :total.',
        'claves' => 'Las cuentas conservan su contraseña: al ingresar por primera vez se guarda con el formato nuevo (RF-SIS-10).',
        'detalle' => 'migración del sistema anterior: :conteos',
    ],

    'tablas' => [
        'municipios' => 'Municipios',
        'puestos' => 'Puestos',
        'barrios' => 'Barrios',
        'responsabilidades' => 'Responsabilidades',
        'usuarios' => 'Usuarios',
        'referidos' => 'Referidos',
        'testigos' => 'Testigos',
        'candidatos' => 'Candidatos',
        'reportes_mesa' => 'Reportes E-14',
        'reporte_votos' => 'Votos de los E-14',
        'consultas' => 'Consultas',
        'consulta_asignaciones' => 'Asignaciones de consulta',
        'consulta_respuestas' => 'Respuestas de consulta',
        'auditoria' => 'Auditoría',
    ],

    'cifras' => [
        'registros' => 'Registros',
        'personas' => 'Personas',
        'personas_duplicadas' => 'Personas duplicadas',
        'sin_mesa' => 'Sin mesa',
    ],
];
