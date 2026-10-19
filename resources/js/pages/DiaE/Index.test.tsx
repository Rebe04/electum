import type { ReactNode } from 'react';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import DiaEIndex from '@/pages/DiaE/Index';
import type {
    DetalleReporte,
    ReporteTablero,
    TableroDiaE,
} from '@/types/dia-e';

const inertia = vi.hoisted(() => ({
    router: { reload: vi.fn(), get: vi.fn() },
    poll: vi.fn(),
}));

// El detalle se ve como Dialog de escritorio (jsdom no tiene matchMedia).
vi.mock('@/hooks/use-es-escritorio', () => ({ useEsEscritorio: () => true }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
    router: inertia.router,
    usePoll: inertia.poll,
}));

function reporte(cambios: Partial<ReporteTablero>): ReporteTablero {
    return {
        id: 1,
        puesto_id: 1,
        puesto: 'Colegio Central',
        municipio: 'San Martín (Meta)',
        mesa: 1,
        sufragantes: null,
        votos_urna: 90,
        blanco: 5,
        nulos: 1,
        no_marcados: 2,
        observaciones: null,
        hora: '2026-10-25T09:00:00-05:00',
        testigo: 'Testigo Dos',
        telefono: '3000000002',
        votos: [],
        total_candidatos: 82,
        alertas: [],
        principal: true,
        ...cambios,
    };
}

const distinto = 'Otro testigo reportó cifras distintas para esta misma mesa.';

/** Escenario E de doc 08, visto por el administrador. */
function tablero(cambios: Partial<TableroDiaE> = {}): TableroDiaE {
    return {
        mesas_total: 4,
        mesas_reportadas: 3,
        porcentaje_mesas: 75,
        votos_urna: 215,
        blanco: 10,
        nulos: 4,
        no_marcados: 4,
        candidatos: 2,
        alertas: 2,
        total_reportes: 4,
        consolidado: [
            {
                candidato_id: 1,
                posicion: 0,
                nombre: 'Lista A',
                votos: 122,
                porcentaje: 58.9,
            },
            {
                candidato_id: 2,
                posicion: 1,
                nombre: 'Lista B',
                votos: 75,
                porcentaje: 36.2,
            },
        ],
        avance: [
            {
                puesto_id: 1,
                municipio: 'San Martín (Meta)',
                puesto: 'Colegio Central',
                mesas: 4,
                reportadas: 3,
                pendientes: [4],
            },
            {
                puesto_id: 2,
                municipio: 'San Martín (Meta)',
                puesto: 'Escuela Norte',
                mesas: null,
                reportadas: 0,
                pendientes: null,
            },
        ],
        reportes: [
            reporte({
                id: 4,
                mesa: 3,
                testigo: 'Testigo Tres',
                votos_urna: 60,
                hora: '2026-10-25T10:00:00-05:00',
            }),
            reporte({ id: 2, alertas: [distinto] }),
            reporte({
                id: 1,
                testigo: 'Testigo Uno',
                alertas: [distinto],
                principal: false,
                hora: '2026-10-25T08:00:00-05:00',
            }),
        ],
        ...cambios,
    };
}

const detalle: DetalleReporte = {
    id: 1,
    puesto: 'Colegio Central',
    municipio: 'San Martín (Meta)',
    mesa: 1,
    testigo: 'Testigo Uno',
    telefono: '3000000001',
    hora: '2026-10-25T08:00:00-05:00',
    alertas: [distinto],
    sufragantes: null,
    votos_urna: 90,
    votos: [
        { nombre: 'Lista A', votos: 50 },
        { nombre: 'Lista B', votos: 30 },
    ],
    blanco: 5,
    nulos: 3,
    no_marcados: 2,
    observaciones: 'Sin novedad',
    foto: '/dia-e/reportes/1/foto',
};

beforeEach(() => {
    inertia.router.reload.mockReset();
    inertia.poll.mockReset();
});

