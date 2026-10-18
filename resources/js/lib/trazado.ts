import type { Punto } from '@/types/mapa';

/** Rectángulo en unidades del lienzo. */
export type Caja = { x: number; y: number; ancho: number; alto: number };

/**
 * Contornos de un trazado del formato de mapas (doc 04 §7.2: M, L, H, V y Z absolutos, o pares
 * después de un M). El servidor ya validó el archivo; aquí solo se lee.
 */
export function contornos(trazado: string): Punto[][] {
    const piezas = trazado.match(/[MLHVZ]|-?\d+(?:\.\d+)?/g) ?? [];
    const resultado: Punto[][] = [];
    let actual: Punto[] = [];
    let comando = 'M';
    let x = 0;
    let y = 0;

    for (let i = 0; i < piezas.length; i++) {
        const pieza = piezas[i];

        if (/[MLHVZ]/.test(pieza)) {
            if (pieza === 'M' || pieza === 'Z') {
                if (actual.length > 0) {
                    resultado.push(actual);
                }
                actual = [];
            }
            comando = pieza === 'M' ? 'M' : pieza;
            continue;
        }

        if (comando === 'H') {
            x = Number(pieza);
        } else if (comando === 'V') {
            y = Number(pieza);
        } else {
            x = Number(pieza);
            y = Number(piezas[++i]);
            comando = 'L';
        }

        actual.push([x, y]);
    }

    if (actual.length > 0) {
        resultado.push(actual);
    }

    return resultado;
}

/** Área de un contorno (fórmula del polígono), siempre positiva. */
export function area(contorno: Punto[]): number {
    let suma = 0;

    for (let i = 0; i < contorno.length; i++) {
        const [x1, y1] = contorno[i];
        const [x2, y2] = contorno[(i + 1) % contorno.length];
        suma += x1 * y2 - x2 * y1;
    }

    return Math.abs(suma) / 2;
}

export function caja(contorno: Punto[]): Caja {
    const xs = contorno.map(([x]) => x);
    const ys = contorno.map(([, y]) => y);
    const x = Math.min(...xs);
    const y = Math.min(...ys);

    return { x, y, ancho: Math.max(...xs) - x, alto: Math.max(...ys) - y };
}

/** Caja y área de la parte más grande de la zona: ahí va el rótulo (RF-MAP-03). */
export function parteMayor(trazado: string): { caja: Caja; area: number } {
    let mayor = { caja: { x: 0, y: 0, ancho: 0, alto: 0 }, area: 0 };

    for (const contorno of contornos(trazado)) {
        const superficie = area(contorno);

        if (superficie > mayor.area) {
            mayor = { caja: caja(contorno), area: superficie };
        }
    }

    return mayor;
}

/** ¿Se tocan dos rectángulos? */
export function seTocan(a: Caja, b: Caja): boolean {
    return (
        a.x < b.x + b.ancho &&
        b.x < a.x + a.ancho &&
        a.y < b.y + b.alto &&
        b.y < a.y + a.alto
    );
}
