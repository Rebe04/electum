import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import BotonDescarga from '@/components/boton-descarga';

const mocks = vi.hoisted(() => ({
    descargarArchivo: vi.fn(),
    mostrarAviso: vi.fn(),
}));

vi.mock('@/lib/descargas', () => ({
    descargarArchivo: mocks.descargarArchivo,
}));
vi.mock('@/lib/avisos', () => ({ mostrarAviso: mocks.mostrarAviso }));

beforeEach(() => {
    vi.clearAllMocks();
});

describe('BotonDescarga', () => {
    it('es un enlace a la descarga; al pulsarlo dice "Generando el Excel…" y no deja pulsar otra vez', async () => {
        let terminar: (r: string) => void = () => {};
        mocks.descargarArchivo.mockReturnValue(
            new Promise((resolve) => {
                terminar = resolve;
            }),
        );
        render(
            <BotonDescarga href="/exportar/completo">
                Todo en Excel
            </BotonDescarga>,
        );

        const enlace = screen.getByRole('link', { name: 'Todo en Excel' });
        expect(enlace).toHaveAttribute('href', '/exportar/completo');

        await userEvent.click(enlace);
        await userEvent.click(
            screen.getByRole('link', { name: 'Generando el Excel…' }),
        );

        expect(
            screen.getByRole('link', { name: 'Generando el Excel…' }),
        ).toHaveAttribute('aria-disabled', 'true');
        expect(mocks.descargarArchivo).toHaveBeenCalledOnce();
        expect(mocks.descargarArchivo).toHaveBeenCalledWith(
            '/exportar/completo',
        );

        terminar('ok');

        expect(
            await screen.findByRole('link', { name: 'Todo en Excel' }),
        ).toHaveAttribute('aria-disabled', 'false');
        expect(mocks.mostrarAviso).not.toHaveBeenCalled();
    });

    it.each([
        [
            'limite',
            {
                tipo: 'aviso',
                mensaje:
                    'Ya pidió varias descargas seguidas. Espere un minuto y vuelva a intentarlo.',
            },
        ],
        [
            'error',
            {
                tipo: 'error',
                mensaje: 'No se pudo generar el archivo. Intente de nuevo.',
            },
        ],
    ])('si el resultado es "%s", lo avisa', async (resultado, aviso) => {
        mocks.descargarArchivo.mockResolvedValue(resultado);
        render(<BotonDescarga href="/exportar/completo">Excel</BotonDescarga>);

        await userEvent.click(screen.getByRole('link', { name: 'Excel' }));

        expect(mocks.mostrarAviso).toHaveBeenCalledWith(aviso);
    });

    it('con la sesión vencida abre el enlace, que lleva al ingreso', async () => {
        mocks.descargarArchivo.mockResolvedValue('sesion');
        const asignar = vi.fn();
        vi.stubGlobal('location', {
            href: window.location.href,
            assign: asignar,
        });
        render(<BotonDescarga href="/exportar/completo">Excel</BotonDescarga>);

        await userEvent.click(screen.getByRole('link', { name: 'Excel' }));

        expect(asignar).toHaveBeenCalledWith('/exportar/completo');
        vi.unstubAllGlobals();
    });
});
