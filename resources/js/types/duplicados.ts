/** Registro activo dentro de un cruce (RF-DUP-01). */
export type RegistroCruce = {
    id: number;
    nombre_completo: string;
    telefono: string;
    municipio: string | null;
    puesto: string | null;
    mesa: string | null;
    barrio: string | null;
    creado: string;
    lider: {
        id: number;
        codigo: string;
        nombre: string;
        rol: 'admin' | 'coordinador' | 'lider';
    };
    /** Coordinador del líder (él mismo si el líder es coordinador); `null` si no tiene. */
    coordinador: { codigo: string; nombre: string } | null;
    en_alcance: boolean;
};

/** Personas con más de un registro activo: un cruce por cédula (RF-DUP-01). */
export type GrupoCruce = {
    cedula: string;
    /** Nombre del registro más antiguo. */
    nombre: string;
    /** Todos los registros están en el alcance de quien mira. */
    puede_resolver: boolean;
    registros: RegistroCruce[];
};
