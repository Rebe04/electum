import { act, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import UsuariosIndex from '@/pages/Usuarios/Index';
import type { CredencialCreada, FilaUsuario } from '@/types/usuarios';

type Opciones = {
    onFinish?: () => void;
    onSuccess?: () => void;
    onFlash?: (flash: { creados?: CredencialCreada[] }) => void;
};

const inertia = vi.hoisted(() => ({
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    reload: vi.fn(),
}));
const formulario = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    post: vi.fn(),
    put: vi.fn(),
}));
const sesion = vi.hoisted(() => ({ administrar: true, lectura: false }));
const descarga = vi.hoisted(() => ({ descargarCredenciales: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: inertia,
    usePage: () => ({
        props: {
            app: { autorizacion_datos: true },
            auth: {
                can: {
                    supervisar: !sesion.lectura,
                    administrar: sesion.administrar,
                    'ver-todo': sesion.administrar || sesion.lectura,
                    'solo-lectura': sesion.lectura,
                },
            },
        },
    }),
    useForm: <T,>(datos: T) => ({
        data: datos,
        errors: formulario.errors,
        processing: false,
        setData: vi.fn(),
        post: formulario.post,
        put: formulario.put,
        transform: vi.fn(),
        reset: vi.fn(),
        clearErrors: vi.fn(),
    }),
}));
vi.mock('@/lib/credenciales', () => descarga);

const ana: FilaUsuario = {
    id: 5,
    codigo: 'L-001',
    nombre: 'Ana Pérez',
    usuario: 'L-001',
    telefono: '3001234567',
    correo: null,
    rol: 'lider',
    rol_etiqueta: 'Líder',
    activo: false,
    coordinador: { codigo: 'C-001', nombre: 'Carla Gómez' },
    ultimo_acceso: null,
    cambiar_clave: true,
    bloqueado: true,
    registros: 2,
    lideres: 0,
    tiene_ficha: false,
    ficha_pendiente: true,
    tiene_foto: false,
    puede: {
        editar: false,
        restablecer: true,
        cerrar_sesiones: false,
        estado: false,
        ficha: false,
    },
};

const carla: FilaUsuario = {
    ...ana,
    id: 6,
    codigo: 'C-001',
    nombre: 'Carla Gómez',
    usuario: 'C-001',
    telefono: null,
    rol: 'coordinador',
    rol_etiqueta: 'Coordinador',
    activo: true,
    coordinador: null,
    ultimo_acceso: '2026-10-15T13:30:00Z',
    cambiar_clave: false,
    bloqueado: false,
    registros: 0,
    lideres: 3,
    ficha_pendiente: false,
    puede: {
        editar: true,
        restablecer: true,
        cerrar_sesiones: true,
        estado: false,
        ficha: true,
    },
};

const props = {
    filas: [carla, ana],
    filtros: {
        q: '',
        rol: null,
        coordinador: null,
        activo: false,
        pendientes: false,
    },
    catalogosFicha: {
        puestos: [
            { id: 1, nombre: 'Colegio Central', municipio_id: 10, mesas: 12 },
        ],
        barrios: [{ id: 5, nombre: 'Centro', municipio_id: 10 }],
        municipio_predeterminado: 10,
    },
    municipios: [{ id: 10, departamento: 'Meta', nombre: 'San Martín' }],
    siguiente: {
        lider: 'L-002',
        coordinador: 'C-002',
        encuestador: 'E-001',
        almacenista: 'ALM-001',
        coordinador_agenda: 'AG-001',
        candidato: 'CAN-001',
        admin: 'A-002',
    },
    coordinadores: [
        { id: 6, codigo: 'C-001', nombre: 'Carla Gómez', activo: true },
    ],
};

const creados: CredencialCreada[] = [
    {
        codigo: 'L-002',
        nombre: 'Beto Ruiz',
        rol: 'Líder',
        usuario: 'L-002',
        clave: 'abcde-23456',
    },
    {
        codigo: 'L-003',
        nombre: 'Darío Mora',
        rol: 'Líder',
        usuario: 'L-003',
        clave: 'fghjk-23456',
    },
];

function fila(nombre: string) {
    return screen.getByRole('listitem', { name: nombre });
}

beforeEach(() => {
    vi.clearAllMocks();
    sesion.administrar = true;
    sesion.lectura = false;
    formulario.errors = {};
    window.matchMedia = vi.fn().mockImplementation((q: string) => ({
        matches: true,
        media: q,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
    }));
});

