import { describe, expect, it } from 'vite-plus/test';
import { agruparMenu, esActual, repartirBarraInferior } from '@/lib/navegacion';

describe('RF-SIS-07 pantalla actual', () => {
    it('marca la misma ruta, con o sin query', () => {
        expect(esActual('/registros', '/registros')).toBe(true);
        expect(esActual('/registros', '/registros?pagina=2&q=ana')).toBe(true);
    });

    it('marca las subrutas de la pantalla', () => {
        expect(esActual('/usuarios', '/usuarios/12')).toBe(true);
    });

    it('no confunde pantallas con prefijo común', () => {
        expect(esActual('/registros', '/registrar')).toBe(false);
        expect(esActual('/mesas', '/mesas-x')).toBe(false);
    });

    it('ignora la barra final en el enlace y en la URL', () => {
        expect(esActual('/registros/', '/registros')).toBe(true);
        expect(esActual('/registros/', '/registros/12')).toBe(true);
        expect(esActual('/registros', '/registros/')).toBe(true);
    });

    it('acepta href absoluto', () => {
        expect(esActual('http://localhost/cuenta', '/cuenta')).toBe(true);
    });
});

const e = (...ids: string[]) => ids.map((id) => ({ id }));

describe('RF-SIS-07 barra inferior del celular', () => {
    it('con cuatro entradas o menos van todas fijas', () => {
        const lider = e('registrar', 'registros', 'informes', 'cuenta');

        expect(repartirBarraInferior(lider)).toEqual({
            fijas: lider,
            resto: [],
        });
        expect(repartirBarraInferior(e('mesas', 'cuenta')).resto).toEqual([]);
    });

    it('con más, las tres primeras fijas y el resto en "Menú"', () => {
        const { fijas, resto } = repartirBarraInferior(
            e('registrar', 'registros', 'duplicados', 'testigos', 'cuenta'),
        );

        expect(fijas.map((x) => x.id)).toEqual([
            'registrar',
            'registros',
            'duplicados',
        ]);
        expect(resto.map((x) => x.id)).toEqual(['testigos', 'cuenta']);
    });
});

describe('RF-SIS-07 menú agrupado', () => {
    it('agrupa en el orden de los grupos y conserva el orden de la spec dentro de cada uno', () => {
        const { grupos, sueltas } = agruparMenu(
            e(
                'inicio',
                'registrar',
                'registros',
                'duplicados',
                'testigos',
                'diae',
                'informes',
                'usuarios',
                'listas',
                'auditoria',
                'cuenta',
            ),
        );

        expect(
            grupos.map((g) => [g.titulo, g.entradas.map((x) => x.id)]),
        ).toEqual([
            ['Operación', ['inicio', 'registrar', 'registros', 'duplicados']],
            ['Equipo', ['testigos', 'diae', 'usuarios']],
            ['Inteligencia', ['informes']],
            ['Sistema', ['listas', 'auditoria']],
        ]);
        expect(sueltas.map((x) => x.id)).toEqual(['cuenta']);
    });

    it('omite los grupos vacíos y los títulos en un menú corto', () => {
        const { grupos } = agruparMenu(
            e('registrar', 'registros', 'informes', 'cuenta'),
        );

        expect(grupos.map((g) => [g.titulo, g.entradas.length])).toEqual([
            [null, 2],
            [null, 1],
        ]);
    });
});
