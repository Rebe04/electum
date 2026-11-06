import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import TrabajoCampo from '@/components/consultas/trabajo-campo';
import type { CampoConsulta } from '@/types/consultas';

const router = vi.hoisted(() => ({ post: vi.fn(), delete: vi.fn() }));

vi.mock('@inertiajs/react', () => ({ router }));

const campo: CampoConsulta = {
    kpis: {
        recibidas: 42,
        meta: 100,
        avance: 42,
        encuestadores_con_alertas: 1,
        anuladas: 10,
        por_revisar: 1,
    },
    barrios: [
        { barrio_id: 1, nombre: 'Centro', meta: 50, hechas: 32, pct: 64 },
        { barrio_id: 2, nombre: 'Sur', meta: 30, hechas: 4, pct: 13.3 },
    ],
    encuestadores: [
        {
            id: 5,
            encuestador: 'E-001 · Elena Ruiz',
            barrios: 'Centro, Norte',
            hoy: 6,
            total: 36,
            meta: 60,
            alertas: ['6 o más consultas en 10 minutos'],
        },
        {
            id: 6,
            encuestador: 'E-002 · Mario Díaz',
            barrios: 'Sur',
            hoy: 0,
            total: 4,
            meta: 30,
            alertas: [],
        },
    ],
    alertas: [
        {
            encuestador_id: 5,
            encuestador: 'E-001 · Elena Ruiz',
            total: 2,
            respuestas: [
                {
                    id: 11,
                    hora: '10-20 09:00',
                    barrio: 'Norte',
                    motivos: ['6 o más consultas en 10 minutos'],
                },
                {
                    id: 12,
                    hora: '10-20 09:01',
                    barrio: 'Norte',
                    motivos: ['6 o más consultas en 10 minutos'],
                },
            ],
        },
    ],
    anuladas: [
        {
            id: 20,
            hora: '10-20 12:00',
            barrio: 'Sur',
            encuestador: 'E-002 · Mario Díaz',
            motivo: 'Inventadas',
        },
    ],
    por_revisar: [
        {
            id: 30,
            hora: '10-20 13:00',
            barrio: 'Sur',
            encuestador: 'E-002 · Mario Díaz',
            motivo: 'Esta consulta ya fue cerrada por el administrador.',
        },
    ],
};

beforeEach(() => {
    vi.clearAllMocks();
    window.matchMedia = vi.fn().mockImplementation((q: string) => ({
        matches: true,
        media: q,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
    }));
});

describe('Trabajo de campo (RF-CON-06, RF-CON-07)', () => {
    it('muestra los KPIs, el avance por barrio con un decimal y el estado de cada encuestador', () => {
        render(<TrabajoCampo consultaId={3} campo={campo} />);

        expect(screen.getByText('42 %')).toBeVisible();
        expect(
            screen.getByText('10 respuesta(s) anulada(s) no cuentan.'),
        ).toBeVisible();
        expect(screen.getByText('32 de 50 · 64,0 %')).toBeVisible();
        expect(screen.getByText('4 de 30 · 13,3 %')).toBeVisible();
        expect(
            screen.getByText('⚠ 6 o más consultas en 10 minutos'),
        ).toBeVisible();
        expect(screen.getByText('Normal')).toBeVisible();
    });

    it('anula las marcadas de un encuestador con el motivo', async () => {
        const usuario = userEvent.setup();
        render(<TrabajoCampo consultaId={3} campo={campo} />);

        await usuario.click(
            screen.getByRole('button', { name: 'Anular las marcadas' }),
        );
        const dialogo = screen.getByRole('dialog');
        expect(
            within(dialogo).getByRole('button', { name: 'Anular' }),
        ).toBeDisabled();
        await usuario.type(
            within(dialogo).getByLabelText('Motivo'),
            'Inventadas',
        );
        await usuario.click(
            within(dialogo).getByRole('button', { name: 'Anular' }),
        );

        expect(router.post).toHaveBeenCalledWith(
            '/consultas/3/anulaciones',
            { respuestas: [11, 12], motivo: 'Inventadas' },
            expect.anything(),
        );
    });

    it('restaura una anulada', async () => {
        const usuario = userEvent.setup();
        render(<TrabajoCampo consultaId={3} campo={campo} />);

        await usuario.click(screen.getByRole('button', { name: 'Restaurar' }));

        expect(router.delete).toHaveBeenCalledWith(
            '/consultas/3/anulaciones/20',
            expect.anything(),
        );
    });

    it('lista las respuestas por revisar con su motivo, sin las respuestas, y permite aceptarlas o descartarlas (RF-CON-13)', async () => {
        const usuario = userEvent.setup();
        render(<TrabajoCampo consultaId={3} campo={campo} />);

        expect(
            screen.getByRole('heading', { name: 'Respuestas por revisar (1)' }),
        ).toBeVisible();
        expect(
            screen.getByText(
                'Esta consulta ya fue cerrada por el administrador.',
            ),
        ).toBeVisible();

        await usuario.click(screen.getByRole('button', { name: 'Aceptar' }));
        expect(router.post).toHaveBeenCalledWith(
            '/consultas/3/revisiones/30/aceptar',
            {},
            expect.anything(),
        );

        await usuario.click(screen.getByRole('button', { name: 'Descartar' }));
        const dialogo = screen.getByRole('dialog');
        const confirmar = within(dialogo).getByRole('button', {
            name: 'Descartar',
        });
        expect(confirmar).toBeDisabled();
        await usuario.type(screen.getByLabelText('Motivo'), 'Era una prueba');
        await usuario.click(confirmar);
        expect(router.delete).toHaveBeenCalledWith(
            '/consultas/3/revisiones/30',
            expect.objectContaining({ data: { motivo: 'Era una prueba' } }),
        );
    });

    it('sin datos: avance "—", sin alertas y la guía para asignar barrios', () => {
        render(
            <TrabajoCampo
                consultaId={3}
                campo={{
                    kpis: {
                        recibidas: 0,
                        meta: 0,
                        avance: null,
                        encuestadores_con_alertas: 0,
                        anuladas: 0,
                        por_revisar: 0,
                    },
                    barrios: [],
                    encuestadores: [],
                    alertas: [],
                    anuladas: [],
                    por_revisar: [],
                }}
            />,
        );

        expect(screen.getByText('—')).toBeVisible();
        expect(screen.getByText('Sin alertas. ✓')).toBeVisible();
        expect(
            screen.getByText('Asigne barrios en "Barrios y metas".'),
        ).toBeVisible();
    });
});
