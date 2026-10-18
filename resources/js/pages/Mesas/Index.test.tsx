import 'fake-indexeddb/auto';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { pendientesDe, reiniciarCola } from '@/lib/cola-offline';
import type { EnvioE14, ResultadoEnvio } from '@/lib/e14';
import MesasIndex from '@/pages/Mesas/Index';
import type { MisMesas } from '@/types/dia-e';

const simulado = vi.hoisted(() => ({
    enviar: vi.fn<(envio: EnvioE14) => Promise<ResultadoEnvio>>(),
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
    // Sin servidor: las lecturas de /mis-mesas fallan por red.
    http: {
        getClient: () => ({ request: simulado.leer }),
    },
}));

vi.mock('@/lib/avisos', () => ({ mostrarAviso: simulado.avisos }));

vi.mock('@/lib/e14', async (original) => ({
    ...(await original<typeof import('@/lib/e14')>()),
    enviarE14: simulado.enviar,
    // jsdom no tiene lienzo: la foto "reducida" es un JPEG pequeño.
    prepararFotoE14: async () => new Blob(['jpeg'], { type: 'image/jpeg' }),
}));

function datos(cambios: Partial<MisMesas> = {}): MisMesas {
    return {
        testigo: {
            nombre: 'Ana Ruiz',
            puesto: 'Colegio Central',
            municipio: 'San Martín',
            responsabilidad: 'Testigo de mesa',
            mesas_asignadas: '1, 2, 3',
        },
        mesas: [1, 2, 3],
        reportes: [
            {
                id: 9,
                mesa: 2,
                votos_urna: 90,
                hora: '2026-10-25T08:05:00-05:00',
                cliente_id: 'x',
            },
        ],
        candidatos: [
            { id: 1, nombre: 'Lista A' },
            { id: 2, nombre: 'Lista B' },
        ],
        ...cambios,
    };
}

async function llenarMesa1(usuario: ReturnType<typeof userEvent.setup>) {
    await usuario.click(screen.getByRole('button', { name: /Mesa 1/ }));
    await usuario.upload(
        screen.getByTestId('foto-camara'),
        new File(['x'], 'e14.jpg', { type: 'image/jpeg' }),
    );

    for (const [campo, valor] of [
        ['Total votos en la urna', '90'],
        ['Lista A', '50'],
        ['Lista B', '30'],
        ['Votos en blanco', '5'],
        ['Votos nulos', '3'],
        ['Votos no marcados', '2'],
    ] as const) {
        await usuario.type(screen.getByLabelText(campo), valor);
    }
}

beforeEach(async () => {
    // La vista previa de la foto: jsdom no crea URLs de Blob.
    vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:prueba');
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});
    simulado.enviar.mockReset();
    simulado.avisos.mockReset();
    await reiniciarCola();
    await new Promise((listo) => {
        indexedDB.deleteDatabase('referenciados').onsuccess = listo;
    });
});

describe('Mis mesas (RF-DIA-02)', () => {
    it('muestra el puesto y el estado de cada mesa', async () => {
        render(<MesasIndex {...datos()} />);

        expect(screen.getByText('Colegio Central')).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: /Mesa 1/ }),
        ).toHaveTextContent('Sin reportar');
        expect(
            screen.getByRole('button', { name: /Mesa 2/ }),
        ).toHaveTextContent('Enviada 8:05');
    });

    it('sin candidatos avisa y no deja reportar', () => {
        render(<MesasIndex {...datos({ candidatos: [] })} />);

        expect(
            screen.getByText(/aún no ha cargado los candidatos del E-14/),
        ).toBeInTheDocument();
        expect(screen.getByRole('button', { name: /Mesa 1/ })).toBeDisabled();
    });

    it('si el puesto no tiene mesas, ofrece la entrada libre (1 a 500)', async () => {
        const usuario = userEvent.setup();
        render(<MesasIndex {...datos({ mesas: null, reportes: [] })} />);

        await usuario.type(screen.getByLabelText('Mesa a reportar'), '501');
        await usuario.click(
            screen.getByRole('button', { name: 'Reportar esta mesa' }),
        );
        expect(
            screen.getByText('Escriba un número de mesa entre 1 y 500.'),
        ).toBeInTheDocument();

        await usuario.clear(screen.getByLabelText('Mesa a reportar'));
        await usuario.type(screen.getByLabelText('Mesa a reportar'), '12');
        await usuario.click(
            screen.getByRole('button', { name: 'Reportar esta mesa' }),
        );
        expect(
            screen.getByRole('heading', { name: 'Mesa 12' }),
        ).toBeInTheDocument();
    });
});

describe('Sin señal (RF-DIA-05)', () => {
    it('al volver la señal pide la información actual de Mis mesas', async () => {
        render(<MesasIndex {...datos()} />);
        simulado.leer.mockClear();

        window.dispatchEvent(new Event('online'));

        await waitFor(() =>
            expect(simulado.leer).toHaveBeenCalledWith(
                expect.objectContaining({ method: 'get', url: '/mis-mesas' }),
            ),
        );
    });
});

