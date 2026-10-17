// Día de la elección (RF-DIA-01…09; doc 05 §5).

export type CandidatoE14 = { id: number; nombre: string };

export type ReporteResumen = {
    id: number;
    mesa: number;
    votos_urna: number;
    /** ISO 8601 con el desfase de Colombia: última modificación. */
    hora: string;
    cliente_id: string | null;
};

export type MisMesas = {
    testigo: {
        nombre: string;
        puesto: string;
        municipio: string;
        responsabilidad: string;
        mesas_asignadas: string | null;
    };
    /** null: el puesto no tiene mesas definidas (entrada libre, 1 a 500). */
    mesas: number[] | null;
    reportes: ReporteResumen[];
    candidatos: CandidatoE14[];
};

export type ReportePropio = {
    id: number;
    puesto_id: number;
    mesa: number;
    sufragantes: number | null;
    votos_urna: number;
    blanco: number;
    nulos: number;
    no_marcados: number;
    observaciones: string | null;
    cliente_id: string | null;
    creado_en: string;
    actualizado_en: string | null;
    hora: string;
    votos: { candidato_id: number; votos: number }[];
};

export type ReporteEnviado = { id: number; alertas: string[]; repetido?: true };
