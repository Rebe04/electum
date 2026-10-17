import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import DuplicadosIndex from '@/pages/Duplicados/Index';
import type { Paginador } from '@/types';
import type { GrupoCruce, RegistroCruce } from '@/types/duplicados';

const router = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
    router,
}));

vi.mock('sonner', () => ({
    toast: { success: vi.fn(), warning: vi.fn(), error: vi.fn() },
}));

function registro(cambios: Partial<RegistroCruce> = {}): RegistroCruce {
    return {
        id: 11,
        nombre_completo: 'María López',
        telefono: '3001234567',
        municipio: 'San Martín (Meta)',
        puesto: 'Colegio Central',
        mesa: '4',
        barrio: 'Centro',
        creado: '2026-10-16T13:20:00Z',
        lider: { id: 3, codigo: 'L-001', nombre: 'Ana Pérez', rol: 'lider' },
        coordinador: { codigo: 'C-001', nombre: 'Carla Díaz' },
        en_alcance: true,
        ...cambios,
    };
}

function grupo(cambios: Partial<GrupoCruce> = {}): GrupoCruce {
    return {
        cedula: '100',
        nombre: 'María López',
        puede_resolver: true,
        registros: [
            registro(),
            registro({
                id: 12,
                mesa: null,
                lider: {
                    id: 4,
                    codigo: 'C-002',
                    nombre: 'Ciro Vega',
                    rol: 'coordinador',
                },
                coordinador: { codigo: 'C-002', nombre: 'Ciro Vega' },
            }),
            registro({
                id: 13,
                nombre_completo: 'Maria Lopez',
                lider: {
                    id: 5,
                    codigo: 'L-004',
                    nombre: 'Raúl Mora',
                    rol: 'lider',
                },
                coordinador: null,
            }),
        ],
        ...cambios,
    };
}

function pintar(grupos: GrupoCruce[], total = grupos.length) {
    const paginador: Paginador<GrupoCruce> = {
        data: grupos,
        from: grupos.length ? 1 : null,
        to: grupos.length || null,
        total,
        prev_page_url: null,
        next_page_url: null,
    };

    return render(<DuplicadosIndex grupos={paginador} />);
}

beforeEach(() => {
    vi.clearAllMocks();
    // El modal elige diálogo o panel inferior según el ancho.
    window.matchMedia = vi.fn().mockImplementation((q: string) => ({
        matches: true,
        media: q,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
    }));
});

describe('Duplicados/Index (RF-DUP-01, RF-DUP-02)', () => {
    it('titula, explica y cuenta todos los cruces', () => {
        pintar([grupo()], 51);

        expect(
            screen.getByRole('heading', { name: 'Cruces de duplicados' }),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'Personas registradas por más de un líder. Elija con cuál líder se queda cada persona; los demás registros se descartan.',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByText('51 persona(s) con cruce.'),
        ).toBeInTheDocument();
    });

    it('sin cruces lo dice', () => {
        pintar([]);

        expect(
            screen.getByText('✓ No hay cruces pendientes.'),
        ).toBeInTheDocument();
        expect(screen.queryByRole('list')).not.toBeInTheDocument();
    });

    it('muestra cada registro con su líder y el coordinador del líder', () => {
        pintar([grupo()]);

        const tarjeta = screen.getByRole('listitem', { name: 'María López' });
        expect(within(tarjeta).getByText('C.C. 100')).toBeInTheDocument();
        expect(within(tarjeta).getByText('3 líderes')).toBeInTheDocument();

        const [primero, segundo, tercero] =
            within(tarjeta).getAllByRole('listitem');
        expect(
            within(primero).getByText('L-001 · Ana Pérez'),
        ).toBeInTheDocument();
        expect(
            within(primero).getByText('Coord. C-001 · Carla Díaz'),
        ).toBeInTheDocument();
        expect(within(primero).getByText('Mesa 4')).toBeInTheDocument();
        expect(
            within(primero).getByText(
                'Colegio Central · San Martín (Meta) · Centro',
            ),
        ).toBeInTheDocument();
        expect(within(segundo).getByText('Coordinador')).toBeInTheDocument();
        expect(within(segundo).getByText('Sin mesa')).toBeInTheDocument();
        expect(
            within(tercero).getByText('Sin coordinador'),
        ).toBeInTheDocument();
        // Si el nombre escrito difiere, se muestra el de ese registro.
        expect(
            within(tercero).getByText('Nombre: Maria Lopez'),
        ).toBeInTheDocument();
        expect(within(primero).queryByText(/^Nombre:/)).not.toBeInTheDocument();
    });

    it('si no puede resolver, avisa y no ofrece asignar', () => {
        pintar([grupo({ puede_resolver: false })]);

        expect(
            screen.getByText(
                'Este cruce involucra líderes de otro coordinador. Lo resuelve el administrador.',
            ),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: /Asignar a este líder/ }),
        ).not.toBeInTheDocument();
    });

    it('asignar pide confirmación y envía la cédula y el registro elegido', async () => {
        router.post.mockImplementation(
            (_url, _datos, visita: { onFinish: () => void }) =>
                visita.onFinish(),
        );
        pintar([grupo()]);

        await userEvent.click(
            screen.getByRole('button', {
                name: 'Asignar a este líder: C-002 · Ciro Vega',
            }),
        );
        const dialogo = screen.getByRole('alertdialog', {
            name: 'Resolver cruce',
        });
        expect(
            within(dialogo).getByText(
                'María López quedará asignada a C-002 · Ciro Vega. Los otros registros se descartarán.',
            ),
        ).toBeInTheDocument();
        await userEvent.click(
            within(dialogo).getByRole('button', { name: 'Resolver cruce' }),
        );

        expect(router.post).toHaveBeenCalledWith(
            '/duplicados/resolver',
            { cedula: '100', conservar_id: 12 },
            expect.objectContaining({ preserveScroll: true }),
        );
        await waitFor(() =>
            expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument(),
        );
    });

    it('si el servidor rechaza (p. ej. ya lo resolvió otro), lo avisa', async () => {
        router.post.mockImplementation(
            (
                _url,
                _datos,
                visita: {
                    onError: (e: Record<string, string>) => void;
                    onFinish: () => void;
                },
            ) => {
                visita.onError({
                    conservar_id:
                        'El cruce ya no existe o el registro elegido no es válido.',
                });
                visita.onFinish();
            },
        );
        pintar([grupo()]);

        await userEvent.click(
            screen.getByRole('button', {
                name: 'Asignar a este líder: L-001 · Ana Pérez',
            }),
        );
        await userEvent.click(
            within(screen.getByRole('alertdialog')).getByRole('button', {
                name: 'Resolver cruce',
            }),
        );

        expect(toast.error).toHaveBeenCalledWith(
            'El cruce ya no existe o el registro elegido no es válido.',
            expect.anything(),
        );
    });
});
