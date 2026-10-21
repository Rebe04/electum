import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import AgendaIndex from '@/pages/Agenda/Index';
import type { EventoAgenda } from '@/types/agenda';

// El detalle se ve como Dialog de escritorio (jsdom no tiene matchMedia); el ancho de la pantalla
// (PC o celular) lo decide cada prueba.
const pantalla = vi.hoisted(() => ({ ancha: true }));
vi.mock('@/hooks/use-es-escritorio', () => ({
    useEsEscritorio: () => true,
    useEsPantallaAncha: () => pantalla.ancha,
}));

const router = vi.hoisted(() => ({
    put: vi.fn(),
    post: vi.fn(),
    get: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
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
    router,
    usePage: () => ({ props: { errors: {} } }),
    useForm: <T,>(datos: T) => ({
        data: datos,
        errors: {},
        processing: false,
        setData: vi.fn(),
        transform: vi.fn(),
        post: vi.fn(),
        put: vi.fn(),
    }),
}));

const evento: EventoAgenda = {
    id: 7,
    titulo: 'Reunión JAC',
    tipo: 'reunion',
    fecha: '2026-10-22',
    hora_inicio: '18:00',
    hora_fin: '19:30',
    lugar: 'Salón comunal',
    objetivo: null,
    nota: null,
    solicitante: {
        nombre: 'Ana JAC',
        telefono: null,
        organizacion: 'JAC El Prado',
    },
    responsable: {
        id: 3,
        codigo: 'L-010',
        nombre: 'Luis Rojas',
        telefono: '3001234567',
    },
    asistentes_estimados: 40,
    asistentes_reales: null,
    estado: 'reprogramada',
    reprogramaciones: 2,
    prioridad: 'alta',
    recordatorio_minutos: 30,
    motivo_cancelacion: null,
    empezo: false,
    whatsapp: 'https://wa.me/573001234567?text=Hola',
};

const props = {
    vista: 'semana' as const,
    lunes: '2026-10-19',
    hoy: '2026-10-20',
    eventos: [evento],
    calendario: {
        mes: '2026-10',
        desde: '2026-09-28',
        hasta: '2026-11-01',
        eventos: [evento],
    },
    responsables: [],
    recordatorios: null,
};

const sinPermisos = { gestionar: false, informe: false, ajustes: false };

/** Cinco eventos el 22 de octubre (uno cancelado) y uno el 30. */
const mesLleno = {
    ...props.calendario,
    eventos: [
        ...[1, 2, 3, 4].map((n) => ({
            ...evento,
            id: n,
            titulo: `Evento ${n}`,
            hora_inicio: `0${n}:00`,
        })),
        { ...evento, id: 5, titulo: 'Cancelado', estado: 'cancelada' as const },
        { ...evento, id: 6, titulo: 'Fin de mes', fecha: '2026-10-30' },
    ],
};

beforeEach(() => {
    vi.clearAllMocks();
    pantalla.ancha = true;
});

describe('RF-AGE-02 · Agenda', () => {
    it('muestra los siete días con sus eventos, el estado y la prioridad', () => {
        render(
            <AgendaIndex
                {...props}
                puede={{ gestionar: true, informe: false, ajustes: false }}
            />,
        );

        expect(screen.getAllByRole('listitem')).toHaveLength(7);
        expect(
            screen.getByRole('heading', { name: /^Jueves, 22 de oct/ }),
        ).toBeInTheDocument();
        expect(screen.getByText('Reprogramada ×2')).toBeInTheDocument();
        expect(screen.getByText('Prioridad alta')).toBeInTheDocument();
        expect(screen.getAllByText('Sin eventos')).toHaveLength(6);
        expect(
            screen.getByRole('link', { name: 'Semana anterior' }),
        ).toHaveAttribute('href', '/agenda?semana=2026-10-12&mes=2026-10');
        expect(screen.getByRole('link', { name: 'Semana' })).toHaveAttribute(
            'aria-current',
            'page',
        );
        expect(screen.getByRole('link', { name: 'Mes' })).toHaveAttribute(
            'href',
            '/agenda?vista=mes&mes=2026-10',
        );
    });

    it('el detalle trae "Avisar por WhatsApp" y las acciones de quien gestiona', async () => {
        render(
            <AgendaIndex
                {...props}
                puede={{ gestionar: true, informe: true, ajustes: false }}
            />,
        );

        expect(
            screen.getByRole('link', { name: 'Informe' }),
        ).toBeInTheDocument();
        await userEvent.click(
            screen.getByRole('button', { name: /Reunión JAC/ }),
        );

        expect(
            screen.getByRole('link', { name: 'Avisar por WhatsApp' }),
        ).toHaveAttribute('href', evento.whatsapp);
        expect(
            screen.getByRole('button', { name: 'Reprogramar' }),
        ).toBeInTheDocument();
        // Aún no empieza: no se puede marcar realizado.
        expect(
            screen.queryByRole('button', { name: 'Marcar realizado' }),
        ).not.toBeInTheDocument();
    });

    it('sin permiso para gestionar no hay botones de cambio', async () => {
        render(
            <AgendaIndex
                {...props}
                puede={{ gestionar: false, informe: false, ajustes: false }}
            />,
        );

        expect(
            screen.queryByRole('button', { name: '+ Nuevo evento' }),
        ).not.toBeInTheDocument();
        await userEvent.click(
            screen.getByRole('button', { name: /Reunión JAC/ }),
        );
        expect(
            screen.queryByRole('button', { name: 'Reprogramar' }),
        ).not.toBeInTheDocument();
    });
});

