/** Nivel del mapa (RF-MAP-03): departamento por municipios, municipio por veredas o casco urbano. */
export type ClaveNivel = 'departamento' | 'veredas' | 'barrios';

export type NivelMapa = {
    clave: ClaveNivel;
    titulo: string;
    /** URL del archivo estático del nivel (doc 04 §7), con versión. */
    archivo: string;
};

/** Zona del plano con sus totales (RF-MAP-02). */
export type ZonaConDatos = {
    nombre: string;
    referidos: number;
    lideres: number;
};

export type DatosMapa = {
    total: number;
    municipios: {
        departamento: string;
        municipio: string;
        referidos: number;
    }[];
    puestos: { puesto: string; referidos: number }[];
    /** Zonas del casco urbano; sin mapa del municipio, los barrios de la lista. */
    barrios: ZonaConDatos[];
    veredas: ZonaConDatos[] | null;
    casco: number | null;
    no_ubicados: { total: number; nombres: string[] } | null;
};

export type FiltrosMapa = {
    coordinador: number | null;
    lider: number | null;
};

export type PersonaFiltro = {
    id: number;
    codigo: string;
    nombre: string;
    activo: boolean;
};

/** Formato de los archivos de mapa (doc 04 §7). */
export type Punto = [number, number];

export type ZonaGeo = {
    nombre: string;
    alias?: string[];
    trazado: string;
    rotulo: Punto;
};

export type NivelGeo = {
    fuente: string;
    nota?: string;
    lienzo: Punto;
    zonas: ZonaGeo[];
    borde?: string;
    casco?: { trazado: string; rotulo: Punto };
    fondo?: string;
};

export type ArchivoDepartamento = {
    formato: 1;
    departamento: string;
    fuente: string;
    lienzo: Punto;
    zonas: ZonaGeo[];
};

export type ArchivoMunicipio = {
    formato: 1;
    departamento: string;
    municipio: string;
    veredas?: NivelGeo;
    barrios?: NivelGeo;
};
