/** Fila válida de la vista previa (RF-IMP-06). */
export type FilaRevisada = {
    fila: number;
    nombre: string;
    cedula: string;
    telefono: string;
    municipio: string;
    puesto: string;
    mesa: string | null;
    barrio: string;
};

export type ErrorDeFila = {
    fila: number;
    cedula: string;
    nombre: string;
    mensaje: string;
};

/** Vista previa (`flash.importacion` al revisar). */
export type RevisionImportacion = {
    total: number;
    nuevos: number;
    duplicados: number;
    ya_registrados: number;
    /** Hasta 300; `total_errores` cuenta todos. */
    errores: ErrorDeFila[];
    total_errores: number;
    a_guardar: number;
    muestra: FilaRevisada[];
    lista_duplicados: FilaRevisada[];
    lista_ya_registrados: FilaRevisada[];
};

/** Resultado al guardar (`flash.importacion`). */
export type ImportacionGuardada = { guardados: number };
