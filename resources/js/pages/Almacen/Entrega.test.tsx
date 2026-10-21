import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import AlmacenEntrega from '@/pages/Almacen/Entrega';
import type { PersonaBuscada } from '@/types/almacen';

const inertia = vi.hoisted(() => ({ post: vi.fn() }));
const enviado = vi.hoisted(() => ({ post: vi.fn(), transformar: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => (
        <a href={href}>{children}</a>
    ),
    router: inertia,
    usePage: () => ({ props: { errors: {} } }),
    useForm: <T extends object>(inicial: T) => {
        const [data, setDatos] = useState(inicial);

        return {
            data,
            errors: {},
            processing: false,
            setData: (campo: keyof T | T, valor?: unknown) =>
                setDatos((actual) =>
                    typeof campo === 'object'
                        ? campo
                        : { ...actual, [campo]: valor },
                ),
            transform: (fn: (d: T) => object) => enviado.transformar(fn(data)),
            post: enviado.post,
            reset: vi.fn(),
        };
    },
}));

const persona = (cambios: Partial<PersonaBuscada>): PersonaBuscada => ({
    busqueda: 'marca-de-prueba',
    cedula: '1234',
    encontrada: true,
    tipo: 'usuario',
    nombre: 'Luis Rojas',
    etiqueta: 'Usuario · Líder',
    lugar: 'El Prado · San Martín (Meta)',
    tenencias: [],
    ...cambios,
});

const props = {
    insumos: [
        { id: 1, nombre: 'Afiches', unidad: 'unidades', existencia: 100 },
        { id: 2, nombre: 'Gorras', unidad: 'unidades', existencia: 4 },
    ],
    hoy: '2026-10-21',
    barrios: [],
    municipio_predeterminado: 10,
    municipios: [{ id: 10, departamento: 'Meta', nombre: 'San Martín' }],
};

describe('RF-ALM-05, RF-ALM-06 · Entregar', () => {
    beforeEach(() => {
        vi.clearAllMocks();
    });

    it('sin buscar solo pide la cédula; buscar envía la cédula y conserva el formulario', async () => {
        render(<AlmacenEntrega {...props} persona={null} />);

        expect(
            screen.queryByRole('button', { name: 'Guardar entrega' }),
        ).not.toBeInTheDocument();

        await userEvent.type(
            screen.getByLabelText('Cédula de quien recibe o devuelve'),
            '1234',
        );
        await userEvent.click(screen.getByRole('button', { name: 'Buscar' }));

        expect(inertia.post).toHaveBeenCalledWith(
            '/almacen/persona',
            { cedula: '1234', pantalla: 'entrega' },
            expect.objectContaining({ preserveState: true }),
        );
    });

    it('la persona encontrada se muestra sin campos para escribirla', () => {
        render(<AlmacenEntrega {...props} persona={persona({})} />);

        expect(screen.getByText('Luis Rojas')).toBeInTheDocument();
        expect(
            screen.getByText('Usuario · Líder · El Prado · San Martín (Meta)'),
        ).toBeInTheDocument();
        expect(
            screen.queryByLabelText('Nombre completo'),
        ).not.toBeInTheDocument();
    });

    it('si la cédula no aparece pide nombre y teléfono, y envía la cédula buscada con las líneas', async () => {
        render(
            <AlmacenEntrega
                {...props}
                persona={persona({
                    cedula: '999',
                    encontrada: false,
                    tipo: null,
                    nombre: null,
                    etiqueta: null,
                    lugar: null,
                })}
            />,
        );

        expect(
            screen.getByText(
                'La cédula 999 no está registrada. Escriba los datos de la persona.',
            ),
        ).toBeInTheDocument();
        await userEvent.type(
            screen.getByLabelText('Nombre completo'),
            'Ana Externa',
        );
        await userEvent.type(screen.getByLabelText('Teléfono'), '3001234567');
        await userEvent.selectOptions(screen.getByLabelText('Insumo 1'), '2');
        expect(
            screen.getByRole('option', { name: 'Gorras (quedan 4 unidades)' }),
        ).toBeInTheDocument();
        await userEvent.type(screen.getByLabelText('Cantidad 1'), '3');
        await userEvent.click(
            screen.getByRole('button', { name: 'Guardar entrega' }),
        );

        expect(enviado.transformar).toHaveBeenCalledWith(
            expect.objectContaining({
                busqueda: 'marca-de-prueba',
                cedula: '999',
                nombre: 'Ana Externa',
                telefono: '3001234567',
                lineas: [{ insumo_id: 2, cantidad: 3 }],
            }),
        );
        expect(enviado.post).toHaveBeenCalledWith(
            '/almacen/entregas',
            expect.anything(),
        );
    });

    it('un insumo ya elegido no se ofrece en otra línea', async () => {
        render(<AlmacenEntrega {...props} persona={persona({})} />);

        await userEvent.selectOptions(screen.getByLabelText('Insumo 1'), '1');
        await userEvent.click(
            screen.getByRole('button', { name: '+ Agregar insumo' }),
        );

        const segunda = screen.getByLabelText('Insumo 2');
        expect(segunda.querySelectorAll('option')).toHaveLength(2);
        expect(
            screen.queryByRole('button', { name: '+ Agregar insumo' }),
        ).not.toBeInTheDocument();
    });
});
