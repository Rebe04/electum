// Formatos de presentación (RNF-09): es-CO y hora de Colombia (CLAUDE.md §5).
const ZONA = 'America/Bogota';

const numero = new Intl.NumberFormat('es-CO');
const fecha = new Intl.DateTimeFormat('es-CO', {
    timeZone: ZONA,
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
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

export function fechaCorta(iso: string): string {
    return fecha.format(new Date(iso));
}

export function horaCorta(iso: string): string {
    return hora.format(new Date(iso));
}

export function fechaHora(iso: string): string {
    return `${fechaCorta(iso)} ${horaCorta(iso)}`;
}
