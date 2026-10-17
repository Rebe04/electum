import type { FiltrosLugarEquipo } from '@/components/selectores-filtro';

/** Filtros de informes (RF-INF-01): los mismos de lugar y equipo que Registros. */
export type FiltrosInforme = FiltrosLugarEquipo;

export type PestanaInforme = { tipo: string; etiqueta: string };

export type DiaRegistros = { fecha: string; registros: number };

/** RF-INF-02. `equipo` solo llega a los supervisores. */
export type ResumenInforme = {
    registros: number;
    personas: number;
    personas_duplicadas: number;
    sin_mesa: number;
    hoy: number;
    ultimos_7_dias: number;
    por_dia: DiaRegistros[];
    equipo: {
        total: number;
        con_registros: number;
        activos_24h: number;
    } | null;
};

export type ColumnaInforme = { clave: string; titulo: string; numero: boolean };

export type FilaInforme = Record<string, string | number | null>;

/** RF-INF-03: a lo más 500 filas en pantalla; `total_filas` cuenta todas. */
export type TablaDeInforme = {
    titulo: string;
    columnas: ColumnaInforme[];
    filas: FilaInforme[];
    total_filas: number;
    /** Suma de cada columna numérica (Personas va en null); null si el informe no lleva Total. */
    totales: Record<string, number | null> | null;
    /** Columna con barra: `personas`, `registros` o ninguna. */
    barra: string | null;
};
