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
