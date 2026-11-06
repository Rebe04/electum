// Props de Consultas/Index y Consultas/Show (RF-CON-02…04, doc 06 §5.15).

export type EstadoConsulta = 'abierta' | 'cerrada';

export type PestanaConsulta =
    | 'campo'
    | 'resultados'
    | 'mapa'
    | 'metas'
    | 'configuracion';

export type FilaConsulta = {
    id: number;
    nombre: string;
    estado: EstadoConsulta;
    /** Respuestas no anuladas. */
    recibidas: number;
    meta: number;
    encuestadores: number;
    preguntas: number;
    /** Respuestas que el servidor no pudo contar (RF-CON-13). */
    por_revisar: number;
    /** Fecha local, AAAA-MM-DD. */
    creada: string;
};

/** Una consulta eliminada a la que le llegaron respuestas guardadas (RF-CON-04). */
export type ConsultaEliminada = {
    id: number;
    nombre: string;
    por_revisar: number;
};

/** Una pregunta como la edita el formulario (RF-CON-03); también la plantilla al crear. */
export type PreguntaFormulario = {
    id: number | null;
    texto: string;
    opciones: string[];
    principal: boolean;
};

export type ConsultaDetalle = {
    id: number;
    nombre: string;
    estado: EstadoConsulta;
    preguntas: PreguntaFormulario[];
    opcion_campana: string | null;
    creada: string;
    /** Incluidas las anuladas y las por revisar: no se cambia lo existente, ni se elimina. */
    tiene_respuestas: boolean;
};

export type Asignacion = {
    encuestador_id: number;
    barrio_id: number;
    meta: number;
};

export type OpcionEncuestador = {
    id: number;
    codigo: string;
    nombre: string;
    activo: boolean;
};

export type OpcionBarrio = { id: number; nombre: string; activo: boolean };

/** Pestaña "Barrios y metas" (RF-CON-05); solo llega en esa pestaña. */
export type MetasConsulta = {
    asignaciones: Asignacion[];
    encuestadores: OpcionEncuestador[];
    barrios: OpcionBarrio[];
};

/** Una pregunta con sus opciones (RF-CON-01), tal como le llega al encuestador. */
export type PreguntaConsulta = {
    id: number | string;
    texto: string;
    opciones: { id: number | string; texto: string }[];
};

export type BarrioAsignado = {
    id: number;
    nombre: string;
    meta: number;
    /** Sus respuestas no anuladas ya recibidas por el servidor. */
    hechas: number;
};

export type ConsultaEnCampo = {
    id: number;
    nombre: string;
    preguntas: PreguntaConsulta[];
    barrios: BarrioAsignado[];
};

/** Mis barrios del encuestador (RF-CON-11): la página y `/mis-barrios/datos`. */
export type MisBarrios = { consultas: ConsultaEnCampo[] };

/** Respuesta de `POST /mis-barrios/respuestas`. */
export type RespuestaRegistrada = {
    hechas: number;
    repetida?: true;
    /** No se pudo contar: el servidor la guardó para que el administrador decida (RF-CON-13). */
    por_revisar?: true;
    motivo?: string;
};

/** Una respuesta en las tablas de alertas y anuladas (RF-CON-07). */
export type FilaRespuesta = {
    id: number;
    /** Hora local MM-DD HH:MM. */
    hora: string;
    barrio: string;
};

/** Pestaña "Trabajo de campo" (RF-CON-06, RF-CON-07); solo llega en esa pestaña. */
export type CampoConsulta = {
    kpis: {
        recibidas: number;
        meta: number;
        avance: number | null;
        encuestadores_con_alertas: number;
        anuladas: number;
        por_revisar: number;
    };
    barrios: {
        barrio_id: number;
        nombre: string;
        meta: number;
        hechas: number;
        pct: number;
    }[];
    encuestadores: {
        id: number;
        encuestador: string;
        barrios: string;
        hoy: number;
        total: number;
        meta: number;
        alertas: string[];
    }[];
    alertas: {
        encuestador_id: number;
        encuestador: string;
        /** Todas sus marcadas; a la pantalla llegan hasta 200. */
        total: number;
        respuestas: (FilaRespuesta & { motivos: string[] })[];
    }[];
    anuladas: (FilaRespuesta & { encuestador: string; motivo: string })[];
    /** Las más antiguas, hasta 200 (RF-CON-13). */
    por_revisar: (FilaRespuesta & { encuestador: string; motivo: string })[];
};

export type FiltrosConsulta = {
    barrio: number | null;
    desde: string | null;
    hasta: string | null;
    /** La pregunta que se cruza con la principal, si se eligió (RF-CON-08). */
    cruce?: number | null;
};

export type Conteo = { opcion: string; n: number; pct: number };

/** Quién va adelante en un barrio o zona (RF-CON-08, RF-CON-09). */
export type ResumenZona = {
    n: number;
    margen: number | null;
    suficiente: boolean;
    lider: string | null;
    pct_lider: number;
    segundo: string | null;
    pct_segundo: number;
    ventaja: number;
    propio_pct: number | null;
};

/** Pestaña "Resultados" (RF-CON-08); también llega en "Mapa". */
export type ResultadosConsulta = {
    n: number;
    margen: number | null;
    confianza: number;
    preguntas: {
        id: number;
        texto: string;
        principal: boolean;
        opciones: Conteo[];
    }[];
    /** null sin pregunta principal. */
    pregunta_principal: string | null;
    opcion_campana: string | null;
    /** Las que se pueden cruzar con la principal. */
    preguntas_cruce: { id: number; texto: string }[];
    /** null sin pregunta principal o con una sola pregunta. */
    cruce: {
        pregunta_id: number;
        pregunta: string;
        filas: { opcion: string; n: number; reparto: Conteo[] }[];
    } | null;
    barrios: (ResumenZona & { barrio_id: number; barrio: string })[];
    /** null sin opción de la campaña. */
    reforzar: { barrio: string; detalle: string }[] | null;
};

/** Pestaña "Mapa" (RF-CON-09); null si el municipio no tiene mapa o no hay pregunta principal. */
export type MapaResultados = {
    niveles: {
        clave: 'barrios' | 'veredas';
        titulo: string;
        archivo: string;
    }[];
    municipio: string;
    candidatos: string[];
    barrios: (ResumenZona & { nombre: string })[];
    veredas: (ResumenZona & { nombre: string })[];
    casco: ResumenZona;
    no_ubicados: string[];
};
