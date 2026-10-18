import { describe, expect, it } from 'vite-plus/test';
import { area, contornos, parteMayor, seTocan } from '@/lib/trazado';

describe('doc 04 §7.2 · lectura de trazados en el cliente', () => {
    it('lee pares tras M, L, H, V y varios contornos', () => {
        expect(contornos('M0,0 10,0L10,10H0V0Z M20,20 30,20 30,30Z')).toEqual([
            [
                [0, 0],
                [10, 0],
                [10, 10],
                [0, 10],
                [0, 0],
            ],
            [
                [20, 20],
                [30, 20],
                [30, 30],
            ],
        ]);
    });

    it('calcula el área y la caja de la parte más grande', () => {
        expect(
            area([
                [0, 0],
                [10, 0],
                [10, 10],
                [0, 10],
            ]),
        ).toBe(100);
        expect(parteMayor('M0,0H2V2H0Z M10,10H40V20H10Z')).toEqual({
            caja: { x: 10, y: 10, ancho: 30, alto: 10 },
            area: 300,
        });
    });

    it('sabe si dos rectángulos se tocan', () => {
        const a = { x: 0, y: 0, ancho: 10, alto: 10 };

        expect(seTocan(a, { x: 5, y: 5, ancho: 10, alto: 10 })).toBe(true);
        expect(seTocan(a, { x: 10, y: 0, ancho: 5, alto: 5 })).toBe(false);
    });
});
