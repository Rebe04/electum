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
