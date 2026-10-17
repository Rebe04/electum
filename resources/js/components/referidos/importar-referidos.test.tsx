import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import ImportarReferidos from '@/components/referidos/importar-referidos';
import type { RevisionImportacion } from '@/types/importacion';

type Datos = Record<string, unknown>;
type Visita = {
    onFlash?: (flash: Record<string, unknown>) => void;
    forceFormData?: boolean;
};

const inertia = vi.hoisted(() => ({
    pagina: {} as Datos,
    /** Flash que devuelve el servidor a cada envío, en orden. */
    respuestas: [] as Record<string, unknown>[],
    post: vi.fn(),
}));

vi.mock('@inertiajs/react', async () => {
    const { useRef, useState } = await import('react');

    return {
        usePage: () => ({ props: inertia.pagina }),
        useForm: (inicial: Datos) => {
            const [data, setData] = useState(inicial);
            const transformar = useRef((d: Datos): Datos => d);

            return {
                data,
                errors: {},
                processing: false,
                setData: (campo: unknown, valor?: unknown) =>
                    setData((previo) =>
                        typeof campo === 'function'
                            ? (campo as (d: Datos) => Datos)(previo)
                            : { ...previo, [campo as string]: valor },
                    ),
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

const revision: RevisionImportacion = {
    total: 8,
    nuevos: 2,
    duplicados: 1,
    ya_registrados: 1,
    errores: [
        {
            fila: 6,
            cedula: '12',
            nombre: 'Juan Paz Ruiz',
            mensaje: 'la cédula debe tener entre 3 y 11 dígitos',
        },
    ],
    total_errores: 4,
    a_guardar: 2,
    muestra: [
        {
            fila: 2,
            nombre: 'Ana María Ruiz',
            cedula: '333',
            telefono: '3001112233',
            municipio: 'San Martín (Meta)',
            puesto: 'Colegio Central',
            mesa: '1',
            barrio: 'Centro',
        },
    ],
    lista_duplicados: [],
    lista_ya_registrados: [],
};

const lideres = [
    {
        id: 1,
        codigo: 'C-001',
        nombre: 'Carla Gómez',
        rol: 'coordinador' as const,
        activo: true,
    },
    {
        id: 3,
        codigo: 'L-001',
        nombre: 'Ana Pérez',
        rol: 'lider' as const,
        activo: true,
    },
];

function como(id: number, soporte = false) {
    inertia.pagina = {
        app: { autorizacion_datos: true },
        auth: { user: { id, soporte } },
    };
}

async function elegirArchivo(tamano = 1000) {
    const archivo = new File(['x'.repeat(10)], 'prueba.xlsx');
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
    como(1);
});

describe('Importar referidos (RF-IMP-01…06)', () => {
    it('ofrece la plantilla y, al supervisor, a nombre de quién cargar (él mismo por defecto)', () => {
        render(<ImportarReferidos onCerrar={vi.fn()} lideres={lideres} />);

        expect(
            screen.getByRole('link', {
                name: '⬇ Descargar plantilla de Excel',
            }),
        ).toHaveAttribute('href', '/referidos/plantilla');
        expect(screen.getByLabelText('Cargar a nombre de')).toHaveValue('1');
        expect(
            screen.getByRole('radio', { name: 'No cargarlo' }),
        ).toBeChecked();
    });

    it('el líder no elige: carga a su nombre', () => {
        render(<ImportarReferidos onCerrar={vi.fn()} lideres={[]} />);

        expect(
            screen.queryByLabelText('Cargar a nombre de'),
        ).not.toBeInTheDocument();
    });

    it('el soporte debe elegir el líder', () => {
        como(99, true);
        render(<ImportarReferidos onCerrar={vi.fn()} lideres={lideres} />);

        expect(screen.getByLabelText('Cargar a nombre de')).toHaveValue('');
    });

    it('un archivo de más de 6 MB se rechaza antes de enviarlo', async () => {
        render(<ImportarReferidos onCerrar={vi.fn()} lideres={[]} />);

        await elegirArchivo(7 * 1024 * 1024);

        expect(
            screen.getByText(
                'El archivo pesa más de 6 MB. Divídalo en varios.',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Revisar archivo' }),
        ).toBeDisabled();
    });

    it('revisa el archivo y muestra cifras, notas, errores y la muestra', async () => {
        inertia.respuestas = [{ importacion: revision }];
        render(<ImportarReferidos onCerrar={vi.fn()} lideres={lideres} />);
        const archivo = await elegirArchivo();

        await userEvent.click(
            screen.getByRole('button', { name: 'Revisar archivo' }),
        );

        expect(inertia.post).toHaveBeenCalledWith(
            '/referidos/importar',
            expect.objectContaining({
                archivo,
                guardar: false,
                lider_id: 1,
                duplicados: 'omitir',
            }),
            expect.objectContaining({ forceFormData: true }),
        );
        const resultado = screen.getByRole('region', {
            name: 'Resultado de la revisión',
        });
        expect(
            within(resultado).getByText('filas en el archivo').previousSibling,
        ).toHaveTextContent('8');
        expect(
            within(resultado).getByText(
                '1 persona(s) ya estaban registradas por este mismo líder y no se repetirán.',
            ),
        ).toBeInTheDocument();
        expect(
            within(resultado).getByText(
                '1 persona(s) ya están con otro líder y no se cargarán.',
            ),
        ).toBeInTheDocument();
        expect(
            within(resultado).getByText(
                'Filas con errores (primeras 1): corríjalas en el Excel y vuelva a revisar',
            ),
        ).toBeInTheDocument();
        expect(
            within(resultado).getByText(
                'la cédula debe tener entre 3 y 11 dígitos',
            ),
        ).toBeInTheDocument();
        expect(
            within(resultado).getByText('Ana María Ruiz'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Guardar 2 registro(s)' }),
        ).toBeEnabled();
    });

    it('cambiar una opción obliga a revisar de nuevo', async () => {
        inertia.respuestas = [{ importacion: revision }];
        render(<ImportarReferidos onCerrar={vi.fn()} lideres={[]} />);
        await elegirArchivo();
        await userEvent.click(
            screen.getByRole('button', { name: 'Revisar archivo' }),
        );

        await userEvent.click(
            screen.getByRole('radio', {
                name: 'Cargarlo marcado como duplicado',
            }),
        );

        expect(
            screen.queryByRole('region', { name: 'Resultado de la revisión' }),
        ).not.toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Revisar archivo' }),
        ).toBeInTheDocument();
    });

    it('sin nada que guardar el botón lo dice y no se puede pulsar', async () => {
        inertia.respuestas = [{ importacion: { ...revision, a_guardar: 0 } }];
        render(<ImportarReferidos onCerrar={vi.fn()} lideres={[]} />);
        await elegirArchivo();
        await userEvent.click(
            screen.getByRole('button', { name: 'Revisar archivo' }),
        );

        expect(
            screen.getByRole('button', {
                name: 'No hay registros para guardar',
            }),
        ).toBeDisabled();
    });

    it('guarda con el mismo archivo y avisa cuántos se guardaron', async () => {
        inertia.respuestas = [
            { importacion: revision },
            { importacion: { guardados: 2 } },
        ];
        render(<ImportarReferidos onCerrar={vi.fn()} lideres={[]} />);
        const archivo = await elegirArchivo();
        await userEvent.click(
            screen.getByRole('button', { name: 'Revisar archivo' }),
        );
        await userEvent.click(
            screen.getByLabelText(/Las personas del archivo autorizaron/),
        );

        await userEvent.click(
            screen.getByRole('button', { name: 'Guardar 2 registro(s)' }),
        );

        expect(inertia.post).toHaveBeenLastCalledWith(
            '/referidos/importar',
            expect.objectContaining({
                archivo,
                guardar: true,
                autorizacion_datos: true,
            }),
            expect.anything(),
        );
        expect(
            screen.getByText('Listo: se guardaron 2 registros.'),
        ).toBeInTheDocument();
    });
});
