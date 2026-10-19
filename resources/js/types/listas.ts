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
