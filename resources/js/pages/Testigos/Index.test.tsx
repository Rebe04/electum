import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import TestigosIndex from '@/pages/Testigos/Index';
import type {
    CatalogosTestigos,
    CoberturaMesas,
    FilaTestigo,
    FiltrosTestigos,
} from '@/types/testigos';

type Datos = Record<string, unknown>;

const inertia = vi.hoisted(() => ({
    pagina: {} as Datos,
    router: { get: vi.fn(), post: vi.fn(), delete: vi.fn() },
    enviado: vi.fn(),
}));

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        Link: ({
            href,
            children,
            ...resto
        }: {
            href: string;
            children: ReactNode;
        }) => (
            <a href={href} {...resto}>
                {children}
            </a>
        ),
        router: inertia.router,
        usePage: () => ({ props: inertia.pagina }),
        useForm: (inicial: Datos) => {
            const [data, setData] = useState(inicial);
            const enviar = (metodo: string) => (url: string) =>
                inertia.enviado(metodo, url, data);

            return {
                data,
                errors: {},
                processing: false,
                setData: (campo: string, valor: unknown) =>
                    setData((previo) => ({ ...previo, [campo]: valor })),
                post: enviar('post'),
                put: enviar('put'),
            };
        },
    };
});

const filtros: FiltrosTestigos = {
    q: '',
    puesto: null,
    responsabilidad: null,
    estado: 'activos',
    sin_mesa: false,
};

const catalogos: CatalogosTestigos = {
    puestos: [
        {
            id: 1,
            nombre: 'Colegio Central',
            municipio_id: 10,
            municipio: 'San Martín',
            mesas: 6,
            activo: true,
        },
        {
            id: 2,
            nombre: 'I.E. Granada',
            municipio_id: 11,
            municipio: 'Granada',
            mesas: null,
            activo: true,
        },
    ],
    responsabilidades: [{ id: 1, nombre: 'Testigo de mesa', activo: true }],
    municipio_predeterminado: 10,
};

function fila(cambios: Partial<FilaTestigo> = {}): FilaTestigo {
    return {
        id: 7,
        nombre_completo: 'Pedro Pablo',
        cedula: '801',
        telefono: '3001112233',
        correo: null,
        puesto_id: 1,
        puesto: 'Colegio Central',
        municipio: 'San Martín (Meta)',
        mesas: [1, 2],
        mesas_texto: '1, 2',
        responsabilidad_id: 1,
        responsabilidad: 'Testigo de mesa',
        observaciones: null,
        activo: true,
        creado: '2026-10-16T15:00:00Z',
        acceso: null,
        reportes: 0,
        ...cambios,
    };
}

const cobertura: CoberturaMesas = {
    puestos: [
        {
            municipio: 'San Martín (Meta)',
            puesto: 'Colegio Central',
            mesas: 6,
            testigos: 3,
            cubiertas: 4,
            sin_testigo: 2,
            cobertura: 67,
            lista_sin_testigo: '5, 6',
            repetidas: '3',
        },
        {
            municipio: 'San Martín (Meta)',
            puesto: 'Escuela Norte',
            mesas: null,
            testigos: 1,
            cubiertas: 2,
            sin_testigo: null,
            cobertura: null,
            lista_sin_testigo: null,
            repetidas: '—',
        },
    ],
    totales: {
        testigos: 4,
        mesas_definidas: 6,
        mesas_con_testigo: 4,
        cobertura: 67,
    },
};

function como(rol: 'admin' | 'coordinador') {
    inertia.pagina = {
        auth: {
            user: { id: 1, rol },
            can: { supervisar: true, administrar: rol === 'admin' },
        },
    };
}

beforeEach(() => {
    vi.clearAllMocks();
    window.matchMedia = vi.fn().mockImplementation((q: string) => ({
        matches: true,
        media: q,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
    }));
    como('admin');
});

