import { describe, expect, it } from 'vite-plus/test';
import {
    colorCandidato,
    colorZona,
    GRIS_NEUTRO,
    lideresDeLeyenda,
    lineasFicha,
    mezclar,
    POCAS,
    SIN_CONSULTAS,
} from '@/lib/mapa-resultados';
import type { ResumenZona } from '@/types/consultas';

const candidatos = [
    'Ana',
    'Beto',
    'En blanco',
    'No sabe / No responde',
    'C4',
    'C5',
    'C6',
    'C7',
    'C8',
];

function zona(cambios: Partial<ResumenZona> = {}): ResumenZona {
    return {
        n: 40,
        margen: 15.5,
        suficiente: true,
        lider: 'Ana',
        pct_lider: 50,
        segundo: 'Beto',
        pct_segundo: 25,
        ventaja: 25,
        blando_pct: 30,
        propio_pct: 50,
        ...cambios,
    };
}

describe('colores del mapa de resultados (RF-CON-09)', () => {
    it('da a cada candidato el color de su posición; "En blanco" también; Ninguno y No sabe en gris', () => {
        expect(colorCandidato(candidatos, 'Ana')).toBe('#1E5BFF');
        expect(colorCandidato(candidatos, 'Beto')).toBe('#E0582B');
        expect(colorCandidato(candidatos, 'En blanco')).toBe('#0E9F8E');
        expect(colorCandidato(candidatos, 'No sabe / No responde')).toBe(
            GRIS_NEUTRO,
        );
        expect(colorCandidato(candidatos, 'Ninguno')).toBe(GRIS_NEUTRO);
        // La paleta vuelve a empezar después de 7.
        expect(colorCandidato(candidatos, 'C8')).toBe('#E0582B');
    });

    it('sin consultas gris claro, con menos de 30 gris medio', () => {
        expect(colorZona(candidatos, undefined)).toBe(SIN_CONSULTAS);
        expect(colorZona(candidatos, zona({ n: 0, lider: null }))).toBe(
            SIN_CONSULTAS,
        );
        expect(colorZona(candidatos, zona({ n: 29 }))).toBe(POCAS);
    });

    it('con 30 o más, el color del que va adelante, más fuerte con más ventaja', () => {
        expect(colorZona(candidatos, zona({ ventaja: 25 }))).toBe('#1e5bff');
        expect(colorZona(candidatos, zona({ ventaja: 40 }))).toBe('#1e5bff');
        expect(colorZona(candidatos, zona({ ventaja: 0 }))).toBe(
            mezclar(SIN_CONSULTAS, '#1E5BFF', 0.35),
        );
    });

    it('la ficha dice quién va adelante, la ventaja con el margen y el voto blando', () => {
        expect(
            lineasFicha(
                zona({
                    pct_lider: 43.8,
                    ventaja: 6.3,
                    margen: 17.3,
                    n: 32,
                    blando_pct: 40.6,
                }),
            ),
        ).toEqual([
            'Adelante: Ana (43,8 %)',
            'Ventaja: 6,3 pts · margen ± 17,3',
            '32 consultas · voto blando 40,6 %',
        ]);
        expect(lineasFicha(zona({ n: 12 }))).toEqual([
            '12 consultas (mínimo 30)',
        ]);
        expect(lineasFicha(undefined)).toEqual(['Sin consultas']);
    });

    it('la leyenda trae solo a quien va adelante en alguna zona con 30 o más, en el orden de la lista', () => {
        expect(
            lideresDeLeyenda(candidatos, [
                zona({ lider: 'Beto' }),
                zona({ lider: 'Ana', n: 10 }),
                undefined,
            ]),
        ).toEqual(['Beto']);
    });
});
