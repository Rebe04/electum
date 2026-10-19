import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import ListasIndex from '@/pages/Listas/Index';

type Opciones = {
    onError?: (errores: Record<string, string>) => void;
    onFinish?: () => void;
};

const inertia = vi.hoisted(() => ({
    put: vi.fn(),
    post: vi.fn(),
    delete: vi.fn(),
}));
const avisos = vi.hoisted(() => ({ mostrarAviso: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: inertia,
    Form: ({
        children,
    }: {
        children: (s: {
            processing: boolean;
            errors: Record<string, string>;
        }) => ReactNode;
    }) => <form>{children({ processing: false, errors: {} })}</form>,
    useForm: <T,>(datos: T) => ({
        data: datos,
        errors: {},
        processing: false,
        setData: vi.fn(),
        put: vi.fn(),
    }),
}));
vi.mock('@/lib/avisos', () => avisos);

const props = {
    puestos: [
        {
            id: 1,
            nombre: 'Colegio Central',
            activo: true,
            municipio_id: 10,
            municipio: 'San Martín (Meta)',
            mesas: null,
            usos: 2,
            testigos: 1,
        },
    ],
    barrios: [
        {
            id: 5,
            nombre: 'Centro',
            activo: true,
            municipio_id: 10,
            municipio: 'San Martín (Meta)',
            usos: 3,
        },
    ],
    responsabilidades: [
        { id: 7, nombre: 'Testigo de mesa', activo: false, testigos: 0 },
    ],
    candidatos: [
        { id: 2, nombre: 'Lista A', activo: true, usos: 0 },
        { id: 3, nombre: 'Lista B', activo: true, usos: 4 },
    ],
    municipios: [
        { id: 10, departamento: 'Meta', nombre: 'San Martín' },
        { id: 11, departamento: 'Meta', nombre: 'Granada' },
    ],
    municipio_predeterminado: 10,
    oficiales: [
        {
            municipio: 'Meta/San Martín',
            nombre: 'San Martín',
            barrios: 45,
            veredas: 28,
        },
    ],
};

function tarjeta(nombre: RegExp) {
    return screen.getByRole('region', { name: nombre });
}

beforeEach(() => {
    vi.clearAllMocks();
    window.matchMedia = vi.fn().mockImplementation((q: string) => ({
        matches: true,
        media: q,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
    }));
});

