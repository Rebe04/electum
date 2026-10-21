import { describe, expect, it } from 'vite-plus/test';
import { SIN_DATO } from '@/lib/escala-color';
import {
    CASCO,
    TEXTOS_UNIDADES,
    primeras,
    vistaBarrios,
    vistaDepartamento,
    vistaVeredas,
} from '@/lib/mapa';
import type { DatosMapa, NivelGeo } from '@/types/mapa';

const datos: DatosMapa = {
    total: 12,
    municipios: [
        { departamento: 'Meta', municipio: 'San Martín', referidos: 8 },
        { departamento: 'Meta', municipio: 'Granada', referidos: 2 },
        { departamento: 'Antioquia', municipio: 'Granada', referidos: 2 },
    ],
    puestos: [],
    barrios: [{ nombre: 'El Prado', referidos: 4, lideres: 2 }],
    veredas: [{ nombre: 'Altamira', referidos: 1, lideres: 1 }],
    casco: 4,
    no_ubicados: { total: 0, nombres: [] },
};

const cuadro = (x: number) => `M${x},0H${x + 10}V10H${x}Z`;

const veredas: NivelGeo = {
    fuente: 'Plano de veredas',
    nota: 'Aproximado.',
    lienzo: [100, 50],
    borde: 'M0,0H100V50H0Z',
    casco: { trazado: cuadro(40), rotulo: [45, 5] },
    zonas: [
        { nombre: 'La Castañeda', trazado: cuadro(0), rotulo: [5, 5] },
        { nombre: 'Altamira', trazado: cuadro(20), rotulo: [25, 5] },
    ],
};

describe('RF-MAP-03 · vistas de los niveles', () => {
    it('el departamento cuenta dónde votan, solo de ese departamento', () => {
        const vista = vistaDepartamento(
            {
                formato: 1,
                departamento: 'Meta',
                fuente: 'DANE',
                lienzo: [100, 10],
                zonas: [
                    { nombre: 'Granada', trazado: cuadro(0), rotulo: [5, 5] },
                    {
                        nombre: 'San Martín',
                        trazado: cuadro(20),
                        rotulo: [25, 5],
                    },
                    {
                        nombre: 'Lejanías',
                        trazado: cuadro(40),
                        rotulo: [45, 5],
                    },
                ],
            },
            datos,
        );

        expect(vista.maximo).toBe(8);
        expect(vista.zonas.map((z) => z.id)).toEqual([
            'San Martín',
            'Granada',
            'Lejanías',
        ]);
        expect(vista.zonas[0].color).toBe('#2b2fb8');
        expect(vista.zonas[2].color).toBe(SIN_DATO);
        expect(vista.fichas['Granada']).toEqual({
            titulo: 'Granada',
            lineas: ['2 referidos votan aquí'],
        });
        expect(vista.fichas['Lejanías'].lineas).toEqual(['Sin referidos']);
        expect(vista.fuente).toBe('Límites municipales: DANE');
        expect(vista.descripcion).toBe(
            'Mapa de Meta por municipios: 2 de 3 municipios con referidos.',
        );
    });

    it('en las veredas el casco va primero y la escala llega hasta el mayor entre su total y la vereda más alta', () => {
        const vista = vistaVeredas(veredas, datos, 'San Martín');

        expect(vista.zonas[0]).toMatchObject({
            id: CASCO,
            nombre: 'Casco urbano',
            color: '#2b2fb8',
        });
        expect(vista.zonas.map((z) => z.id)).toEqual([
            CASCO,
            'Altamira',
            'La Castañeda',
        ]);
        expect(vista.fichas[CASCO]).toEqual({
            titulo: 'Casco urbano',
            lineas: [
                '4 referidos en barrios',
                'Vea el detalle en la pestaña del casco urbano',
            ],
        });
        expect(vista.fichas['Altamira']).toEqual({
            titulo: 'Vereda Altamira',
            lineas: ['1 referido', '1 líder'],
        });
        expect(vista.fichas['La Castañeda'].lineas).toEqual(['Sin referidos']);
        expect(vista.borde).toBe('M0,0H100V50H0Z');
        expect(vista.nota).toBe('Aproximado.');
    });

    it('el casco se dibuja encima y, sin referidos, queda en gris', () => {
        const vista = vistaVeredas(
            veredas,
            { ...datos, casco: 0 },
            'San Martín',
        );

        expect(vista.zonas[0]).toMatchObject({
            id: CASCO,
            color: SIN_DATO,
            encima: true,
        });
        expect(vista.maximo).toBe(1);
    });

    it('los barrios usan el plano de fondo que está junto al archivo', () => {
        const vista = vistaBarrios(
            {
                ...veredas,
                fondo: 'san-martin-barrios.jpg',
                zonas: [
                    { nombre: 'El Prado', trazado: cuadro(0), rotulo: [5, 5] },
                ],
            },
            datos,
            'San Martín',
            '/geo/meta/san-martin.json?v=123',
        );

        expect(vista.fondo).toBe('/geo/meta/san-martin-barrios.jpg');
        expect(vista.fichas['El Prado']).toEqual({
            titulo: 'Barrio El Prado',
            lineas: ['4 referidos', '2 líderes'],
        });
        expect(vista.leyenda).toBe('Referidos por barrio');
    });
});

describe('RF-ALM-10 · mapa de entregas en unidades', () => {
    it('las fichas, la leyenda y la descripción hablan de unidades y personas', () => {
        const vista = vistaVeredas(
            veredas,
            datos,
            'San Martín',
            TEXTOS_UNIDADES,
        );

        expect(vista.fichas['Altamira'].lineas).toEqual([
            '1 unidad',
            '1 persona',
        ]);
        expect(vista.fichas['La Castañeda'].lineas).toEqual(['Sin entregas']);
        expect(vista.fichas[CASCO].lineas[0]).toBe('4 unidades en barrios');
        expect(vista.leyenda).toBe('Unidades por vereda');
        expect(vista.descripcion).toBe(
            'Mapa de San Martín por veredas: 1 de 2 veredas con unidades y 4 unidades en el casco urbano.',
        );
    });
});

describe('primeras', () => {
    it('da las 10 primeras y siempre incluye la fija', () => {
        const filas = Array.from({ length: 12 }, (_, i) => ({ n: i }));

        expect(primeras(filas)).toHaveLength(10);
        expect(primeras(filas, filas[11]).at(-1)).toBe(filas[11]);
        expect(primeras(filas, filas[11])).toHaveLength(10);
        expect(primeras(filas.slice(0, 3), filas[11])).toHaveLength(4);
        expect(primeras(filas, filas[2])).toEqual(filas.slice(0, 10));
    });
});
