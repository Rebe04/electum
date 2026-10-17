// Formatos de presentación (RNF-09): es-CO y hora de Colombia (CLAUDE.md §5).
const ZONA = 'America/Bogota';

const numero = new Intl.NumberFormat('es-CO');
const fecha = new Intl.DateTimeFormat('es-CO', {
    timeZone: ZONA,
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
});
const fechaCorta2 = new Intl.DateTimeFormat('es-CO', {
    timeZone: ZONA,
    day: '2-digit',
    month: '2-digit',
    year: '2-digit',
});
const hora = new Intl.DateTimeFormat('es-CO', {
    timeZone: ZONA,
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
});

export function num(valor: number): string {
    return numero.format(valor);
}

/** Fecha válida, o `null` si no hay fecha (p. ej. "nunca ingresó") o no se puede leer. */
function leer(iso: string | null): Date | null {
    const valor = iso === null ? null : new Date(iso);

    return valor && !Number.isNaN(valor.getTime()) ? valor : null;
}

export function fechaCorta(iso: string | null): string {
    const valor = leer(iso);

    return valor ? fecha.format(valor) : '';
}

/** "dd/mm/aa" (cifras de la ficha, RF-FIC-02). */
export function fechaAnio2(iso: string | null): string {
    const valor = leer(iso);

    return valor ? fechaCorta2.format(valor) : '';
}

export function horaCorta(iso: string | null): string {
    const valor = leer(iso);

    return valor ? hora.format(valor) : '';
}

export function fechaHora(iso: string | null): string {
    return leer(iso) ? `${fechaCorta(iso)} ${horaCorta(iso)}` : '';
}
