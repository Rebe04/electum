/**
 * ¿La URL actual (`page.url`, con query) pertenece a la pantalla `href`? Coincide la ruta
 * exacta o una subruta (`/usuarios/12`), nunca un prefijo de otra palabra (`/registrar`).
 */
export function esActual(href: string, url: string): boolean {
    // Sin la barra final: '/registros/' es la misma pantalla que '/registros'.
    const ruta = new URL(href, 'http://x').pathname.replace(/\/+$/, '');
    const actual = new URL(url, 'http://x').pathname.replace(/\/+$/, '');

    return actual === ruta || actual.startsWith(`${ruta}/`);
}

/** Grupos del menú lateral (doc 06 §3), en el orden en que se muestran. */
export const GRUPOS_MENU = [
    { id: 'operacion', titulo: 'Operación' },
    { id: 'equipo', titulo: 'Equipo' },
    { id: 'inteligencia', titulo: 'Inteligencia' },
    { id: 'sistema', titulo: 'Sistema' },
] as const;

export type GrupoMenu = (typeof GRUPOS_MENU)[number]['id'];

/** Grupo de cada pantalla del menú (RF-SIS-07). "Mi cuenta" no va en grupo: va con el usuario. */
const GRUPO_DE: Record<string, GrupoMenu> = {
    inicio: 'operacion',
    registrar: 'operacion',
    registros: 'operacion',
    duplicados: 'operacion',
    mesas: 'operacion',
    misbarrios: 'operacion',
    almacen: 'operacion',
    misinsumos: 'operacion',
    agenda: 'operacion',
    testigos: 'equipo',
    diae: 'equipo',
    usuarios: 'equipo',
    informes: 'inteligencia',
    mapa: 'inteligencia',
    consultas: 'inteligencia',
    listas: 'sistema',
    auditoria: 'sistema',
};

/** Entradas que caben fijas en la barra inferior del celular. */
const FIJAS_EN_BARRA = 4;

/**
 * Barra inferior (doc 06 §3): con cuatro entradas o menos van todas; con más, las tres
 * primeras y el resto queda detrás de "Menú".
 */
export function repartirBarraInferior<T>(entradas: T[]): {
    fijas: T[];
    resto: T[];
} {
    if (entradas.length <= FIJAS_EN_BARRA) {
        return { fijas: entradas, resto: [] };
    }

    return {
        fijas: entradas.slice(0, FIJAS_EN_BARRA - 1),
        resto: entradas.slice(FIJAS_EN_BARRA - 1),
    };
}

/**
 * Menú agrupado (doc 06 §3): los grupos con entradas, en el orden de GRUPOS_MENU y cada uno
 * con sus entradas en el orden de la spec; aparte, "Mi cuenta" y lo que no tenga grupo.
 * Los títulos de grupo solo se muestran cuando el menú es largo (más de cuatro entradas).
 */
export function agruparMenu<T extends { id: string }>(
    entradas: T[],
): {
    grupos: { id: GrupoMenu; titulo: string | null; entradas: T[] }[];
    sueltas: T[];
} {
    const conTitulo = entradas.length > FIJAS_EN_BARRA;
    const grupos = GRUPOS_MENU.map((grupo) => ({
        id: grupo.id,
        titulo: conTitulo ? grupo.titulo : null,
        entradas: entradas.filter((e) => GRUPO_DE[e.id] === grupo.id),
    })).filter((grupo) => grupo.entradas.length > 0);

    return {
        grupos,
        sueltas: entradas.filter((e) => GRUPO_DE[e.id] === undefined),
    };
}
