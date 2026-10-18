import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vite-plus/test';
import ResultadosConsulta from '@/components/consultas/resultados-consulta';
import type { ResultadosConsulta as Datos } from '@/types/consultas';

function datos(cambios: Partial<Datos> = {}): Datos {
    return {
        n: 42,
        margen: 15.1,
        confianza: 95,
        intencion: [
            { opcion: 'Ana', n: 20, pct: 47.6 },
            { opcion: 'Beto', n: 16, pct: 38.1 },
        ],
        segunda: [],
        decision: [],
        problema: [],
        edad: [
            {
                edad: '18–29',
                n: 14,
                pct: 33.3,
                intencion: [{ opcion: 'Ana', n: 8, pct: 57.1 }],
            },
        ],
        blando: [{ opcion: 'Ana', votantes: 20, blandos: 7, pct: 35 }],
        segunda_blandos: { rivales: true, n: 12, opciones: [] },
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
                blando_pct: 40.6,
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
                blando_pct: 100,
                propio_pct: 100,
            },
        ],
        reforzar: [
            { barrio: 'Centro', detalle: 'Beto adelante por 6,3 puntos' },
        ],
        ...cambios,
    };
}

describe('Resultados (RF-CON-08)', () => {
    it('muestra el aviso de uso interno, los KPIs y la advertencia con menos de 100', () => {
        render(
            <ResultadosConsulta
                resultados={datos()}
                candidatos={['Ana', 'Beto']}
            />,
        );

        expect(screen.getByText(/USO INTERNO — NO PUBLICAR\./)).toBeVisible();
        expect(screen.getByText('± 15,1')).toBeVisible();
        expect(screen.getByText('95 %')).toBeVisible();
        expect(screen.getByText(/Con menos de 100 consultas/)).toBeVisible();
        expect(screen.getByText('20 · 47,6 %')).toBeVisible();
        expect(
            screen.getByText('Segunda opción del voto blando de los rivales'),
        ).toBeVisible();
    });

    it('por barrio dice quién va adelante solo con 30 o más, y lista dónde reforzar', () => {
        render(
            <ResultadosConsulta
                resultados={datos()}
                candidatos={['Ana', 'Beto']}
            />,
        );

        expect(screen.getByText('Va adelante: Beto · 6,3 pts')).toBeVisible();
        expect(screen.getByText('Pocas consultas')).toBeVisible();
        expect(screen.getByText(/Beto adelante por 6,3 puntos/)).toBeVisible();
    });

    it('sin candidato de la campaña pide definirlo; sin respuestas, el margen vacío', () => {
        render(
            <ResultadosConsulta
                resultados={datos({
                    n: 0,
                    margen: null,
                    reforzar: null,
                    segunda_blandos: { rivales: false, n: 0, opciones: [] },
                })}
                candidatos={['Ana', 'Beto']}
            />,
        );

        expect(
            screen.getByText(
                'Defina el candidato de la campaña en Configuración para ver dónde reforzar.',
            ),
        ).toBeVisible();
        expect(screen.getAllByText('—').length).toBeGreaterThan(0);
        expect(screen.queryByText(/Con menos de 100 consultas/)).toBeNull();
        expect(
            screen.getByText('Segunda opción del voto blando'),
        ).toBeVisible();
    });
});