describe('RF-AGE-02 · Vista por mes en el PC', () => {
    it('muestra hasta 3 eventos por día y "+n más" lleva a la semana', async () => {
        render(
            <AgendaIndex
                {...props}
                vista="mes"
                calendario={mesLleno}
                puede={sinPermisos}
            />,
        );

        expect(
            screen.getByRole('heading', { name: 'Octubre de 2026' }),
        ).toBeInTheDocument();
        expect(screen.getAllByRole('row')).toHaveLength(6);
        expect(screen.getByText('Evento 3')).toBeInTheDocument();
        expect(screen.queryByText('Evento 4')).not.toBeInTheDocument();
        expect(screen.getByRole('link', { name: '+2 más' })).toHaveAttribute(
            'href',
            '/agenda?semana=2026-10-22',
        );
        expect(
            screen.getByRole('link', {
                name: 'Ver la semana del 30 de octubre de 2026',
            }),
        ).toHaveAttribute('href', '/agenda?semana=2026-10-30');
        expect(
            screen.getByRole('link', { name: 'Mes siguiente' }),
        ).toHaveAttribute('href', '/agenda?vista=mes&mes=2026-11');

        await userEvent.click(
            screen.getByRole('button', { name: /Fin de mes/ }),
        );
        expect(
            screen.getByRole('link', { name: 'Avisar por WhatsApp' }),
        ).toBeInTheDocument();
    });
});

describe('RF-AGE-02 · Mes desplegable en el celular', () => {
    it('despliega el mes con un punto por evento (máximo 3, sin cancelados) y abre la semana del día', async () => {
        pantalla.ancha = false;
        const { container } = render(
            <AgendaIndex
                {...props}
                calendario={mesLleno}
                puede={sinPermisos}
            />,
        );
        const boton = screen.getByRole('button', { name: 'Octubre de 2026' });

        expect(boton).toHaveAttribute('aria-expanded', 'false');
        expect(
            screen.queryByRole('link', { name: 'Mes' }),
        ).not.toBeInTheDocument();
        await userEvent.click(boton);
        expect(boton).toHaveAttribute('aria-expanded', 'true');

        const dia22 = screen.getByRole('button', {
            name: '22 de octubre de 2026: 4 eventos',
        });
        const dia30 = screen.getByRole('button', {
            name: '30 de octubre de 2026: 1 evento',
        });
        expect(dia22.querySelectorAll('.bg-primario.size-1\\.5')).toHaveLength(
            3,
        );
        expect(dia30.querySelectorAll('.bg-primario.size-1\\.5')).toHaveLength(
            1,
        );
        expect(
            screen.getByRole('button', {
                name: '20 de octubre de 2026: sin eventos',
            }),
        ).toHaveAttribute('aria-current', 'date');
        expect(
            container.querySelectorAll('#agenda-mini-mes button'),
        ).toHaveLength(35);

        await userEvent.click(
            screen.getByRole('button', { name: 'Mes siguiente' }),
        );
        expect(router.get).toHaveBeenCalledWith(
            '/agenda?semana=2026-10-19&mes=2026-11',
            {},
            expect.objectContaining({
                only: ['calendario'],
                preserveState: true,
            }),
        );

        await userEvent.click(dia30);
        expect(router.get).toHaveBeenLastCalledWith(
            '/agenda?semana=2026-10-30',
            {},
            expect.anything(),
        );
        expect(boton).toHaveAttribute('aria-expanded', 'false');
    });

    it('abre desplegado si se pidió la vista por mes', () => {
        pantalla.ancha = false;
        render(<AgendaIndex {...props} vista="mes" puede={sinPermisos} />);

        expect(
            screen.getByRole('button', { name: 'Octubre de 2026' }),
        ).toHaveAttribute('aria-expanded', 'true');
        // En el celular la semana sigue debajo.
        expect(
            screen.getByRole('link', { name: 'Semana anterior' }),
        ).toBeInTheDocument();
    });
});
