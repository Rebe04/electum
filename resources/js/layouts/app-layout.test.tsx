import { act, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import AppLayout from '@/layouts/app-layout';

const manejadores = vi.hoisted(
    () => new Map<string, (evento: unknown) => unknown>(),
);

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        url: '/cuenta',
        props: {
            app: { nombre: 'Campaña' },
            auth: {
                user: {
                    id: 1,
                    codigo: 'A-001',
                    nombre: 'Marta Ruiz',
                    usuario: 'admin',
                    rol: 'admin',
                    rol_etiqueta: 'Administrador',
                    cambiar_clave: false,
                    coordinador: null,
                },
                can: {},
            },
            menu: [{ id: 'cuenta', titulo: 'Mi cuenta', href: '/cuenta' }],
        },
    }),
    router: {
        on: (nombre: string, fn: (evento: unknown) => unknown) => {
            manejadores.set(nombre, fn);

            return () => manejadores.delete(nombre);
        },
    },
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
}));

const credenciales = {
    titulo: 'Usuario creado',
    usuario: 'ana.perez',
    clave: 'abcde-fghjk',
};

function emitir(nombre: string, evento: unknown) {
    act(() => {
        manejadores.get(nombre)?.(evento);
    });
}

describe('AppLayout: credenciales (RF-AUT-07, RF-SIS-06)', () => {
    beforeEach(() => {
        manejadores.clear();
        Element.prototype.scrollIntoView = vi.fn();
        window.matchMedia = vi.fn().mockImplementation((q: string) => ({
            matches: true,
            media: q,
            addEventListener: vi.fn(),
            removeEventListener: vi.fn(),
        }));
    });

    it('el flash de la visita abre las credenciales', () => {
        render(<AppLayout>contenido</AppLayout>);

        emitir('flash', { detail: { flash: { credenciales } } });

        expect(
            screen.getByRole('dialog', { name: 'Usuario creado' }),
        ).toBeInTheDocument();
    });

    it('al cambiar de pantalla se cierran', () => {
        render(<AppLayout>contenido</AppLayout>);
        emitir('flash', { detail: { flash: { credenciales } } });

        emitir('navigate', { detail: { page: { url: '/otra' } } });

        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });

    it('al desmontar deja de escuchar', () => {
        const { unmount } = render(<AppLayout>contenido</AppLayout>);

        unmount();

        expect(manejadores.size).toBe(0);
    });
});
