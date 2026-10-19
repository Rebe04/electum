import 'fake-indexeddb/auto';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { consultasPendientesDe, reiniciarCola } from '@/lib/cola-offline';
import type { EnvioRespuesta, ResultadoRespuesta } from '@/lib/encuesta';
import MisBarriosIndex from '@/pages/MisBarrios/Index';
import type { MisBarrios } from '@/types/consultas';

const simulado = vi.hoisted(() => ({
    enviar: vi.fn<(envio: EnvioRespuesta) => Promise<ResultadoRespuesta>>(),
    avisos: vi.fn(),
    visitar: vi.fn(),
    leer: vi.fn(() => Promise.reject(new Error('sin red'))),
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { visit: simulado.visitar },
    usePage: () => ({ props: { auth: { user: { id: 7 } } } }),
}));

vi.mock('@inertiajs/core', async (original) => ({
    ...(await original<typeof import('@inertiajs/core')>()),
    http: { getClient: () => ({ request: simulado.leer }) },
}));

vi.mock('@/lib/avisos', () => ({ mostrarAviso: simulado.avisos }));

vi.mock('@/lib/encuesta', async (original) => ({
    ...(await original<typeof import('@/lib/encuesta')>()),
    enviarRespuesta: simulado.enviar,
}));

const PREGUNTAS: MisBarrios['consultas'][number]['preguntas'] = [
    {
        campo: 'intencion',
        titulo: 'Si las elecciones fueran hoy, ¿por quién votaría?',
        opciones: ['Ana', 'Beto', 'No sabe / No responde'],
    },
    {
        campo: 'segunda',
        titulo: '¿Y su segunda opción?',
        opciones: ['Ana', 'Beto', 'Ninguna'],
    },
    {
        campo: 'decision',
        titulo: '¿Qué tan decidido está?',
        opciones: ['Totalmente decidido', 'Puede cambiar', 'No ha decidido'],
    },
    {
        campo: 'problema',
        titulo: '¿Cuál es el problema más importante del municipio?',
        opciones: ['Empleo', 'Vías'],
    },
    {
        campo: 'edad',
        titulo: 'Rango de edad',
        opciones: ['18–29', '30–44', '45–59', '60 o más'],
    },
];

function datos(barrios = 1): MisBarrios {
    return {
        consultas: [
            {
                id: 3,
                nombre: 'Sondeo octubre',
                preguntas: PREGUNTAS,
                barrios: [
                    { id: 10, nombre: 'Centro', meta: 30, hechas: 4 },
                    { id: 20, nombre: 'Alto', meta: 10, hechas: 0 },
                ].slice(0, barrios),
            },
        ],
    };
}

async function responderTodo(usuario: ReturnType<typeof userEvent.setup>) {
    for (const opcion of ['Ana', 'Ninguna', 'Puede cambiar', 'Vías', '30–44']) {
        await usuario.click(screen.getByRole('radio', { name: opcion }));
    }
}

beforeEach(async () => {
    simulado.enviar.mockReset();
    simulado.avisos.mockReset();
    simulado.visitar.mockReset();
    await reiniciarCola();
    await new Promise((listo) => {
        indexedDB.deleteDatabase('referenciados').onsuccess = listo;
    });
});

