import 'fake-indexeddb/auto';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    consultasPendientesDe,
    esperarSincronizacion,
    guardarConsultaPendiente,
    guardarUltimaInfo,
    reiniciarCola,
    ultimaInfo,
} from '@/lib/cola-offline';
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
        id: 1,
        texto: 'Si las elecciones fueran hoy, ¿por quién votaría?',
        opciones: [
            { id: 11, texto: 'Ana' },
            { id: 12, texto: 'Beto' },
            { id: 13, texto: 'No sabe / No responde' },
        ],
    },
    {
        id: 2,
        texto: '¿Le gusta el parque?',
        opciones: [
            { id: 21, texto: 'Sí' },
            { id: 22, texto: 'No' },
        ],
    },
    {
        id: 3,
        texto: 'Rango de edad',
        opciones: [
            { id: 31, texto: '18–29' },
            { id: 32, texto: '30–44' },
        ],
    },
];

/** Lo que toca `responderTodo`: Ana, No, 30–44. */
const RESPUESTAS = { '1': '11', '2': '22', '3': '32' };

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

async function abrirFlujo(usuario: ReturnType<typeof userEvent.setup>) {
    await usuario.click(
        await screen.findByRole('button', { name: '+ Nueva consulta' }),
    );
    await usuario.click(
        await screen.findByRole('button', { name: 'Continuar' }),
    );
    await usuario.click(
        screen.getByRole('button', { name: 'Iniciar consulta' }),
    );
}

async function responderTodo(usuario: ReturnType<typeof userEvent.setup>) {
    for (const opcion of ['Ana', 'No', '30–44']) {
        await usuario.click(screen.getByRole('radio', { name: opcion }));
    }
}

beforeEach(async () => {
    simulado.enviar.mockReset();
    // Lo que quede de otra prueba no debe romper: sin señal, se conserva.
    simulado.enviar.mockResolvedValue({ tipo: 'sin_red' });
    simulado.avisos.mockReset();
    simulado.visitar.mockReset();
    vi.unstubAllGlobals();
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

    it('recorre el aviso, el barrio, sus preguntas y la revisión, y guarda con señal', async () => {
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
            await screen.findByText(/no le pedimos nombre, cédula ni teléfono/),
        ).toBeVisible();
        await usuario.click(screen.getByRole('button', { name: 'Continuar' }));

        const iniciar = screen.getByRole('button', {
            name: 'Iniciar consulta',
        });
        expect(iniciar).toBeDisabled();
        await usuario.click(screen.getByRole('radio', { name: 'Centro' }));
        await usuario.click(iniciar);

        expect(screen.getByText('Pregunta 1 de 3')).toBeVisible();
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
        expect(screen.getByText('30–44')).toBeVisible();
        await usuario.click(
            screen.getByRole('button', { name: 'Guardar consulta' }),
        );

        await waitFor(() =>
            expect(simulado.enviar).toHaveBeenCalledWith(
                expect.objectContaining({
                    consulta_id: 3,
                    barrio_id: 10,
                    respuestas: RESPUESTAS,
                }),
            ),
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
        expect(simulado.avisos).toHaveBeenCalledTimes(1);
        expect(
            screen.getByRole('heading', { name: 'Mis barrios' }),
        ).toBeVisible();
        await waitFor(async () =>
            expect(await consultasPendientesDe(7)).toEqual([]),
        );
    });

    it('con un solo barrio lo deja elegido', async () => {
        const usuario = userEvent.setup();
        render(<MisBarriosIndex datos={datos(1)} />);

        await usuario.click(
            screen.getByRole('button', { name: '+ Nueva consulta' }),
        );
        await usuario.click(
            await screen.findByRole('button', { name: 'Continuar' }),
        );

        expect(screen.getByRole('radio', { name: 'Centro' })).toHaveAttribute(
            'aria-checked',
            'true',
        );
        expect(
            screen.getByRole('button', { name: 'Iniciar consulta' }),
        ).toBeEnabled();
    });
});

