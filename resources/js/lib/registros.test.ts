import { describe, expect, it } from 'vite-plus/test';
import {
    consultaRegistros,
    filtrosAplicados,
    hayFiltros,
} from '@/lib/registros';
import type { CatalogosRegistros, FiltrosRegistros } from '@/types/referidos';

const vacios: FiltrosRegistros = {
    q: '',
    municipio: null,
    barrio: null,
    puesto: null,
    sin_mesa: false,
    duplicados: false,
    telefono_repetido: false,
    lider: null,
    estado: 'activo',
    coordinador: null,
};

describe('consultaRegistros (RF-REF-05)', () => {
    it('solo envía lo que difiere de lo predeterminado', () => {
        expect(
            consultaRegistros({
                ...vacios,
                q: '  Ana ',
                municipio: 10,
                sin_mesa: true,
                telefono_repetido: true,
                estado: 'todos',
            }),
        ).toEqual({
            q: 'Ana',
            municipio: 10,
            sin_mesa: 1,
            telefono_repetido: 1,
            estado: 'todos',
        });
    });

    it('sin ningún filtro pide limpiar: así el servidor no vuelve a los guardados', () => {
        expect(consultaRegistros(vacios)).toEqual({ limpiar: 1 });
        expect(consultaRegistros({ ...vacios, q: '   ' })).toEqual({
            limpiar: 1,
        });
    });

    it('hayFiltros dice si mostrar "Limpiar filtros"', () => {
        expect(hayFiltros(vacios)).toBe(false);
        expect(hayFiltros({ ...vacios, duplicados: true })).toBe(true);
    });
});

const catalogos: CatalogosRegistros = {
    municipios: [{ id: 10, departamento: 'Meta', nombre: 'San Martín' }],
    barrios: [{ id: 5, nombre: 'Centro', municipio_id: 10 }],
    puestos: [{ id: 1, nombre: 'Colegio Central', municipio_id: 10 }],
    lideres: [
        {
            id: 3,
            codigo: 'L-001',
            nombre: 'Luis Gómez',
            rol: 'lider',
            activo: true,
        },
    ],
    coordinadores: [
        { id: 8, codigo: 'C-001', nombre: 'Carla Díaz', activo: true },
    ],
};

describe('filtrosAplicados (pills de Registros)', () => {
    it('sin filtros no hay pills; la búsqueda y "Activos" no cuentan', () => {
        expect(filtrosAplicados({ ...vacios, q: 'Ana' }, catalogos)).toEqual(
            [],
        );
    });

    it('nombra cada filtro con su catálogo y dice cómo quitarlo', () => {
        const pills = filtrosAplicados(
            {
                ...vacios,
                municipio: 10,
                puesto: 1,
                barrio: 5,
                lider: 3,
                coordinador: 8,
                estado: 'descartado',
                sin_mesa: true,
                duplicados: true,
                telefono_repetido: true,
            },
            catalogos,
        );

        expect(pills.map((p) => p.texto)).toEqual([
            'Municipio: San Martín',
            'Puesto: Colegio Central',
            'Barrio: Centro',
            'Líder: L-001 · Luis Gómez',
            'Coordinador: C-001 · Carla Díaz',
            'Estado: Descartados',
            'Sin mesa',
            'Duplicados',
            'Teléfono repetido',
        ]);
        expect(pills.map((p) => p.quitar)).toEqual([
            { municipio: null },
            { puesto: null },
            { barrio: null },
            { lider: null },
            { coordinador: null },
            { estado: 'activo' },
            { sin_mesa: false },
            { duplicados: false },
            { telefono_repetido: false },
        ]);
    });

    it('si el valor ya no está en el catálogo, la pill se puede quitar igual', () => {
        expect(
            filtrosAplicados({ ...vacios, lider: 99 }, catalogos)[0].texto,
        ).toBe('Líder: #99');
    });
});
