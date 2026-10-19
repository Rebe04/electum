import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import RegistrarCreate from '@/pages/Registrar/Create';

type Datos = Record<string, unknown>;
type Visita = {
    onSuccess?: () => void;
    onError?: (errores: Record<string, string>) => void;
    onFinish?: () => void;
};

const inertia = vi.hoisted(() => ({
    pagina: {} as Datos,
    /** Respuestas del servidor a cada envío, en orden: errores o éxito (`null`). */
    respuestas: [] as (Record<string, string> | null)[],
    post: vi.fn(),
}));

vi.mock('@inertiajs/react', async () => {
    const { useRef, useState } = await import('react');

    return {
        Head: () => null,
        usePage: () => ({ props: inertia.pagina }),
        useForm: (inicial: Datos) => {
            const [data, setData] = useState(inicial);
            const [errors, setErrors] = useState<Record<string, string>>({});
            const transformar = useRef((d: Datos): Datos => d);

            return {
                data,
                errors,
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
                reset: () => setData(inicial),
                post: (url: string, visita: Visita) => {
                    inertia.post(url, transformar.current(data));
                    const errores = inertia.respuestas.shift() ?? null;

                    if (errores) {
                        setErrors(errores);
                        visita.onError?.(errores);
                    } else {
                        setErrors({});
                        visita.onSuccess?.();
                    }

                    visita.onFinish?.();
                },
            };
        },
    };
});

const catalogos = {
    puestos: [{ id: 1, nombre: 'Colegio Central', municipio_id: 10 }],
    barrios: [{ id: 5, nombre: 'Centro', municipio_id: 10 }],
    municipio_predeterminado: 10,
    lideres: [],
};
const municipios = [
    { id: 10, departamento: 'Meta', nombre: 'San Martín' },
    { id: 11, departamento: 'Meta', nombre: 'Granada' },
];

function pagina(rol = 'lider', autorizacion = true) {
    inertia.pagina = {
        app: {
            registraduria_url: 'https://consulta.example/censo/',
            autorizacion_datos: autorizacion,
        },
        auth: { user: { rol } },
    };
}

async function llenar() {
    await userEvent.type(
        screen.getByLabelText('Nombre completo'),
        'Ana María Pérez',
    );
    await userEvent.type(screen.getByLabelText('Cédula'), '1234567');
    await userEvent.type(screen.getByLabelText('Teléfono'), '3001234567');
    await userEvent.selectOptions(
        screen.getByLabelText('Puesto de votación'),
        'Colegio Central',
    );
    await userEvent.selectOptions(
        screen.getByLabelText('Barrio o vereda'),
        'Centro',
    );
    await userEvent.click(screen.getByLabelText(/La persona autorizó/));
}

beforeEach(() => {
    vi.clearAllMocks();
    inertia.respuestas = [];
    vi.stubGlobal(
        'fetch',
        vi.fn(async () => new Response(JSON.stringify({ estado: 'nuevo' }))),
    );
    window.matchMedia = vi.fn().mockImplementation((q: string) => ({
        matches: true,
        media: q,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
    }));
    pagina();
});

