import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vite-plus/test';
import SelectoresFiltro from '@/components/selectores-filtro';
import type { FiltrosLugarEquipo } from '@/components/selectores-filtro';
import type { CatalogosRegistros } from '@/types/referidos';

const catalogos: CatalogosRegistros = {
    municipios: [
        { id: 10, departamento: 'Meta', nombre: 'San Martín' },
        { id: 11, departamento: 'Meta', nombre: 'Granada' },
    ],
    puestos: [],
    barrios: [
        { id: 1, nombre: 'Centro', municipio_id: 10, activo: true },
        { id: 2, nombre: 'Álamos', municipio_id: 10, activo: true },
        { id: 3, nombre: 'Centro', municipio_id: 11, activo: true },
    ],
    lideres: [],
    coordinadores: [],
};

const sinFiltros: FiltrosLugarEquipo = {
    municipio: null,
    puesto: null,
    barrio: null,
    lider: null,
    coordinador: null,
};

function opcionesDeBarrio(): (string | null)[] {
    const select = screen.getByLabelText('Barrio o vereda');

    return [...select.querySelectorAll('option')].map((o) => o.textContent);
}

describe('SelectoresFiltro: barrios por municipio (RF-REF-05)', () => {
    it('sin municipio muestra todos y distingue los nombres repetidos con su municipio', () => {
        render(
            <SelectoresFiltro
                filtros={sinFiltros}
                catalogos={catalogos}
                supervisor={false}
                admin={false}
                onCambiar={vi.fn()}
            />,
        );

        expect(opcionesDeBarrio()).toEqual([
            'Todos los barrios',
            'Centro (San Martín)',
            'Álamos',
            'Centro (Granada)',
        ]);
    });

    it('con un municipio elegido muestra solo sus barrios', () => {
        render(
            <SelectoresFiltro
                filtros={{ ...sinFiltros, municipio: 11 }}
                catalogos={catalogos}
                supervisor={false}
                admin={false}
                onCambiar={vi.fn()}
            />,
        );

        expect(opcionesDeBarrio()).toEqual(['Todos los barrios', 'Centro']);
    });

    it('al cambiar de municipio suelta el barrio de otro municipio', async () => {
        const onCambiar = vi.fn();
        render(
            <SelectoresFiltro
                filtros={{ ...sinFiltros, barrio: 2 }}
                catalogos={catalogos}
                supervisor={false}
                admin={false}
                onCambiar={onCambiar}
            />,
        );

        await userEvent.selectOptions(
            screen.getByLabelText('Municipio'),
            'Granada (Meta)',
        );

        expect(onCambiar).toHaveBeenCalledWith({
            municipio: 11,
            puesto: null,
            barrio: null,
        });
    });
});
