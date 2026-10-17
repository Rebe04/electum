import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import CuentaShow from '@/pages/Cuenta/Show';
import type { Usuario } from '@/types';

const estado = vi.hoisted(() => ({
    usuario: null as Usuario | null,
    errores: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => ({ props: { auth: { user: estado.usuario } } }),
    Form: ({
        children,
    }: {
        children: (s: {
            processing: boolean;
            errors: Record<string, string>;
        }) => ReactNode;
    }) => (
        <form>{children({ processing: false, errors: estado.errores })}</form>
    ),
    Link: ({
        href,
        children,
    }: {
        href: { url: string; method: string };
        children: ReactNode;
    }) => (
        <button type="button" data-url={href.url} data-method={href.method}>
            {children}
        </button>
    ),
}));
vi.mock('@/routes', () => ({
    logout: () => ({ url: '/logout', method: 'post' }),
}));
vi.mock('@/routes/clave', () => ({
    update: { form: () => ({ action: '/cuenta/clave', method: 'put' }) },
}));

const lider: Usuario = {
    id: 1,
    codigo: 'L-007',
    nombre: 'Ana Pérez',
    usuario: 'ana.perez',
    rol: 'lider',
    rol_etiqueta: 'Líder',
    cambiar_clave: false,
    soporte: false,
    coordinador: { codigo: 'C-002', nombre: 'Luis Gómez' },
};

const admin: Usuario = {
    ...lider,
    codigo: 'A-001',
    nombre: 'Marta Ruiz',
    usuario: 'admin',
    rol: 'admin',
    rol_etiqueta: 'Administrador',
    coordinador: null,
};

describe('RF-CTA-01 Mi cuenta', () => {
    beforeEach(() => {
        estado.usuario = lider;
        estado.errores = {};
    });

    it('muestra los datos de la cuenta y el coordinador', () => {
        render(<CuentaShow />);

        expect(
            screen.getByRole('heading', { name: 'Ana Pérez' }),
        ).toBeInTheDocument();
        expect(
            screen.getByText('Líder · Código L-007 · Usuario ana.perez'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('Coordinador: C-002 · Luis Gómez'),
        ).toBeInTheDocument();
    });

    it('sin coordinador no muestra esa línea', () => {
        estado.usuario = admin;

        render(<CuentaShow />);

        expect(
            screen.getByText('Administrador · Código A-001 · Usuario admin'),
        ).toBeInTheDocument();
        expect(screen.queryByText(/Coordinador:/)).not.toBeInTheDocument();
    });

    it('tiene el botón para cerrar sesión, que envía a /logout por POST', () => {
        render(<CuentaShow />);

        const salir = screen.getByRole('button', { name: 'Cerrar sesión' });
        expect(salir).toHaveAttribute('data-url', '/logout');
        expect(salir).toHaveAttribute('data-method', 'post');
    });
});

describe('RF-AUT-05 Cambiar contraseña desde Mi cuenta', () => {
    beforeEach(() => {
        estado.usuario = lider;
        estado.errores = {};
    });

    it('tiene los tres campos con su etiqueta, la nota y el botón', () => {
        render(<CuentaShow />);

        expect(
            screen.getByRole('heading', { name: 'Cambiar contraseña' }),
        ).toBeInTheDocument();
        expect(
            screen.getByLabelText('Contraseña actual', { selector: 'input' }),
        ).toHaveAttribute('autocomplete', 'current-password');
        expect(
            screen.getByLabelText('Nueva contraseña', { selector: 'input' }),
        ).toHaveAccessibleDescription(
            'Mínimo 8 caracteres, con letras y números.',
        );
        expect(
            screen.getByLabelText('Repita la nueva contraseña', {
                selector: 'input',
            }),
        ).toHaveAttribute('name', 'password_confirmation');
        expect(
            screen.getByRole('button', { name: 'Guardar contraseña' }),
        ).toHaveAttribute('type', 'submit');
    });

    it('muestra el error del servidor bajo la contraseña actual', () => {
        estado.errores = {
            current_password: 'La contraseña actual no es correcta.',
        };

        render(<CuentaShow />);

        const campo = screen.getByLabelText('Contraseña actual', {
            selector: 'input',
        });
        expect(campo).toHaveAttribute('aria-invalid', 'true');
        expect(campo).toHaveAccessibleDescription(
            'La contraseña actual no es correcta.',
        );
    });
});
