import { describe, expect, it } from 'vite-plus/test';
import { consultaRegistros, hayFiltros } from '@/lib/registros';
import type { FiltrosRegistros } from '@/types/referidos';

const vacios: FiltrosRegistros = {
    q: '',
    municipio: null,
    barrio: null,
    puesto: null,
    sin_mesa: false,
    duplicados: false,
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
                estado: 'todos',
            }),
        ).toEqual({ q: 'Ana', municipio: 10, sin_mesa: 1, estado: 'todos' });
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