describe('Tablero Día E (RF-DIA-07)', () => {
    it('se refresca solo cada 30 s, recargando solo el tablero', () => {
        render(<DiaEIndex admin tablero={tablero()} reporte={null} />);

        expect(inertia.poll).toHaveBeenCalledWith(30000, { only: ['tablero'] });
    });

    it('muestra las cifras, el consolidado, el avance y los reportes', () => {
        render(<DiaEIndex admin tablero={tablero()} reporte={null} />);

        expect(screen.getByText('3 / 4')).toBeInTheDocument();
        expect(screen.getByText('Mesas reportadas (75 %)')).toBeInTheDocument();
        expect(screen.getByText('215')).toBeInTheDocument();
        expect(screen.getByText('122 · 58,9 %')).toBeInTheDocument();
        expect(screen.getByText('75 · 36,2 %')).toBeInTheDocument();
        expect(
            screen.getByText('Nulos: 4 · No marcados: 4'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('Defina las mesas del puesto'),
        ).toBeInTheDocument();
        expect(screen.getByText('Reportes recibidos (4)')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Excel/ })).toHaveAttribute(
            'href',
            '/dia-e/exportar',
        );
    });

    it('marca cada reporte: Cuadra, Revisar con sus alertas y Reemplazado', () => {
        render(<DiaEIndex admin tablero={tablero()} reporte={null} />);
        const [r4, r2, r1] = screen
            .getAllByRole('listitem')
            .filter((li) => li.textContent?.includes('Ver E-14'));

        expect(within(r4).getByText('Cuadra')).toBeInTheDocument();
        expect(within(r2).getByText('Revisar')).toBeInTheDocument();
        expect(within(r2).getByText(distinto)).toBeInTheDocument();
        expect(within(r1).getByText('Reemplazado')).toBeInTheDocument();
        expect(within(r2).queryByText('Reemplazado')).not.toBeInTheDocument();
    });

    it('sin mesas definidas no muestra el porcentaje ni el total', () => {
        render(
            <DiaEIndex
                admin
                tablero={tablero({
                    mesas_total: 0,
                    porcentaje_mesas: null,
                    mesas_reportadas: 0,
                    reportes: [],
                    consolidado: [],
                })}
                reporte={null}
            />,
        );

        expect(screen.getByText('Mesas reportadas')).toBeInTheDocument();
        expect(screen.getByText('Aún no hay reportes.')).toBeInTheDocument();
        expect(
            screen.getByText('Todavía no han llegado reportes.'),
        ).toBeInTheDocument();
    });

    it('sin candidatos lo dice según quién mire', () => {
        const { rerender } = render(
            <DiaEIndex
                admin
                tablero={tablero({ candidatos: 0 })}
                reporte={null}
            />,
        );
        expect(document.body).toHaveTextContent(
            'Cargue los candidatos del E-14 en Listas para que los testigos puedan reportar.',
        );
        expect(screen.getByRole('link', { name: 'Listas' })).toHaveAttribute(
            'href',
            '/listas',
        );

        rerender(
            <DiaEIndex
                admin={false}
                tablero={tablero({ candidatos: 0 })}
                reporte={null}
            />,
        );
        expect(
            screen.getByText(
                'El administrador aún no ha cargado los candidatos del E-14.',
            ),
        ).toBeInTheDocument();
    });
});

describe('Ver E-14 (RF-DIA-08)', () => {
    it('pide el detalle por recarga parcial', async () => {
        render(<DiaEIndex admin tablero={tablero()} reporte={null} />);

        await userEvent
            .setup()
            .click(screen.getAllByRole('button', { name: 'Ver E-14' })[2]);

        expect(inertia.router.reload).toHaveBeenCalledWith({
            only: ['reporte'],
            data: { reporte: 1 },
        });
    });

    it('muestra la foto, los votos por candidato y las alertas', () => {
        render(<DiaEIndex admin tablero={tablero()} reporte={detalle} />);
        const modal = screen.getByRole('dialog');

        expect(
            within(modal).getByText('Colegio Central · Mesa 1'),
        ).toBeInTheDocument();
        expect(
            within(modal).getByText('Testigo: Testigo Uno · Tel. 3000000001'),
        ).toBeInTheDocument();
        expect(
            within(modal).getByRole('img', {
                name: 'Foto del E-14 de la mesa 1',
            }),
        ).toHaveAttribute('src', '/dia-e/reportes/1/foto');
        expect(
            within(modal).getByRole('row', { name: /Sufragantes \(E-11\)/ }),
        ).toHaveTextContent('—');
        expect(
            within(modal).getByRole('row', { name: /Lista A/ }),
        ).toHaveTextContent('50');
        expect(within(modal).getByText(distinto)).toBeInTheDocument();
        expect(within(modal).getByText('Sin novedad')).toBeInTheDocument();
    });
});
