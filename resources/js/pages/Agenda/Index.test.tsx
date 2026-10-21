import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vite-plus/test';
import AgendaIndex from '@/pages/Agenda/Index';
import type { EventoAgenda } from '@/types/agenda';

// El detalle se ve como Dialog de escritorio (jsdom no tiene matchMedia).
vi.mock('@/hooks/use-es-escritorio', () => ({ useEsEscritorio: () => true }));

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
    router: { put: vi.fn(), post: vi.fn() },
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
    lunes: '2026-10-19',
    hoy: '2026-10-20',
    eventos: [evento],
    responsables: [],
    recordatorios: null,
};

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
        ).toHaveAttribute('href', '/agenda?semana=2026-10-12');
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
