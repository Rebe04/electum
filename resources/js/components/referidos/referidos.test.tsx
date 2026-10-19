import { act, render, renderHook, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import BotonRegistraduria from '@/components/referidos/boton-registraduria';
import CamposReferido from '@/components/referidos/campos-referido';
import EstadoCedula from '@/components/referidos/estado-cedula';
import SelectorBarrio from '@/components/referidos/selector-barrio';
import SelectorLugar from '@/components/referidos/selector-lugar';
import { useVerificarCedula } from '@/hooks/use-verificar-cedula';
import type {
    BarrioOpcion,
    DatosReferido,
    Lugar,
    UbicacionBarrio,
} from '@/types/referidos';

const avisos = vi.hoisted(() => ({ mostrarAviso: vi.fn() }));
vi.mock('@/lib/avisos', () => avisos);

const municipios = [
    { id: 10, departamento: 'Meta', nombre: 'San Martín' },
    { id: 11, departamento: 'Meta', nombre: 'Granada' },
    { id: 20, departamento: 'Antioquia', nombre: 'Medellín' },
];
const puestos = [
    { id: 1, nombre: 'Colegio Central', municipio_id: 10 },
    { id: 2, nombre: 'Escuela Norte', municipio_id: 10 },
    { id: 3, nombre: 'Coliseo', municipio_id: 20 },
];

const barrios: BarrioOpcion[] = [
    { id: 1, nombre: 'Centro', municipio_id: 10 },
    { id: 2, nombre: 'Álamos', municipio_id: 10 },
    { id: 3, nombre: 'Viejo', municipio_id: 10, activo: false },
    { id: 4, nombre: 'El Bosque', municipio_id: 20 },
];

function ConBarrio({
    municipio,
    inicial = { barrio_id: null, barrio_texto: '' },
    actual = null,
}: {
    municipio: number | null;
    inicial?: UbicacionBarrio;
    actual?: { id: number; nombre: string } | null;
}) {
    const [valor, setValor] = useState(inicial);

    return (
        <SelectorBarrio
            id="barrio"
            barrios={barrios}
            municipioId={municipio}
            valor={valor}
            onCambiar={(cambios) => setValor((v) => ({ ...v, ...cambios }))}
            errores={{}}
            actual={actual}
        />
    );
}

function ConCampos({ inicial }: { inicial: DatosReferido }) {
    const [datos, setDatos] = useState(inicial);
    const verificacion = {
        estado: null,
        verificar: vi.fn(),
        limpiar: vi.fn(),
        reiniciar: vi.fn(),
    } as unknown as ReturnType<typeof useVerificarCedula>;

    return (
        <CamposReferido
            id="r"
            datos={datos}
            errores={{}}
            onCambiar={(cambios) => setDatos((d) => ({ ...d, ...cambios }))}
            municipios={municipios}
            puestos={puestos}
            barrios={barrios}
            registraduriaUrl=""
            verificacion={verificacion}
        />
    );
}

function ConLugar({ inicial }: { inicial: Lugar }) {
    const [valor, setValor] = useState(inicial);

    return (
        <SelectorLugar
            id="lugar"
            municipios={municipios}
            puestos={puestos}
            valor={valor}
            onCambiar={setValor}
            errores={{}}
        />
    );
}

beforeEach(() => {
    vi.clearAllMocks();
});

afterEach(() => {
    vi.unstubAllGlobals();
});

describe('EstadoCedula (RF-REF-04)', () => {
    it.each([
        ['nuevo', '✓ Cédula nueva'],
        [
            'duplicado',
            '⚠ Esta persona ya fue registrada por otro líder. Puede continuar, pero quedará marcada como duplicada.',
        ],
        ['propio', '✕ Usted ya tiene registrada esta cédula.'],
    ] as const)('muestra el aviso de %s', (estado, texto) => {
        render(<EstadoCedula id="e" estado={estado} />);

        expect(screen.getByText(texto)).toHaveAttribute('aria-live', 'polite');
    });

    it('sin estado la región queda vacía pero montada', () => {
        const { container } = render(<EstadoCedula id="e" estado={null} />);

        expect(container.querySelector('#e')).toBeEmptyDOMElement();
    });
});

describe('SelectorBarrio (RF-REF-02, barrios por municipio)', () => {
    it('sin municipio el barrio queda deshabilitado', () => {
        render(<ConBarrio municipio={null} />);

        const barrio = screen.getByLabelText('Barrio o vereda');
        expect(barrio).toBeDisabled();
        expect(barrio).toHaveDisplayValue('Primero elija el municipio');
    });

    it('ofrece solo los barrios activos del municipio elegido', () => {
        render(<ConBarrio municipio={10} />);

        const opciones = screen
            .getAllByRole('option')
            .map((o) => o.textContent);
        expect(opciones).toEqual([
            'Seleccione el barrio o vereda…',
            'Centro',
            'Álamos',
        ]);
    });

    it('un municipio sin barrios cargados pide escribir el barrio o vereda', async () => {
        render(<ConBarrio municipio={11} />);

        const barrio = screen.getByLabelText('Barrio o vereda');
        expect(barrio).toHaveAttribute(
            'placeholder',
            'Escriba el barrio o vereda',
        );
        expect(
            screen.getByText(
                'Este municipio no tiene barrios cargados: escriba el nombre del barrio o vereda.',
            ),
        ).toBeInTheDocument();

        await userEvent.type(barrio, 'Vereda Alta');
        expect(barrio).toHaveValue('Vereda Alta');
    });

    it('el barrio guardado se ofrece aunque esté inactivo o sea de otro municipio', () => {
        render(
            <ConBarrio
                municipio={11}
                inicial={{ barrio_id: 3, barrio_texto: '' }}
                actual={{ id: 3, nombre: 'Viejo' }}
            />,
        );

        expect(screen.getByLabelText('Barrio o vereda')).toHaveDisplayValue(
            'Viejo (inactivo)',
        );
    });

    it('en el formulario, cambiar de municipio borra el barrio y muestra los del nuevo', async () => {
        render(
            <ConCampos
                inicial={{
                    nombre_completo: '',
                    cedula: '',
                    telefono: '',
                    municipio_id: 10,
                    puesto_id: null,
                    puesto_texto: '',
                    mesa: '',
                    barrio_id: 1,
                    barrio_texto: '',
                }}
            />,
        );

        expect(screen.getByLabelText('Barrio o vereda')).toHaveDisplayValue(
            'Centro',
        );

        await userEvent.selectOptions(
            screen.getByLabelText('Departamento'),
            'Antioquia',
        );
        await userEvent.selectOptions(
            screen.getByLabelText('Municipio donde tiene inscrita la cédula'),
            'Medellín',
        );

        const barrio = screen.getByLabelText('Barrio o vereda');
        expect(barrio).toHaveDisplayValue('Seleccione el barrio o vereda…');
        expect(
            screen.getAllByRole('option').map((o) => o.textContent),
        ).toContain('El Bosque');
    });
});

describe('Teléfono repetido en el formulario (RF-REF-12)', () => {
    const datos: DatosReferido = {
        nombre_completo: '',
        cedula: '1.122.334',
        telefono: '',
        municipio_id: 10,
        puesto_id: null,
        puesto_texto: '',
        mesa: '',
        barrio_id: null,
        barrio_texto: '',
    };

    it('al salir del teléfono consulta y avisa sin impedir seguir; al escribir se borra', async () => {
        const fetchMock = vi.fn().mockResolvedValue({
            ok: true,
            json: async () => ({ repetido: true }),
        });
        vi.stubGlobal('fetch', fetchMock);
        render(<ConCampos inicial={datos} />);
        const telefono = screen.getByLabelText('Teléfono');

        await userEvent.type(telefono, '300 123 4567');
        await userEvent.tab();

        expect(
            await screen.findByText(
                '⚠ Este teléfono ya está registrado con otra persona. Puede continuar.',
            ),
        ).toBeInTheDocument();
        const url = new URL(String(fetchMock.mock.calls[0][0]), 'http://x');
        expect(url.pathname).toBe('/referidos/verificar-telefono');
        expect(url.searchParams.get('telefono')).toBe('3001234567');
        expect(url.searchParams.get('cedula')).toBe('1122334');

        await userEvent.type(telefono, '8');
        expect(
            screen.queryByText(/Este teléfono ya está registrado/),
        ).not.toBeInTheDocument();
    });

    it('con menos de 7 dígitos no consulta; si no está repetido no avisa', async () => {
        const fetchMock = vi.fn().mockResolvedValue({
            ok: true,
            json: async () => ({ repetido: false }),
        });
        vi.stubGlobal('fetch', fetchMock);
        render(<ConCampos inicial={datos} />);
        const telefono = screen.getByLabelText('Teléfono');

        await userEvent.type(telefono, '30012');
        await userEvent.tab();
        expect(fetchMock).not.toHaveBeenCalled();

        await userEvent.type(telefono, '34567');
        await userEvent.tab();
        await vi.waitFor(() => expect(fetchMock).toHaveBeenCalledOnce());
        expect(
            screen.queryByText(/Este teléfono ya está registrado/),
        ).not.toBeInTheDocument();
    });
});

describe('SelectorLugar (RF-REF-02)', () => {
    it('sin municipio el puesto queda deshabilitado', () => {
        render(
            <ConLugar
                inicial={{
                    municipio_id: null,
                    puesto_id: null,
                    puesto_texto: '',
                }}
            />,
        );

        const puesto = screen.getByLabelText('Puesto de votación');
        expect(puesto).toBeDisabled();
        expect(puesto).toHaveDisplayValue('Primero elija el municipio');
    });

    it('preselecciona el departamento del municipio y ofrece solo sus puestos', () => {
        render(
            <ConLugar
                inicial={{
                    municipio_id: 10,
                    puesto_id: null,
                    puesto_texto: '',
                }}
            />,
        );

        expect(screen.getByLabelText('Departamento')).toHaveDisplayValue(
            'Meta',
        );
        expect(
            screen.getByLabelText('Municipio donde tiene inscrita la cédula'),
        ).toHaveDisplayValue('San Martín');
        const opciones = screen
            .getAllByRole('option')
            .map((o) => o.textContent);
        expect(opciones).toContain('Colegio Central');
        expect(opciones).toContain('Escuela Norte');
        expect(opciones).not.toContain('Coliseo');
    });

    it('un municipio sin puestos pide escribir el nombre del puesto', async () => {
        render(
            <ConLugar
                inicial={{ municipio_id: 10, puesto_id: 1, puesto_texto: '' }}
            />,
        );

        await userEvent.selectOptions(
            screen.getByLabelText('Municipio donde tiene inscrita la cédula'),
            'Granada',
        );

        expect(screen.getByLabelText('Puesto de votación')).toHaveAttribute(
            'placeholder',
            'Escriba el nombre del puesto',
        );
        expect(
            screen.getByText(
                'Este municipio no tiene puestos cargados: escriba el nombre del puesto.',
            ),
        ).toBeInTheDocument();
    });

    it('mientras llegan los municipios los selects esperan', () => {
        render(
            <SelectorLugar
                id="lugar"
                municipios={undefined}
                puestos={puestos}
                valor={{ municipio_id: 10, puesto_id: null, puesto_texto: '' }}
                onCambiar={vi.fn()}
                errores={{}}
            />,
        );

        expect(screen.getByLabelText('Departamento')).toBeDisabled();
        expect(screen.getByLabelText('Departamento')).toHaveDisplayValue(
            'Cargando…',
        );
    });
});

describe('BotonRegistraduria (RF-REF-10)', () => {
    it('abre la consulta oficial en otra pestaña y copia la cédula solo con dígitos', async () => {
        const escribir = vi.fn().mockResolvedValue(undefined);
        vi.stubGlobal('navigator', { clipboard: { writeText: escribir } });
        const sinNavegar = (e: Event) => e.preventDefault();
        document.addEventListener('click', sinNavegar);

        render(
            <BotonRegistraduria
                id="r"
                url="https://consulta.example/censo/"
                cedula="01.234.567"
            />,
        );
        const enlace = screen.getByRole('link', {
            name: 'Consultar puesto y mesa en la Registraduría ↗',
        });
        await userEvent.click(enlace);
        document.removeEventListener('click', sinNavegar);

        expect(enlace).toHaveAttribute(
            'href',
            'https://consulta.example/censo/',
        );
        expect(enlace).toHaveAttribute('target', '_blank');
        expect(enlace).toHaveAttribute('rel', 'noopener noreferrer');
        expect(escribir).toHaveBeenCalledWith('1234567');
        expect(avisos.mostrarAviso).toHaveBeenCalledWith({
            tipo: 'exito',
            mensaje: 'Cédula copiada: péguela en la página de la Registraduría',
        });
    });
});

describe('useVerificarCedula (RF-REF-04)', () => {
    function responder(estado: string, status = 200) {
        const fetch = vi.fn<typeof globalThis.fetch>(
            async () => new Response(JSON.stringify({ estado }), { status }),
        );
        vi.stubGlobal('fetch', fetch);

        return fetch;
    }

    it('consulta la cédula normalizada y muestra el estado', async () => {
        const fetch = responder('duplicado');
        const { result } = renderHook(() => useVerificarCedula());

        await act(() => result.current.verificar('01.234.567'));

        expect(fetch).toHaveBeenCalledOnce();
        expect(fetch).toHaveBeenCalledWith(
            '/referidos/verificar?cedula=1234567',
            expect.anything(),
        );
        expect(result.current.estado).toBe('duplicado');
    });

    it('al editar envía el registro que se excluye', async () => {
        const fetch = responder('nuevo');
        const { result } = renderHook(() => useVerificarCedula(12));

        await act(() => result.current.verificar('1234567'));

        expect(fetch).toHaveBeenCalledWith(
            '/referidos/verificar?cedula=1234567&excluir=12',
            expect.anything(),
        );
    });

    it('con menos de 3 dígitos no consulta', async () => {
        const fetch = responder('nuevo');
        const { result } = renderHook(() => useVerificarCedula());

        await act(() => result.current.verificar('12'));

        expect(fetch).not.toHaveBeenCalled();
        expect(result.current.estado).toBeNull();
    });

    it('la última verificada no se vuelve a pedir: al escribir se limpia y al salir vuelve su resultado', async () => {
        const fetch = responder('propio');
        const { result } = renderHook(() => useVerificarCedula());

        await act(() => result.current.verificar('1234567'));
        act(() => result.current.limpiar());
        expect(result.current.estado).toBeNull();

        await act(() => result.current.verificar('1.234.567'));

        expect(fetch).toHaveBeenCalledOnce();
        expect(result.current.estado).toBe('propio');
    });

    it('si el servidor rechaza la consulta (p. ej. 429) no muestra nada', async () => {
        responder('nuevo', 429);
        const { result } = renderHook(() => useVerificarCedula());

        await act(() => result.current.verificar('1234567'));

        expect(result.current.estado).toBeNull();
    });

    it('tras guardar olvida la última verificada', async () => {
        const fetch = responder('nuevo');
        const { result } = renderHook(() => useVerificarCedula());

        await act(() => result.current.verificar('1234567'));
        act(() => result.current.reiniciar());
        await act(() => result.current.verificar('1234567'));

        expect(fetch).toHaveBeenCalledTimes(2);
    });
});