describe('Testigos (RF-TES-03…09)', () => {
    it('el admin ve las acciones de cada testigo, también Eliminar', () => {
        render(
            <TestigosIndex
                vista="lista"
                filtros={filtros}
                filas={[fila()]}
                cobertura={null}
                catalogos={catalogos}
            />,
        );

        const tarjeta = screen.getByRole('listitem', { name: 'Pedro Pablo' });
        expect(within(tarjeta).getByText('Mesa(s) 1, 2')).toBeInTheDocument();
        expect(
            within(tarjeta).getByText('Sin acceso a la app'),
        ).toBeInTheDocument();
        expect(
            within(tarjeta).getByRole('button', {
                name: 'Dar acceso a Pedro Pablo',
            }),
        ).toBeInTheDocument();
        expect(
            within(tarjeta).getByRole('button', {
                name: 'Eliminar a Pedro Pablo',
            }),
        ).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Excel/ })).toHaveAttribute(
            'href',
            '/testigos/exportar',
        );
    });

    it('el coordinador lee la ayuda del alcance y no puede eliminar', () => {
        como('coordinador');
        render(
            <TestigosIndex
                vista="lista"
                filtros={filtros}
                filas={[fila({ activo: false })]}
                cobertura={null}
                catalogos={catalogos}
            />,
        );

        expect(
            screen.getByText(/Usted ve los testigos que ha registrado/),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: /Eliminar/ }),
        ).not.toBeInTheDocument();
        // Un retirado no recibe acceso: primero se reactiva.
        expect(
            screen.queryByRole('button', { name: /Dar acceso/ }),
        ).not.toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Reactivar a Pedro Pablo' }),
        ).toBeInTheDocument();
    });

    it('dar acceso pide confirmación con el texto de la spec', async () => {
        render(
            <TestigosIndex
                vista="lista"
                filtros={filtros}
                filas={[fila()]}
                cobertura={null}
                catalogos={catalogos}
            />,
        );

        await userEvent.click(
            screen.getByRole('button', { name: 'Dar acceso a Pedro Pablo' }),
        );

        expect(
            within(
                screen.getByRole('alertdialog', {
                    name: 'Dar acceso a la app',
                }),
            ).getByText(
                'Se creará un usuario para que Pedro Pablo reporte el E-14 de sus mesas desde el celular.',
            ),
        ).toBeInTheDocument();
    });

    it('cambiar un filtro lo pone en la URL', async () => {
        render(
            <TestigosIndex
                vista="lista"
                filtros={filtros}
                filas={[]}
                cobertura={null}
                catalogos={catalogos}
            />,
        );

        expect(
            screen.getByText('No hay testigos con estos filtros.'),
        ).toBeInTheDocument();
        await userEvent.selectOptions(
            screen.getByLabelText('Estado'),
            'Retirados',
        );

        expect(inertia.router.get).toHaveBeenCalledWith(
            '/testigos',
            { estado: 'inactivos' },
            expect.anything(),
        );
    });

    it('la cobertura muestra los KPIs (ámbar por debajo de 100 %) y la tabla', () => {
        render(
            <TestigosIndex
                vista="cobertura"
                filtros={filtros}
                filas={[]}
                cobertura={cobertura}
                catalogos={catalogos}
            />,
        );

        expect(screen.queryByLabelText('Estado')).not.toBeInTheDocument();
        expect(screen.getByText('67 %')).toHaveClass('text-alerta');
        expect(
            screen.getByText('Testigos activos').previousSibling,
        ).toHaveTextContent('4');
        expect(screen.getByText('67 % (4 de 6)')).toBeInTheDocument();
        expect(
            screen.getByText('Defina el número de mesas del puesto'),
        ).toBeInTheDocument();
    });

    it('el formulario dice cuántas mesas tiene el puesto y marca los de otro municipio', async () => {
        render(
            <TestigosIndex
                vista="lista"
                filtros={filtros}
                filas={[]}
                cobertura={null}
                catalogos={catalogos}
            />,
        );

        await userEvent.click(
            screen.getByRole('button', { name: '+ Nuevo testigo' }),
        );
        await userEvent.selectOptions(
            screen.getByLabelText('Puesto de votación'),
            'Colegio Central',
        );

        expect(
            screen.getByRole('option', { name: 'I.E. Granada — Granada' }),
        ).toBeInTheDocument();
        expect(
            screen.getByText(/Este puesto tiene 6 mesas\./),
        ).toBeInTheDocument();
    });

    it('sin puestos activos avisa que faltan', async () => {
        render(
            <TestigosIndex
                vista="lista"
                filtros={filtros}
                filas={[]}
                cobertura={null}
                catalogos={{ ...catalogos, puestos: [] }}
            />,
        );

        await userEvent.click(
            screen.getByRole('button', { name: '+ Nuevo testigo' }),
        );

        expect(
            screen.getByRole('dialog', { name: 'Faltan puestos' }),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'Primero cargue los puestos de votación en Listas.',
            ),
        ).toBeInTheDocument();
    });
});
