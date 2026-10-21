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
