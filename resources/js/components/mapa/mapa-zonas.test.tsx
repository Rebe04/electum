import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vite-plus/test';
import MapaZonas from '@/components/mapa/mapa-zonas';
import type { ZonaDibujo } from '@/components/mapa/mapa-zonas';

const zonas: ZonaDibujo[] = [
    {
        id: 'prado',
        nombre: 'El Prado',
        trazado: 'M0,0H100V100H0Z',
        rotulo: [50, 50],
        color: '#2b2fb8',
    },
    {
        id: 'centenario',
        nombre: 'IV Centenario',
        trazado: 'M100,0H200V100H100Z',
        rotulo: [150, 50],
        color: '#e6eaf2',
    },
    {
        id: 'chica',
        nombre: 'Muy chiquita',
        trazado: 'M0,0H2V2H0Z',
        rotulo: [1, 1],
        color: '#e6eaf2',
    },
];

function dibujar(seleccionada: string | null = null) {
    const onSeleccionar = vi.fn();
    const vista = render(
        <MapaZonas
            lienzo={[200, 100]}
            zonas={zonas}
            descripcion="Mapa de barrios de prueba"
            seleccionada={seleccionada}
            onSeleccionar={onSeleccionar}
        />,
    );
    const svg = screen.getByRole('img', { name: 'Mapa de barrios de prueba' });
    const zona = (id: string) =>
        vista.container.querySelector(`[data-zona="${id}"]`) as SVGPathElement;

    return { onSeleccionar, svg, zona };
}

function tocar(elemento: Element, desde: [number, number], hasta = desde) {
    fireEvent.pointerDown(elemento, {
        pointerId: 1,
        clientX: desde[0],
        clientY: desde[1],
    });
    fireEvent.pointerMove(elemento, {
        pointerId: 1,
        clientX: hasta[0],
        clientY: hasta[1],
    });
    fireEvent.pointerUp(elemento, {
        pointerId: 1,
        clientX: hasta[0],
        clientY: hasta[1],
    });
}

describe('RF-MAP-03 · MapaZonas', () => {
    it('dibuja cada zona con su color y el texto alternativo', () => {
        const { svg, zona } = dibujar();

        expect(svg).toHaveAttribute('viewBox', '0 0 200 100');
        expect(zona('prado')).toHaveAttribute('fill', '#2b2fb8');
        expect(zona('prado')).toHaveAttribute('fill-rule', 'evenodd');
        expect(zona('centenario')).toHaveAttribute('fill', '#e6eaf2');
    });

    it('tocar una zona la elige y tocar fuera cierra la ficha', () => {
        const { onSeleccionar, svg, zona } = dibujar();

        tocar(zona('prado'), [10, 10]);
        expect(onSeleccionar).toHaveBeenLastCalledWith('prado');

        tocar(svg, [10, 10]);
        expect(onSeleccionar).toHaveBeenLastCalledWith(null);
    });

    it('soltar después de arrastrar no abre la ficha', () => {
        const { onSeleccionar, zona } = dibujar();

        tocar(zona('prado'), [10, 10], [40, 10]);

        expect(onSeleccionar).not.toHaveBeenCalled();
    });

    it('la zona elegida queda resaltada y encima de las demás', () => {
        const { zona, svg } = dibujar('prado');

        expect(zona('prado')).toHaveAttribute('stroke', '#0e1530');
        expect(svg.querySelectorAll('path[data-zona]')[2]).toBe(zona('prado'));
    });

    it('acerca un 60 %, aleja hasta la vista inicial y vuelve a todo el mapa', async () => {
        const usuario = userEvent.setup();
        const { svg } = dibujar();

        await usuario.click(screen.getByRole('button', { name: 'Acercar' }));
        expect(svg).toHaveAttribute('viewBox', '37.5 18.75 125 62.5');

        await usuario.click(screen.getByRole('button', { name: 'Alejar' }));
        await usuario.click(screen.getByRole('button', { name: 'Alejar' }));
        expect(svg).toHaveAttribute('viewBox', '0 0 200 100');

        await usuario.click(screen.getByRole('button', { name: 'Acercar' }));
        await usuario.click(
            screen.getByRole('button', { name: 'Ver todo el mapa' }),
        );
        expect(svg).toHaveAttribute('viewBox', '0 0 200 100');
    });

    it('nunca acerca más de 8 veces', async () => {
        const usuario = userEvent.setup();
        const { svg } = dibujar();

        for (let i = 0; i < 8; i++) {
            await usuario.click(
                screen.getByRole('button', { name: 'Acercar' }),
            );
        }

        expect(svg.getAttribute('viewBox')?.split(' ').slice(2)).toEqual([
            '25',
            '12.5',
        ]);
    });

    it('rotula solo las zonas donde el nombre cabe', () => {
        dibujar();

        expect(screen.getByText('El Prado')).toBeInTheDocument();
        expect(screen.getByText('IV Centenario')).toBeInTheDocument();
        expect(screen.queryByText('Muy chiquita')).not.toBeInTheDocument();
    });
    it('una zona marcada encima (el casco) se dibuja sobre las demás y se puede tocar', () => {
        const onSeleccionar = vi.fn();
        const vista = render(
            <MapaZonas
                lienzo={[200, 100]}
                zonas={[
                    {
                        id: 'casco',
                        nombre: 'Casco urbano',
                        trazado: 'M40,40H60V60H40Z',
                        rotulo: [50, 50],
                        color: '#2b2fb8',
                        encima: true,
                    },
                    ...zonas,
                ]}
                descripcion="Veredas de prueba"
                seleccionada={null}
                onSeleccionar={onSeleccionar}
            />,
        );
        const caminos = vista.container.querySelectorAll('path[data-zona]');
        const casco = caminos[caminos.length - 1];

        expect(casco).toHaveAttribute('data-zona', 'casco');

        fireEvent.pointerDown(casco, { pointerId: 1, clientX: 5, clientY: 5 });
        fireEvent.pointerUp(casco, { pointerId: 1, clientX: 5, clientY: 5 });

        expect(onSeleccionar).toHaveBeenLastCalledWith('casco');
    });
});