describe('RF-LIS-01 Listas', () => {
    it('muestra las cuatro tarjetas con su total', () => {
        render(<ListasIndex {...props} />);

        expect(tarjeta(/Puestos de votación \(1\)/)).toBeInTheDocument();
        expect(tarjeta(/Barrios y veredas \(1\)/)).toBeInTheDocument();
        expect(
            tarjeta(/Responsabilidades de testigos \(1\)/),
        ).toBeInTheDocument();
        expect(tarjeta(/Candidatos del E-14 \(2\)/)).toBeInTheDocument();
    });

    it('cada fila muestra su estado y sus usos', () => {
        render(<ListasIndex {...props} />);

        expect(
            screen.getByText(
                'San Martín (Meta) · Mesas sin definir · 2 registro(s) · 1 testigo(s)',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByText('San Martín (Meta) · 3 registro(s)'),
        ).toBeInTheDocument();
        expect(
            within(tarjeta(/Responsabilidades/)).getByText('Inactivo'),
        ).toBeInTheDocument();
        expect(
            within(tarjeta(/Responsabilidades/)).getByRole('button', {
                name: 'Activar Testigo de mesa',
            }),
        ).toBeInTheDocument();
    });

    it('preselecciona el municipio predeterminado para los puestos y los barrios', () => {
        render(<ListasIndex {...props} />);

        for (const nombre of [/Puestos de votación/, /Barrios y veredas/]) {
            const region = tarjeta(nombre);
            expect(within(region).getByLabelText('Departamento')).toHaveValue(
                'Meta',
            );
            expect(within(region).getByLabelText('Municipio')).toHaveValue(
                '10',
            );
        }
    });

    it('el municipio de los barrios se elige aparte del de los puestos', async () => {
        render(<ListasIndex {...props} />);

        await userEvent.selectOptions(
            within(tarjeta(/Barrios y veredas/)).getByLabelText('Municipio'),
            'Granada',
        );

        expect(
            within(tarjeta(/Barrios y veredas/)).getByLabelText('Municipio'),
        ).toHaveValue('11');
        expect(
            within(tarjeta(/Puestos de votación/)).getByLabelText('Municipio'),
        ).toHaveValue('10');
    });

    it('desactivar envía solo el estado', async () => {
        render(<ListasIndex {...props} />);

        await userEvent.click(
            screen.getByRole('button', { name: 'Desactivar Centro' }),
        );

        expect(inertia.put).toHaveBeenCalledWith(
            '/barrios/5',
            { activo: false },
            expect.objectContaining({ preserveScroll: true }),
        );
    });
});

describe('RF-LIS-06 Candidatos', () => {
    it('↑ y ↓ se deshabilitan en los extremos', () => {
        render(<ListasIndex {...props} />);

        expect(
            screen.getByRole('button', { name: 'Subir Lista A' }),
        ).toBeDisabled();
        expect(
            screen.getByRole('button', { name: 'Bajar Lista A' }),
        ).toBeEnabled();
        expect(
            screen.getByRole('button', { name: 'Bajar Lista B' }),
        ).toBeDisabled();
    });

    it('subir envía mover arriba', async () => {
        render(<ListasIndex {...props} />);

        await userEvent.click(
            screen.getByRole('button', { name: 'Subir Lista B' }),
        );

        expect(inertia.put).toHaveBeenCalledWith(
            '/candidatos/3',
            { mover: 'arriba' },
            expect.objectContaining({ preserveScroll: true }),
        );
    });
});

describe('RF-LIS-04 Eliminar', () => {
    it('confirma y, si está en uso, avisa el motivo', async () => {
        inertia.delete.mockImplementation((_url: string, o: Opciones) => {
            o.onError?.({ nombre: '"Centro" está en uso.' });
            o.onFinish?.();
        });
        render(<ListasIndex {...props} />);

        await userEvent.click(
            screen.getByRole('button', { name: 'Eliminar Centro' }),
        );
        const dialogo = await screen.findByRole('alertdialog', {
            name: '¿Eliminar "Centro"?',
        });
        await userEvent.click(
            within(dialogo).getByRole('button', { name: 'Eliminar' }),
        );

        expect(inertia.delete).toHaveBeenCalledWith(
            '/barrios/5',
            expect.objectContaining({ errorBag: 'eliminar' }),
        );
        expect(avisos.mostrarAviso).toHaveBeenCalledWith({
            tipo: 'error',
            mensaje: '"Centro" está en uso.',
        });
    });
});

describe('RF-LIS-07 Barrios y veredas oficiales', () => {
    it('confirma y carga los oficiales del municipio con mapa', async () => {
        inertia.post.mockImplementation(
            (_url: string, _datos: unknown, o: Opciones) => o.onFinish?.(),
        );
        render(<ListasIndex {...props} />);

        expect(
            within(tarjeta(/Barrios y veredas/)).getByText(
                'Use los nombres del mapa para que cada registro aparezca en su barrio o vereda.',
            ),
        ).toBeInTheDocument();
        await userEvent.click(
            screen.getByRole('button', {
                name: 'Cargar los oficiales de San Martín',
            }),
        );
        const dialogo = await screen.findByRole('alertdialog', {
            name: 'Cargar barrios y veredas oficiales',
        });
        expect(
            within(dialogo).getByText(
                'Se agregarán los 45 barrios y las 28 veredas de San Martín con los mismos nombres del mapa. Los que ya existan no se repiten.',
            ),
        ).toBeInTheDocument();
        await userEvent.click(
            within(dialogo).getByRole('button', { name: 'Cargar' }),
        );

        expect(inertia.post).toHaveBeenCalledWith(
            '/barrios/oficiales',
            { municipio: 'Meta/San Martín' },
            expect.objectContaining({ errorBag: 'oficiales' }),
        );
    });

    it('sin municipios con mapa no hay botón', () => {
        render(<ListasIndex {...props} oficiales={[]} />);

        expect(
            screen.queryByRole('button', { name: /Cargar los oficiales/ }),
        ).not.toBeInTheDocument();
    });
});

describe('RF-LIS-08 Cargar puestos desde Excel', () => {
    it('el botón de la tarjeta de puestos abre la carga', async () => {
        render(<ListasIndex {...props} />);
        const tarjeta = screen.getByRole('region', {
            name: 'Puestos de votación (1)',
        });

        await userEvent.click(
            within(tarjeta).getByRole('button', { name: 'Cargar desde Excel' }),
        );

        expect(
            screen.getByRole('dialog', { name: 'Cargar puestos desde Excel' }),
        ).toBeVisible();
    });
});
