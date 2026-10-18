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

/** Paleta de candidatos por posición (doc 06 §3). */
export const COLORES_CANDIDATOS = [
    '#1E5BFF',
    '#E0582B',
    '#0E9F8E',
    '#8A4DFF',
    '#D69A00',
    '#D63C8A',
    '#2F8F3A',
] as const;

export type ReporteTablero = {
    id: number;
    puesto_id: number;
    puesto: string;
    municipio: string;
    mesa: number;
    sufragantes: number | null;
    votos_urna: number;
    blanco: number;
    nulos: number;
    no_marcados: number;
    observaciones: string | null;
    hora: string;
    testigo: string;
    telefono: string | null;
    votos: { candidato_id: number; votos: number }[];
    total_candidatos: number;
    alertas: string[];
    /** Cuenta en el consolidado (el más reciente de su mesa). */
    principal: boolean;
};

export type TableroDiaE = {
    mesas_total: number;
    mesas_reportadas: number;
    porcentaje_mesas: number | null;
    votos_urna: number;
    blanco: number;
    nulos: number;
    no_marcados: number;
    /** Candidatos activos. */
    candidatos: number;
    alertas: number;
    total_reportes: number;
    consolidado: {
        candidato_id: number;
        /** Lugar en el tarjetón (color del candidato). */
        posicion: number;
        nombre: string;
        votos: number;
        porcentaje: number;
    }[];
    avance: {
        puesto_id: number;
        municipio: string;
        puesto: string;
        mesas: number | null;
        reportadas: number;
        /** null: el puesto no tiene mesas definidas. */
        pendientes: number[] | null;
    }[];
    reportes: ReporteTablero[];
};

export type DetalleReporte = {
    id: number;
    puesto: string;
    municipio: string;
    mesa: number;
    testigo: string;
    telefono: string | null;
    hora: string;
    alertas: string[];
    sufragantes: number | null;
    votos_urna: number;
    votos: { nombre: string; votos: number }[];
    blanco: number;
    nulos: number;
    no_marcados: number;
    observaciones: string | null;
    foto: string;
};
