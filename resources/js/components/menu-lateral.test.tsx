import { render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vite-plus/test';
import MenuLateral from '@/components/menu-lateral';
import type { Usuario } from '@/types';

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

const usuario: Usuario = {
    id: 1,
    codigo: 'A-001',
    nombre: 'Marta Ruiz',
    usuario: 'admin',
    rol: 'admin',
    rol_etiqueta: 'Administrador',
    cambiar_clave: false,
    soporte: false,
    coordinador: null,
};

const admin = [
    { id: 'registrar', titulo: 'Registrar', href: '/registrar' },
    { id: 'registros', titulo: 'Registros', href: '/registros' },
    { id: 'usuarios', titulo: 'Usuarios', href: '/usuarios' },
    { id: 'informes', titulo: 'Informes', href: '/informes' },
    { id: 'listas', titulo: 'Listas', href: '/listas' },
    { id: 'cuenta', titulo: 'Mi cuenta', href: '/cuenta' },
];

describe('RF-SIS-07 menú lateral', () => {
    it('muestra la campaña, las pantallas agrupadas y el usuario con su rol', () => {
        render(
            <MenuLateral
                entradas={admin}
                url="/listas"
                campana="Campaña San Martín"
                usuario={usuario}
            />,
        );

        expect(screen.getByText('Campaña San Martín')).toBeInTheDocument();
        expect(screen.getByText('A-001 · Marta Ruiz')).toBeInTheDocument();
        expect(screen.getByText('Administrador')).toBeInTheDocument();

        const nav = screen.getByRole('navigation', { name: 'Menú principal' });
        for (const grupo of [
            'Operación',
            'Equipo',
            'Inteligencia',
            'Sistema',
        ]) {
            expect(within(nav).getByText(grupo)).toBeInTheDocument();
        }
        expect(
            within(nav)
                .getAllByRole('link')
                .map((a) => a.textContent),
        ).toEqual([
            'Registrar',
            'Registros',
            'Usuarios',
            'Informes',
            'Listas',
            'Mi cuenta',
        ]);
        expect(
            within(nav).getByRole('link', { name: 'Listas' }),
        ).toHaveAttribute('aria-current', 'page');
    });

    it('en un menú corto no muestra títulos de grupo', () => {
        render(
            <MenuLateral
                entradas={[
                    { id: 'mesas', titulo: 'Mis mesas', href: '/mesas' },
                    { id: 'cuenta', titulo: 'Mi cuenta', href: '/cuenta' },
                ]}
                url="/mesas"
                campana="Campaña"
                usuario={usuario}
            />,
        );

        expect(screen.queryByText('Operación')).not.toBeInTheDocument();
    });
});
