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
    /** Fecha local, AAAA-MM-DD. */
    creada: string;
};

export type OpcionesIniciales = {
    candidatos: string[];
    problemas: string[];
};

export type ConsultaDetalle = {
    id: number;
    nombre: string;
    estado: EstadoConsulta;
    candidatos: string[];
    problemas: string[];
    candidato_propio: string | null;
    creada: string;
    /** Incluidas las anuladas: no se quitan ni renombran opciones, ni se elimina. */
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

/** Una pregunta fija con sus opciones (RF-CON-01), tal como la arma el servidor. */
export type PreguntaConsulta = {
    campo: 'intencion' | 'segunda' | 'decision' | 'problema' | 'edad';
    titulo: string;
    opciones: string[];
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
export type RespuestaRegistrada = { hechas: number; repetida?: true };

/** Una respuesta en las tablas de alertas y anuladas (RF-CON-07). */
export type FilaRespuesta = {
    id: number;
    /** Hora local MM-DD HH:MM. */
    hora: string;
    barrio: string;
    /** Las 5 respuestas separadas por " · ". */
    respuestas: string;
};

/** Pestaña "Trabajo de campo" (RF-CON-06, RF-CON-07); solo llega en esa pestaña. */
export type CampoConsulta = {
    kpis: {
        recibidas: number;
        meta: number;
        avance: number | null;
        encuestadores_con_alertas: number;
        anuladas: number;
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
};

export type FiltrosConsulta = {
    barrio: number | null;
    desde: string | null;
    hasta: string | null;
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
    blando_pct: number;
    propio_pct: number | null;
};

/** Pestaña "Resultados" (RF-CON-08); también llega en "Mapa". */
export type ResultadosConsulta = {
    n: number;
    margen: number | null;
    confianza: number;
    intencion: Conteo[];
    segunda: Conteo[];
    decision: Conteo[];
    problema: Conteo[];
    edad: { edad: string; n: number; pct: number; intencion: Conteo[] }[];
    blando: {
        opcion: string;
        votantes: number;
        blandos: number;
        pct: number;
    }[];
    segunda_blandos: { rivales: boolean; n: number; opciones: Conteo[] };
    barrios: (ResumenZona & { barrio_id: number; barrio: string })[];
    /** null sin candidato de la campaña. */
    reforzar: { barrio: string; detalle: string }[] | null;
};

/** Pestaña "Mapa" (RF-CON-09); null si el municipio no tiene mapa. */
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
