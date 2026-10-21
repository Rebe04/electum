import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import AlmacenIndex from '@/pages/Almacen/Index';
import type { FilaExistencia } from '@/types/almacen';

const sesion = vi.hoisted(() => ({ administrar: false }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => (
        <a href={href}>{children}</a>
    ),
    usePage: () => ({
        props: {
            auth: {
                can: {
                    administrar: sesion.administrar,
                    'ver-todo': sesion.administrar,
                },
            },
        },
    }),
}));

const insumo = (cambios: Partial<FilaExistencia>): FilaExistencia => ({
    id: 1,
    nombre: 'Afiches',
    unidad: 'unidades',
    existencia: 40,
    minimo_alerta: 10,
    activo: true,
    entregadas: 12,
    estado: 'normal',
    ...cambios,
});

describe('RF-ALM-02 · Almacén', () => {
    beforeEach(() => {
        sesion.administrar = false;
    });

    it('muestra cada insumo con su existencia, lo entregado y su alerta', () => {
        render(
            <AlmacenIndex
                insumos={[
                    insumo({}),
                    insumo({
                        id: 2,
                        nombre: 'Gorras',
                        existencia: 0,
                        estado: 'agotado',
                        entregadas: 0,
                    }),
                    insumo({
                        id: 3,
                        nombre: 'Volantes',
                        existencia: 5,
                        estado: 'pocas',
                        entregadas: 3,
                    }),
                ]}
                cifras={{ insumos: 3, unidades: 45, por_agotarse: 2 }}
            />,
        );

        expect(
            screen.getByRole('heading', { name: 'Afiches' }),
        ).toBeInTheDocument();
        expect(screen.getByText('Entregadas: 12')).toBeInTheDocument();
        expect(screen.getByText('Agotado')).toBeInTheDocument();
        expect(screen.getByText('Quedan pocas')).toBeInTheDocument();
        expect(screen.getByText('Unidades en bodega')).toBeInTheDocument();
    });

    it('el almacenista no ve Insumos ni el mapa; el administrador sí', () => {
        const { rerender } = render(
            <AlmacenIndex
                insumos={[]}
                cifras={{ insumos: 0, unidades: 0, por_agotarse: 0 }}
            />,
        );

        expect(
            screen.getByRole('link', { name: 'Entregar' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('link', { name: 'Insumos' }),
        ).not.toBeInTheDocument();
        expect(
            screen.getByText('Pida al administrador que los cree.'),
        ).toBeInTheDocument();

        sesion.administrar = true;
        rerender(
            <AlmacenIndex
                insumos={[]}
                cifras={{ insumos: 0, unidades: 0, por_agotarse: 0 }}
            />,
        );

        expect(
            screen.getByRole('link', { name: 'Insumos' }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'Mapa de entregas' }),
        ).toBeInTheDocument();
        expect(screen.getByText('Créelos en Insumos.')).toBeInTheDocument();
    });
});