describe('Mis barrios: no se pierde lo respondido (RF-CON-12)', () => {
    it('queda en el celular antes de enviarse: si la app se cierra durante el envío, sigue ahí', async () => {
        const usuario = userEvent.setup();
        // Señal débil: el envío no responde mientras se cierra la app.
        let liberar: (resultado: ResultadoRespuesta) => void = () => undefined;
        simulado.enviar.mockReturnValue(
            new Promise((listo) => {
                liberar = listo;
            }),
        );
        render(<MisBarriosIndex datos={datos(1)} />);

        await abrirFlujo(usuario);
        await responderTodo(usuario);
        await usuario.click(
            screen.getByRole('button', { name: 'Guardar consulta' }),
        );

        await waitFor(() => expect(simulado.enviar).toHaveBeenCalled());
        expect(simulado.avisos).toHaveBeenCalledWith({
            tipo: 'exito',
            mensaje: '✓ Consulta guardada · Centro',
        });
        // Como cerrar y abrir la app: lo que estaba en memoria se olvida.
        await reiniciarCola();
        const [guardada] = await consultasPendientesDe(7);
        expect(guardada?.respuestas).toEqual(RESPUESTAS);

        liberar({ tipo: 'sin_red' });
        await esperarSincronizacion('consultas');
    });

    it('sin señal la guarda en el celular, la cuenta en el avance y la envía al reintentar', async () => {
        const usuario = userEvent.setup();
        simulado.enviar.mockResolvedValueOnce({ tipo: 'sin_red' });
        render(<MisBarriosIndex datos={datos(1)} />);

        await abrirFlujo(usuario);
        await responderTodo(usuario);
        await usuario.click(
            screen.getByRole('button', { name: 'Guardar consulta' }),
        );

        await waitFor(() =>
            expect(simulado.avisos).toHaveBeenCalledWith({
                tipo: 'aviso',
                mensaje:
                    'Sin señal: la consulta quedó guardada en este celular y se enviará sola.',
            }),
        );
        await waitFor(() =>
            expect(
                screen.getByText('Mi avance: 5 de 30 (1 sin enviar)'),
            ).toBeVisible(),
        );
        const cola = screen.getByText(
            /1 consulta\(s\) guardada\(s\) en este celular esperando señal/,
        );
        const [guardada] = await consultasPendientesDe(7);
        expect(guardada?.respuestas).toEqual(RESPUESTAS);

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

    it('si la sesión terminó sigue en la cola y lleva a ingresar (D-2)', async () => {
        const usuario = userEvent.setup();
        simulado.enviar.mockResolvedValueOnce({ tipo: 'sesion' });
        render(<MisBarriosIndex datos={datos(1)} />);

        await abrirFlujo(usuario);
        await responderTodo(usuario);
        await usuario.click(
            screen.getByRole('button', { name: 'Guardar consulta' }),
        );

        await waitFor(() =>
            expect(simulado.visitar).toHaveBeenCalledWith('/login'),
        );
        expect(await consultasPendientesDe(7)).toHaveLength(1);
    });

    it('si el servidor la dejó por revisar sale del celular y se avisa', async () => {
        const usuario = userEvent.setup();
        simulado.enviar.mockResolvedValueOnce({
            tipo: 'ok',
            respuesta: {
                hechas: 4,
                por_revisar: true,
                motivo: 'Esta consulta ya fue cerrada por el administrador.',
            },
        });
        render(<MisBarriosIndex datos={datos(1)} />);

        await abrirFlujo(usuario);
        await responderTodo(usuario);
        await usuario.click(
            screen.getByRole('button', { name: 'Guardar consulta' }),
        );

        await waitFor(() =>
            expect(simulado.avisos).toHaveBeenCalledWith({
                tipo: 'aviso',
                mensaje:
                    'Una consulta no se contó todavía: Esta consulta ya fue cerrada por el administrador. Quedó guardada para que el administrador la revise.',
            }),
        );
        expect(await consultasPendientesDe(7)).toEqual([]);
    });

    it('si el servidor no la acepta sigue en el celular, se envían las demás y se avisa', async () => {
        const pendiente = (cliente: string, hora: string) => ({
            cliente_id: cliente,
            usuario: 7,
            consulta_id: 3,
            barrio_id: 10,
            barrio: 'Centro',
            respuestas: RESPUESTAS,
            capturada_en: hora,
            guardado_en: hora,
        });
        const ahora = Date.now();
        await guardarConsultaPendiente(
            pendiente('mala-1234', new Date(ahora - 2000).toISOString()),
        );
        await guardarConsultaPendiente(
            pendiente('buena-123', new Date(ahora - 1000).toISOString()),
        );
        simulado.enviar
            .mockResolvedValueOnce({ tipo: 'rechazado', mensaje: 'No válido.' })
            .mockResolvedValueOnce({ tipo: 'ok', respuesta: { hechas: 5 } });

        render(<MisBarriosIndex datos={datos(1)} />);

        expect(
            await screen.findByText(
                /1 consulta\(s\) no se pudieron enviar\. Quedan guardadas en este celular/,
            ),
        ).toBeVisible();
        expect(
            (await consultasPendientesDe(7)).map((p) => p.cliente_id),
        ).toEqual(['mala-1234']);
        expect(screen.queryByText(/esperando señal/)).toBeNull();
    });

    it('avisa cuando una lleva más de un día sin enviarse', async () => {
        const antes = new Date(Date.now() - 25 * 3600 * 1000).toISOString();
        await guardarConsultaPendiente({
            cliente_id: 'vieja-123',
            usuario: 7,
            consulta_id: 3,
            barrio_id: 10,
            barrio: 'Centro',
            respuestas: RESPUESTAS,
            capturada_en: antes,
            guardado_en: antes,
        });
        simulado.enviar.mockResolvedValue({ tipo: 'sin_red' });

        render(<MisBarriosIndex datos={datos(1)} />);

        expect(
            await screen.findByText(
                /Tiene 1 consulta\(s\) sin enviar desde hace más de un día/,
            ),
        ).toBeVisible();
    });

    it('un celular que no puede guardar (modo privado) no abre el flujo y lo dice', async () => {
        const usuario = userEvent.setup();
        vi.stubGlobal('indexedDB', undefined);
        await reiniciarCola();
        render(<MisBarriosIndex datos={datos(1)} />);

        await usuario.click(
            screen.getByRole('button', { name: '+ Nueva consulta' }),
        );

        await waitFor(() =>
            expect(simulado.avisos).toHaveBeenCalledWith({
                tipo: 'error',
                mensaje:
                    'Este celular no puede guardar consultas (modo privado o sin espacio). Abra la app normalmente o libere espacio.',
            }),
        );
        expect(screen.queryByText('Antes de preguntar')).toBeNull();
    });
});

describe('Mis barrios: consulta sin terminar (RF-CON-11)', () => {
    it('si la app se cierra a mitad de camino, al volver continúa donde iba', async () => {
        const usuario = userEvent.setup();
        simulado.enviar.mockResolvedValue({
            tipo: 'ok',
            respuesta: { hechas: 5 },
        });
        const { unmount } = render(<MisBarriosIndex datos={datos(2)} />);

        await usuario.click(
            screen.getByRole('button', { name: '+ Nueva consulta' }),
        );
        await usuario.click(
            await screen.findByRole('button', { name: 'Continuar' }),
        );
        await usuario.click(screen.getByRole('radio', { name: 'Alto' }));
        await usuario.click(
            screen.getByRole('button', { name: 'Iniciar consulta' }),
        );
        await usuario.click(screen.getByRole('radio', { name: 'Beto' }));
        await usuario.click(screen.getByRole('radio', { name: 'Sí' }));
        expect(screen.getByText('Pregunta 3 de 3')).toBeVisible();

        // Se cierra la app y se vuelve a abrir.
        unmount();
        await reiniciarCola();
        render(<MisBarriosIndex datos={datos(2)} />);

        expect(
            await screen.findByText('Tiene una consulta sin terminar en Alto.'),
        ).toBeVisible();
        await usuario.click(screen.getByRole('button', { name: 'Continuar' }));
        expect(await screen.findByText('Pregunta 3 de 3')).toBeVisible();
        await usuario.click(screen.getByRole('radio', { name: '18–29' }));
        await usuario.click(
            screen.getByRole('button', { name: 'Guardar consulta' }),
        );

        await waitFor(() =>
            expect(simulado.enviar).toHaveBeenCalledWith(
                expect.objectContaining({
                    barrio_id: 20,
                    respuestas: { '1': '12', '2': '21', '3': '31' },
                }),
            ),
        );
        expect(screen.queryByText(/consulta sin terminar/)).toBeNull();
    });

    it('se puede descartar, y cancelar la consulta también lo borra', async () => {
        const usuario = userEvent.setup();
        await guardarUltimaInfo('borrador-consulta', 7, {
            consulta_id: 3,
            barrio_id: 10,
            barrio: 'Centro',
            paso: 1,
            respuestas: { '1': '11' },
        });
        const { unmount } = render(<MisBarriosIndex datos={datos(1)} />);

        await usuario.click(
            await screen.findByRole('button', { name: 'Descartar' }),
        );

        expect(screen.queryByText(/consulta sin terminar/)).toBeNull();
        unmount();
        await reiniciarCola();
        expect(await ultimaInfo('borrador-consulta', 7)).toBeNull();
    });

    it('un borrador en una pregunta que ya no existe no deja la pantalla en blanco', async () => {
        await guardarUltimaInfo('borrador-consulta', 7, {
            consulta_id: 3,
            barrio_id: 10,
            barrio: 'Centro',
            paso: 9,
            respuestas: { '1': '11' },
        });

        render(<MisBarriosIndex datos={datos(1)} />);

        expect(
            await screen.findByText(
                'La consulta sin terminar ya no está disponible.',
            ),
        ).toBeVisible();
    });

    it('si su consulta o sus preguntas ya no están, lo dice y solo ofrece descartar', async () => {
        await guardarUltimaInfo('borrador-consulta', 7, {
            consulta_id: 3,
            barrio_id: 10,
            barrio: 'Centro',
            paso: 1,
            respuestas: { '999': '1' },
        });

        render(<MisBarriosIndex datos={datos(1)} />);

        expect(
            await screen.findByText(
                'La consulta sin terminar ya no está disponible.',
            ),
        ).toBeVisible();
        expect(screen.queryByRole('button', { name: 'Continuar' })).toBeNull();
    });
});
