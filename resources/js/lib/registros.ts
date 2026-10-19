import type { CatalogosRegistros, FiltrosRegistros } from '@/types/referidos';

/**
 * Consulta de Registros con solo los filtros que difieren de lo predeterminado (RF-REF-05).
 *
 * El servidor recuerda los últimos filtros y, al abrir Registros sin consulta, vuelve a ellos;
 * por eso, si ya no queda ningún filtro, la visita debe ser `?limpiar=1` (los olvida). Si no, al
 * quitar el último filtro el listado volvería a aplicarlo.
 */
/** La búsqueda como la guarda el servidor: sin espacios al borde ni repetidos. */
export function normalizarBusqueda(q: string): string {
    return q.trim().replace(/\s+/g, ' ');
}

export function consultaRegistros(
    filtros: FiltrosRegistros,
): Record<string, string | number> {
    const consulta: Record<string, string | number> = {};
    const q = normalizarBusqueda(filtros.q);

    if (q !== '') {
        consulta.q = q;
    }

    for (const clave of [
        'municipio',
        'barrio',
        'puesto',
        'lider',
        'coordinador',
    ] as const) {
        const valor = filtros[clave];

        if (valor !== null) {
            consulta[clave] = valor;
        }
    }

    if (filtros.sin_mesa) {
        consulta.sin_mesa = 1;
    }

    if (filtros.duplicados) {
        consulta.duplicados = 1;
    }

    if (filtros.telefono_repetido) {
        consulta.telefono_repetido = 1;
    }

    if (filtros.estado !== 'activo') {
        consulta.estado = filtros.estado;
    }

    return Object.keys(consulta).length === 0 ? { limpiar: 1 } : consulta;
}

/** ¿Hay algún filtro distinto de lo predeterminado? (muestra "Limpiar filtros"). */
export function hayFiltros(filtros: FiltrosRegistros): boolean {
    return !('limpiar' in consultaRegistros(filtros));
}

/** Filtro aplicado como pill: su texto y el cambio que lo quita. */
export type FiltroAplicado = {
    clave: keyof FiltrosRegistros;
    texto: string;
    quitar: Partial<FiltrosRegistros>;
};

const ESTADOS = {
    activo: 'Activos',
    descartado: 'Descartados',
    todos: 'Todos',
};

/** Texto del elemento del catálogo; si ya no está (filtro guardado), su id. */
function buscar<T extends { id: number }>(
    lista: T[],
    id: number,
    texto: (item: T) => string,
): string {
    const item = lista.find((i) => i.id === id);

    return item ? texto(item) : `#${id}`;
}

const porNombre = (i: { nombre: string }) => i.nombre;
const conCodigo = (u: { codigo: string; nombre: string }) =>
    `${u.codigo} · ${u.nombre}`;

/**
 * Filtros aplicados, en el orden del panel, para mostrarlos como pills con el panel cerrado.
 * La búsqueda no cuenta (siempre está a la vista) ni "Activos" (lo predeterminado).
 */
export function filtrosAplicados(
    filtros: FiltrosRegistros,
    catalogos: CatalogosRegistros,
): FiltroAplicado[] {
    const pills: FiltroAplicado[] = [];
    const nombres: [
        'municipio' | 'puesto' | 'barrio' | 'lider' | 'coordinador',
        string,
        (id: number) => string,
    ][] = [
        [
            'municipio',
            'Municipio',
            (id) => buscar(catalogos.municipios, id, porNombre),
        ],
        ['puesto', 'Puesto', (id) => buscar(catalogos.puestos, id, porNombre)],
        ['barrio', 'Barrio', (id) => buscar(catalogos.barrios, id, porNombre)],
        ['lider', 'Líder', (id) => buscar(catalogos.lideres, id, conCodigo)],
        [
            'coordinador',
            'Coordinador',
            (id) => buscar(catalogos.coordinadores, id, conCodigo),
        ],
    ];

    for (const [clave, etiqueta, nombre] of nombres) {
        const id = filtros[clave];

        if (id !== null) {
            pills.push({
                clave,
                texto: `${etiqueta}: ${nombre(id)}`,
                quitar: { [clave]: null },
            });
        }
    }

    if (filtros.estado !== 'activo') {
        pills.push({
            clave: 'estado',
            texto: `Estado: ${ESTADOS[filtros.estado]}`,
            quitar: { estado: 'activo' },
        });
    }

    if (filtros.sin_mesa) {
        pills.push({
            clave: 'sin_mesa',
            texto: 'Sin mesa',
            quitar: { sin_mesa: false },
        });
    }

    if (filtros.duplicados) {
        pills.push({
            clave: 'duplicados',
            texto: 'Duplicados',
            quitar: { duplicados: false },
        });
    }

    if (filtros.telefono_repetido) {
        pills.push({
            clave: 'telefono_repetido',
            texto: 'Teléfono repetido',
            quitar: { telefono_repetido: false },
        });
    }

    return pills;
}
