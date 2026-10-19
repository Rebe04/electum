import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import InformesIndex from '@/pages/Informes/Index';
import type {
    FiltrosInforme,
    ResumenInforme,
    TablaDeInforme,
} from '@/types/informes';

const inertia = vi.hoisted(() => ({
    pagina: {} as Record<string, unknown>,
    get: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
        className,
        'aria-current': actual,
    }: {
        href: string;
        children: ReactNode;
        className?: string;
        'aria-current'?: 'page';
    }) => (
        <a href={href} className={className} aria-current={actual}>
            {children}
        </a>
    ),
    router: { get: inertia.get },
    usePage: () => ({ props: inertia.pagina }),
}));

const sinFiltros: FiltrosInforme = {
    municipio: null,
    puesto: null,
    barrio: null,
    lider: null,
    coordinador: null,
};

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
            nombre: 'Ana Pérez',
            rol: 'lider' as const,
            activo: true,
        },
    ],
    coordinadores: [
        { id: 8, codigo: 'C-001', nombre: 'Carla Gómez', activo: true },
    ],
};

const pestanasAdmin = [
    { tipo: 'resumen', etiqueta: 'Resumen' },
    { tipo: 'municipios', etiqueta: 'Por municipio' },
    { tipo: 'lideres', etiqueta: 'Por líder' },
];

function dias(): ResumenInforme['por_dia'] {
    return Array.from({ length: 30 }, (_, i) => {
        const fecha = new Date(Date.UTC(2026, 8, 18 + i))
            .toISOString()
            .slice(0, 10);

        return { fecha, registros: i === 19 ? 1 : i === 29 ? 5 : 0 };
    });
}

const resumen: ResumenInforme = {
    registros: 6,
    personas: 4,
    personas_duplicadas: 1,
    sin_mesa: 2,
    hoy: 5,
    ultimos_7_dias: 5,
    por_dia: dias(),
    equipo: { total: 5, con_registros: 4, activos_24h: 1 },
};

const tablaMunicipios: TablaDeInforme = {
    titulo: 'Personas por municipio de votación',
    columnas: [
        { clave: 'departamento', titulo: 'Departamento', numero: false },
        { clave: 'municipio', titulo: 'Municipio', numero: false },
        { clave: 'personas', titulo: 'Personas', numero: true },
        { clave: 'registros', titulo: 'Registros', numero: true },
        { clave: 'sin_mesa', titulo: 'Sin mesa', numero: true },
    ],
    filas: [
        {
            departamento: 'Meta',
            municipio: 'San Martín',
            personas: 3,
            registros: 4,
            sin_mesa: 1,
        },
        {
            departamento: 'Meta',
            municipio: 'Granada',
            personas: 2,
            registros: 2,
            sin_mesa: 1,
        },
    ],
    total_filas: 2,
    totales: { personas: null, registros: 6, sin_mesa: 2 },
    barra: 'personas',
};

function como(rol: 'admin' | 'coordinador' | 'lider') {
    inertia.pagina = {
        auth: {
            user: { id: 1, rol },
            can: {
                registrar: true,
                supervisar: rol !== 'lider',
                administrar: rol === 'admin',
            },
        },
    };
}

function pintar(props: Partial<Parameters<typeof InformesIndex>[0]> = {}) {
    return render(
        <InformesIndex
            tipo="resumen"
            tipos={pestanasAdmin}
            filtros={sinFiltros}
            catalogos={catalogos}
            resumen={resumen}
            tabla={null}
            {...props}
        />,
    );
}

beforeEach(() => {
    vi.clearAllMocks();
    como('admin');
});

