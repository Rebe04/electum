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

const unDecimal = new Intl.NumberFormat('es-CO', {
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
});

export function num(valor: number): string {
    return numero.format(valor);
}

/** Cifra con un decimal y coma (RF-CON-08: "64,0"). */
export function dec1(valor: number): string {
    return unDecimal.format(valor);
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

/**
 * Fecha y hora local "AAAA-MM-DD HH:MM:SS" (ya en hora de Colombia) contada desde `hoy`
 * ("AAAA-MM-DD", fecha local del servidor), RF-INF-06: "hoy, 9:38 a. m.", "ayer, 6:15 p. m.",
 * "hace 9 días" o "—" si no hay fecha.
 */
export function haceCuanto(local: string | null, hoy: string): string {
    const partes = local?.match(/^(\d{4}-\d{2}-\d{2}) (\d{2}):(\d{2})/);

    if (!partes) {
        return '—';
    }

    const [, dia, horas, minutos] = partes;
    const dias = Math.round(
        (Date.parse(`${hoy}T00:00:00Z`) - Date.parse(`${dia}T00:00:00Z`)) /
            86_400_000,
    );
    const h = Number(horas);
    const hora = `${h % 12 || 12}:${minutos} ${h < 12 ? 'a. m.' : 'p. m.'}`;

    if (Number.isNaN(dias)) {
        return '—';
    }

    if (dias <= 0) {
        return `hoy, ${hora}`;
    }

    return dias === 1 ? `ayer, ${hora}` : `hace ${dias} días`;
}
