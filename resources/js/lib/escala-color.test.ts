import { describe, expect, it } from 'vite-plus/test';
import {
    colorDe,
    colorDeIntensidad,
    intensidad,
    SIN_DATO,
} from '@/lib/escala-color';

describe('RF-MAP-03 · escala de color', () => {
    it('da gris sin dato o con 0', () => {
        expect(colorDe(0, 10)).toBe(SIN_DATO);
        expect(colorDe(Number.NaN, 10)).toBe(SIN_DATO);
        expect(colorDe(-1, 10)).toBe(SIN_DATO);
    });

    it('da el color más oscuro con el máximo', () => {
        expect(colorDe(10, 10)).toBe('#2b2fb8');
        expect(colorDe(1, 1)).toBe('#2b2fb8');
    });

    it('la intensidad empieza en 0,08 y crece con la potencia 0,55', () => {
        expect(intensidad(0, 10)).toBe(0);
        expect(intensidad(10, 10)).toBe(1);
        expect(intensidad(1, 100)).toBeCloseTo(0.08 + 0.92 * 0.01 ** 0.55, 10);
        expect(intensidad(5, 0)).toBe(1);
    });

    it('interpola entre las paradas de la marca', () => {
        expect(colorDeIntensidad(0)).toBe('#dce7ff');
        expect(colorDeIntensidad(0.5)).toBe('#6e9eff');
        expect(colorDeIntensidad(0.125)).toBe('#c3d7ff');
    });

    it('un valor mayor nunca da un color más claro', () => {
        const brillo = (hex: string) =>
            [1, 3, 5].reduce(
                (suma, i) => suma + Number.parseInt(hex.slice(i, i + 2), 16),
                0,
            );
        const colores = [1, 2, 5, 20, 50, 100].map((n) => colorDe(n, 100));

        for (let i = 1; i < colores.length; i++) {
            expect(brillo(colores[i])).toBeLessThanOrEqual(
                brillo(colores[i - 1]),
            );
        }
    });
});
