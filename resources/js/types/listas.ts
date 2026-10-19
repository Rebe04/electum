// Props de `Listas/Index` (ListaController@index, RF-LIS-01 y RF-LIS-06).

export type Puesto = {
    id: number;
    nombre: string;
    activo: boolean;
    municipio_id: number | null;
    municipio: string | null;
    mesas: number | null;
    /** Referidos activos que lo usan. */
    usos: number;
    /** Testigos activos que lo usan. */
    testigos: number;
};

export type Barrio = {
    id: number;
    nombre: string;
    activo: boolean;
    municipio_id: number;
    municipio: string;
    usos: number;
};

export type Responsabilidad = {
    id: number;
    nombre: string;
    activo: boolean;
    testigos: number;
};

/** Candidato del E-14 visto por el admin; `usos` = reportes con votos para él. */
export type CandidatoLista = {
    id: number;
    nombre: string;
    activo: boolean;
    usos: number;
};

/** Municipio con mapa cuyos barrios y veredas se pueden cargar como oficiales (RF-LIS-07). */
export type OficialesMunicipio = {
    /** "Departamento/Municipio". */
    municipio: string;
    nombre: string;
    barrios: number;
    veredas: number;
};

export type MunicipioOpcion = {
    id: number;
    departamento: string;
    nombre: string;
};

export type Catalogo =
    | 'puestos'
    | 'barrios'
    | 'responsabilidades'
    | 'candidatos';

/** Fila con error de la carga de puestos (RF-LIS-08), con los valores como venían. */
export type ErrorPuesto = {
    fila: number;
    municipio: string;
    puesto: string;
    mensaje: string;
};

/** Vista previa de la carga de puestos (`flash.importacion_puestos` al revisar). */
export type RevisionPuestos = {
    total: number;
    nuevos: number;
    actualizar: number;
    sin_cambios: number;
    /** Hasta 300; `total_errores` cuenta todos. */
    errores: ErrorPuesto[];
    total_errores: number;
    a_guardar: number;
    /** Hasta 100. */
    lista_nuevos: {
        fila: number;
        puesto: string;
        municipio: string;
        mesas: number | null;
    }[];
    /** Hasta 100. */
    lista_actualizar: {
        fila: number;
        puesto: string;
        municipio: string;
        antes: number | null;
        despues: number;
    }[];
};

/** Resultado al guardar (`flash.importacion_puestos`). */
export type PuestosGuardados = { creados: number; actualizados: number };
