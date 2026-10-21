import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import FichaLiderModal from '@/components/usuarios/ficha-lider';
import type { CatalogosFicha, FichaLider } from '@/types/usuarios';

type Datos = Record<string, unknown>;

const inertia = vi.hoisted(() => ({
    put: vi.fn(),
    router: { post: vi.fn(), delete: vi.fn(), reload: vi.fn() },
}));

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Link: ({ children }: { children: ReactNode }) => <>{children}</>,
        router: inertia.router,
        usePage: () => ({ props: { app: { autorizacion_datos: true } } }),
        useForm: (inicial: Datos) => {
            const [data, setData] = useState(inicial);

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
                put: (url: string, visita: { onSuccess?: () => void }) => {
                    inertia.put(url, data);
                    visita.onSuccess?.();
                },
            };
        },
    };
});

const ficha: FichaLider = {
    id: 7,
    codigo: 'L-001',
    nombre: 'Ana María Pérez',
    rol: 'lider',
    rol_etiqueta: 'Líder',
    telefono: '3001234567',
    cedula: '1122334',
    municipio_id: 10,
    municipio: 'San Martín (Meta)',
    departamento: 'Meta',
    puesto_id: 1,
    puesto_texto: null,
    puesto: 'Colegio Central',
    mesa: '4',
    barrio_id: 5,
    barrio_texto: null,
    barrio: 'Centro',
    tiene_foto: false,
    autorizacion_datos: true,
    activo: true,
    ficha_actualizada: '2026-10-16T15:00:00Z',
    ultimo_acceso: null,
    creado: '2026-10-01T15:00:00Z',
    coordinador: { codigo: 'C-001', nombre: 'Carla Gómez' },
    estadisticas: {
        registros: 12,
        sin_mesa: 2,
        duplicados: 1,
        ultimo_registro: '2026-10-15T15:00:00Z',
    },
    como_referido: [],
};

const catalogos: CatalogosFicha = {
    puestos: [
        { id: 1, nombre: 'Colegio Central', municipio_id: 10, mesas: 12 },
    ],
    barrios: [{ id: 5, nombre: 'Centro', municipio_id: 10 }],
    municipio_predeterminado: 10,
};

const municipios = [{ id: 10, departamento: 'Meta', nombre: 'San Martín' }];

