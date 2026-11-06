import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    decisionDe,
    decisionDeConsulta,
    enviarColaE14,
} from '@/lib/envio-cola';

const cola = vi.hoisted(() => ({
    pendientesDe: vi.fn(),
    sincronizar: vi.fn(),
}));
const avisos = vi.hoisted(() => ({ mostrarAviso: vi.fn() }));

vi.mock('@/lib/cola-offline', () => ({
    ...cola,
    consultasPendientesDe: vi.fn(),
    sincronizarConsultas: vi.fn(),
    fotoDe: () => null,
}));
vi.mock('@/lib/avisos', () => avisos);
vi.mock('@/lib/e14', () => ({ enviarE14: vi.fn() }));
vi.mock('@/lib/encuesta', () => ({ enviarRespuesta: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { visit: vi.fn() } }));
vi.mock('@/routes', () => ({ login: { url: () => '/login' } }));

describe('Envío de la cola sin señal (RF-DIA-05, RF-CON-12)', () => {
    beforeEach(() => {
        cola.pendientesDe.mockReset();
        cola.sincronizar.mockReset();
        avisos.mostrarAviso.mockReset();
    });

    it('cada resultado del servidor decide si se envió, se descarta o se espera', () => {
        expect(decisionDe({ tipo: 'ok', respuesta: {} as never })).toEqual({
            tipo: 'enviado',
        });
        expect(
            decisionDe({ tipo: 'rechazado', mensaje: 'Mesa cerrada.' }),
        ).toEqual({ tipo: 'descartar', mensaje: 'Mesa cerrada.' });
        expect(decisionDe({ tipo: 'sesion' })).toEqual({
            tipo: 'detener',
            motivo: 'sesion',
        });
        expect(decisionDe({ tipo: 'sin_red' })).toEqual({
            tipo: 'detener',
            motivo: 'sin_red',
        });
        expect(decisionDe({ tipo: 'servidor' })).toEqual({
            tipo: 'detener',
            motivo: 'servidor',
        });
    });

    it('una respuesta de consulta solo sale del celular si el servidor la tiene (RF-CON-12)', () => {
        expect(
            decisionDeConsulta({ tipo: 'ok', respuesta: { hechas: 1 } }),
        ).toEqual({ tipo: 'enviado' });
        expect(
            decisionDeConsulta({
                tipo: 'ok',
                respuesta: { hechas: 1, por_revisar: true, motivo: 'Cerrada.' },
            }),
        ).toEqual({ tipo: 'por_revisar', mensaje: 'Cerrada.' });
        expect(
            decisionDeConsulta({ tipo: 'rechazado', mensaje: 'No válido.' }),
        ).toEqual({ tipo: 'conservar', mensaje: 'No válido.' });
        expect(decisionDeConsulta({ tipo: 'limite' })).toEqual({
            tipo: 'detener',
            motivo: 'limite',
        });
    });

    it('con la cola vacía no envía ni avisa', async () => {
        cola.pendientesDe.mockResolvedValue([]);

        expect(await enviarColaE14(7)).toBeNull();
        expect(cola.sincronizar).not.toHaveBeenCalled();
        expect(avisos.mostrarAviso).not.toHaveBeenCalled();
    });

    it('si la página y el layout piden enviar a la vez, se envía una vez y se avisa una vez', async () => {
        cola.pendientesDe.mockResolvedValue([{ cliente_id: 'a', mesa: 3 }]);
        cola.sincronizar.mockResolvedValue({
            enviados: 1,
            descartados: [{ item: { mesa: 4 }, mensaje: 'Mesa cerrada.' }],
            detenido: false,
        });

        const [primero, segundo] = await Promise.all([
            enviarColaE14(7),
            enviarColaE14(7),
        ]);

        expect(segundo).toBe(primero);
        expect(cola.sincronizar).toHaveBeenCalledTimes(1);
        expect(avisos.mostrarAviso.mock.calls).toEqual([
            [
                {
                    tipo: 'error',
                    mensaje:
                        'No se pudo enviar la mesa 4: Mesa cerrada. Vuelva a llenar ese reporte.',
                },
            ],
            [
                {
                    tipo: 'exito',
                    mensaje: '1 reporte(s) pendiente(s) enviado(s)',
                },
            ],
        ]);

        // Terminado ese envío, el siguiente vuelve a revisar la cola.
        await enviarColaE14(7);
        expect(cola.sincronizar).toHaveBeenCalledTimes(2);
    });
});
