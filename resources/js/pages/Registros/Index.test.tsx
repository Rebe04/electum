import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import RegistrosIndex from '@/pages/Registros/Index';
import type { FilaReferido, FiltrosRegistros } from '@/types/referidos';

type Datos = Record<string, unknown>;

const inertia = vi.hoisted(() => ({
    pagina: {} as Datos,
    router: {
        get: vi.fn(),
        post: vi.fn(),
        put: vi.fn(),
        delete: vi.fn(),
        reload: vi.fn(),
    },
    enviado: vi.fn(),
}));

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: ReactNode }) => (
            <a href={href}>{children}</a>
        ),
        router: inertia.router,
        usePage: () => ({ props: inertia.pagina }),
        useForm: (inicial: Datos) => {
            const [data, setData] = useState(inicial);
            const enviar =
                (metodo: string) =>
                (url: string, visita?: { onSuccess?: () => void }) => {
                    inertia.enviado(metodo, url, data);
                    visita?.onSuccess?.();
                };

            return {
                data,
                errors: {},
                processing: false,
                setData: (campo: unknown, valor?: unknown) =>
                    setData((previo) =>
                        typeof campo === 'function'
                            ? (campo as (d: Datos) => Datos)(previo)
                            : { ...previo, [campo as string]: valor },
                    ),
                transform: vi.fn(),
                post: enviar('post'),
                put: enviar('put'),
            };
        },
    };
});

const filtrosVacios: FiltrosRegistros = {
    q: '',
    municipio: null,
    barrio: null,
    puesto: null,
    sin_mesa: false,
    duplicados: false,
    telefono_repetido: false,
    lider: null,
    estado: 'activo',
    coordinador: null,
};

function fila(cambios: Partial<FilaReferido> = {}): FilaReferido {
    return {
        id: 7,
        nombre_completo: 'Ana María Pérez',
        cedula: '1234567',
        telefono: '3001234567',
        municipio_id: 10,
        municipio: 'San Martín (Meta)',
        puesto_id: 1,
        puesto_texto: null,
        puesto: 'Colegio Central',
        mesa: null,
        barrio_id: 5,
        barrio_texto: null,
        barrio: 'Centro',
        lider: { id: 3, codigo: 'L-001', nombre: 'Luis Gómez' },
        estado: 'activo',
        motivo: null,
        creado: '2026-10-16T13:20:00Z',
        duplicado: true,
        ...cambios,
    };
}

const catalogos = {
    municipios: [{ id: 10, departamento: 'Meta', nombre: 'San Martín' }],
    barrios: [{ id: 5, nombre: 'Centro', municipio_id: 10, activo: true }],
    puestos: [
        { id: 1, nombre: 'Colegio Central', municipio_id: 10, activo: true },
    ],
    lideres: [
        {
            id: 3,
            codigo: 'L-001',
            nombre: 'Luis Gómez',
            rol: 'lider' as const,
            activo: true,
        },
        {
            id: 4,
            codigo: 'L-002',
            nombre: 'Marta Ruiz',
            rol: 'lider' as const,
            activo: false,
        },
        {
            id: 9,
            codigo: 'A-002',
            nombre: 'Otra Admin',
            rol: 'admin' as const,
            activo: true,
        },
    ],
    coordinadores: [],
};

function como(rol: 'admin' | 'coordinador' | 'lider', soporte = false) {
    inertia.pagina = {
        app: {
            registraduria_url: 'https://consulta.example/',
            autorizacion_datos: true,
        },
        auth: {
            user: { id: 1, rol, soporte },
            can: {
                registrar: true,
                supervisar: rol !== 'lider',
                administrar: rol === 'admin',
            },
        },
    };
}

function pintar(filas: FilaReferido[] = [fila()], filtros = filtrosVacios) {
    return render(
        <RegistrosIndex
            filas={{
                data: filas,
                from: filas.length ? 1 : null,
                to: filas.length || null,
                total: filas.length,
                prev_page_url: null,
                next_page_url: null,
            }}
            filtros={filtros}
            catalogos={catalogos}
        />,
    );
}

async function abrirFiltros() {
    await userEvent.click(screen.getByRole('button', { name: /^Filtros/ }));
}

beforeEach(() => {
    vi.clearAllMocks();
    window.matchMedia = vi.fn().mockImplementation((q: string) => ({
        matches: true,
        media: q,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
    }));
});

