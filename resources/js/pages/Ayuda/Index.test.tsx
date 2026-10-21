import { render, screen, within } from '@testing-library/react';
import { userEvent } from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import AyudaIndex from '@/pages/Ayuda/Index';

const sesion = vi.hoisted(() => ({ can: {} as Record<string, boolean> }));
const sinSenal = vi.hoisted(() => ({ prepararPaginaSinSenal: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => ({ props: { auth: { can: sesion.can } } }),
}));
vi.mock('@/lib/paginas-sin-senal', () => sinSenal);

const props = {
    intro: 'Lo que puede hacer con su usuario de Testigo, paso a paso.',
    secciones: [
        {
            titulo: 'Su trabajo el día de la elección',
            texto: 'Usted reporta el formulario E-14 de sus mesas.',
            pasos: [],
        },
        {
            titulo: 'Enviar el E-14 de una mesa',
            texto: null,
            pasos: ['En Mis mesas, toque la mesa.', 'Toque "Enviar reporte".'],
        },
    ],
};

describe('RF-SIS-11 Ayuda', () => {
    beforeEach(() => {
        sesion.can = {};
        sinSenal.prepararPaginaSinSenal.mockReset().mockReturnValue(() => {});
    });

    it('muestra la introducción y una sección por tarea; la primera abierta', () => {
        render(<AyudaIndex {...props} />);

        expect(
            screen.getByText(
                'Lo que puede hacer con su usuario de Testigo, paso a paso.',
            ),
        ).toBeInTheDocument();
        const [primera, segunda] = screen.getAllByRole('group');
        expect(primera).toHaveAttribute('open');
        expect(segunda).not.toHaveAttribute('open');
    });

    it('al tocar una sección se abre con sus pasos en orden', async () => {
        render(<AyudaIndex {...props} />);

        await userEvent.click(screen.getByText('Enviar el E-14 de una mesa'));

        const segunda = screen.getAllByRole('group')[1];
        expect(segunda).toHaveAttribute('open');
        expect(
            within(segunda)
                .getAllByRole('listitem')
                .map((paso) => paso.textContent),
        ).toEqual(['En Mis mesas, toque la mesa.', 'Toque "Enviar reporte".']);
    });

    it('testigos y encuestadores la guardan para abrirla sin señal', () => {
        sesion.can = { 'reportar-e14': true };
        render(<AyudaIndex {...props} />);

        expect(sinSenal.prepararPaginaSinSenal).toHaveBeenCalledTimes(1);
    });

    it('quien trabaja en la oficina no la guarda', () => {
        sesion.can = { supervisar: true, registrar: true };
        render(<AyudaIndex {...props} />);

        expect(sinSenal.prepararPaginaSinSenal).not.toHaveBeenCalled();
    });
});
