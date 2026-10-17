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
    activo?: boolean;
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
export type DatosReferido = Lugar & {
    nombre_completo: string;
    cedula: string;
    telefono: string;
    mesa: string;
    barrio_id: number | null;
};

export type CatalogosRegistrar = {
    puestos: PuestoOpcion[];
    barrios: BarrioOpcion[];
    municipio_predeterminado: number;
};
