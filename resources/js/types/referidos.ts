// Referenciados (RF-REF): props de Registrar/Create y Registros/Index (doc 06 §5.3 y §5.4).

/** Puesto de votación en un formulario; `activo` solo llega en Registros (también inactivos). */
export type PuestoOpcion = {
    id: number;
    nombre: string;
    municipio_id: number | null;
    mesas?: number | null;
    activo?: boolean;
};

/** Barrio o vereda en un formulario; `activo` solo llega en Registros (también inactivos). */
export type BarrioOpcion = {
    id: number;
    nombre: string;
    municipio_id: number;
    activo?: boolean;
};

/** Barrio de la lista del municipio o, si el municipio no tiene, escrito a mano (RF-REF-02). */
export type UbicacionBarrio = {
    barrio_id: number | null;
    barrio_texto: string;
};

/** Respuesta de la verificación en vivo (RF-REF-04). */
export type EstadoCedula = 'nuevo' | 'duplicado' | 'propio';

/** Lugar de votación (RF-REF-02): puesto de la lista o, si el municipio no tiene, texto. */
export type Lugar = {
    municipio_id: number | null;
    puesto_id: number | null;
    puesto_texto: string;
};

/** Datos de una persona en el formulario (RF-REF-01), al registrar y al editar. */
export type DatosReferido = Lugar &
    UbicacionBarrio & {
        nombre_completo: string;
        cedula: string;
        telefono: string;
        mesa: string;
    };

export type CatalogosRegistrar = {
    puestos: PuestoOpcion[];
    barrios: BarrioOpcion[];
    municipio_predeterminado: number;
    /** Solo para el soporte (RN-20): elige el líder responsable; vacía para los demás. */
    lideres: LiderOpcion[];
};

/** Fila de Registros (RF-REF-05). `otros` solo llega a los supervisores (RN-15). */
export type FilaReferido = {
    id: number;
    nombre_completo: string;
    cedula: string;
    telefono: string;
    municipio_id: number;
    municipio: string | null;
    puesto_id: number | null;
    puesto_texto: string | null;
    puesto: string | null;
    mesa: string | null;
    barrio_id: number | null;
    barrio_texto: string | null;
    barrio: string | null;
    lider: { id: number; codigo: string; nombre: string } | null;
    estado: 'activo' | 'descartado';
    motivo: string | null;
    creado: string;
    duplicado: boolean;
    otros?: number;
    /** RF-REF-12: otra persona tiene el mismo teléfono; solo llega a los supervisores (RN-15). */
    telefono_repetido?: boolean;
};

export type EstadoFiltro = 'activo' | 'descartado' | 'todos';

/** Filtros vigentes (RF-REF-05); `lider` y `estado` solo para sup., `coordinador` solo admin. */
export type FiltrosRegistros = {
    q: string;
    municipio: number | null;
    barrio: number | null;
    puesto: number | null;
    sin_mesa: boolean;
    duplicados: boolean;
    /** RF-REF-12: solo sup. */
    telefono_repetido: boolean;
    lider: number | null;
    estado: EstadoFiltro;
    coordinador: number | null;
};

export type LiderOpcion = {
    id: number;
    codigo: string;
    nombre: string;
    rol: 'admin' | 'coordinador' | 'lider';
    activo: boolean;
};

export type CatalogosRegistros = {
    /** Municipios usados en referidos o puestos (filtro). */
    municipios: { id: number; departamento: string; nombre: string }[];
    barrios: BarrioOpcion[];
    puestos: PuestoOpcion[];
    lideres: LiderOpcion[];
    coordinadores: {
        id: number;
        codigo: string;
        nombre: string;
        activo: boolean;
    }[];
};