describe('Formulario E-14 (RF-DIA-04)', () => {
    it('pide la foto y luego cada número antes de enviar', async () => {
        const usuario = userEvent.setup();
        render(<MesasIndex {...datos()} />);
        await usuario.click(screen.getByRole('button', { name: /Mesa 1/ }));

        await usuario.click(
            screen.getByRole('button', { name: 'Enviar reporte' }),
        );
        expect(
            screen.getByText('Tome la foto del formulario E-14.'),
        ).toBeInTheDocument();

        await usuario.upload(
            screen.getByTestId('foto-camara'),
            new File(['x'], 'e14.jpg', { type: 'image/jpeg' }),
        );
        await usuario.click(
            screen.getByRole('button', { name: 'Enviar reporte' }),
        );
        expect(
            screen.getByText(
                'Escriba el total de votos en la urna (si no hubo, escriba 0).',
            ),
        ).toBeInTheDocument();
        expect(screen.getByLabelText('Total votos en la urna')).toHaveFocus();
        expect(simulado.enviar).not.toHaveBeenCalled();
    });

    it('muestra el cuadre en vivo', async () => {
        const usuario = userEvent.setup();
        render(<MesasIndex {...datos()} />);
        await llenarMesa1(usuario);

        expect(
            screen.getByText(
                '✓ La suma (90) coincide con los votos en la urna.',
            ),
        ).toBeInTheDocument();

        await usuario.type(screen.getByLabelText('Votos nulos'), '1');
        expect(
            screen.getByText(/✕ La suma \(118\) no coincide/),
        ).toBeInTheDocument();
    });

    it('envía y vuelve a Mis mesas con el aviso y las alertas', async () => {
        simulado.enviar.mockResolvedValue({
            tipo: 'ok',
            respuesta: {
                id: 1,
                alertas: [
                    'Hay más votos en la urna (90) que sufragantes (80).',
                ],
            },
        });
        const usuario = userEvent.setup();
        render(<MesasIndex {...datos()} />);
        await llenarMesa1(usuario);

        await usuario.click(
            screen.getByRole('button', { name: 'Enviar reporte' }),
        );

        await waitFor(() =>
            expect(
                screen.getByRole('heading', { name: 'Mis mesas' }),
            ).toBeInTheDocument(),
        );
        const envio = simulado.enviar.mock.calls[0]?.[0];
        expect(envio?.mesa).toBe(1);
        expect(envio?.campos.votos).toEqual({ 1: '50', 2: '30' });
        expect(envio?.foto).toBeInstanceOf(Blob);
        expect(envio?.cliente_id).toMatch(/^[0-9a-f-]{36}$/);
        expect(simulado.avisos).toHaveBeenCalledWith({
            tipo: 'aviso',
            mensaje:
                'Mesa 1 enviada. Atención: Hay más votos en la urna (90) que sufragantes (80).',
        });
    });

    it('sin señal deja el reporte en la cola y la mesa queda "Pendiente de envío"', async () => {
        simulado.enviar.mockResolvedValue({ tipo: 'sin_red' });
        const usuario = userEvent.setup();
        render(<MesasIndex {...datos()} />);
        await llenarMesa1(usuario);

        await usuario.click(
            screen.getByRole('button', { name: 'Enviar reporte' }),
        );

        await waitFor(() =>
            expect(
                screen.getByRole('button', { name: /Mesa 1/ }),
            ).toHaveTextContent('Pendiente de envío'),
        );
        expect(
            screen.getByText(/1 reporte\(s\) guardado\(s\) en este celular/),
        ).toBeInTheDocument();
        expect(simulado.avisos).toHaveBeenCalledWith({
            tipo: 'aviso',
            mensaje:
                'Sin señal: el reporte quedó guardado en este celular y se enviará solo cuando vuelva la conexión.',
        });
        const [guardado] = await pendientesDe(7);
        expect(guardado?.mesa).toBe(1);
        expect(guardado?.foto?.tipo).toBe('image/jpeg');

        // Al abrir la mesa se precarga desde la cola.
        await usuario.click(screen.getByRole('button', { name: /Mesa 1/ }));
        expect(
            screen.getByText(
                'Este reporte está guardado en el celular esperando señal.',
            ),
        ).toBeInTheDocument();
        expect(screen.getByLabelText('Lista A')).toHaveValue('50');
    });

    it('un rechazo del servidor muestra el error en su campo y no guarda en la cola', async () => {
        simulado.enviar.mockResolvedValue({
            tipo: 'rechazado',
            mensaje: 'La mesa 1 no está entre sus mesas.',
            errores: { mesa: 'La mesa 1 no está entre sus mesas.' },
        });
        const usuario = userEvent.setup();
        render(<MesasIndex {...datos()} />);
        await llenarMesa1(usuario);

        await usuario.click(
            screen.getByRole('button', { name: 'Enviar reporte' }),
        );

        expect(
            await screen.findByText('La mesa 1 no está entre sus mesas.', {
                selector: '[role=alert]',
            }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('heading', { name: 'Mesa 1' }),
        ).toBeInTheDocument();
        expect(await pendientesDe(7)).toEqual([]);
    });
});
