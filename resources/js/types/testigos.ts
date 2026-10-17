// Props de Testigos/Index (RF-TES-03…09, doc 06 §5.9).

export type EstadoTestigos = 'activos' | 'inactivos' | 'todos';

export type FiltrosTestigos = {
    q: string;
    puesto: number | null;
    responsabilidad: number | null;
    estado: EstadoTestigos;
    sin_mesa: boolean;
};

export type FilaTestigo = {
    id: number;
    nombre_completo: string;
    cedula: string;
    telefono: string | null;
    correo: string | null;
    puesto_id: number;
    puesto: string | null;
    municipio: string | null;
    mesas: number[] | null;
    mesas_texto: string;
    responsabilidad_id: number;
    responsabilidad: string | null;
    observaciones: string | null;
    activo: boolean;
    creado: string;
    acceso: {
        usuario: string;
        activo: boolean;
        pendiente: boolean;
        ultimo_acceso: string | null;
    } | null;
    reportes: number;
    /** Solo para el admin (RF-TES-03). */
    registrado_por?: { codigo: string; nombre: string } | null;
};

export type PuestoTestigo = {
    id: number;
    nombre: string;
    municipio_id: number | null;
    municipio: string | null;
    mesas: number | null;
    activo: boolean;
};

export type CatalogosTestigos = {
    puestos: PuestoTestigo[];
    responsabilidades: { id: number; nombre: string; activo: boolean }[];
    municipio_predeterminado: number;
};

export type PuestoCobertura = {
    municipio: string;
    puesto: string;
    mesas: number | null;
    testigos: number;
    cubiertas: number;
    sin_testigo: number | null;
    cobertura: number | null;
    lista_sin_testigo: string | null;
    repetidas: string;
};

export type CoberturaMesas = {
    puestos: PuestoCobertura[];
    totales: {
        testigos: number;
        mesas_definidas: number;
        mesas_con_testigo: number;
        cobertura: number | null;
    };
};
