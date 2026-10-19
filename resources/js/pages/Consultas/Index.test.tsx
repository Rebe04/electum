import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import ConsultasIndex from '@/pages/Consultas/Index';
import ConsultasShow from '@/pages/Consultas/Show';
import type { ConsultaDetalle, FilaConsulta } from '@/types/consultas';

type Datos = Record<string, unknown>;

const inertia = vi.hoisted(() => ({
    router: { get: vi.fn(), post: vi.fn(), delete: vi.fn() },
    enviado: vi.fn(),
}));

vi.mock('@inertiajs/react', async () => {
    const { useRef, useState } = await import('react');

    return {
        Head: () => null,
        Link: ({
            href,
            children,
            preserveScroll: _p,
            ...resto
        }: {
            href: string;
            children: ReactNode;
            preserveScroll?: boolean;
        }) => (
            <a href={href} {...resto}>
                {children}
            </a>
        ),
        router: inertia.router,
        usePage: () => ({ props: { auth: { can: {} } } }),
        useForm: (inicial: Datos) => {
            const [data, setData] = useState(inicial);
            const transformar = useRef((d: Datos) => d);
            const enviar = (metodo: string) => (url: string) =>
                inertia.enviado(metodo, url, transformar.current(data));

            return {
                data,
                errors: {},
                processing: false,
                setData: (campo: string, valor: unknown) =>
                    setData((previo) => ({ ...previo, [campo]: valor })),
                transform: (f: (d: Datos) => Datos) => {
                    transformar.current = f;
                },
                post: enviar('post'),
                put: enviar('put'),
            };
        },
    };
});

const fila: FilaConsulta = {
    id: 7,
    nombre: 'Sondeo octubre',
    estado: 'cerrada',
    recibidas: 1250,
    meta: 2000,
    encuestadores: 3,
    creada: '2026-10-10',
};

const iniciales = {
    candidatos: ['Ana', 'Beto', 'En blanco', 'No sabe / No responde'],
    problemas: ['Empleo', 'Vías'],
};

function detalle(cambios: Partial<ConsultaDetalle> = {}): ConsultaDetalle {
    return {
        id: 7,
        nombre: 'Sondeo octubre',
        estado: 'abierta',
        candidatos: ['Ana', 'Beto'],
        problemas: ['Empleo', 'Vías'],
        candidato_propio: 'Ana',
        creada: '2026-10-10',
        tiene_respuestas: false,
        ...cambios,
    };
}

beforeEach(() => {
    vi.clearAllMocks();
    window.localStorage.clear();
    // Escritorio: el modal es un Dialog centrado.
    window.matchMedia = vi.fn().mockImplementation((q: string) => ({
        matches: true,
        media: q,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
    }));
});

describe('Consultas/Index (RF-CON-02, RF-CON-03)', () => {
    it('muestra el sello, cada consulta con sus cifras y abre en la última pestaña usada', () => {
        window.localStorage.setItem('consultas.pestana', 'resultados');
        render(
            <ConsultasIndex
                consultas={[fila]}
                hay_encuestadores
                iniciales={iniciales}
            />,
        );

        expect(screen.getByText(/uso interno — no publicar/i)).toBeVisible();
        const item = screen.getByRole('listitem');
        expect(within(item).getByText('Cerrada')).toBeVisible();
        expect(item).toHaveTextContent(
            '1.250 de 2.000 consultas · 3 encuestador(es) · Creada 2026-10-10',
        );
        expect(
            within(item).getByRole('link', { name: 'Abrir' }),
        ).toHaveAttribute('href', '/consultas/7?pestana=resultados');
        expect(screen.queryByText(/aún no hay encuestadores/i)).toBeNull();
    });

    it('sin consultas ni encuestadores lo dice', () => {
        render(
            <ConsultasIndex
                consultas={[]}
                hay_encuestadores={false}
                iniciales={iniciales}
            />,
        );

        expect(screen.getByText('Todavía no hay consultas.')).toBeVisible();
        expect(screen.getByRole('note')).toHaveTextContent(
            'Aún no hay encuestadores. Créelos en Usuarios con el rol "Encuestador".',
        );
    });

    it('"Nueva consulta" propone los valores iniciales y envía las listas línea por línea', async () => {
        const usuario = userEvent.setup();
        render(
            <ConsultasIndex
                consultas={[]}
                hay_encuestadores
                iniciales={iniciales}
            />,
        );

        await usuario.click(
            screen.getByRole('button', { name: '+ Nueva consulta' }),
        );
        const candidatos = screen.getByLabelText(/^Candidatos/);
        expect(candidatos).toHaveValue(
            'Ana\nBeto\nEn blanco\nNo sabe / No responde',
        );
        await usuario.type(screen.getByLabelText('Nombre'), 'Sondeo');
        await usuario.type(candidatos, '\n\n  Carla  ');
        await usuario.selectOptions(
            screen.getByLabelText(/Candidato de la campaña/),
            'Carla',
        );
        await usuario.click(screen.getByRole('button', { name: 'Crear' }));

        expect(inertia.enviado).toHaveBeenCalledWith('post', '/consultas', {
            nombre: 'Sondeo',
            candidatos: [
                'Ana',
                'Beto',
                'En blanco',
                'No sabe / No responde',
                'Carla',
            ],
            problemas: ['Empleo', 'Vías'],
            candidato_propio: 'Carla',
        });
    });
});