function pintar(cambios: Partial<FichaLider> = {}, lectura = false) {
    return render(
        <FichaLiderModal
            ficha={{ ...ficha, ...cambios }}
            catalogos={catalogos}
            municipios={municipios}
            lectura={lectura}
            onCerrar={vi.fn()}
        />,
    );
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

describe('Ficha del líder (RF-FIC-02…04)', () => {
    it('muestra el encabezado, las iniciales sin foto y las cifras', () => {
        pintar();

        expect(
            screen.getByRole('dialog', { name: 'Ficha de líder' }),
        ).toBeInTheDocument();
        expect(screen.getByText('L-001 · Ana María Pérez')).toBeInTheDocument();
        expect(
            screen.getByText('Líder · Coordinador: C-001 · Carla Gómez'),
        ).toBeInTheDocument();
        expect(screen.getByText('AP')).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Tomar o subir foto' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'Quitar foto' }),
        ).not.toBeInTheDocument();
        expect(screen.getByText('Registros').nextSibling).toHaveTextContent(
            '12',
        );
        expect(
            screen.getByText('Último registro').nextSibling,
        ).toHaveTextContent('15/10/26');
        expect(
            screen.getByText('Último ingreso').nextSibling,
        ).toHaveTextContent('nunca');
        expect(
            screen.getByText('Ficha actualizada el 16/10/2026.'),
        ).toBeInTheDocument();
    });

    it('con foto la muestra privada desde la app y ofrece cambiarla o quitarla con confirmación', async () => {
        pintar({ tiene_foto: true });

        expect(
            screen.getByRole('img', { name: 'Foto de Ana María Pérez' }),
        ).toHaveAttribute('src', '/usuarios/7/foto?v=0');
        await userEvent.click(
            screen.getByRole('button', { name: 'Quitar foto' }),
        );

        const confirmar = screen.getByRole('alertdialog', {
            name: 'Quitar foto',
        });
        expect(
            within(confirmar).getByText('¿Eliminar la foto de esta ficha?'),
        ).toBeInTheDocument();
    });

    it('la cámara pide la frontal y solo imágenes', () => {
        pintar();

        const entrada = document.querySelector('input[type="file"]');
        expect(entrada).toHaveAttribute('capture', 'user');
        expect(entrada).toHaveAttribute('accept', 'image/*');
    });

    it('avisa si la cédula también aparece como referido de otros líderes', () => {
        pintar({
            como_referido: [
                { codigo: 'L-002', nombre: 'Beto Ruiz' },
                { codigo: 'C-002', nombre: 'Ciro Vega' },
            ],
        });

        expect(
            screen.getByText(
                'Esta cédula también aparece como referido de: L-002 · Beto Ruiz; C-002 · Ciro Vega.',
            ),
        ).toBeInTheDocument();
    });

    it('guarda la ficha y vuelve a pedirla', async () => {
        pintar();

        await userEvent.clear(screen.getByLabelText(/^Mesa/));
        await userEvent.type(screen.getByLabelText(/^Mesa/), '9');
        await userEvent.click(
            screen.getByRole('button', { name: 'Guardar ficha' }),
        );

        expect(inertia.put).toHaveBeenCalledWith(
            '/usuarios/7/ficha',
            expect.objectContaining({
                mesa: '9',
                cedula: '1122334',
                barrio_id: 5,
                autorizacion_datos: true,
            }),
        );
        expect(inertia.router.reload).toHaveBeenCalledWith({
            only: ['ficha', 'catalogosFicha', 'municipios'],
            data: { ficha: 7 },
        });
    });

    it('un archivo que no es imagen avisa y no se envía', async () => {
        pintar();
        const entrada = document.querySelector(
            'input[type="file"]',
        ) as HTMLInputElement;

        await userEvent.upload(
            entrada,
            new File(['x'], 'a.pdf', { type: 'application/pdf' }),
            { applyAccept: false },
        );

        expect(inertia.router.post).not.toHaveBeenCalled();
    });
});

describe('Ficha en solo lectura (candidato, RF-CAN-02)', () => {
    it('muestra los datos como texto, sin botones de foto ni guardar', () => {
        pintar({ tiene_foto: true }, true);

        const dialogo = screen.getByRole('dialog', { name: 'Ficha de líder' });

        expect(screen.getByText('Cédula').nextSibling).toHaveTextContent(
            '1122334',
        );
        expect(screen.getByText('Puesto').nextSibling).toHaveTextContent(
            'Colegio Central',
        );
        expect(
            screen.getByText('Barrio / vereda').nextSibling,
        ).toHaveTextContent('Centro');
        expect(
            screen.getByText('Autorización de datos').nextSibling,
        ).toHaveTextContent('Sí');
        expect(screen.getByAltText('Foto de Ana María Pérez')).toBeVisible();
        expect(within(dialogo).queryByRole('textbox')).not.toBeInTheDocument();
        expect(
            within(dialogo)
                .getAllByRole('button')
                .map((b) => b.textContent),
        ).toEqual(
            expect.not.arrayContaining([
                'Guardar ficha',
                'Cambiar foto',
                'Quitar foto',
            ]),
        );
        expect(
            screen.getAllByRole('button', { name: 'Cerrar' }).length,
        ).toBeGreaterThan(0);
    });
});

describe('Ficha de quien no registra personas (2026-10-21)', () => {
    it('el almacenista solo muestra el último ingreso, sin cifras de registros', () => {
        pintar({
            rol: 'almacenista',
            rol_etiqueta: 'Almacenista',
            coordinador: null,
        });

        expect(
            screen.getByRole('dialog', { name: 'Ficha de almacenista' }),
        ).toBeInTheDocument();
        expect(screen.getByText('Último ingreso')).toBeInTheDocument();
        expect(screen.queryByText('Registros')).not.toBeInTheDocument();
        expect(screen.queryByText('Duplicados')).not.toBeInTheDocument();
        expect(screen.getByLabelText('Cédula')).toBeInTheDocument();
    });
});