describe('Registros por rol (RF-REF-05, RN-15)', () => {
    it('el líder ve "Mis registros", sin líder ni cuántos más tienen la cédula, y solo edita', async () => {
        como('lider');
        pintar([fila({ otros: undefined })]);
        await abrirFiltros();

        expect(
            screen.getByRole('heading', { name: 'Mis registros' }),
        ).toBeInTheDocument();
        expect(screen.getByText('Duplicado')).toHaveAttribute(
            'title',
            'Otro líder también registró a esta persona',
        );
        expect(screen.queryByText(/Líder: L-001/)).not.toBeInTheDocument();
        expect(screen.queryByLabelText('Líder')).not.toBeInTheDocument();
        expect(screen.queryByLabelText('Estado')).not.toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Editar Ana María Pérez' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: /Descartar/ }),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: /Eliminar/ }),
        ).not.toBeInTheDocument();
    });

    it('el supervisor ve el chip "Teléfono repetido" y filtra por él; el líder no (RF-REF-12)', async () => {
        como('coordinador');
        const { unmount } = pintar([
            fila({ otros: 0, telefono_repetido: true }),
        ]);
        await abrirFiltros();

        expect(
            within(screen.getByRole('listitem')).getByText('Teléfono repetido'),
        ).toBeInTheDocument();
        await userEvent.click(screen.getByLabelText('Teléfono repetido'));
        expect(inertia.router.get).toHaveBeenCalledWith(
            '/registros',
            expect.objectContaining({ telefono_repetido: 1 }),
            expect.anything(),
        );
        unmount();

        como('lider');
        pintar([fila({ otros: undefined })]);
        await abrirFiltros();
        expect(screen.queryByText('Teléfono repetido')).not.toBeInTheDocument();
        expect(
            screen.queryByLabelText('Teléfono repetido'),
        ).not.toBeInTheDocument();
    });

    it('un registro descartado no lleva el aviso "Duplicado" (como el sistema base)', () => {
        como('coordinador');
        pintar([fila({ otros: 2, estado: 'descartado' })]);

        expect(screen.queryByText('Duplicado')).not.toBeInTheDocument();
    });

    it('el coordinador ve el líder y cuántos más la tienen; descarta pero no elimina', async () => {
        como('coordinador');
        pintar([fila({ otros: 2 })]);
        await abrirFiltros();

        expect(
            screen.getByRole('heading', { name: 'Registros' }),
        ).toBeInTheDocument();
        expect(screen.getByText('Duplicado')).toHaveAttribute(
            'title',
            'Registrada también por 2 líder(es) más',
        );
        expect(
            screen.getByText('Líder: L-001 · Luis Gómez'),
        ).toBeInTheDocument();
        expect(
            within(screen.getByRole('listitem')).getByText('Sin mesa'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Descartar Ana María Pérez' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: /Eliminar/ }),
        ).not.toBeInTheDocument();
        expect(screen.queryByLabelText('Coordinador')).not.toBeInTheDocument();
    });

    it('un descartado muestra el motivo y se restaura, no se edita', () => {
        como('coordinador');
        pintar([
            fila({
                estado: 'descartado',
                motivo: 'Número equivocado',
                otros: 0,
            }),
        ]);

        expect(screen.getByText('Descartado')).toBeInTheDocument();
        expect(
            screen.getByText('Motivo: Número equivocado'),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: /Editar/ }),
        ).not.toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Restaurar Ana María Pérez' }),
        ).toBeInTheDocument();
    });

    it('sin filas muestra el aviso de la spec', () => {
        como('lider');
        pintar([]);

        expect(
            screen.getByText('No hay registros con estos filtros.'),
        ).toBeInTheDocument();
    });
});

describe('Filtros (RF-REF-05)', () => {
    it('la búsqueda espera a que se deje de escribir', async () => {
        como('lider');
        pintar();

        await userEvent.type(screen.getByLabelText('Buscar'), 'Ana');

        await waitFor(() =>
            expect(inertia.router.get).toHaveBeenCalledWith(
                '/registros',
                { q: 'Ana' },
                expect.objectContaining({ preserveState: true, replace: true }),
            ),
        );
        expect(inertia.router.get).toHaveBeenCalledOnce();
    });

    it('con espacios de más, la búsqueda se pide una sola vez (el servidor los quita)', async () => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        como('lider');
        const { rerender } = pintar();

        await userEvent.type(screen.getByLabelText('Buscar'), 'Ana  María ');
        await vi.advanceTimersByTimeAsync(400);
        expect(inertia.router.get).toHaveBeenCalledOnce();
        expect(inertia.router.get).toHaveBeenCalledWith(
            '/registros',
            { q: 'Ana María' },
            expect.anything(),
        );

        // Llega la respuesta con la búsqueda normalizada: no se vuelve a pedir.
        rerender(
            <RegistrosIndex
                filas={{
                    data: [fila()],
                    from: 1,
                    to: 1,
                    total: 1,
                    prev_page_url: null,
                    next_page_url: null,
                }}
                filtros={{ ...filtrosVacios, q: 'Ana María' }}
                catalogos={catalogos}
            />,
        );
        await vi.advanceTimersByTimeAsync(1000);
        expect(inertia.router.get).toHaveBeenCalledOnce();
        vi.useRealTimers();
    });

    it('al quitar el último filtro pide limpiar los guardados', async () => {
        como('lider');
        pintar([fila()], { ...filtrosVacios, municipio: 10 });
        await abrirFiltros();

        await userEvent.selectOptions(
            screen.getByLabelText('Municipio'),
            'Todos los municipios',
        );

        expect(inertia.router.get).toHaveBeenCalledWith(
            '/registros',
            { limpiar: 1 },
            expect.anything(),
        );
    });

    it('"Limpiar filtros" solo aparece con filtros y visita ?limpiar=1', async () => {
        como('lider');
        const { unmount } = pintar();
        expect(
            screen.queryByRole('button', { name: 'Limpiar filtros' }),
        ).not.toBeInTheDocument();
        unmount();

        pintar([fila()], { ...filtrosVacios, duplicados: true });
        await userEvent.click(
            screen.getByRole('button', { name: 'Limpiar filtros' }),
        );

        expect(inertia.router.get).toHaveBeenCalledWith('/registros?limpiar=1');
    });
});