describe('Consultas/Show (RF-CON-02…04)', () => {
    it('muestra las 5 pestañas, marca la actual y la recuerda', () => {
        render(<ConsultasShow pestana="metas" consulta={detalle()} />);

        const pestanas = screen.getAllByRole('link', {
            name: /Trabajo de campo|Resultados|Mapa|Barrios y metas|Configuración/,
        });
        expect(pestanas.map((p) => p.textContent)).toEqual([
            'Trabajo de campo',
            'Resultados',
            'Mapa',
            'Barrios y metas',
            'Configuración',
        ]);
        expect(
            screen.getByRole('link', { name: 'Barrios y metas' }),
        ).toHaveAttribute('aria-current', 'page');
        expect(window.localStorage.getItem('consultas.pestana')).toBe('metas');
    });

    it('Resultados y Mapa conservan los filtros al pasar de una a otra', () => {
        render(
            <ConsultasShow
                pestana="resultados"
                consulta={detalle()}
                filtros={{ barrio: 4, desde: '2026-10-01', hasta: null }}
            />,
        );

        expect(screen.getByRole('link', { name: 'Mapa' })).toHaveAttribute(
            'href',
            '/consultas/7?pestana=mapa&barrio=4&desde=2026-10-01',
        );
        expect(
            screen.getByRole('link', { name: 'Configuración' }),
        ).toHaveAttribute('href', '/consultas/7?pestana=configuracion');
    });

    it('Configuración guarda los cambios y cierra la consulta tras confirmar', async () => {
        const usuario = userEvent.setup();
        render(<ConsultasShow pestana="configuracion" consulta={detalle()} />);

        await usuario.click(
            screen.getByRole('button', { name: 'Guardar cambios' }),
        );
        expect(inertia.enviado).toHaveBeenCalledWith('put', '/consultas/7', {
            nombre: 'Sondeo octubre',
            candidatos: ['Ana', 'Beto'],
            problemas: ['Empleo', 'Vías'],
            candidato_propio: 'Ana',
        });

        await usuario.click(
            screen.getByRole('button', { name: 'Cerrar consulta' }),
        );
        const dialogo = screen.getByRole('alertdialog');
        expect(dialogo).toHaveTextContent(
            'Los encuestadores ya no podrán enviar respuestas. Los resultados se conservan.',
        );
        await usuario.click(
            within(dialogo).getByRole('button', { name: 'Cerrar consulta' }),
        );
        expect(inertia.router.post).toHaveBeenCalledWith(
            '/consultas/7/estado',
            { estado: 'cerrada' },
            expect.anything(),
        );
    });

    it('con respuestas avisa de la regla de opciones y no ofrece eliminar', () => {
        render(
            <ConsultasShow
                pestana="configuracion"
                consulta={detalle({
                    tiene_respuestas: true,
                    estado: 'cerrada',
                })}
            />,
        );

        expect(screen.getByRole('note')).toHaveTextContent(
            'La consulta ya tiene respuestas: puede agregar opciones, pero no quitar ni renombrar las existentes.',
        );
        expect(
            screen.queryByRole('button', { name: 'Eliminar consulta' }),
        ).toBeNull();
        expect(
            screen.getByRole('button', { name: 'Reabrir consulta' }),
        ).toBeVisible();
    });
});
