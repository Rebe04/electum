import { fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { olvidarArchivosDeMapa } from '@/hooks/use-archivo-mapa';
import MapaIndex from '@/pages/Mapa/Index';
import type { DatosMapa, NivelMapa } from '@/types/mapa';

const inertia = vi.hoisted(() => ({
    pagina: {} as Record<string, unknown>,
    get: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { get: inertia.get },
    usePage: () => ({ props: inertia.pagina }),
}));

const cuadro = (x: number) => `M${x},0H${x + 30}V30H${x}Z`;

const archivos: Record<string, unknown> = {
    '/geo/meta.json?v=1': {
        formato: 1,
        departamento: 'Meta',
        fuente: 'DANE — MGN',
        lienzo: [100, 30],
        zonas: [
            { nombre: 'San Martín', trazado: cuadro(0), rotulo: [15, 15] },
            { nombre: 'Granada', trazado: cuadro(40), rotulo: [55, 15] },
        ],
    },
    '/geo/meta/san-martin.json?v=1': {
        formato: 1,
        departamento: 'Meta',
        municipio: 'San Martín',
        veredas: {
            fuente: 'Plano de veredas',
            lienzo: [100, 30],
            borde: 'M0,0H100V30H0Z',
            casco: { trazado: cuadro(60), rotulo: [75, 15] },
            zonas: [
                { nombre: 'Altamira', trazado: cuadro(0), rotulo: [15, 15] },
            ],
        },
        barrios: {
            fuente: 'Plano de barrios',
            nota: 'Barrios sin forma propia.',
            lienzo: [100, 30],
            zonas: [
                { nombre: 'El Prado', trazado: cuadro(0), rotulo: [15, 15] },
            ],
        },
    },
};

const niveles: NivelMapa[] = [
    {
        clave: 'departamento',
        titulo: 'Meta por municipios',
        archivo: '/geo/meta.json?v=1',
    },
    {
        clave: 'veredas',
        titulo: 'San Martín por veredas',
        archivo: '/geo/meta/san-martin.json?v=1',
    },
    {
        clave: 'barrios',
        titulo: 'San Martín: casco urbano',
        archivo: '/geo/meta/san-martin.json?v=1',
    },
];

const datos: DatosMapa = {
    total: 9,
    municipios: [
        { departamento: 'Meta', municipio: 'San Martín', referidos: 6 },
        { departamento: 'Antioquia', municipio: 'Granada', referidos: 3 },
    ],
    puestos: [{ puesto: 'Colegio Central', referidos: 4 }],
    barrios: [{ nombre: 'El Prado', referidos: 4, lideres: 2 }],
    veredas: [{ nombre: 'Altamira', referidos: 1, lideres: 1 }],
    casco: 4,
    no_ubicados: { total: 2, nombres: ['Centro', 'La Esperanza'] },
};

const personas = {
    coordinadores: [
        { id: 8, codigo: 'C-001', nombre: 'Carla Gómez', activo: true },
    ],
    lideres: [{ id: 3, codigo: 'L-001', nombre: 'Ana Pérez', activo: false }],
};

function pagina(props: Partial<Parameters<typeof MapaIndex>[0]> = {}) {
    return render(
        <MapaIndex
            nivel="departamento"
            niveles={niveles}
            municipio={{ departamento: 'Meta', nombre: 'San Martín' }}
            filtros={{ coordinador: null, lider: null }}
            datos={datos}
            {...personas}
            {...props}
        />,
    );
}

const fetchFalso = vi.fn();

beforeEach(() => {
    inertia.pagina = {
        auth: {
            can: { administrar: true, supervisar: true, 'ver-todo': true },
        },
    };
    inertia.get.mockReset();
    olvidarArchivosDeMapa();
    fetchFalso.mockReset();
    fetchFalso.mockImplementation((url: string) =>
        Promise.resolve({
            ok: url in archivos,
            status: url in archivos ? 200 : 404,
            json: () => Promise.resolve(archivos[url]),
        }),
    );
    vi.stubGlobal('fetch', fetchFalso);
});

afterEach(() => {
    vi.unstubAllGlobals();
});

describe('RF-MAP-01…03 · página del mapa', () => {
    it('muestra el encabezado, la ayuda y el departamento por municipios con sus cifras', async () => {
        pagina();

        expect(
            screen.getByRole('heading', { name: 'Mapa de la campaña' }),
        ).toBeInTheDocument();
        expect(
            screen.getByText(/la app no guarda direcciones/),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('tab', { name: 'Meta por municipios' }),
        ).toHaveAttribute('aria-selected', 'true');

        expect(
            await screen.findByRole('img', {
                name: 'Mapa de Meta por municipios: 1 de 2 municipios con referidos.',
            }),
        ).toBeInTheDocument();

        const panel = screen.getByRole('complementary', {
            name: 'Resumen del nivel',
        });
        expect(
            within(panel).getByText('Municipios con gente'),
        ).toBeInTheDocument();
        const ranking = within(panel).getByRole('region', {
            name: 'Dónde votan (municipio)',
        });
        expect(
            within(ranking).getByText('Granada (Antioquia)'),
        ).toBeInTheDocument();
        expect(
            within(panel).getByText('3 referidos votan fuera del Meta.'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('Fuente: Límites municipales: DANE — MGN'),
        ).toBeInTheDocument();
        expect(
            screen.queryByText(/no se encontraron en el plano/),
        ).not.toBeInTheDocument();
    });

    it('en veredas el ranking siempre trae el casco y avisa los no ubicados', async () => {
        const usuario = userEvent.setup();
        pagina();

        await usuario.click(
            screen.getByRole('tab', { name: 'San Martín por veredas' }),
        );

        expect(
            await screen.findByRole('img', {
                name: /Mapa de San Martín por veredas/,
            }),
        ).toBeInTheDocument();
        const panel = screen.getByRole('complementary', {
            name: 'Resumen del nivel',
        });
        expect(
            within(panel).getByText('Referidos en San Martín'),
        ).toBeInTheDocument();
        expect(within(panel).getByText('5')).toBeInTheDocument();
        const ranking = within(panel).getByRole('region', {
            name: 'Casco urbano y veredas',
        });
        expect(
            within(ranking)
                .getAllByRole('listitem')
                .map((li) => li.textContent),
        ).toEqual(['Casco urbano4', 'Altamira1']);
        expect(
            screen.getByText(
                '2 barrios o veredas de la lista no se encontraron en el plano: Centro, La Esperanza. Revise que el nombre en Listas sea igual al del mapa.',
            ),
        ).toBeInTheDocument();
    });

    it('en el casco urbano muestra barrios, puestos, la ficha de la zona tocada y la nota del plano', async () => {
        const vista = pagina({ nivel: 'barrios' });

        expect(
            await screen.findByRole('img', {
                name: /casco urbano de San Martín/,
            }),
        ).toBeInTheDocument();
        const panel = screen.getByRole('complementary', {
            name: 'Resumen del nivel',
        });
        expect(
            within(panel).getByText('Referidos en el casco'),
        ).toBeInTheDocument();
        expect(
            within(panel).getByRole('region', {
                name: 'Puestos donde más votan (San Martín)',
            }),
        ).toBeInTheDocument();
        expect(
            screen.getByText('Barrios sin forma propia.'),
        ).toBeInTheDocument();

        const zona = vista.container.querySelector(
            '[data-zona="El Prado"]',
        ) as Element;
        fireEvent.pointerDown(zona, { pointerId: 1, clientX: 5, clientY: 5 });
        fireEvent.pointerUp(zona, { pointerId: 1, clientX: 5, clientY: 5 });

        expect(screen.getByText('Barrio El Prado')).toBeInTheDocument();
        expect(screen.getByText('2 líderes')).toBeInTheDocument();
    });

    it('sin archivos de mapa avisa y deja los rankings', () => {
        pagina({ nivel: null, niveles: [] });

        expect(
            screen.getByText('No hay mapa cargado para San Martín.'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('region', { name: 'Barrios' }),
        ).toBeInTheDocument();
        expect(screen.queryByRole('tablist')).not.toBeInTheDocument();
        expect(fetchFalso).not.toHaveBeenCalled();
    });

    it('al cambiar de coordinador limpia el líder y conserva el nivel', async () => {
        const usuario = userEvent.setup();
        pagina({ nivel: 'veredas', filtros: { coordinador: null, lider: 3 } });

        await usuario.selectOptions(screen.getByLabelText('Coordinador'), '8');

        expect(inertia.get).toHaveBeenCalledWith(
            '/mapa',
            { coordinador: 8, nivel: 'veredas' },
            expect.objectContaining({
                only: ['datos', 'filtros', 'lideres'],
                preserveState: true,
            }),
        );
        expect(
            screen.getByRole('option', {
                name: 'L-001 · Ana Pérez (inactivo)',
            }),
        ).toBeInTheDocument();
    });

    it('el coordinador no ve el filtro de coordinador', () => {
        inertia.pagina = {
            auth: { can: { administrar: false, supervisar: true } },
        };
        pagina({ coordinadores: [] });

        expect(screen.queryByLabelText('Coordinador')).not.toBeInTheDocument();
        expect(screen.getByLabelText('Líder')).toBeInTheDocument();
    });

    it('si el archivo no carga avisa y permite reintentar', async () => {
        const usuario = userEvent.setup();
        fetchFalso.mockRejectedValueOnce(new Error('sin red'));
        pagina();

        expect(
            await screen.findByText(
                'No se pudo cargar el mapa. Revise la conexión.',
            ),
        ).toBeInTheDocument();

        await usuario.click(screen.getByRole('button', { name: 'Reintentar' }));

        expect(
            await screen.findByRole('img', { name: /Mapa de Meta/ }),
        ).toBeInTheDocument();
        expect(fetchFalso).toHaveBeenCalledTimes(2);
    });
});
