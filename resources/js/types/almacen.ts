/** Estado de alerta de un insumo (RF-ALM-02). */
export type EstadoInsumo = 'agotado' | 'pocas' | 'normal';

/** Insumo con su existencia y lo entregado (RF-ALM-02, RF-ALM-03). */
export type FilaExistencia = {
    id: number;
    nombre: string;
    unidad: string;
    existencia: number;
    minimo_alerta: number;
    activo: boolean;
    entregadas: number;
    estado: EstadoInsumo;
};

export type CifrasAlmacen = {
    insumos: number;
    unidades: number;
    por_agotarse: number;
};

/** Opción de insumo en las líneas; `disponible` es la existencia o lo que tiene la persona. */
export type OpcionInsumo = {
    id: number;
    nombre: string;
    unidad: string;
    disponible: number;
};

/** Línea del formulario de un movimiento (texto de los controles). */
export type LineaForm = { insumo_id: string; cantidad: string };

/** Lo que una persona tiene en su poder de un insumo (RF-ALM-05). */
export type Tenencia = {
    insumo_id: number;
    nombre: string;
    unidad: string;
    cantidad: number;
    activo: boolean;
};

/** Resultado de buscar una cédula en entregas y devoluciones (RF-ALM-05). */
export type PersonaBuscada = {
    /** Marca de la búsqueda (RF-ALM-05): se envía al guardar para volver a ella si hay un error. */
    busqueda: string | null;
    cedula: string;
    encontrada: boolean;
    tipo: 'usuario' | 'referido' | 'externa' | null;
    nombre: string | null;
    etiqueta: string | null;
    lugar: string | null;
    tenencias: Tenencia[];
};

export type InsumoActivo = {
    id: number;
    nombre: string;
    unidad: string;
    existencia: number;
};

export type TipoMovimiento = 'entrada' | 'entrega' | 'devolucion';

/** Fila de Movimientos (RF-ALM-07). */
export type FilaMovimiento = {
    id: number;
    tipo: TipoMovimiento;
    fecha: string;
    lineas: { insumo: string; unidad: string; cantidad: number }[];
    persona: {
        nombre: string;
        cedula: string;
        tipo: string | null;
    } | null;
    lugar: string | null;
    acta: string | null;
    nota: string | null;
    registro: string | null;
    anulado: boolean;
    motivo_anulacion: string | null;
    confirmado_en: string | null;
};

export type FiltrosMovimientos = {
    tipo: TipoMovimiento | null;
    insumo: number | null;
    desde: string | null;
    hasta: string | null;
    cedula: string | null;
};