describe('Panel de filtros y pills', () => {
    it('el panel empieza cerrado y el botón lo abre y lo cierra', async () => {
        como('coordinador');
        pintar();
        const boton = screen.getByRole('button', { name: 'Filtros' });

        expect(boton).toHaveAttribute('aria-expanded', 'false');
        expect(screen.queryByLabelText('Municipio')).not.toBeInTheDocument();
        expect(screen.getByLabelText('Buscar')).toBeInTheDocument();

        await userEvent.click(boton);
        expect(boton).toHaveAttribute('aria-expanded', 'true');
        expect(screen.getByLabelText('Municipio')).toBeInTheDocument();

        await userEvent.click(boton);
        expect(screen.queryByLabelText('Municipio')).not.toBeInTheDocument();
    });

    it('con filtros, el botón dice cuántos y cada uno sale como pill', () => {
        como('coordinador');
        pintar([fila({ otros: 1 })], {
            ...filtrosVacios,
            q: 'Ana',
            municipio: 10,
            lider: 3,
            sin_mesa: true,
        });

        expect(
            screen.getByRole('button', { name: 'Filtros (3)' }),
        ).toBeInTheDocument();
        const quitar = screen
            .getAllByRole('button', { name: /^Quitar filtro/ })
            .map((b) => b.textContent);
        expect(quitar).toEqual([
            'Municipio: San Martín',
            'Líder: L-001 · Luis Gómez',
            'Sin mesa',
        ]);
    });

    it('la × de una pill quita solo ese filtro', async () => {
        como('coordinador');
        pintar([fila({ otros: 1 })], {
            ...filtrosVacios,
            municipio: 10,
            duplicados: true,
        });

        await userEvent.click(
            screen.getByRole('button', {
                name: 'Quitar filtro Municipio: San Martín',
            }),
        );

        expect(inertia.router.get).toHaveBeenCalledWith(
            '/registros',
            { duplicados: 1 },
            expect.anything(),
        );
    });

    it('quitar la última pill pide limpiar los guardados', async () => {
        como('lider');
        pintar([fila()], { ...filtrosVacios, sin_mesa: true });

        await userEvent.click(
            screen.getByRole('button', { name: 'Quitar filtro Sin mesa' }),
        );

        expect(inertia.router.get).toHaveBeenCalledWith(
            '/registros',
            { limpiar: 1 },
            expect.anything(),
        );
    });
});