describe('Informes (RF-INF-01…04)', () => {
    it('el resumen muestra las cifras, el equipo y la gráfica de 30 días', () => {
        pintar();

        expect(
            screen.getByRole('heading', { name: 'Informes' }),
        ).toBeInTheDocument();
        expect(
            screen.getByText('Personas únicas').previousSibling,
        ).toHaveTextContent('4');
        expect(
            screen.getByText('Líderes con registros').previousSibling,
        ).toHaveTextContent('4 / 5');
        expect(
            screen.getByText('Personas duplicadas').previousSibling,
        ).toHaveClass('text-alerta');
        expect(screen.getByText('Sin mesa').previousSibling).not.toHaveClass(
            'text-alerta',
        );

        const grafica = screen.getByRole('img', {
            name: 'Registros por día (últimos 30 días)',
        });
        const barras = grafica.querySelectorAll('rect');
        expect(barras).toHaveLength(30);
        expect(barras[29]).toHaveClass('fill-indigo');
        expect(barras[0]).toHaveClass('fill-primario');
        expect(
            within(barras[29] as unknown as HTMLElement).getByText(
                '2026-10-17: 5',
            ),
        ).toBeInTheDocument();
        // Fechas cada 5 días contando desde hoy: 17/10, 12/10, …, 22/09 (6 etiquetas).
        expect(
            within(grafica as unknown as HTMLElement).getByText('17/10'),
        ).toBeInTheDocument();
        expect(
            within(grafica as unknown as HTMLElement).getByText('22/09'),
        ).toBeInTheDocument();
        expect(
            within(grafica as unknown as HTMLElement).queryByText('18/09'),
        ).not.toBeInTheDocument();
        expect(
            screen.getByText(
                '6 registros en los últimos 30 días; hoy, 5. El día con más fue el 17/10, con 5.',
            ),
        ).toHaveClass('sr-only');
    });

    it('el líder ve "Mi resumen", sin equipo, sin filtros de líder ni coordinador y sin descargas', async () => {
        como('lider');
        pintar({ resumen: { ...resumen, equipo: null } });
        await userEvent.click(screen.getByRole('button', { name: 'Filtros' }));
        expect(screen.getByLabelText('Municipio')).toBeInTheDocument();

        expect(
            screen.getByRole('heading', { name: 'Mi resumen' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByText('Líderes con registros'),
        ).not.toBeInTheDocument();
        expect(screen.queryByLabelText('Líder')).not.toBeInTheDocument();
        expect(screen.queryByLabelText('Coordinador')).not.toBeInTheDocument();
        expect(
            screen.queryByRole('link', { name: /Excel/ }),
        ).not.toBeInTheDocument();
    });

    it('las pestañas conservan los filtros y marcan la actual', () => {
        pintar({ filtros: { ...sinFiltros, municipio: 10 } });

        const nav = screen.getByRole('navigation', { name: 'Informes' });
        expect(
            within(nav).getByRole('link', { name: 'Por municipio' }),
        ).toHaveAttribute('href', '/informes?tipo=municipios&municipio=10');
        expect(
            within(nav).getByRole('link', { name: 'Resumen' }),
        ).toHaveAttribute('aria-current', 'page');
    });

    it('los filtros empiezan cerrados; el botón dice cuántos hay y las pills los quitan', async () => {
        pintar({ filtros: { ...sinFiltros, barrio: 5, lider: 3 } });

        expect(screen.queryByLabelText('Municipio')).not.toBeInTheDocument();
        const boton = screen.getByRole('button', { name: 'Filtros (2)' });
        expect(boton).toHaveAttribute('aria-expanded', 'false');

        await userEvent.click(
            screen.getByRole('button', {
                name: 'Quitar filtro Barrio: Centro',
            }),
        );
        expect(inertia.get).toHaveBeenCalledWith(
            '/informes',
            { lider: 3 },
            expect.anything(),
        );

        await userEvent.click(boton);
        expect(boton).toHaveAttribute('aria-expanded', 'true');
        expect(screen.getByLabelText('Municipio')).toBeInTheDocument();
    });

    it('cambiar un filtro pide solo los datos del informe', async () => {
        pintar({ tipo: 'municipios', resumen: null, tabla: tablaMunicipios });
        await userEvent.click(screen.getByRole('button', { name: 'Filtros' }));

        await userEvent.selectOptions(
            screen.getByLabelText('Barrio o vereda'),
            'Centro',
        );

        expect(inertia.get).toHaveBeenCalledWith(
            '/informes',
            { tipo: 'municipios', barrio: 5 },
            expect.objectContaining({
                only: ['resumen', 'tabla', 'tipo', 'filtros'],
                preserveState: true,
            }),
        );
    });

    it('las descargas respetan los filtros; en el resumen solo "Todo en Excel"', () => {
        const { rerender } = pintar({ filtros: { ...sinFiltros, lider: 3 } });

        expect(
            screen.queryByRole('link', { name: 'Este informe (Excel)' }),
        ).not.toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'Todo en Excel' }),
        ).toHaveAttribute('href', '/exportar/completo?lider=3');

        rerender(
            <InformesIndex
                tipo="municipios"
                tipos={pestanasAdmin}
                filtros={{ ...sinFiltros, lider: 3 }}
                catalogos={catalogos}
                resumen={null}
                tabla={tablaMunicipios}
            />,
        );
        expect(
            screen.getByRole('link', { name: 'Este informe (Excel)' }),
        ).toHaveAttribute('href', '/exportar/municipios?lider=3');
    });

    it('la tabla: encabezado con filas, números a la derecha, barras y Total sin personas', () => {
        pintar({ tipo: 'municipios', resumen: null, tabla: tablaMunicipios });

        const tabla = screen.getByRole('table');
        expect(
            screen.getByRole('heading', {
                name: 'Personas por municipio de votación · 2 fila(s)',
            }),
        ).toBeInTheDocument();
        expect(
            within(tabla).getByRole('columnheader', { name: 'Personas' }),
        ).toHaveClass('text-right');
        expect(
            within(tabla).getAllByRole('img', { name: /^Personas: / }),
        ).toHaveLength(2);

        const total = within(tabla).getAllByRole('row').at(-1) as HTMLElement;
        expect(
            within(total)
                .getAllByRole('cell')
                .map((c) => c.textContent),
        ).toEqual(['Total', '', '', '6', '2']);
    });

    it('sin filas dice que no hay datos', () => {
        pintar({
            tipo: 'municipios',
            resumen: null,
            tabla: {
                ...tablaMunicipios,
                filas: [],
                total_filas: 0,
                totales: null,
            },
        });

        expect(
            screen.getByText('No hay datos para este informe.'),
        ).toBeInTheDocument();
        expect(screen.queryByRole('table')).not.toBeInTheDocument();
    });

    it('si hay más filas que las mostradas, lo avisa', () => {
        pintar({
            tipo: 'municipios',
            resumen: null,
            tabla: { ...tablaMunicipios, total_filas: 1200 },
        });

        expect(
            screen.getByText(
                'Se muestran las primeras 2 de 1.200 filas. Descargue el Excel para verlas todas.',
            ),
        ).toBeInTheDocument();
    });

    it('"Limpiar filtros" aparece con filtros y los quita', async () => {
        pintar({ filtros: { ...sinFiltros, barrio: 5 } });

        await userEvent.click(
            screen.getByRole('button', { name: 'Limpiar filtros' }),
        );

        expect(inertia.get).toHaveBeenCalledWith(
            '/informes',
            {},
            expect.anything(),
        );
    });
});
