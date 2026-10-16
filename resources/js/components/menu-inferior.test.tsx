import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import MenuInferior from '@/components/menu-inferior';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        ...resto
    }: {
        href: string;
        children: React.ReactNode;
    }) => (
        <a href={href} {...resto}>
            {children}
        </a>
    ),
}));

const lider = [
    { id: 'registrar', titulo: 'Registrar', href: '/registrar' },
    { id: 'registros', titulo: 'Mis registros', href: '/registros' },
    { id: 'informes', titulo: 'Mi resumen', href: '/informes' },
    { id: 'cuenta', titulo: 'Mi cuenta', href: '/cuenta' },
];

const admin = [
    { id: 'registrar', titulo: 'Registrar', href: '/registrar' },
    { id: 'registros', titulo: 'Registros', href: '/registros' },
    { id: 'duplicados', titulo: 'Duplicados', href: '/duplicados' },
    { id: 'usuarios', titulo: 'Usuarios', href: '/usuarios' },
    { id: 'listas', titulo: 'Listas', href: '/listas' },
    { id: 'cuenta', titulo: 'Mi cuenta', href: '/cuenta' },
];

describe('RF-SIS-07 barra inferior del celular', () => {
    beforeEach(() => {
        window.matchMedia = vi.fn().mockImplementation((q: string) => ({
            matches: false,
            media: q,
            addEventListener: vi.fn(),
            removeEventListener: vi.fn(),
        }));
    });

    it('con cuatro pantallas o menos las muestra todas, en orden, y marca la actual', () => {
        render(<MenuInferior entradas={lider} url="/registros?pagina=2" />);

        const nav = screen.getByRole('navigation', { name: 'Menú principal' });
        expect(
            within(nav)
                .getAllByRole('link')
                .map((a) => a.textContent),
        ).toEqual(['Registrar', 'Mis registros', 'Mi resumen', 'Mi cuenta']);
        expect(
            within(nav).getByRole('link', { name: 'Mis registros' }),
        ).toHaveAttribute('aria-current', 'page');
        expect(
            within(nav).queryByRole('button', { name: 'Menú' }),
        ).not.toBeInTheDocument();
    });

    it('con más, deja tres fijas y el resto agrupado detrás de "Menú"', async () => {
        render(<MenuInferior entradas={admin} url="/registrar" />);

        expect(screen.getAllByRole('link').map((a) => a.textContent)).toEqual([
            'Registrar',
            'Registros',
            'Duplicados',
        ]);

        await userEvent.click(screen.getByRole('button', { name: 'Menú' }));

        const hoja = screen.getByRole('dialog', { name: 'Menú' });
        expect(within(hoja).getByText('Operación')).toBeInTheDocument();
        expect(within(hoja).getByText('Sistema')).toBeInTheDocument();
        expect(
            within(hoja)
                .getAllByRole('link')
                .map((a) => a.textContent),
        ).toEqual([
            'Registrar',
            'Registros',
            'Duplicados',
            'Usuarios',
            'Listas',
            'Mi cuenta',
        ]);
    });

    it('"Menú" se marca cuando la pantalla actual está dentro', () => {
        render(<MenuInferior entradas={admin} url="/listas" />);

        expect(screen.getByRole('button', { name: 'Menú' })).toHaveClass(
            'text-primario',
        );
    });

    it('sin entradas no dibuja nada', () => {
        const { container } = render(<MenuInferior entradas={[]} url="/" />);

        expect(container).toBeEmptyDOMElement();
    });
});
