import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vite-plus/test';
import AuditoriaIndex from '@/pages/Auditoria/Index';

const router = vi.hoisted(() => ({ get: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
    router,
}));

const props = {
    filas: {
        data: [
            {
                id: 2,
                fecha: '2026-10-17T15:00:00Z',
                usuario: null,
                accion: 'login_fallido',
                etiqueta: 'Intento fallido',
                detalle: 'usuario: nadie',
                ip: '10.0.0.2',
            },
            {
                id: 1,
                fecha: '2026-10-17T14:00:00Z',
                usuario: { codigo: 'A-001', nombre: 'Admin Uno' },
                accion: 'exportacion',
                etiqueta: 'Exportación a Excel',
                detalle: 'completo: 10 filas',
                ip: '10.0.0.1',
            },
        ],
        from: 1,
        to: 2,
        total: 1234,
        prev_page_url: null,
        next_page_url: '/auditoria?pagina=2',
    },
    filtros: { usuario: null, accion: null },
    acciones: [
        { accion: 'exportacion', etiqueta: 'Exportación a Excel' },
        { accion: 'login_fallido', etiqueta: 'Intento fallido' },
    ],
    usuarios: [{ id: 1, codigo: 'A-001', nombre: 'Admin Uno' }],
};

describe('Auditoría (RF-AUD-01)', () => {
    it('muestra la ayuda, las filas con etiqueta y "—" sin usuario, y la paginación', () => {
        render(<AuditoriaIndex {...props} />);

        expect(
            screen.getByText(
                /Todo lo que se hace en la aplicación queda registrado/,
            ),
        ).toBeInTheDocument();
        const [, primera, segunda] = screen.getAllByRole('row');
        expect(
            within(primera)
                .getAllByRole('cell')
                .map((c) => c.textContent)
                .slice(1),
        ).toEqual(['—', 'Intento fallido', 'usuario: nadie', '10.0.0.2']);
        expect(
            within(segunda).getByText('A-001 · Admin Uno'),
        ).toBeInTheDocument();
        expect(screen.getByText('1.234 eventos')).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'Anteriores ›' }),
        ).toHaveAttribute('href', '/auditoria?pagina=2');
        expect(
            screen.queryByRole('link', { name: '‹ Más recientes' }),
        ).not.toBeInTheDocument();
    });

    it('filtrar por acción la pone en la URL', async () => {
        render(<AuditoriaIndex {...props} />);

        await userEvent.selectOptions(
            screen.getByLabelText('Acción'),
            'Intento fallido',
        );

        expect(router.get).toHaveBeenCalledWith(
            '/auditoria',
            { accion: 'login_fallido' },
            expect.anything(),
        );
    });
});
