import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import ResultadosConsulta from '@/components/consultas/resultados-consulta';
import type { ResultadosConsulta as Datos } from '@/types/consultas';

const inertia = vi.hoisted(() => ({ get: vi.fn() }));

vi.mock('@inertiajs/react', () => ({ router: inertia }));

beforeEach(() => vi.clearAllMocks());

function datos(cambios: Partial<Datos> = {}): Datos {
    return {
        n: 42,
        margen: 15.1,
        confianza: 95,
        preguntas: [
            {
                id: 1,
                texto: '¿Por quién votaría?',
                principal: true,
                opciones: [
                    { opcion: 'Ana', n: 20, pct: 47.6 },
                    { opcion: 'Beto', n: 16, pct: 38.1 },
                ],
            },
            {
                id: 2,
                texto: '¿Qué tan decidido está?',
                principal: false,
                opciones: [{ opcion: 'Puede cambiar', n: 15, pct: 35.7 }],
            },
        ],
        pregunta_principal: '¿Por quién votaría?',
        opcion_campana: 'Ana',
        preguntas_cruce: [
            { id: 2, texto: '¿Qué tan decidido está?' },
            { id: 3, texto: 'Rango de edad' },
        ],
        cruce: {
            pregunta_id: 2,
            pregunta: '¿Qué tan decidido está?',
            filas: [
                {
                    opcion: 'Ana',
                    n: 20,
                    reparto: [{ opcion: 'Puede cambiar', n: 7, pct: 35 }],
                },
            ],
        },
        barrios: [
            {
                barrio_id: 1,
                barrio: 'Centro',
                n: 32,
                margen: 17.3,
                suficiente: true,
                lider: 'Beto',
                pct_lider: 43.8,
                segundo: 'Ana',
                pct_segundo: 37.5,
                ventaja: 6.3,
                propio_pct: 37.5,
            },
            {
                barrio_id: 2,
                barrio: 'Sur',
                n: 4,
                margen: 49,
                suficiente: false,
                lider: 'Ana',
                pct_lider: 100,
                segundo: 'Beto',
                pct_segundo: 0,
                ventaja: 100,
                propio_pct: 100,
            },
        ],
        reforzar: [
            { barrio: 'Centro', detalle: 'Beto adelante por 6,3 puntos' },
        ],
        ...cambios,
    };
}

const filtros = { barrio: 4, desde: null, hasta: null };

function pintar(resultados: Datos) {
    render(
        <ResultadosConsulta
            consultaId={7}
            resultados={resultados}
            filtros={filtros}
            candidatos={['Ana', 'Beto']}
        />,
    );
}

describe('Resultados (RF-CON-08)', () => {
    it('muestra el aviso de uso interno, los KPIs, la advertencia con menos de 100 y cada pregunta', () => {
        pintar(datos());

        expect(screen.getByText(/USO INTERNO — NO PUBLICAR\./)).toBeVisible();
        expect(screen.getByText('± 15,1')).toBeVisible();
        expect(screen.getByText('95 %')).toBeVisible();
        expect(screen.getByText(/Con menos de 100 consultas/)).toBeVisible();
        expect(screen.getByText('20 · 47,6 %')).toBeVisible();
        expect(screen.getByText('1. ¿Por quién votaría?')).toBeVisible();
        expect(screen.getByText('Principal')).toBeVisible();
        expect(screen.getByText('2. ¿Qué tan decidido está?')).toBeVisible();
        expect(screen.queryByText(/voto blando/i)).toBeNull();
    });

    it('el cruce reparte la otra pregunta por opción de la principal y cambiarla conserva los filtros', async () => {
        const usuario = userEvent.setup();
        pintar(datos());

        expect(screen.getByText('7 · 35,0 %')).toBeVisible();
        await usuario.selectOptions(
            screen.getByLabelText('Pregunta a cruzar'),
            '3',
        );

        expect(inertia.get).toHaveBeenCalledWith(
            '/consultas/7?pestana=resultados&barrio=4&cruce=3',
            {},
            { preserveScroll: true, preserveState: true },
        );
    });

    it('por barrio dice quién va adelante solo con 30 o más, y lista dónde reforzar', () => {
        pintar(datos());

        expect(screen.getByText('Va adelante: Beto · 6,3 pts')).toBeVisible();
        expect(screen.getByText('Pocas consultas')).toBeVisible();
        expect(screen.getByText(/Beto adelante por 6,3 puntos/)).toBeVisible();
    });

    it('sin opción de la campaña pide definirla; sin respuestas, el margen vacío', () => {
        pintar(datos({ n: 0, margen: null, reforzar: null }));

        expect(
            screen.getByText(
                'Defina la opción de la campaña en Configuración para ver dónde reforzar.',
            ),
        ).toBeVisible();
        expect(screen.getAllByText('—').length).toBeGreaterThan(0);
        expect(screen.queryByText(/Con menos de 100 consultas/)).toBeNull();
    });

    it('sin pregunta principal pide marcarla para el cruce y no dice quién va adelante', () => {
        pintar(
            datos({
                pregunta_principal: null,
                opcion_campana: null,
                cruce: null,
                reforzar: null,
            }),
        );

        expect(
            screen.getByText(
                'Marque una pregunta principal en Configuración para ver el cruce.',
            ),
        ).toBeVisible();
        expect(screen.queryByText(/Va adelante/)).toBeNull();
        expect(screen.queryByText('Pocas consultas')).toBeNull();
    });
});