describe('RF-USU-02 Listado', () => {
    it('el admin ve las acciones de alta y los filtros', () => {
        render(<UsuariosIndex {...props} />);

        expect(
            screen.getByRole('heading', { name: 'Usuarios' }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: '+ Nuevo usuario' }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Carga masiva' }),
        ).toBeInTheDocument();
        expect(screen.getByLabelText('Buscar')).toBeInTheDocument();
        expect(screen.getByLabelText('Rol')).toBeInTheDocument();
        expect(screen.getByLabelText('Coordinador')).toBeInTheDocument();
        expect(screen.getByLabelText('Solo activos')).toBeInTheDocument();
    });

    it('el candidato ve Usuarios con filtros, sin altas (RF-CAN-02)', () => {
        sesion.administrar = false;
        sesion.lectura = true;
        render(<UsuariosIndex {...props} siguiente={null} />);

        expect(
            screen.getByRole('heading', { name: 'Usuarios' }),
        ).toBeInTheDocument();
        expect(screen.getByLabelText('Buscar')).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: '+ Nuevo usuario' }),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'Carga masiva' }),
        ).not.toBeInTheDocument();
    });

    it('el coordinador ve "Mis líderes" sin filtros ni altas', () => {
        sesion.administrar = false;
        render(<UsuariosIndex {...props} filas={[]} siguiente={null} />);

        expect(
            screen.getByRole('heading', { name: 'Mis líderes' }),
        ).toBeInTheDocument();
        expect(screen.queryByLabelText('Buscar')).not.toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: '+ Nuevo usuario' }),
        ).not.toBeInTheDocument();
        expect(
            screen.getByText('Aún no tiene líderes asignados.'),
        ).toBeInTheDocument();
    });

    it('sin filas, el admin ve que no hay usuarios con esos filtros', () => {
        render(<UsuariosIndex {...props} filas={[]} />);

        expect(
            screen.getByText('No hay usuarios con estos filtros.'),
        ).toBeInTheDocument();
    });

    it('cada fila muestra sus chips y sus datos', () => {
        render(<UsuariosIndex {...props} />);

        const filaAna = within(fila('L-001 · Ana Pérez'));
        for (const texto of [
            'Líder',
            'Inactivo',
            'Bloqueado',
            'Sin primer ingreso',
            'Ficha pendiente',
            'Usuario: L-001',
            'Tel. 3001234567',
            'Coord. C-001 · Carla Gómez',
            '2 registro(s)',
            'Último acceso: nunca',
        ]) {
            expect(filaAna.getByText(texto)).toBeInTheDocument();
        }

        const filaCarla = within(fila('C-001 · Carla Gómez'));
        expect(
            filaCarla.getByText('3 líder(es) asignados'),
        ).toBeInTheDocument();
        expect(
            filaCarla.getByText(/^Último acceso: 15\/10\/2026/),
        ).toBeInTheDocument();
        expect(filaCarla.queryByText('Inactivo')).not.toBeInTheDocument();
        expect(
            filaCarla.queryByText('Ficha pendiente'),
        ).not.toBeInTheDocument();
    });

    it('filtrar por fichas pendientes actualiza la URL', async () => {
        render(<UsuariosIndex {...props} />);

        await userEvent.click(screen.getByLabelText('Solo fichas pendientes'));

        expect(inertia.get).toHaveBeenCalledWith(
            '/usuarios',
            { pendientes: '1' },
            expect.objectContaining({ preserveState: true, replace: true }),
        );
    });

    it('cada fila muestra solo las acciones que permite el servidor', () => {
        render(<UsuariosIndex {...props} />);

        const filaAna = within(fila('L-001 · Ana Pérez'));
        expect(
            filaAna.getByRole('button', {
                name: 'Restablecer contraseña de L-001',
            }),
        ).toBeInTheDocument();
        expect(
            filaAna.queryByRole('button', { name: /Editar/ }),
        ).not.toBeInTheDocument();
        expect(
            filaAna.queryByRole('button', { name: /Cerrar sesiones/ }),
        ).not.toBeInTheDocument();

        const filaCarla = within(fila('C-001 · Carla Gómez'));
        expect(
            filaCarla.getByRole('button', { name: 'Editar C-001' }),
        ).toBeInTheDocument();
        expect(
            filaCarla.getByRole('button', { name: 'Cerrar sesiones de C-001' }),
        ).toBeInTheDocument();
    });

    it('filtrar por rol actualiza la URL', async () => {
        render(<UsuariosIndex {...props} />);

        await userEvent.selectOptions(screen.getByLabelText('Rol'), 'lider');

        expect(inertia.get).toHaveBeenCalledWith(
            '/usuarios',
            { rol: 'lider' },
            expect.objectContaining({ preserveState: true, replace: true }),
        );
    });
});

