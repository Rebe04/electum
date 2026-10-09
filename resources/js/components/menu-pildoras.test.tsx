import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import MenuPildoras from '@/components/menu-pildoras';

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

const entradas = [
    { id: 'registrar', titulo: 'Registrar', href: '/registrar' },
    { id: 'registros', titulo: 'Mis registros', href: '/registros' },
    { id: 'cuenta', titulo: 'Mi cuenta', href: '/cuenta' },
];

describe('RF-SIS-07 menú de píldoras', () => {
    const scrollIntoView = vi.fn();

    beforeEach(() => {
        scrollIntoView.mockClear();
        Element.prototype.scrollIntoView = scrollIntoView;
    });

    it('muestra las entradas en orden dentro de una navegación con nombre', () => {
        render(<MenuPildoras entradas={entradas} url="/registrar" />);

        expect(
            screen.getByRole('navigation', { name: 'Menú principal' }),
        ).toBeInTheDocument();
        expect(screen.getAllByRole('link').map((a) => a.textContent)).toEqual([
            'Registrar',
            'Mis registros',
            'Mi cuenta',
        ]);
    });

    it('marca la pantalla actual con aria-current y la lleva a la vista', () => {
        render(<MenuPildoras entradas={entradas} url="/registros?pagina=2" />);

        const actual = screen.getByRole('link', { name: 'Mis registros' });
        expect(actual).toHaveAttribute('aria-current', 'page');
        expect(
            screen.getByRole('link', { name: 'Registrar' }),
        ).not.toHaveAttribute('aria-current');
        expect(scrollIntoView).toHaveBeenCalledTimes(1);
        expect(scrollIntoView).toHaveBeenCalledWith({
            inline: 'center',
            block: 'nearest',
        });
        // Se desplaza la píldora activa, no otra.
        expect(scrollIntoView.mock.contexts[0]).toBe(actual);
    });

    it('sin entradas no dibuja nada', () => {
        const { container } = render(
            <MenuPildoras entradas={[]} url="/cuenta" />,
        );

        expect(container).toBeEmptyDOMElement();
    });
});
