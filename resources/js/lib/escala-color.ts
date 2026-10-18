/**
 * Escala de color del mapa (RF-MAP-03): sin dato o 0 en gris; con n > 0, una intensidad
 * 0,08 + 0,92 × (n / máximo)^0,55 interpolada en los azules de la marca (D-9).
 */
export const SIN_DATO = '#e6eaf2';

/** Paradas de la escala: [intensidad, color]. */
export const PARADAS: readonly (readonly [number, string])[] = [
    [0, '#dce7ff'],
    [0.25, '#a9c6ff'],
    [0.5, '#6e9eff'],
    [0.75, '#3d6bf0'],
    [1, '#2b2fb8'],
];

/** Intensidad entre 0,08 y 1 para n > 0; 0 sin dato. El máximo es al menos 1. */
export function intensidad(n: number, maximo: number): number {
    if (!(n > 0)) {
        return 0;
    }

    return Math.min(1, 0.08 + 0.92 * (n / Math.max(1, maximo)) ** 0.55);
}

function rgb(hex: string): [number, number, number] {
    const valor = Number.parseInt(hex.slice(1), 16);

    return [(valor >> 16) & 255, (valor >> 8) & 255, valor & 255];
}

function hex([r, g, b]: [number, number, number]): string {
    return `#${[r, g, b].map((c) => Math.round(c).toString(16).padStart(2, '0')).join('')}`;
}

/** Color de la escala para una intensidad entre 0 y 1. */
export function colorDeIntensidad(t: number): string {
    const valor = Math.min(1, Math.max(0, t));

    for (let i = 1; i < PARADAS.length; i++) {
        const [hasta, color] = PARADAS[i];

        if (valor <= hasta) {
            const [desde, colorDesde] = PARADAS[i - 1];
            const f = (valor - desde) / (hasta - desde);
            const a = rgb(colorDesde);
            const b = rgb(color);

            return hex([
                a[0] + (b[0] - a[0]) * f,
                a[1] + (b[1] - a[1]) * f,
                a[2] + (b[2] - a[2]) * f,
            ]);
        }
    }

    return PARADAS[PARADAS.length - 1][1];
}

/** Color de una zona con n referidos cuando la zona con más tiene `maximo`. */
export function colorDe(n: number, maximo: number): string {
    return n > 0 ? colorDeIntensidad(intensidad(n, maximo)) : SIN_DATO;
}

/** Degradado de la leyenda (de 1 al máximo), para `backgroundImage`. */
export function degradado(): string {
    return `linear-gradient(to right, ${PARADAS.map(([t, color]) => `${color} ${t * 100}%`).join(', ')})`;
}