describe('Mis barrios (RF-CON-11)', () => {
    it('muestra su avance por barrio y la nota de que solo ve el suyo', async () => {
        render(<MisBarriosIndex datos={datos(2)} />);

        expect(
            screen.getByRole('heading', { name: 'Consulta: Sondeo octubre' }),
        ).toBeVisible();
        expect(screen.getByText('Mi avance: 4 de 30')).toBeVisible();
        expect(screen.getByText('Mi avance: 0 de 10')).toBeVisible();
        expect(
            screen.getByText(/Usted solo ve su propio avance/),
        ).toBeVisible();
        await waitFor(() => expect(simulado.leer).not.toHaveBeenCalled());
    });

    it('sin consultas abiertas lo dice', () => {
        render(<MisBarriosIndex datos={{ consultas: [] }} />);

        expect(
            screen.getByText(
                'No tiene consultas abiertas asignadas. Comuníquese con el administrador.',
            ),
        ).toBeVisible();
    });

    it('recorre el aviso, el barrio, las 5 preguntas y la revisión, y guarda con señal', async () => {
        const usuario = userEvent.setup();
        simulado.enviar.mockResolvedValue({
            tipo: 'ok',
            respuesta: { hechas: 5 },
        });
        render(<MisBarriosIndex datos={datos(2)} />);

        await usuario.click(
            screen.getByRole('button', { name: '+ Nueva consulta' }),
        );
        expect(
            screen.getByText(/no le pedimos nombre, cédula ni teléfono/),
        ).toBeVisible();
        await usuario.click(screen.getByRole('button', { name: 'Continuar' }));

        const iniciar = screen.getByRole('button', {
            name: 'Iniciar consulta',
        });
        expect(iniciar).toBeDisabled();
        await usuario.click(screen.getByRole('radio', { name: 'Centro' }));
        await usuario.click(iniciar);

        expect(screen.getByText('Pregunta 1 de 5')).toBeVisible();
        expect(
            screen.getByRole('button', { name: 'Cancelar consulta' }),
        ).toBeVisible();
        expect(
            screen.getByRole('button', { name: '‹ Cambiar barrio' }),
        ).toBeVisible();
        await usuario.click(screen.getByRole('radio', { name: 'Beto' }));
        await usuario.click(
            screen.getByRole('button', { name: '‹ Pregunta anterior' }),
        );
        expect(screen.getByRole('radio', { name: 'Beto' })).toHaveAttribute(
            'aria-checked',
            'true',
        );
        await responderTodo(usuario);

        expect(
            screen.getByRole('heading', { name: 'Revise y guarde' }),
        ).toBeVisible();
        await usuario.click(
            screen.getByRole('button', { name: 'Guardar consulta' }),
        );

        expect(simulado.enviar).toHaveBeenCalledWith(
            expect.objectContaining({
                consulta_id: 3,
                barrio_id: 10,
                respuestas: {
                    intencion: 'Ana',
                    segunda: 'Ninguna',
                    decision: 'Puede cambiar',
                    problema: 'Vías',
                    edad: '30–44',
                },
            }),
        );
        const envio = simulado.enviar.mock.calls[0]?.[0];
        expect(envio?.cliente_id).toMatch(/^[a-z0-9-]{36}$/);
        expect(Object.keys(envio ?? {})).toEqual([
            'cliente_id',
            'consulta_id',
            'barrio_id',
            'respuestas',
            'capturada_en',
        ]);
        expect(simulado.avisos).toHaveBeenCalledWith({
            tipo: 'exito',
            mensaje: '✓ Consulta guardada · Centro',
        });
        expect(
            screen.getByRole('heading', { name: 'Mis barrios' }),
        ).toBeVisible();
    });

    it('con un solo barrio lo deja elegido', async () => {
        const usuario = userEvent.setup();
        render(<MisBarriosIndex datos={datos(1)} />);

        await usuario.click(
            screen.getByRole('button', { name: '+ Nueva consulta' }),
        );
        await usuario.click(screen.getByRole('button', { name: 'Continuar' }));

        expect(screen.getByRole('radio', { name: 'Centro' })).toHaveAttribute(
            'aria-checked',
            'true',
        );
        expect(
            screen.getByRole('button', { name: 'Iniciar consulta' }),
        ).toBeEnabled();
    });

    it('sin señal la guarda en el celular, la cuenta en el avance y la envía al reintentar', async () => {
        const usuario = userEvent.setup();
        simulado.enviar.mockResolvedValueOnce({ tipo: 'sin_red' });
        render(<MisBarriosIndex datos={datos(1)} />);

        await usuario.click(
            screen.getByRole('button', { name: '+ Nueva consulta' }),
        );
        await usuario.click(screen.getByRole('button', { name: 'Continuar' }));
        await usuario.click(
            screen.getByRole('button', { name: 'Iniciar consulta' }),
        );
        await responderTodo(usuario);
        await usuario.click(
            screen.getByRole('button', { name: 'Guardar consulta' }),
        );

        expect(simulado.avisos).toHaveBeenCalledWith({
            tipo: 'aviso',
            mensaje:
                'Sin señal: la consulta quedó guardada en este celular y se enviará sola.',
        });
        await waitFor(() =>
            expect(
                screen.getByText('Mi avance: 5 de 30 (1 sin enviar)'),
            ).toBeVisible(),
        );
        const cola = screen.getByText(
            /1 consulta\(s\) guardada\(s\) en este celular esperando señal/,
        );
        const [guardada] = await consultasPendientesDe(7);
        expect(guardada?.respuestas).toEqual({
            intencion: 'Ana',
            segunda: 'Ninguna',
            decision: 'Puede cambiar',
            problema: 'Vías',
            edad: '30–44',
        });

        simulado.enviar.mockResolvedValueOnce({
            tipo: 'ok',
            respuesta: { hechas: 5 },
        });
        await usuario.click(
            within(cola.parentElement as HTMLElement).getByRole('button', {
                name: 'Reintentar ahora',
            }),
        );

        await waitFor(() =>
            expect(simulado.avisos).toHaveBeenCalledWith({
                tipo: 'exito',
                mensaje: '✓ 1 consulta(s) guardada(s) enviada(s)',
            }),
        );
        expect(simulado.enviar.mock.calls[1]?.[0].cliente_id).toBe(
            guardada?.cliente_id,
        );
        expect(await consultasPendientesDe(7)).toEqual([]);
    });

    it('si la sesión terminó la guarda en la cola y lleva a ingresar (D-2)', async () => {
        const usuario = userEvent.setup();
        simulado.enviar.mockResolvedValueOnce({ tipo: 'sesion' });
        render(<MisBarriosIndex datos={datos(1)} />);

        await usuario.click(
            screen.getByRole('button', { name: '+ Nueva consulta' }),
        );
        await usuario.click(screen.getByRole('button', { name: 'Continuar' }));
        await usuario.click(
            screen.getByRole('button', { name: 'Iniciar consulta' }),
        );
        await responderTodo(usuario);
        await usuario.click(
            screen.getByRole('button', { name: 'Guardar consulta' }),
        );

        await waitFor(async () =>
            expect(await consultasPendientesDe(7)).toHaveLength(1),
        );
        expect(simulado.visitar).toHaveBeenCalledWith('/login');
    });

    it('una guardada que el servidor rechaza se descarta y se avisa', async () => {
        const usuario = userEvent.setup();
        simulado.enviar.mockResolvedValueOnce({ tipo: 'sin_red' });
        render(<MisBarriosIndex datos={datos(1)} />);
        await usuario.click(
            screen.getByRole('button', { name: '+ Nueva consulta' }),
        );
        await usuario.click(screen.getByRole('button', { name: 'Continuar' }));
        await usuario.click(
            screen.getByRole('button', { name: 'Iniciar consulta' }),
        );
        await responderTodo(usuario);
        await usuario.click(
            screen.getByRole('button', { name: 'Guardar consulta' }),
        );
        await waitFor(() =>
            expect(
                screen.getByRole('button', { name: 'Reintentar ahora' }),
            ).toBeVisible(),
        );

        simulado.enviar.mockResolvedValueOnce({
            tipo: 'rechazado',
            mensaje: 'Esta consulta ya fue cerrada por el administrador.',
        });
        await usuario.click(
            screen.getByRole('button', { name: 'Reintentar ahora' }),
        );

        await waitFor(() =>
            expect(simulado.avisos).toHaveBeenCalledWith({
                tipo: 'error',
                mensaje:
                    'Una consulta guardada no se pudo enviar: Esta consulta ya fue cerrada por el administrador.',
            }),
        );
        expect(await consultasPendientesDe(7)).toEqual([]);
    });
});