describe('RF-USU-06 y RF-USU-07 Acciones', () => {
    it('restablecer pide confirmación y luego envía', async () => {
        inertia.post.mockImplementation(
            (_url: string, _datos: unknown, o: Opciones) => o.onFinish?.(),
        );
        render(<UsuariosIndex {...props} />);

        await userEvent.click(
            screen.getByRole('button', {
                name: 'Restablecer contraseña de L-001',
            }),
        );
        const dialogo = await screen.findByRole('alertdialog');
        expect(
            within(dialogo).getByText(
                'Se generará una contraseña temporal para L-001 · Ana Pérez y se cerrarán sus sesiones abiertas.',
            ),
        ).toBeInTheDocument();
        await userEvent.click(
            within(dialogo).getByRole('button', { name: 'Restablecer' }),
        );

        expect(inertia.post).toHaveBeenCalledWith(
            '/usuarios/5/restablecer-clave',
            {},
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('desactivar a otro administrador pide confirmación y envía el estado nuevo (RF-USU-09)', async () => {
        inertia.put.mockImplementation(
            (_url: string, _datos: unknown, o: Opciones) => o.onFinish?.(),
        );
        const otroAdmin: FilaUsuario = {
            ...carla,
            id: 9,
            codigo: 'A-002',
            nombre: 'Marta Ruiz',
            rol: 'admin',
            rol_etiqueta: 'Administrador',
            puede: {
                editar: false,
                restablecer: false,
                cerrar_sesiones: true,
                estado: true,
                ficha: false,
            },
        };
        render(<UsuariosIndex {...props} filas={[otroAdmin, ana]} />);

        expect(
            screen.queryByRole('button', { name: 'Editar A-002' }),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: /Desactivar a L-001/ }),
        ).not.toBeInTheDocument();

        await userEvent.click(
            screen.getByRole('button', { name: 'Desactivar a A-002' }),
        );
        const dialogo = await screen.findByRole('alertdialog');
        expect(
            within(dialogo).getByText(
                'A-002 · Marta Ruiz ya no podrá ingresar y se cerrarán sus sesiones abiertas.',
            ),
        ).toBeInTheDocument();
        await userEvent.click(
            within(dialogo).getByRole('button', { name: 'Desactivar' }),
        );

        expect(inertia.put).toHaveBeenCalledWith(
            '/usuarios/9/estado',
            { activo: false },
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('cerrar sesiones envía sin más pasos', async () => {
        render(<UsuariosIndex {...props} />);

        await userEvent.click(
            screen.getByRole('button', { name: 'Cerrar sesiones de C-001' }),
        );

        expect(inertia.post).toHaveBeenCalledWith(
            '/usuarios/6/cerrar-sesiones',
            {},
            expect.objectContaining({ preserveScroll: true }),
        );
    });
});

describe('RF-USU-03 y RF-USU-05 Formulario', () => {
    it('al crear, el código sugiere el siguiente del rol', async () => {
        render(<UsuariosIndex {...props} />);

        await userEvent.click(
            screen.getByRole('button', { name: '+ Nuevo usuario' }),
        );
        const dialogo = await screen.findByRole('dialog', {
            name: 'Nuevo usuario',
        });

        expect(within(dialogo).getByLabelText(/Código/)).toHaveAttribute(
            'placeholder',
            'L-002',
        );
        expect(
            within(dialogo).queryByLabelText(/Usuario activo/),
        ).not.toBeInTheDocument();
    });

    it('al crear un líder pide también los datos de la ficha (RF-USU-03)', async () => {
        render(<UsuariosIndex {...props} />);

        await userEvent.click(
            screen.getByRole('button', { name: '+ Nuevo usuario' }),
        );
        const dialogo = await screen.findByRole('dialog', {
            name: 'Nuevo usuario',
        });

        expect(inertia.reload).toHaveBeenCalledWith({
            only: ['catalogosFicha', 'municipios'],
        });
        expect(
            within(dialogo).getByRole('heading', { name: 'Datos de la ficha' }),
        ).toBeInTheDocument();
        expect(
            within(dialogo).getByText(
                'La foto se agrega después desde la ficha.',
            ),
        ).toBeInTheDocument();
        for (const campo of ['Teléfono', 'Cédula', 'Mesa', 'Barrio o vereda']) {
            expect(within(dialogo).getByLabelText(campo)).toBeRequired();
        }
        expect(
            within(dialogo).getByLabelText(
                'Municipio donde tiene inscrita la cédula',
            ),
        ).toHaveDisplayValue('San Martín');
        expect(
            within(dialogo).getByLabelText(/La persona autorizó/),
        ).toBeInTheDocument();
    });

    it('al editar no muestra los datos de la ficha', async () => {
        render(<UsuariosIndex {...props} />);

        await userEvent.click(
            screen.getByRole('button', { name: 'Editar C-001' }),
        );
        const dialogo = await screen.findByRole('dialog', {
            name: 'Editar C-001',
        });

        expect(
            within(dialogo).queryByRole('heading', {
                name: 'Datos de la ficha',
            }),
        ).not.toBeInTheDocument();
        expect(
            within(dialogo).queryByLabelText('Cédula'),
        ).not.toBeInTheDocument();
    });

    it('al editar, muestra el estado y envía a la ruta del usuario', async () => {
        render(<UsuariosIndex {...props} />);

        await userEvent.click(
            screen.getByRole('button', { name: 'Editar C-001' }),
        );
        const dialogo = await screen.findByRole('dialog', {
            name: 'Editar C-001',
        });

        expect(within(dialogo).getByLabelText(/Usuario activo/)).toBeChecked();
        expect(
            within(dialogo).getByText('El usuario para ingresar no cambia.'),
        ).toBeInTheDocument();
        await userEvent.click(
            within(dialogo).getByRole('button', { name: 'Guardar cambios' }),
        );
        expect(formulario.put).toHaveBeenCalledWith(
            '/usuarios/6',
            expect.anything(),
        );
    });
});

describe('RF-USU-04 Carga masiva', () => {
    it('muestra los errores por línea en orden', async () => {
        formulario.errors = {
            lineas: 'No se creó ningún usuario. Corrija estas líneas:',
            'lineas.10': 'Línea 10: falta el nombre',
            'lineas.4': 'Línea 4: no existe el coordinador C-009',
        };
        render(<UsuariosIndex {...props} />);

        await userEvent.click(
            screen.getByRole('button', { name: 'Carga masiva' }),
        );
        const dialogo = await screen.findByRole('dialog', {
            name: 'Carga masiva de usuarios',
        });

        expect(
            within(dialogo).getByText(
                'No se creó ningún usuario. Corrija estas líneas:',
            ),
        ).toBeInTheDocument();
        expect(
            within(dialogo)
                .getAllByRole('listitem')
                .map((li) => li.textContent),
        ).toEqual([
            'Línea 4: no existe el coordinador C-009',
            'Línea 10: falta el nombre',
        ]);
    });

    it('muestra las credenciales creadas y pide confirmar si se cierra sin descargar', async () => {
        render(<UsuariosIndex {...props} />);

        await userEvent.click(
            screen.getByRole('button', { name: 'Carga masiva' }),
        );
        const dialogo = await screen.findByRole('dialog', {
            name: 'Carga masiva de usuarios',
        });
        await userEvent.click(
            within(dialogo).getByRole('button', { name: 'Crear usuarios' }),
        );
        const opciones = formulario.post.mock.calls[0]?.[1] as Opciones;
        expect(formulario.post.mock.calls[0]?.[0]).toBe('/usuarios/importar');
        act(() => opciones.onFlash?.({ creados }));

        const resultado = await screen.findByRole('dialog', {
            name: '2 usuario(s) creados',
        });
        expect(within(resultado).getByText('fghjk-23456')).toBeInTheDocument();

        await userEvent.click(
            within(resultado).getByRole('button', { name: 'Listo' }),
        );
        expect(
            await screen.findByRole('alertdialog', {
                name: '¿Cerrar sin descargar las credenciales?',
            }),
        ).toBeInTheDocument();
    });

    it('después de descargar se cierra sin preguntar', async () => {
        render(<UsuariosIndex {...props} />);

        await userEvent.click(
            screen.getByRole('button', { name: 'Carga masiva' }),
        );
        await userEvent.click(
            await screen.findByRole('button', { name: 'Crear usuarios' }),
        );
        const opciones = formulario.post.mock.calls[0]?.[1] as Opciones;
        act(() => opciones.onFlash?.({ creados }));

        const resultado = await screen.findByRole('dialog', {
            name: '2 usuario(s) creados',
        });
        await userEvent.click(
            within(resultado).getByRole('button', {
                name: '⬇ Descargar credenciales (Excel/CSV)',
            }),
        );
        expect(descarga.descargarCredenciales).toHaveBeenCalledWith(creados);

        await userEvent.click(
            within(resultado).getByRole('button', { name: 'Listo' }),
        );
        expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument();
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });
});
