import { HttpResponseError } from '@inertiajs/core';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { enviarRespuesta } from '@/lib/encuesta';
import type { EnvioRespuesta } from '@/lib/encuesta';

const red = vi.hoisted(() => ({ request: vi.fn() }));

vi.mock('@inertiajs/core', async (original) => ({
    ...(await original<typeof import('@inertiajs/core')>()),
    http: { getClient: () => ({ request: red.request }) },
}));

const envio: EnvioRespuesta = {
    cliente_id: 'abc-12345',
    consulta_id: 3,
    barrio_id: 10,
    respuestas: { '1': '11' },
    capturada_en: '2026-10-20T15:00:00.000Z',
};

function falla(status: number, cuerpo: unknown = {}) {
    return new HttpResponseError('x', {
        status,
        data: JSON.stringify(cuerpo),
        headers: {},
    } as never);
}

beforeEach(() => red.request.mockReset());

describe('enviarRespuesta (RF-CON-12)', () => {
    it('envía en JSON las respuestas junto con el identificador y la hora', async () => {
        red.request.mockResolvedValue({ data: '{"hechas":4}' });

        expect(await enviarRespuesta(envio)).toEqual({
            tipo: 'ok',
            respuesta: { hechas: 4 },
        });
        expect(red.request.mock.calls[0]?.[0].data).toEqual({
            cliente_id: 'abc-12345',
            consulta_id: 3,
            barrio_id: 10,
            capturada_en: '2026-10-20T15:00:00.000Z',
            respuestas: { '1': '11' },
        });
    });

    it('un 200 que no es del servidor (portal cautivo de un wifi) no confirma nada', async () => {
        for (const data of [
            '<html>Inicie sesión en el wifi</html>',
            '{}',
            '',
        ]) {
            red.request.mockResolvedValueOnce({ data });
            expect(await enviarRespuesta(envio)).toEqual({ tipo: 'servidor' });
        }
    });

    it('lo que se reintenta: sin red, sesión (401, 403, 419), límite y servidor', async () => {
        red.request.mockRejectedValueOnce(new Error('red'));
        expect((await enviarRespuesta(envio)).tipo).toBe('sin_red');

        for (const [status, tipo] of [
            [401, 'sesion'],
            [403, 'sesion'],
            [419, 'sesion'],
            [429, 'limite'],
            [503, 'servidor'],
        ] as const) {
            red.request.mockRejectedValueOnce(falla(status));
            expect((await enviarRespuesta(envio)).tipo).toBe(tipo);
        }
    });

    it('lo que el servidor rechazó trae su mensaje', async () => {
        red.request.mockRejectedValueOnce(
            falla(422, {
                message: 'x',
                errors: {
                    consulta_id: [
                        'Esta consulta ya fue cerrada por el administrador.',
                    ],
                },
            }),
        );

        expect(await enviarRespuesta(envio)).toEqual({
            tipo: 'rechazado',
            mensaje: 'Esta consulta ya fue cerrada por el administrador.',
        });
    });
});
