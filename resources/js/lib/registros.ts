import type { FiltrosRegistros } from '@/types/referidos';

/**
 * Consulta de Registros con solo los filtros que difieren de lo predeterminado (RF-REF-05).
 *
 * El servidor recuerda los últimos filtros y, al abrir Registros sin consulta, vuelve a ellos;
 * por eso, si ya no queda ningún filtro, la visita debe ser `?limpiar=1` (los olvida). Si no, al
 * quitar el último filtro el listado volvería a aplicarlo.
 */
export function consultaRegistros(
    filtros: FiltrosRegistros,
): Record<string, string | number> {
    const consulta: Record<string, string | number> = {};
    const q = filtros.q.trim();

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

    if (filtros.estado !== 'activo') {
        consulta.estado = filtros.estado;
    }

    return Object.keys(consulta).length === 0 ? { limpiar: 1 } : consulta;
}

/** ¿Hay algún filtro distinto de lo predeterminado? (muestra "Limpiar filtros"). */
export function hayFiltros(filtros: FiltrosRegistros): boolean {
    return !('limpiar' in consultaRegistros(filtros));
}
