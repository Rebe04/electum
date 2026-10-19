import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import BarriosMetas from '@/components/consultas/barrios-metas';
import type { MetasConsulta } from '@/types/consultas';

const router = vi.hoisted(() => ({ put: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
    router,
}));

const metas: MetasConsulta = {
    asignaciones: [{ encuestador_id: 2, barrio_id: 20, meta: 12 }],
    encuestadores: [
        { id: 1, codigo: 'E-001', nombre: 'Alba', activo: true },
        { id: 2, codigo: 'E-002', nombre: 'Beto', activo: false },
        { id: 3, codigo: 'E-003', nombre: 'Ciro', activo: false },
    ],
    barrios: [
        { id: 10, nombre: 'Centro', activo: true },
        { id: 20, nombre: 'Alto', activo: false },
        { id: 30, nombre: 'Bajo', activo: true },
    ],
};

beforeEach(() => {
    vi.clearAllMocks();
    window.matchMedia = vi.fn().mockImplementation((q: string) => ({
        matches: true,
        media: q,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
    }));
});

describe('Barrios y metas (RF-CON-05)', () => {
    it('ofrece los activos y los inactivos ya asignados, y suma la meta total', () => {
        render(<BarriosMetas consultaId={7} metas={metas} />);

        const encuestador = screen.getByLabelText('Encuestador');
        expect(
            within(encuestador)
                .getAllByRole('option')
                .map((o) => o.textContent),
        ).toEqual(['Elija…', 'E-001 · Alba', 'E-002 · Beto (inactivo)']);
        expect(screen.getByText('Meta total: 12 consultas')).toBeVisible();
    });

    it('agrega una fila con meta 30, varios barrios a un encuestador y guarda la tabla completa', async () => {
        const usuario = userEvent.setup();
        render(<BarriosMetas consultaId={7} metas={metas} />);

        await usuario.click(
            screen.getByRole('button', { name: /Agregar fila/ }),
        );
        expect(screen.getByText('Meta total: 42 consultas')).toBeVisible();
        await usuario.click(
            screen.getByRole('button', { name: /Quitar la fila 2/ }),
        );

        await usuario.click(
            screen.getByRole('button', {
                name: /Varios barrios a un encuestador/,
            }),
        );
        const dialogo = screen.getByRole('dialog');
        await usuario.selectOptions(
            within(dialogo).getByLabelText('Encuestador'),
            '1',
        );
        const meta = within(dialogo).getByLabelText('Meta por barrio');
        await usuario.clear(meta);
        await usuario.type(meta, '50');
        await usuario.click(within(dialogo).getByLabelText('Centro'));
        await usuario.click(within(dialogo).getByLabelText('Bajo'));
        await usuario.click(
            within(dialogo).getByRole('button', { name: 'Agregar (2)' }),
        );

        expect(screen.getByText('Meta total: 112 consultas')).toBeVisible();
        await usuario.click(
            screen.getByRole('button', { name: 'Guardar asignaciones' }),
        );
        expect(router.put).toHaveBeenCalledWith(
            '/consultas/7/asignaciones',
            {
                filas: [
                    { encuestador_id: 2, barrio_id: 20, meta: '12' },
                    { encuestador_id: 1, barrio_id: 10, meta: '50' },
                    { encuestador_id: 1, barrio_id: 30, meta: '50' },
                ],
            },
            expect.anything(),
        );
    });

    it('sin barrios en Listas lo dice', () => {
        render(
            <BarriosMetas
                consultaId={7}
                metas={{ ...metas, asignaciones: [], barrios: [] }}
            />,
        );

        expect(
            screen.getByText(/No hay barrios ni veredas en Listas/),
        ).toBeVisible();
    });
});
