import { act, render } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import ColaEnSegundoPlano from '@/components/cola-en-segundo-plano';

const pagina = vi.hoisted(() => ({
    component: 'Cuenta/Edit',
    can: {} as Record<string, boolean>,
}));

const envio = vi.hoisted(() => ({
    enviarColaE14: vi.fn(),
    enviarColaConsultas: vi.fn(),
    avisarSesionTerminada: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        component: pagina.component,
        props: { auth: { user: { id: 7 }, can: pagina.can } },
    }),
}));

vi.mock('@/lib/envio-cola', () => ({
    ...envio,
    REINTENTO_E14_MS: 20_000,
    REINTENTO_CONSULTAS_MS: 60_000,
}));

async function montar() {
    const vista = render(<ColaEnSegundoPlano />);
    await act(async () => {});

    return vista;
}

describe('Cola sin señal desde cualquier pantalla (RF-DIA-05, RF-CON-12)', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        envio.enviarColaE14.mockReset().mockResolvedValue(null);
        envio.enviarColaConsultas.mockReset().mockResolvedValue(null);
        envio.avisarSesionTerminada.mockReset();
        pagina.component = 'Cuenta/Edit';
        pagina.can = {};
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('el testigo en Mi cuenta envía sus E-14 al abrir, cada 20 s y al volver la señal', async () => {
        pagina.can = { 'reportar-e14': true };
        await montar();

        expect(envio.enviarColaE14).toHaveBeenCalledTimes(1);
        expect(envio.enviarColaE14).toHaveBeenCalledWith(7);

        await act(async () => {
            vi.advanceTimersByTime(20_000);
        });
        expect(envio.enviarColaE14).toHaveBeenCalledTimes(2);

        await act(async () => {
            window.dispatchEvent(new Event('online'));
        });
        expect(envio.enviarColaE14).toHaveBeenCalledTimes(3);
        expect(envio.enviarColaConsultas).not.toHaveBeenCalled();
    });

    it('el encuestador fuera de Mis barrios envía sus consultas cada 60 s', async () => {
        pagina.can = { encuestar: true };
        await montar();

        expect(envio.enviarColaConsultas).toHaveBeenCalledTimes(1);

        await act(async () => {
            vi.advanceTimersByTime(60_000);
        });
        expect(envio.enviarColaConsultas).toHaveBeenCalledTimes(2);
        expect(envio.enviarColaE14).not.toHaveBeenCalled();
    });

    it('en Mis mesas y Mis barrios no envía: lo hace la página', async () => {
        pagina.can = { 'reportar-e14': true };
        pagina.component = 'Mesas/Index';
        await montar();

        pagina.can = { encuestar: true };
        pagina.component = 'MisBarrios/Index';
        await montar();

        await act(async () => {
            vi.advanceTimersByTime(60_000);
        });
        expect(envio.enviarColaE14).not.toHaveBeenCalled();
        expect(envio.enviarColaConsultas).not.toHaveBeenCalled();
    });

    it('quien no tiene cola (admin, líder) no envía nada', async () => {
        pagina.can = { supervisar: true, registrar: true };
        await montar();

        await act(async () => {
            vi.advanceTimersByTime(60_000);
        });
        expect(envio.enviarColaE14).not.toHaveBeenCalled();
        expect(envio.enviarColaConsultas).not.toHaveBeenCalled();
    });

    it('si la sesión terminó, avisa y lleva a ingresar', async () => {
        pagina.can = { 'reportar-e14': true };
        envio.enviarColaE14.mockResolvedValue({
            enviados: 0,
            descartados: [],
            detenido: true,
            sesionTerminada: true,
        });
        await montar();

        expect(envio.avisarSesionTerminada).toHaveBeenCalledTimes(1);

        // Mientras llega a la pantalla de ingreso no insiste ni repite el aviso.
        await act(async () => {
            vi.advanceTimersByTime(60_000);
        });
        expect(envio.enviarColaE14).toHaveBeenCalledTimes(1);
        expect(envio.avisarSesionTerminada).toHaveBeenCalledTimes(1);
    });

    it('al salir de la pantalla deja de reintentar', async () => {
        pagina.can = { 'reportar-e14': true };
        const vista = await montar();
        vista.unmount();

        await act(async () => {
            vi.advanceTimersByTime(60_000);
            window.dispatchEvent(new Event('online'));
        });
        expect(envio.enviarColaE14).toHaveBeenCalledTimes(1);
    });
});