describe('Acciones (RF-REF-06…09)', () => {
    it('editar pide la lista completa de municipios y el supervisor ve "Líder responsable"', async () => {
        como('coordinador');
        pintar([fila({ otros: 1 })]);

        await userEvent.click(
            screen.getByRole('button', { name: 'Editar Ana María Pérez' }),
        );

        expect(inertia.router.reload).toHaveBeenCalledWith({
            only: ['municipios'],
        });
        const dialogo = screen.getByRole('dialog', { name: 'Editar registro' });
        const lider = within(dialogo).getByLabelText('Líder responsable');
        const opciones = within(lider)
            .getAllByRole('option')
            .map((o) => o.textContent);
        // Sin inactivos ni otros administradores, salvo el actual.
        expect(opciones).toEqual(['L-001 · Luis Gómez']);
        expect(
            within(dialogo).getByText(
                'Cambie el líder para reasignar esta persona.',
            ),
        ).toBeInTheDocument();
    });

    it('el soporte puede editar un descartado sin restaurarlo; un admin no', async () => {
        como('admin', true);
        const { unmount } = pintar([
            fila({ estado: 'descartado', motivo: 'x', otros: 0 }),
        ]);
        expect(
            screen.getByRole('button', { name: 'Editar Ana María Pérez' }),
        ).toBeInTheDocument();
        unmount();

        como('admin');
        pintar([fila({ estado: 'descartado', motivo: 'x', otros: 0 })]);
        expect(
            screen.queryByRole('button', { name: 'Editar Ana María Pérez' }),
        ).not.toBeInTheDocument();
    });

    it('al editar el registro de otro líder, la cédula repetida se atribuye a ese líder', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn<typeof globalThis.fetch>(
                async () =>
                    new Response(JSON.stringify({ estado: 'propio' }), {
                        status: 200,
                    }),
            ),
        );
        como('coordinador');
        pintar([fila({ otros: 1 })]);

        await userEvent.click(
            screen.getByRole('button', { name: 'Editar Ana María Pérez' }),
        );
        const dialogo = screen.getByRole('dialog', { name: 'Editar registro' });
        const cedula = within(dialogo).getByLabelText('Cédula', {
            exact: true,
        });
        await userEvent.clear(cedula);
        await userEvent.type(cedula, '7654321');
        await userEvent.tab();

        expect(
            await within(dialogo).findByText(
                '✕ El líder de este registro ya tiene registrada esta cédula.',
            ),
        ).toBeInTheDocument();
        vi.unstubAllGlobals();
    });

    it('el líder edita sin "Líder responsable"', async () => {
        como('lider');
        pintar();

        await userEvent.click(
            screen.getByRole('button', { name: 'Editar Ana María Pérez' }),
        );

        expect(
            screen.queryByLabelText('Líder responsable'),
        ).not.toBeInTheDocument();
    });

    it('descartar envía el motivo', async () => {
        como('coordinador');
        pintar([fila({ otros: 1 })]);

        await userEvent.click(
            screen.getByRole('button', { name: 'Descartar Ana María Pérez' }),
        );
        const dialogo = screen.getByRole('dialog', {
            name: 'Descartar registro',
        });
        expect(
            within(dialogo).getByText(
                'El registro de Ana María Pérez dejará de contar en informes. Podrá restaurarlo después.',
            ),
        ).toBeInTheDocument();
        await userEvent.type(
            within(dialogo).getByLabelText(/Motivo/),
            'Número equivocado',
        );
        await userEvent.click(
            within(dialogo).getByRole('button', { name: 'Descartar' }),
        );

        expect(inertia.enviado).toHaveBeenCalledWith(
            'post',
            '/referidos/7/descartar',
            {
                motivo: 'Número equivocado',
            },
        );
    });

    it('restaurar pide confirmación', async () => {
        como('coordinador');
        inertia.router.post.mockImplementation(
            (_url, _datos, visita: { onFinish: () => void }) =>
                visita.onFinish(),
        );
        pintar([fila({ estado: 'descartado', otros: 0 })]);

        await userEvent.click(
            screen.getByRole('button', { name: 'Restaurar Ana María Pérez' }),
        );
        const dialogo = screen.getByRole('alertdialog', {
            name: 'Restaurar registro',
        });
        expect(
            within(dialogo).getByText(
                'El registro de Ana María Pérez volverá a contar en informes.',
            ),
        ).toBeInTheDocument();
        await userEvent.click(
            within(dialogo).getByRole('button', { name: 'Restaurar' }),
        );

        expect(inertia.router.post).toHaveBeenCalledWith(
            '/referidos/7/restaurar',
            {},
            expect.anything(),
        );
        await waitFor(() =>
            expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument(),
        );
    });

    it('el admin elimina con confirmación de peligro', async () => {
        como('admin');
        inertia.router.delete.mockImplementation(
            (_url, visita: { onFinish: () => void }) => visita.onFinish(),
        );
        pintar([fila({ otros: 1 })]);

        await userEvent.click(
            screen.getByRole('button', { name: 'Eliminar Ana María Pérez' }),
        );
        const dialogo = screen.getByRole('alertdialog', {
            name: 'Eliminar definitivamente',
        });
        expect(
            within(dialogo).getByText(
                'Se borrará para siempre el registro de Ana María Pérez. Esta acción no se puede deshacer.',
            ),
        ).toBeInTheDocument();
        await userEvent.click(
            within(dialogo).getByRole('button', { name: 'Eliminar' }),
        );

        expect(inertia.router.delete).toHaveBeenCalledWith(
            '/referidos/7',
            expect.anything(),
        );
        await waitFor(() =>
            expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument(),
        );
    });
});
