import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import ImportarPuestos from '@/components/listas/importar-puestos';
import type { RevisionPuestos } from '@/types/listas';

type Datos = Record<string, unknown>;
type Visita = {
    onFlash?: (flash: Record<string, unknown>) => void;
    forceFormData?: boolean;
};

const inertia = vi.hoisted(() => ({
    /** Flash que devuelve el servidor a cada envío, en orden. */
    respuestas: [] as Record<string, unknown>[],
    post: vi.fn(),
}));

vi.mock('@inertiajs/react', async () => {
    const { useRef, useState } = await import('react');

    return {
        useForm: (inicial: Datos) => {
            const [data, setData] = useState(inicial);
            const transformar = useRef((d: Datos): Datos => d);

            return {
                data,
                errors: {},
                processing: false,
                setData: (campo: string, valor: unknown) =>
                    setData((previo) => ({ ...previo, [campo]: valor })),
                transform: (cb: (d: Datos) => Datos) => {
                    transformar.current = cb;
                },
                post: (url: string, visita: Visita) => {
                    inertia.post(url, transformar.current(data), visita);
                    visita.onFlash?.(inertia.respuestas.shift() ?? {});
                },
            };
        },
    };
});

const revision: RevisionPuestos = {
    total: 13,
    nuevos: 2,
    actualizar: 1,
    sin_cambios: 2,
    errores: [
        {
            fila: 9,
            municipio: 'San Martín',
            puesto: 'Otro Puesto',
            mensaje: 'las mesas deben ser un número entero de 1 a 500',
        },
    ],
    total_errores: 6,
    a_guardar: 3,
    lista_nuevos: [
        {
            fila: 6,
            puesto: 'Colegio Nuevo',
            municipio: 'Granada (Meta)',
            mesas: 5,
        },
        {
            fila: 7,
            puesto: 'Coliseo Municipal',
            municipio: 'San Martín (Meta)',
            mesas: null,
        },
    ],
    lista_actualizar: [
        {
            fila: 2,
            puesto: 'Colegio Central',
            municipio: 'San Martín (Meta)',
            antes: null,
            despues: 8,
        },
    ],
};

async function elegirArchivo(tamano = 1000) {
    const archivo = new File(['x'.repeat(10)], 'puestos.xlsx');
    Object.defineProperty(archivo, 'size', { value: tamano });
    await userEvent.upload(
        screen.getByLabelText('Archivo (.xlsx o .csv)'),
        archivo,
    );

    return archivo;
}

beforeEach(() => {
    vi.clearAllMocks();
    inertia.respuestas = [];
    window.matchMedia = vi.fn().mockImplementation((q: string) => ({
        matches: true,
        media: q,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
    }));
});

describe('ImportarPuestos (RF-LIS-08)', () => {
    it('revisa el archivo y muestra cifras, errores, nuevos y mesas que cambian', async () => {
        inertia.respuestas = [{ importacion_puestos: revision }];
        render(<ImportarPuestos onCerrar={() => {}} />);

        expect(
            screen.getByRole('link', {
                name: '⬇ Descargar plantilla de Excel',
            }),
        ).toHaveAttribute('href', '/puestos/plantilla');
        expect(
            screen.getByRole('button', { name: 'Revisar archivo' }),
        ).toBeDisabled();

        const archivo = await elegirArchivo();
        await userEvent.click(
            screen.getByRole('button', { name: 'Revisar archivo' }),
        );

        expect(inertia.post).toHaveBeenCalledWith(
            '/puestos/importar',
            { archivo, guardar: false },
            expect.objectContaining({ forceFormData: true }),
        );
        const resultado = screen.getByRole('region', {
            name: 'Resultado de la revisión',
        });
        expect(within(resultado).getByText('puestos nuevos')).toBeVisible();
        expect(
            screen.getByText('2 puesto(s) ya estaban cargados y no cambian.'),
        ).toBeVisible();
        expect(
            screen.getByRole('region', {
                name: 'Filas con errores (primeras 1): corríjalas en el Excel y vuelva a revisar',
            }),
        ).toHaveTextContent('las mesas deben ser un número entero de 1 a 500');
        expect(
            screen.getByRole('region', { name: 'Puestos nuevos' }),
        ).toHaveTextContent('Coliseo MunicipalSan Martín (Meta)—');
        expect(
            screen.getByRole('region', { name: 'Mesas que cambian' }),
        ).toHaveTextContent('Colegio CentralSan Martín (Meta)—8');
    });

    it('guarda con el mismo archivo y muestra el resultado', async () => {
        inertia.respuestas = [
            { importacion_puestos: revision },
            { importacion_puestos: { creados: 2, actualizados: 1 } },
        ];
        render(<ImportarPuestos onCerrar={() => {}} />);
        const archivo = await elegirArchivo();
        await userEvent.click(
            screen.getByRole('button', { name: 'Revisar archivo' }),
        );

        await userEvent.click(
            screen.getByRole('button', { name: 'Guardar 3 cambio(s)' }),
        );

        expect(inertia.post).toHaveBeenLastCalledWith(
            '/puestos/importar',
            { archivo, guardar: true },
            expect.anything(),
        );
        expect(
            screen.getByText(
                'Listo: 2 puesto(s) nuevo(s) y 1 con mesas actualizadas.',
            ),
        ).toBeVisible();
    });

    it('sin cambios no deja guardar', async () => {
        inertia.respuestas = [
            {
                importacion_puestos: {
                    ...revision,
                    nuevos: 0,
                    actualizar: 0,
                    a_guardar: 0,
                    lista_nuevos: [],
                    lista_actualizar: [],
                },
            },
        ];
        render(<ImportarPuestos onCerrar={() => {}} />);
        await elegirArchivo();
        await userEvent.click(
            screen.getByRole('button', { name: 'Revisar archivo' }),
        );

        expect(
            screen.getByRole('button', { name: 'No hay cambios para guardar' }),
        ).toBeDisabled();
    });

    it('cambiar el archivo obliga a revisar de nuevo', async () => {
        inertia.respuestas = [{ importacion_puestos: revision }];
        render(<ImportarPuestos onCerrar={() => {}} />);
        await elegirArchivo();
        await userEvent.click(
            screen.getByRole('button', { name: 'Revisar archivo' }),
        );

        await elegirArchivo();

        expect(
            screen.getByRole('button', { name: 'Revisar archivo' }),
        ).toBeEnabled();
        expect(screen.queryByText('puestos nuevos')).not.toBeInTheDocument();
    });

    it('un archivo de más de 6 MB no se envía', async () => {
        render(<ImportarPuestos onCerrar={() => {}} />);
        await elegirArchivo(7 * 1024 * 1024);

        expect(
            screen.getByText(
                'El archivo pesa más de 6 MB. Divídalo en varios.',
            ),
        ).toBeVisible();
        expect(
            screen.getByRole('button', { name: 'Revisar archivo' }),
        ).toBeDisabled();
    });
});