describe('Registrar persona (RF-REF-03)', () => {
    it('muestra los campos en el orden de la spec con el municipio predeterminado', () => {
        render(
            <RegistrarCreate catalogos={catalogos} municipios={municipios} />,
        );

        expect(
            screen.getByRole('heading', { name: 'Registrar persona' }),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'Todos los campos son obligatorios, excepto la mesa.',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByLabelText('Municipio donde tiene inscrita la cédula'),
        ).toHaveDisplayValue('San Martín');
        expect(
            screen.getByText(
                'Si la persona no la sabe, déjela en blanco y complétela después.',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Guardar registro' }),
        ).toBeInTheDocument();
    });

    it('la casilla de autorización solo aparece si la campaña la exige (RN-12)', () => {
        const casilla =
            /La persona autorizó el tratamiento de sus datos personales/;

        const { unmount } = render(
            <RegistrarCreate catalogos={catalogos} municipios={municipios} />,
        );
        expect(screen.getByLabelText(casilla)).toBeInTheDocument();
        unmount();

        pagina('lider', false);
        render(
            <RegistrarCreate catalogos={catalogos} municipios={municipios} />,
        );
        expect(screen.queryByLabelText(casilla)).not.toBeInTheDocument();
    });

    it('al guardar limpia todo, también el lugar, y enfoca Nombre', async () => {
        render(
            <RegistrarCreate catalogos={catalogos} municipios={municipios} />,
        );
        await userEvent.selectOptions(
            screen.getByLabelText('Municipio donde tiene inscrita la cédula'),
            'Granada',
        );
        await userEvent.type(
            screen.getByLabelText('Puesto de votación'),
            'Escuela rural',
        );
        await userEvent.type(
            screen.getByLabelText('Nombre completo'),
            'Ana María Pérez',
        );
        await userEvent.type(screen.getByLabelText('Cédula'), '1234567');
        await userEvent.type(screen.getByLabelText('Teléfono'), '3001234567');
        // Granada no tiene barrios cargados: el barrio se escribe (RF-REF-02).
        await userEvent.type(
            screen.getByLabelText('Barrio o vereda'),
            'Vereda La Cumbre',
        );
        await userEvent.click(screen.getByLabelText(/La persona autorizó/));

        await userEvent.click(
            screen.getByRole('button', { name: 'Guardar registro' }),
        );

        expect(inertia.post).toHaveBeenCalledWith(
            '/referidos',
            expect.objectContaining({
                nombre_completo: 'Ana María Pérez',
                municipio_id: 11,
                puesto_texto: 'Escuela rural',
                barrio_id: null,
                barrio_texto: 'Vereda La Cumbre',
                confirmar_duplicado: false,
            }),
        );
        const nombre = screen.getByLabelText('Nombre completo');
        expect(nombre).toHaveValue('');
        expect(nombre).toHaveFocus();
        expect(
            screen.getByLabelText('Municipio donde tiene inscrita la cédula'),
        ).toHaveDisplayValue('San Martín');
        expect(screen.getByLabelText('Puesto de votación')).toHaveDisplayValue(
            'Seleccione el puesto…',
        );
        expect(screen.getByLabelText('Barrio o vereda')).toHaveDisplayValue(
            'Seleccione el barrio o vereda…',
        );
    });

    it('si otro líder ya tiene la cédula, pide confirmación y reenvía como duplicado', async () => {
        const mensaje =
            'Esta persona ya fue registrada por otro líder. Si continúa, el registro quedará marcado como DUPLICADO para que la coordinación resuelva el cruce.';
        inertia.respuestas = [{ confirmar_duplicado: mensaje }, null];
        render(
            <RegistrarCreate catalogos={catalogos} municipios={municipios} />,
        );
        await llenar();

        await userEvent.click(
            screen.getByRole('button', { name: 'Guardar registro' }),
        );
        const dialogo = screen.getByRole('alertdialog', {
            name: 'Persona ya registrada',
        });
        expect(within(dialogo).getByText(mensaje)).toBeInTheDocument();
        await userEvent.click(
            within(dialogo).getByRole('button', {
                name: 'Registrar como duplicado',
            }),
        );

        expect(inertia.post).toHaveBeenCalledTimes(2);
        expect(inertia.post).toHaveBeenLastCalledWith(
            '/referidos',
            expect.objectContaining({
                cedula: '1234567',
                confirmar_duplicado: true,
            }),
        );
        expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument();
    });

    it('el error de la cédula propia se muestra en el campo, sin diálogo', async () => {
        inertia.respuestas = [
            {
                cedula: 'Usted ya tiene registrada a esta persona (misma cédula).',
            },
        ];
        render(
            <RegistrarCreate catalogos={catalogos} municipios={municipios} />,
        );
        await llenar();

        await userEvent.click(
            screen.getByRole('button', { name: 'Guardar registro' }),
        );

        expect(screen.getByLabelText('Cédula')).toHaveAccessibleDescription(
            expect.stringContaining(
                'Usted ya tiene registrada a esta persona (misma cédula).',
            ),
        );
        expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument();
    });
});

describe('Registrar sin barrios cargados', () => {
    it('el admin ve que debe cargarlos en Listas', () => {
        pagina('admin');
        render(
            <RegistrarCreate
                catalogos={{ ...catalogos, barrios: [] }}
                municipios={municipios}
            />,
        );

        expect(
            screen.getByText(
                'Antes de registrar, cargue los barrios/veredas y los puestos de votación en Listas.',
            ),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'Guardar registro' }),
        ).not.toBeInTheDocument();
    });

    it('los demás ven que el administrador aún no los carga', () => {
        render(
            <RegistrarCreate
                catalogos={{ ...catalogos, barrios: [] }}
                municipios={municipios}
            />,
        );

        expect(
            screen.getByText(
                'El administrador aún no ha cargado los barrios y puestos de votación. Intente más tarde.',
            ),
        ).toBeInTheDocument();
    });
});

describe('El soporte registra a nombre de un líder (RN-20)', () => {
    const lideres = [
        {
            id: 3,
            codigo: 'L-001',
            nombre: 'Luis Gómez',
            rol: 'lider' as const,
            activo: true,
        },
    ];

    it('los demás no ven "Líder responsable"', () => {
        render(
            <RegistrarCreate catalogos={catalogos} municipios={municipios} />,
        );

        expect(
            screen.queryByLabelText('Líder responsable'),
        ).not.toBeInTheDocument();
    });

    it('el soporte elige el líder y se envía con el registro', async () => {
        render(
            <RegistrarCreate
                catalogos={{ ...catalogos, lideres }}
                municipios={municipios}
            />,
        );

        const lider = screen.getByLabelText('Líder responsable');
        expect(lider).toBeRequired();
        await userEvent.selectOptions(lider, 'L-001 · Luis Gómez');
        await llenar();
        await userEvent.click(
            screen.getByRole('button', { name: 'Guardar registro' }),
        );

        expect(inertia.post).toHaveBeenCalledWith(
            '/referidos',
            expect.objectContaining({ lider_id: 3, cedula: '1234567' }),
        );
        // El formulario vuelve a empezar, también el líder.
        expect(screen.getByLabelText('Líder responsable')).toHaveValue('');
    });
});
