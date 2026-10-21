import type { ResumenInforme } from '@/types/informes';
import type { MapaInicio } from '@/types/mapa';

/** RF-INF-06: primeras filas de un informe y cuántas tiene en total. */
export type Primeras<T> = { filas: T[]; total: number };

/** `municipio`: "Nombre (Departamento)"; distingue dos barrios con el mismo nombre. */
export type BarrioInicio = {
    barrio: string;
    municipio: string;
    personas: number;
};

export type LiderInicio = {
    codigo: string;
    nombre: string;
    /** Solo para el administrador: "C-001 - Nombre"; null si no tiene o si mira un coordinador. */
    coordinador: string | null;
    registros: number;
    duplicados: number;
    /** Hora local "AAAA-MM-DD HH:MM:SS"; null si no tiene registros. */
    ultimo_registro: string | null;
    activo: boolean;
};

/** Props de `Inicio/Index`: cruces, mesas y líderes solo llegan a los supervisores. */
export type PropsInicio = {
    supervisor: boolean;
    admin: boolean;
    /** El candidato (RN-23): las cifras sin los enlaces a Duplicados y Testigos. */
    lectura?: boolean;
    /** Fecha local de hoy, "AAAA-MM-DD". */
    hoy: string;
    /** Momento en que se armó la página (ISO, UTC). */
    actualizado: string;
    resumen: ResumenInforme;
    cruces?: number;
    mesas?: { con_testigo: number; definidas: number };
    /** Diferidas: llegan después de la página. */
    barrios?: Primeras<BarrioInicio>;
    lideres?: Primeras<LiderInicio>;
    /** Supervisores (RF-INF-06): mapa del municipio; null si no tiene mapa de barrios ni veredas. */
    mapa?: MapaInicio | null;
};
