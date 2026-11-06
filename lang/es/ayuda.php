<?php

declare(strict_types=1);

// Pantalla Ayuda (RF-SIS-11): guía de uso por rol. Cada sección tiene título, un texto corto y,
// si hace falta, pasos. "comun" va al final para todos los roles. Borrador del 2026-10-20 para
// que el dueño y su socio lo revisen.
return [
    'intro' => 'Lo que puede hacer con su usuario de :rol, paso a paso. Si algo no funciona como dice aquí, avísele a la coordinación de la campaña.',

    'admin' => [
        [
            'titulo' => 'Inicio: la campaña de un vistazo',
            'texto' => 'Al ingresar ve las cifras de toda la campaña: referidos activos, líderes activos, duplicados por resolver y mesas con testigo, más la gráfica de registros por día y los líderes con más referidos.',
            'pasos' => [
                'Toque "Actualizar" para traer las cifras de este momento.',
                'Toque "Revisar" en Duplicados para ir a resolver los cruces.',
                '"Exportar a Excel" descarga toda la base con sus informes.',
            ],
        ],
        [
            'titulo' => 'Registrar personas',
            'texto' => 'En Registrar se anota a cada persona con su nombre, cédula, teléfono, lugar de votación y barrio. Mientras escribe la cédula, la app le avisa si ya está registrada.',
            'pasos' => [
                'Escriba el nombre completo, la cédula y el teléfono.',
                'Elija el municipio, el puesto y, si la sabe, la mesa. El botón de la Registraduría consulta el puesto oficial.',
                'Elija el barrio o la vereda y toque "Guardar registro".',
                'Si otro líder ya tiene esa cédula, la app pide confirmar: el registro queda como duplicado para que se resuelva en Duplicados.',
            ],
        ],
        [
            'titulo' => 'Registros: buscar, corregir y descartar',
            'texto' => 'En Registros está la lista de todas las personas. Puede buscar por nombre, cédula o teléfono y filtrar por municipio, barrio, puesto, líder o coordinador.',
            'pasos' => [
                '"Editar" corrige los datos o cambia el líder responsable.',
                '"Descartar" saca a la persona de los informes sin borrarla; "Restaurar" la devuelve.',
                '"Eliminar" la borra para siempre. Úselo solo con registros que no deben existir.',
                '"Importar desde Excel" carga muchas personas de una vez: primero muestra la revisión y después guarda.',
            ],
        ],
        [
            'titulo' => 'Duplicados',
            'texto' => 'Cuando dos o más líderes registran la misma cédula, aparece un cruce. Usted decide con qué líder se queda la persona.',
            'pasos' => [
                'Revise los registros de cada cruce.',
                'Toque "Asignar a este líder" en el que se queda. Los demás se descartan y se pueden restaurar después.',
            ],
        ],
        [
            'titulo' => 'Testigos y cobertura de mesas',
            'texto' => 'En Testigos se crean los testigos electorales con su puesto, sus mesas y su responsabilidad. La pestaña "Cobertura de mesas" muestra qué mesas tienen testigo y cuáles no.',
            'pasos' => [
                'Toque "+ Nuevo testigo", elija el puesto y escriba sus mesas.',
                '"Dar acceso" le crea su usuario T-### con una contraseña temporal. Entréguesela: al ingresar la cambiará.',
                'Si el testigo olvidó la contraseña, "Restablecer acceso" le da una nueva.',
                '"Retirar" le quita el acceso al instante sin borrar lo que reportó.',
            ],
        ],
        [
            'titulo' => 'Día E',
            'texto' => 'El día de la elección, los testigos envían el formulario E-14 de cada mesa con su foto. En Día E ve los votos sumados, las mesas reportadas y las alertas. La pantalla se actualiza sola cada 30 segundos.',
            'pasos' => [
                'En "Reportes recibidos" toque "Ver E-14" para ver la foto y los votos de una mesa.',
                'Toque la foto para verla en tamaño completo y leer los números.',
                'Revise "Reportes con alerta": son mesas cuyos votos no cuadran o que cambiaron.',
            ],
        ],
        [
            'titulo' => 'Informes',
            'texto' => 'Los informes cuentan las personas por municipio, barrio, puesto, mesa, líder y coordinador, y listan los duplicados y quienes no tienen mesa.',
            'pasos' => [
                'Elija la pestaña del informe y, si quiere, filtre.',
                '"Este informe (Excel)" descarga el que está viendo; "Todo en Excel" descarga todos con los mismos filtros.',
                'Cada descarga queda en la auditoría.',
            ],
        ],
        [
            'titulo' => 'Mapa',
            'texto' => 'El mapa pinta los municipios, las veredas y los barrios según cuántos referidos tiene cada uno. Sirve para ver dónde falta trabajo.',
        ],
        [
            'titulo' => 'Agenda del candidato',
            'texto' => 'La lleva el coordinador de agenda; usted puede hacer lo mismo y además:',
            'pasos' => [
                'Cree el usuario en Usuarios con el rol "Coordinador de agenda" y su correo.',
                'En Agenda encienda o apague "Enviar recordatorios por correo" para toda la campaña.',
                'En "Informe" vea los eventos por responsable, quién no ha programado y cuántas veces se reprogramó cada uno. Descárguelo en Excel.',
            ],
        ],
        [
            'titulo' => 'Almacén',
            'texto' => 'Lleva los insumos de la campaña (afiches, gorras…): solo cantidades, nunca dinero. Puede hacer todo lo del almacenista y, además:',
            'pasos' => [
                'En "Insumos" cree cada insumo con su unidad y el mínimo que dispara el aviso "Quedan pocas". Un insumo no se borra: se desactiva.',
                'Cree el usuario almacenista en Usuarios con el rol "Almacenista". Él solo ve el almacén.',
                'En "Mapa de entregas" vea en qué barrios y veredas quedaron los insumos.',
                'Un error se corrige anulando el movimiento en "Movimientos", con su motivo.',
            ],
        ],
        [
            'titulo' => 'Consultas internas',
            'texto' => 'Son encuestas internas y anónimas que hacen los encuestadores en la calle, con las preguntas que usted defina. Solo usted y el candidato ven los resultados. Son de uso interno: no se publican ni se comparten fuera del equipo.',
            'pasos' => [
                'Cree la consulta con "+ Nueva consulta": su nombre y sus preguntas, con las opciones de cada una. El formulario trae unas preguntas de ejemplo que puede cambiar o quitar.',
                'Marque una pregunta como principal (por ejemplo, por quién votaría) para ver quién va adelante, el cruce con las demás preguntas y el mapa. Si la marca, puede elegir la opción de la campaña para ver dónde reforzar.',
                'No pregunte datos que identifiquen a la persona. Cuando la consulta ya tiene respuestas solo se pueden agregar opciones y reordenar: para otra pregunta, cree otra consulta.',
                'En "Barrios y metas" asigne a cada encuestador sus barrios y cuántas consultas debe hacer.',
                'En "Trabajo de campo" siga el avance y revise las alertas. Anule las respuestas que no sean reales.',
                'Las respuestas que llegan cuando la consulta ya está cerrada, o que no se pudieron contar, quedan en "Respuestas por revisar": acéptelas o descártelas. Antes de desactivar a un encuestador, pídale que sincronice: una cuenta desactivada ya no puede enviar lo que tenga guardado.',
                'En "Resultados" y "Mapa" vea los resultados. Cada vista y cada descarga quedan en la auditoría.',
            ],
        ],
        [
            'titulo' => 'Usuarios',
            'texto' => 'Aquí se crean los líderes, coordinadores, encuestadores y administradores, y se asigna a cada líder su coordinador.',
            'pasos' => [
                '"+ Nuevo usuario" crea uno. Al crear a alguien del equipo (líder, coordinador, coordinador de agenda, almacenista o encuestador) se llenan también los datos de su ficha.',
                '"Carga masiva" crea muchos de una vez a partir de una lista pegada.',
                'Las contraseñas temporales se muestran una sola vez: descárguelas o anótelas.',
                '"Restablecer contraseña" da una nueva clave temporal y cierra sus sesiones.',
                'A otro administrador solo puede activarlo, desactivarlo o cerrarle las sesiones.',
            ],
        ],
        [
            'titulo' => 'Listas',
            'texto' => 'Las listas alimentan los formularios: puestos de votación con su número de mesas, barrios, responsabilidades de los testigos y candidatos del E-14.',
            'pasos' => [
                'Escriba uno por línea y toque "Agregar".',
                'Los puestos con sus mesas también se pueden cargar desde Excel.',
                'Lo que ya se usa no se borra: se desactiva para que no aparezca en los formularios nuevos.',
            ],
        ],
        [
            'titulo' => 'Auditoría',
            'texto' => 'Muestra quién hizo qué y cuándo: ingresos, registros, cambios, descargas y más. Puede filtrar por usuario, acción y fechas.',
        ],
    ],

    'coordinador' => [
        [
            'titulo' => 'Inicio: su equipo de un vistazo',
            'texto' => 'Al ingresar ve las cifras de su equipo: referidos activos de sus líderes, cuántos líderes ingresaron, los duplicados por resolver y la gráfica de registros por día.',
        ],
        [
            'titulo' => 'Registrar personas',
            'texto' => 'Puede registrar personas a su nombre igual que un líder. Mientras escribe la cédula, la app le avisa si ya está registrada.',
            'pasos' => [
                'Escriba el nombre completo, la cédula y el teléfono.',
                'Elija el municipio, el puesto, la mesa si la sabe y el barrio o vereda.',
                'Toque "Guardar registro".',
            ],
        ],
        [
            'titulo' => 'Registros de su equipo',
            'texto' => 'En Registros ve las personas suyas y de sus líderes. Puede buscar, filtrar, corregir, descartar y restaurar.',
        ],
        [
            'titulo' => 'Duplicados',
            'texto' => 'Si dos de sus líderes registraron la misma cédula, usted decide con cuál se queda la persona con "Asignar a este líder". Si el cruce es con alguien de otro equipo, lo resuelve el administrador.',
        ],
        [
            'titulo' => 'Mis líderes',
            'texto' => 'Ve a sus líderes con sus registros y su ficha. Si un líder olvidó la contraseña, toque "Restablecer contraseña" y entréguele la clave temporal.',
        ],
        [
            'titulo' => 'Testigos, Día E, Informes y Mapa',
            'texto' => 'Puede crear testigos y ver la cobertura de mesas, seguir los reportes del Día E, descargar los informes de su equipo en Excel y ver el mapa.',
        ],
        [
            'titulo' => 'Mis insumos',
            'texto' => 'Si el almacén le entrega insumos a su nombre, en el menú aparece "Mis insumos". Allí ve lo que tiene en su poder y toca "Confirmar que recibí" en cada entrega cuando la tenga en sus manos.',
        ],
    ],

    'lider' => [
        [
            'titulo' => 'Registrar personas',
            'texto' => 'Es lo principal de su trabajo. Cada persona que apoya la campaña se anota con su cédula para contarla una sola vez.',
            'pasos' => [
                'Escriba el nombre completo, la cédula y el teléfono.',
                'Elija el municipio y el puesto de votación. Si no lo sabe, toque el botón de la Registraduría para consultarlo.',
                'Si sabe la mesa, escríbala. Elija el barrio o la vereda.',
                'Toque "Guardar registro". El formulario queda limpio para la siguiente persona.',
                'Si la app dice que otro líder ya la registró, puede confirmar: la coordinación decidirá con quién se queda.',
            ],
        ],
        [
            'titulo' => 'Mis registros',
            'texto' => 'Aquí están las personas que usted registró. Puede buscarlas y corregir sus datos con "Editar". También puede cargar varias desde Excel con "Importar desde Excel".',
        ],
        [
            'titulo' => 'Inicio y Mi resumen',
            'texto' => 'Inicio le muestra cuántas personas lleva, cuántas registró hoy y en la semana, y cuántas están sin mesa. Mi resumen las cuenta por barrio, puesto y mesa.',
        ],
        [
            'titulo' => 'Mis insumos',
            'texto' => 'Si el almacén le entrega insumos a su nombre, en el menú aparece "Mis insumos". Allí ve lo que tiene en su poder y toca "Confirmar que recibí" en cada entrega cuando la tenga en sus manos.',
        ],
    ],

    'testigo' => [
        [
            'titulo' => 'Su trabajo el día de la elección',
            'texto' => 'Usted reporta el formulario E-14 de sus mesas: una foto del formulario firmado y los votos de cada candidato. La campaña los ve al instante.',
        ],
        [
            'titulo' => 'Enviar el E-14 de una mesa',
            'pasos' => [
                'Espere a que el jurado termine el conteo y firme el formulario E-14.',
                'En Mis mesas, toque la mesa.',
                'Toque "Tomar foto del E-14". Que se vea completo, derecho y legible, con las firmas. Solo el formulario: no fotografíe tarjetones.',
                'Escriba los votos de cada candidato, los votos en blanco, los nulos y los no marcados, tal como dice el formulario.',
                'Revise que los números cuadren y toque "Enviar reporte".',
                'La mesa queda en verde con la hora de envío.',
            ],
        ],
        [
            'titulo' => 'Si no hay señal',
            'texto' => 'No se preocupe: el reporte queda guardado en el celular y se envía solo cuando vuelva la señal, aunque esté en otra pantalla de la app. La mesa queda en ámbar mientras tanto.',
            'pasos' => [
                'No borre la app ni los datos del navegador mientras haya reportes guardados.',
                'Cuando tenga señal puede tocar "Reintentar ahora".',
                'Si la app dice que un reporte no se pudo enviar, vuelva a llenarlo.',
            ],
        ],
        [
            'titulo' => 'Corregir un reporte',
            'texto' => 'Si se equivocó, abra la mesa otra vez, corrija y toque "Enviar corrección". El último envío reemplaza al anterior.',
        ],
    ],

    'encuestador' => [
        [
            'titulo' => 'Su trabajo',
            'texto' => 'Usted hace consultas en los barrios que le asignaron. Son anónimas: nunca se pide nombre, cédula ni teléfono.',
        ],
        [
            'titulo' => 'Hacer una consulta',
            'pasos' => [
                'En Mis barrios toque "+ Nueva consulta".',
                'Lea a la persona el aviso de "Antes de preguntar".',
                'Elija el barrio donde está y toque "Iniciar consulta".',
                'Toque la respuesta de cada pregunta. Si la app se cierra a mitad de camino, al volver a Mis barrios puede continuar donde iba.',
                'Revise y toque "Guardar consulta". Su avance aumenta en ese barrio.',
            ],
        ],
        [
            'titulo' => 'Si no hay señal',
            'texto' => 'La consulta queda guardada en el celular, aunque lo apague, y se envía sola cuando haya señal y la app esté abierta, en cualquier pantalla. Su avance cuenta las que están sin enviar.',
            'pasos' => [
                'Antes de salir, abra la app con internet para ingresar y descargar la consulta.',
                'Al terminar el día, conéctese a internet con la app abierta hasta que no queden consultas sin enviar. Lo que no se ha enviado solo está en ese equipo: si se daña o se pierde, se pierde.',
                'No borre los datos del navegador ni use el modo privado. En iPhone y iPad, instale la app en la pantalla de inicio.',
            ],
        ],
        [
            'titulo' => 'Buenas prácticas',
            'texto' => 'Haga cada consulta con calma y a personas distintas. Las consultas muy seguidas o con respuestas idénticas generan alertas que el administrador revisa y puede anular.',
        ],
    ],

    'almacenista' => [
        [
            'titulo' => 'Su trabajo',
            'texto' => 'Usted lleva la bodega de la campaña: lo que entra, lo que se entrega y lo que devuelven. Solo cantidades, nunca dinero. En Almacén ve cuánto queda de cada insumo; "Quedan pocas" y "Agotado" le avisan cuándo pedir más.',
        ],
        [
            'titulo' => 'Registrar lo que llega',
            'pasos' => [
                'En Almacén toque "Registrar entrada".',
                'Elija la fecha y, si tiene, escriba el número del acta o soporte.',
                'Agregue una línea por cada insumo con su cantidad.',
                'Toque "Guardar entrada". La existencia sube.',
            ],
            'texto' => 'Si falta un insumo en la lista, pídale al administrador que lo cree.',
        ],
        [
            'titulo' => 'Entregar insumos',
            'pasos' => [
                'En Almacén toque "Entregar".',
                'Escriba la cédula de quien recibe y toque "Buscar". La app la busca entre los usuarios y los referidos.',
                'Si no aparece, escriba su nombre, su teléfono y, si lo sabe, su barrio o vereda.',
                'Agregue las líneas con lo que entrega y toque "Guardar entrega".',
            ],
            'texto' => 'No puede entregar más de lo que hay en bodega. Cada búsqueda de cédula queda registrada: busque solo a quien viene por insumos.',
        ],
        [
            'titulo' => 'Recibir una devolución',
            'pasos' => [
                'En Almacén toque "Recibir devolución".',
                'Busque a la persona por su cédula: verá lo que tiene en su poder.',
                'Escriba cuánto devuelve de cada insumo y toque "Guardar devolución".',
            ],
            'texto' => 'Nadie devuelve más de lo que recibió.',
        ],
        [
            'titulo' => 'Corregir un error',
            'texto' => 'Los movimientos no se borran. En Movimientos toque "Anular" en el que está mal, escriba el motivo y regístrelo de nuevo bien hecho. La existencia se corrige sola.',
        ],
        [
            'titulo' => 'Informes para el equipo',
            'texto' => 'En Movimientos filtre por fechas, tipo o insumo y toque "Descargar Excel". El archivo trae los movimientos y las existencias. Cada descarga queda registrada.',
        ],
    ],

    'coordinador_agenda' => [
        [
            'titulo' => 'Su trabajo',
            'texto' => 'Usted lleva la agenda del candidato: reuniones, recorridos y eventos. Solo usted y el administrador la ven.',
        ],
        [
            'titulo' => 'Ver la semana o el mes',
            'texto' => 'En el celular toque el nombre del mes, arriba, para desplegarlo: cada punto es un evento de ese día. Toque un día para ver su semana. En el computador use los botones "Semana" y "Mes".',
        ],
        [
            'titulo' => 'Programar un evento',
            'pasos' => [
                'En Agenda toque "+ Nuevo evento".',
                'Escriba el título, el tipo, la fecha y hora, y el lugar.',
                'Si alguien lo pidió, anote quién (nombre, teléfono y organización).',
                'Elija el responsable: el líder o coordinador que lo organiza.',
                'Elija cuánto antes quiere el recordatorio por correo (30 minutos si no lo cambia).',
                'Toque "Guardar". Si se cruza con otro evento, la app le avisa y usted decide.',
            ],
        ],
        [
            'titulo' => 'Avisar al responsable',
            'texto' => 'Abra el evento y toque "Avisar por WhatsApp": se abre WhatsApp con el mensaje escrito para el responsable. Revíselo y envíelo. El recordatorio por correo también trae ese botón.',
        ],
        [
            'titulo' => 'Si cambia la fecha',
            'texto' => 'Abra el evento y toque "Reprogramar". El evento queda como reprogramado y cuenta cuántas veces se movió. El recordatorio se envía con la hora nueva.',
        ],
        [
            'titulo' => 'Después del evento',
            'texto' => 'Toque "Marcar realizado" y escriba cuántas personas asistieron. Si no se hizo, toque "Cancelar evento" y escriba el motivo.',
        ],
        [
            'titulo' => 'Recordatorios por correo',
            'texto' => 'Para recibirlos, escriba su correo en Mi cuenta. Allí mismo puede dejar de recibirlos.',
        ],
    ],

    'candidato' => [
        [
            'titulo' => 'Su cuenta',
            'texto' => 'Es una cuenta de consulta: ve toda la información de la campaña, pero no puede cambiar nada. Así nadie modifica datos por error desde su celular.',
        ],
        [
            'titulo' => 'Inicio, Registros e Informes',
            'texto' => 'Inicio le muestra la campaña de un vistazo. En Registros busca personas y filtra por coordinador o líder. En Informes ve los resúmenes por barrio, puesto, mesa, líder y coordinador, y los descarga en Excel.',
        ],
        [
            'titulo' => 'Día E y Mapa',
            'texto' => 'El día de la elección, Día E muestra los reportes de las mesas y las fotos de los E-14. El Mapa pinta los municipios, veredas y barrios según cuántos referidos tiene cada uno.',
        ],
        [
            'titulo' => 'Consultas internas',
            'texto' => 'En Consultas ve los Resultados y el Mapa de cada consulta. Son de uso interno: no se publican ni se comparten fuera del equipo. Cada vez que los ve o los descarga queda registrado.',
        ],
        [
            'titulo' => 'Almacén y Agenda',
            'texto' => 'En Almacén ve las existencias, los movimientos y el mapa de entregas. En Agenda ve sus reuniones y eventos y el informe por responsable. Si escribe su correo en Mi cuenta, le llegan los recordatorios antes de cada evento.',
        ],
        [
            'titulo' => 'Usuarios y fichas',
            'texto' => 'En Usuarios ve el equipo de la campaña y filtra por rol o coordinador. Con "Ficha" abre los datos de cada persona del equipo: su foto, su cédula y dónde vota (y cuántos registros tiene, si registra personas). Puede descargar las fichas en Excel, pero no cambia nada.',
        ],
        [
            'titulo' => 'Descargas',
            'texto' => 'Cada Excel que descarga queda en la auditoría de la campaña. Guárdelo en un lugar seguro: trae datos personales.',
        ],
    ],

    'comun' => [
        [
            'titulo' => 'Mi cuenta y su contraseña',
            'texto' => 'En Mi cuenta ve sus datos, cambia su contraseña y cierra la sesión.',
            'pasos' => [
                'La primera vez que ingresa, o después de que le den una clave temporal, la app le pide crear una contraseña nueva.',
                'No comparta su contraseña. Si la olvidó, pídale a quien le dio el acceso que se la restablezca.',
                'Si usa un celular prestado, toque "Cerrar sesión" al terminar.',
            ],
        ],
        [
            'titulo' => 'Datos personales',
            'texto' => 'La información de la campaña es confidencial y está protegida por la ley de datos personales (Ley 1581 de 2012). Úsela solo para el trabajo de la campaña.',
        ],
    ],
];
