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
