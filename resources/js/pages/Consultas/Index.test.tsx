import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import ConsultasIndex from '@/pages/Consultas/Index';
import ConsultasShow from '@/pages/Consultas/Show';
import type {
    ConsultaDetalle,
    FilaConsulta,
    PreguntaFormulario,
} from '@/types/consultas';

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
                setData: (valores: Datos) => setData(valores),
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
    preguntas: 5,
    por_revisar: 0,
    creada: '2026-10-10',
};

const plantilla: PreguntaFormulario[] = [
    {
        id: null,
        texto: '¿Por quién votaría?',
        opciones: ['Ana', 'Beto', 'En blanco'],
        principal: true,
    },
    {
        id: null,
        texto: 'Rango de edad',
        opciones: ['Joven', 'Mayor'],
        principal: false,
    },
];

function detalle(cambios: Partial<ConsultaDetalle> = {}): ConsultaDetalle {
    return {
        id: 7,
        nombre: 'Sondeo octubre',
        estado: 'abierta',
        preguntas: [
            {
                id: 1,
                texto: '¿Por quién votaría?',
                opciones: ['Ana', 'Beto'],
                principal: true,
            },
            {
                id: 2,
                texto: 'Rango de edad',
                opciones: ['Joven', 'Mayor'],
                principal: false,
            },
        ],
        opcion_campana: 'Ana',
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
                plantilla={plantilla}
            />,
        );

        expect(screen.getByText(/uso interno — no publicar/i)).toBeVisible();
        const item = screen.getByRole('listitem');
        expect(within(item).getByText('Cerrada')).toBeVisible();
        expect(item).toHaveTextContent(
            '1.250 de 2.000 consultas · 3 encuestador(es) · 5 pregunta(s) · Creada 2026-10-10',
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
                plantilla={plantilla}
            />,
        );

        expect(screen.getByText('Todavía no hay consultas.')).toBeVisible();
        expect(screen.getByRole('note')).toHaveTextContent(
            'Aún no hay encuestadores. Créelos en Usuarios con el rol "Encuestador".',
        );
    });

    it('dice cuántas hay por revisar y avisa de las que llegaron a una consulta eliminada', async () => {
        const usuario = userEvent.setup();
        render(
            <ConsultasIndex
                consultas={[{ ...fila, por_revisar: 2 }]}
                eliminadas={[{ id: 9, nombre: 'Vieja', por_revisar: 3 }]}
                hay_encuestadores
                plantilla={plantilla}
            />,
        );

        expect(screen.getByText('2 por revisar')).toBeVisible();
        expect(
            screen.getByText(
                'Llegaron 3 respuesta(s) de la consulta eliminada "Vieja".',
            ),
        ).toBeVisible();
        await usuario.click(
            screen.getByRole('button', { name: 'Restaurar consulta' }),
        );
        expect(inertia.router.post).toHaveBeenCalledWith(
            '/consultas/9/restaurar',
        );
    });

    it('"Nueva consulta" trae la plantilla, y se editan, agregan, ordenan y quitan preguntas', async () => {
        const usuario = userEvent.setup();
        render(
            <ConsultasIndex
                consultas={[]}
                hay_encuestadores
                plantilla={plantilla}
            />,
        );

        await usuario.click(
            screen.getByRole('button', { name: '+ Nueva consulta' }),
        );
        const opciones = screen.getByLabelText(
            'Opciones de la pregunta 1, una por línea',
        );
        expect(opciones).toHaveValue('Ana\nBeto\nEn blanco');
        expect(
            screen.getByText(
                'Las respuestas son anónimas: no pregunte datos que identifiquen a la persona.',
            ),
        ).toBeVisible();
        await usuario.type(screen.getByLabelText('Nombre'), 'Sondeo');
        await usuario.type(opciones, '\n\n  Carla  ');
        await usuario.selectOptions(
            screen.getByLabelText(/Opción de la campaña/),
            'Carla',
        );

        await usuario.click(
            screen.getByRole('button', { name: '+ Agregar pregunta' }),
        );
        await usuario.type(screen.getByLabelText('Pregunta 3'), '¿Parque?');
        await usuario.type(
            screen.getByLabelText('Opciones de la pregunta 3, una por línea'),
            'Sí\nNo',
        );
        await usuario.click(
            screen.getByRole('button', { name: 'Subir la pregunta 3' }),
        );
        await usuario.click(
            screen.getByRole('button', { name: 'Quitar la pregunta 3' }),
        );
        await usuario.click(screen.getByRole('button', { name: 'Crear' }));

        expect(inertia.enviado).toHaveBeenCalledWith('post', '/consultas', {
            nombre: 'Sondeo',
            preguntas: [
                {
                    id: null,
                    texto: '¿Por quién votaría?',
                    opciones: ['Ana', 'Beto', 'En blanco', 'Carla'],
                    principal: true,
                },
                {
                    id: null,
                    texto: '¿Parque?',
                    opciones: ['Sí', 'No'],
                    principal: false,
                },
            ],
            opcion_campana: 'Carla',
        });
    });

    it('marcar otra pregunta como principal desmarca la anterior y borra la opción de la campaña', async () => {
        const usuario = userEvent.setup();
        render(
            <ConsultasIndex
                consultas={[]}
                hay_encuestadores
                plantilla={plantilla}
            />,
        );

        await usuario.click(
            screen.getByRole('button', { name: '+ Nueva consulta' }),
        );
        await usuario.selectOptions(
            screen.getByLabelText(/Opción de la campaña/),
            'Ana',
        );
        const [primera, segunda] = screen.getAllByRole('checkbox', {
            name: 'Pregunta principal',
        });
        await usuario.click(segunda as HTMLElement);

        expect(primera).not.toBeChecked();
        expect(segunda).toBeChecked();
        expect(screen.getByLabelText(/Opción de la campaña/)).toHaveValue('');
        expect(
            within(screen.getByLabelText(/Opción de la campaña/)).getByRole(
                'option',
                { name: 'Mayor' },
            ),
        ).toBeInTheDocument();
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
            preguntas: [
                {
                    id: 1,
                    texto: '¿Por quién votaría?',
                    opciones: ['Ana', 'Beto'],
                    principal: true,
                },
                {
                    id: 2,
                    texto: 'Rango de edad',
                    opciones: ['Joven', 'Mayor'],
                    principal: false,
                },
            ],
            opcion_campana: 'Ana',
        });

        await usuario.click(
            screen.getByRole('button', { name: 'Cerrar consulta' }),
        );
        const dialogo = screen.getByRole('alertdialog');
        expect(dialogo).toHaveTextContent(
            'Los encuestadores ya no podrán enviar respuestas. Las que tengan guardadas sin enviar llegarán como "por revisar". Los resultados se conservan.',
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

    it('con respuestas avisa de la regla, no deja cambiar el texto ni quitar o agregar preguntas, ni eliminar', () => {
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
            'La consulta ya tiene respuestas: puede agregar opciones y reordenar, pero no cambiar ni quitar lo existente, ni agregar preguntas.',
        );
        expect(screen.getByLabelText('Pregunta 1')).toBeDisabled();
        expect(
            screen.queryByRole('button', { name: 'Quitar la pregunta 1' }),
        ).toBeNull();
        expect(
            screen.queryByRole('button', { name: '+ Agregar pregunta' }),
        ).toBeNull();
        expect(
            screen.getByRole('button', { name: 'Bajar la pregunta 1' }),
        ).toBeEnabled();
        expect(
            screen.queryByRole('button', { name: 'Eliminar consulta' }),
        ).toBeNull();
        expect(
            screen.getByRole('button', { name: 'Reabrir consulta' }),
        ).toBeVisible();
    });
});
