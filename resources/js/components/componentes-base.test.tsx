import { act, render, screen } from '@testing-library/react';
import { useState } from 'react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import Barrita from '@/components/barrita';
import Campo from '@/components/campo';
import Chip from '@/components/chip';
import Confirmar from '@/components/confirmar';
import Kpi from '@/components/kpi';
import Modal from '@/components/modal';
import MostrarClave from '@/components/mostrar-clave';
import Paginacion from '@/components/paginacion';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        ...resto
    }: {
        href: string;
        children: React.ReactNode;
    }) => (
        <a href={href} {...resto}>
            {children}
        </a>
    ),
}));

function pantalla(escritorio: boolean) {
    window.matchMedia = vi.fn().mockImplementation((q: string) => ({
        matches: escritorio,
        media: q,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
    }));
}

describe('Campo (RNF-06)', () => {
    it('asocia etiqueta, nota y error al control', () => {
        render(
            <Campo
                id="cedula"
                etiqueta="Cédula"
                nota="Solo números."
                error="La cédula es obligatoria."
            >
                {(control) => <input {...control} />}
            </Campo>,
        );

        const input = screen.getByLabelText('Cédula');
        expect(input).toHaveAttribute('aria-invalid', 'true');
        expect(input).toHaveAccessibleDescription(
            'Solo números. La cédula es obligatoria.',
        );
    });

    it('marca "(opcional)" y no declara error sin error', () => {
        render(
            <Campo id="mesa" etiqueta="Mesa" opcional>
                {(control) => <input {...control} />}
            </Campo>,
        );

        expect(screen.getByText('(opcional)')).toBeInTheDocument();
        expect(screen.getByRole('textbox')).not.toHaveAttribute('aria-invalid');
    });
});

/** Botón que abre un Modal con un campo: así se ve a dónde va el foco al abrir. */
function ConCampo() {
    const [abierto, setAbierto] = useState(false);

    return (
        <>
            <button type="button" onClick={() => setAbierto(true)}>
                Abrir
            </button>
            <Modal
                abierto={abierto}
                onCerrar={() => setAbierto(false)}
                titulo="Editar"
            >
                <label htmlFor="campo-modal">Nombre</label>
                <input id="campo-modal" />
            </Modal>
        </>
    );
}

describe('Modal (RNF-06, doc 06 §4)', () => {
    it.each([
        ['móvil (bottom sheet)', false],
        ['escritorio (Dialog)', true],
    ])(
        'en %s lleva el foco al primer campo al abrir',
        async (_nombre, escritorio) => {
            pantalla(escritorio);
            render(<ConCampo />);

            await userEvent.click(
                screen.getByRole('button', { name: 'Abrir' }),
            );

            await vi.waitFor(() =>
                expect(screen.getByLabelText('Nombre')).toHaveFocus(),
            );
        },
    );

    it.each([
        ['móvil (bottom sheet)', false],
        ['escritorio (Dialog)', true],
    ])(
        'en %s el contenido se desplaza y los botones quedan siempre visibles',
        (_nombre, escritorio) => {
            pantalla(escritorio);
            render(
                <Modal
                    abierto
                    onCerrar={() => {}}
                    titulo="Editar registro"
                    acciones={<button type="button">Guardar</button>}
                >
                    <input aria-label="Nombre" />
                </Modal>,
            );

            const cuerpo = screen
                .getByLabelText('Nombre')
                .closest('[data-slot="modal-cuerpo"]');
            expect(cuerpo).toHaveClass('overflow-y-auto');
            expect(cuerpo).not.toContainElement(
                screen.getByRole('button', { name: 'Guardar' }),
            );
            expect(screen.getByRole('dialog')).toHaveClass(
                escritorio ? 'max-h-[calc(100dvh-2rem)]' : 'max-h-[92dvh]',
            );
        },
    );

    it('en el celular, deslizar el dedo sobre el contenido no arrastra la hoja: solo su barra', async () => {
        pantalla(false);
        Element.prototype.setPointerCapture = vi.fn();
        render(
            <Modal abierto onCerrar={() => {}} titulo="Editar">
                <p>Contenido del formulario</p>
            </Modal>,
        );
        const hoja = screen.getByRole('dialog');
        vi.spyOn(hoja, 'getBoundingClientRect').mockReturnValue(
            DOMRect.fromRect({ x: 0, y: 400, width: 360, height: 400 }),
        );
        // vaul no deja arrastrar hasta que termina de abrir.
        await new Promise((listo) => setTimeout(listo, 600));

        /** Evento de puntero con pageY, que es lo que vaul lee para arrastrar. */
        const puntero = (tipo: string, el: Element, y: number) => {
            const evento = new MouseEvent(tipo, {
                bubbles: true,
                cancelable: true,
                clientY: y,
            });
            Object.defineProperties(evento, {
                pageY: { value: y },
                pointerId: { value: 1 },
                pointerType: { value: 'touch' },
            });
            act(() => {
                el.dispatchEvent(evento);
            });
        };
        const contenido = screen.getByText('Contenido del formulario');
        puntero('pointerdown', contenido, 100);
        [150, 300, 600].forEach((y) => puntero('pointermove', contenido, y));

        expect(hoja.style.transform).toBe('');

        // Control: el mismo gesto sobre la barra sí arrastra la hoja.
        const barra = hoja.querySelector('[data-vaul-handle]');
        expect(barra).not.toBeNull();
        puntero('pointerup', contenido, 600);
        puntero('pointerdown', barra!, 100);
        [150, 300, 600].forEach((y) => puntero('pointermove', barra!, y));

        expect(hoja.style.transform).not.toBe('');
    });

    describe('con el teclado del celular abierto', () => {
        /** visualViewport falso: alto visible y desplazamiento que el navegador hace al enfocar. */
        function vistaVisible() {
            const vista = Object.assign(new EventTarget(), {
                height: window.innerHeight,
                offsetTop: 0,
                scale: 1,
            });
            Object.defineProperty(window, 'visualViewport', {
                configurable: true,
                value: vista,
            });

            return (height: number, offsetTop: number, scale = 1) => {
                vista.height = height;
                vista.offsetTop = offsetTop;
                vista.scale = scale;
                vista.dispatchEvent(new Event('resize'));
            };
        }

        it('la hoja queda justo encima del teclado y cabe en lo visible, aunque el navegador haya desplazado la vista', async () => {
            pantalla(false);
            const teclado = vistaVisible();
            render(
                <Modal
                    abierto
                    onCerrar={() => {}}
                    titulo="Mesas"
                    acciones={<button type="button">Guardar</button>}
                >
                    <input aria-label="Número de mesas" />
                </Modal>,
            );
            const hoja = screen.getByRole('dialog');
            screen.getByLabelText('Número de mesas').focus();

            // Ventana de 768 px: el teclado deja 400 visibles y el navegador subió la vista 100.
            act(() => teclado(400, 100));

            await vi.waitFor(() => {
                expect(hoja.style.bottom).toBe(
                    `${window.innerHeight - 400 - 100}px`,
                );
                expect(hoja.style.maxHeight).toBe('384px');
            });
            expect(hoja.style.height).toBe('');

            act(() => teclado(window.innerHeight, 0));

            await vi.waitFor(() => expect(hoja.style.bottom).toBe(''));
            expect(hoja.style.maxHeight).toBe('');
            expect(hoja).toHaveClass('max-h-[92dvh]');
        });

        it.each([
            ['las barras del navegador cambian unos pocos píxeles', 740, 0, 1],
            ['la persona hace zoom con los dedos', 384, 0, 2],
        ])('no se mueve cuando %s', (_caso, height, offsetTop, scale) => {
            pantalla(false);
            const teclado = vistaVisible();
            render(
                <Modal abierto onCerrar={() => {}} titulo="Mesas">
                    <input aria-label="Número de mesas" />
                </Modal>,
            );

            act(() => teclado(height, offsetTop, scale));

            expect(screen.getByRole('dialog').style.bottom).toBe('');
            expect(screen.getByRole('dialog').style.maxHeight).toBe('');
        });

        it('en escritorio la ventana centrada no cambia', () => {
            pantalla(true);
            const teclado = vistaVisible();
            render(
                <Modal abierto onCerrar={() => {}} titulo="Mesas">
                    <input aria-label="Número de mesas" />
                </Modal>,
            );

            act(() => teclado(400, 100));

            expect(screen.getByRole('dialog').style.bottom).toBe('');
        });
    });

    it('en escritorio, un formulario largo usa la ventana amplia', () => {
        pantalla(true);
        render(
            <Modal abierto onCerrar={() => {}} titulo="Editar" amplio>
                <input aria-label="Nombre" />
            </Modal>,
        );

        expect(screen.getByRole('dialog')).toHaveClass('sm:max-w-3xl');
    });

    it('en escritorio, sin "amplio" conserva los 560 px', () => {
        pantalla(true);
        render(
            <Modal abierto onCerrar={() => {}} titulo="Editar">
                <input aria-label="Nombre" />
            </Modal>,
        );

        expect(screen.getByRole('dialog')).toHaveClass('sm:max-w-[560px]');
        expect(screen.getByRole('dialog')).not.toHaveClass('sm:max-w-3xl');
    });
});

describe('Confirmar (RNF-06, doc 06 §4)', () => {
    beforeEach(() => pantalla(true));

    it('cierra al confirmar', async () => {
        const onCerrar = vi.fn();
        render(
            <Confirmar
                abierto
                onCerrar={onCerrar}
                titulo="¿Eliminar?"
                mensaje="No se puede deshacer."
                onConfirmar={() => undefined}
            />,
        );

        await userEvent.click(
            screen.getByRole('button', { name: 'Confirmar' }),
        );

        expect(onCerrar).toHaveBeenCalled();
    });

    it('no cierra si la acción devuelve false y deshabilita mientras corre', async () => {
        const onCerrar = vi.fn();
        let terminar: (v: boolean) => void = () => undefined;
        const accion = () =>
            new Promise<boolean>((resolver) => {
                terminar = resolver;
            });
        render(
            <Confirmar
                abierto
                onCerrar={onCerrar}
                titulo="¿Eliminar?"
                mensaje="x"
                onConfirmar={accion}
            />,
        );

        await userEvent.click(
            screen.getByRole('button', { name: 'Confirmar' }),
        );
        expect(
            screen.getByRole('button', { name: /Confirmar/ }),
        ).toBeDisabled();

        terminar(false);
        await vi.waitFor(() =>
            expect(
                screen.getByRole('button', { name: /Confirmar/ }),
            ).toBeEnabled(),
        );
        expect(onCerrar).not.toHaveBeenCalled();
    });

    it('mientras la acción corre, Escape no la cierra', async () => {
        const onCerrar = vi.fn();
        let terminar: (v: boolean) => void = () => undefined;
        render(
            <Confirmar
                abierto
                onCerrar={onCerrar}
                titulo="¿Eliminar?"
                mensaje="x"
                onConfirmar={() =>
                    new Promise<boolean>((resolver) => {
                        terminar = resolver;
                    })
                }
            />,
        );

        await userEvent.click(
            screen.getByRole('button', { name: 'Confirmar' }),
        );
        await userEvent.keyboard('{Escape}');

        expect(onCerrar).not.toHaveBeenCalled();
        terminar(false);
        await vi.waitFor(() =>
            expect(
                screen.getByRole('button', { name: /Confirmar/ }),
            ).toBeEnabled(),
        );
        expect(onCerrar).not.toHaveBeenCalled();
    });

    it('si la acción falla queda abierto, vuelve a habilitarse y reporta el error', async () => {
        const onCerrar = vi.fn();
        const fallo = new Error('falló');
        const consola = vi
            .spyOn(console, 'error')
            .mockImplementation(() => undefined);
        render(
            <Confirmar
                abierto
                onCerrar={onCerrar}
                titulo="¿Eliminar?"
                mensaje="x"
                onConfirmar={() => Promise.reject(fallo)}
            />,
        );

        await userEvent.click(
            screen.getByRole('button', { name: 'Confirmar' }),
        );

        await vi.waitFor(() =>
            expect(
                screen.getByRole('button', { name: /Confirmar/ }),
            ).toBeEnabled(),
        );
        expect(onCerrar).not.toHaveBeenCalled();
        expect(consola).toHaveBeenCalledWith(fallo);
        consola.mockRestore();
    });

    it('Escape cierra', async () => {
        const onCerrar = vi.fn();
        render(
            <Confirmar
                abierto
                onCerrar={onCerrar}
                titulo="¿Salir?"
                mensaje="x"
                onConfirmar={() => undefined}
            />,
        );

        await userEvent.keyboard('{Escape}');

        expect(onCerrar).toHaveBeenCalled();
    });

    it('es un alertdialog con su título', () => {
        render(
            <Confirmar
                abierto
                onCerrar={vi.fn()}
                titulo="¿Eliminar?"
                mensaje="x"
                onConfirmar={() => undefined}
            />,
        );

        expect(
            screen.getByRole('alertdialog', { name: '¿Eliminar?' }),
        ).toBeInTheDocument();
    });
});

describe('MostrarClave (RF-AUT-07)', () => {
    beforeEach(() => pantalla(false));

    it('muestra usuario y contraseña con los avisos de la spec', () => {
        render(
            <MostrarClave
                credenciales={{
                    titulo: 'Usuario creado',
                    usuario: 'ana.perez',
                    clave: 'abcde-fghjk',
                }}
                onCerrar={vi.fn()}
            />,
        );

        expect(
            screen.getByRole('dialog', { name: 'Usuario creado' }),
        ).toBeInTheDocument();
        expect(screen.getByText('ana.perez')).toBeInTheDocument();
        expect(screen.getByText('abcde-fghjk')).toBeInTheDocument();
        expect(
            screen.getByText(
                'Entregue estos datos a la persona de forma privada. Deberá cambiar la contraseña en su primer ingreso.',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByText('Esta contraseña no se volverá a mostrar.'),
        ).toBeInTheDocument();
    });

    it('sin credenciales no muestra nada', () => {
        render(<MostrarClave credenciales={null} onCerrar={vi.fn()} />);

        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });
});

describe('Chip, Kpi, Barrita y Paginacion (RNF-09)', () => {
    it('Chip muestra su texto', () => {
        render(<Chip variante="dup">Duplicado</Chip>);

        expect(screen.getByText('Duplicado')).toBeInTheDocument();
    });

    it('Kpi formatea el número es-CO', () => {
        render(<Kpi valor={12345} texto="Registrados" />);

        expect(screen.getByText('12.345')).toBeInTheDocument();
        expect(screen.getByText('Registrados')).toBeInTheDocument();
    });

    it('Barrita es proporcional y nunca pasa de 100 % ni baja de 0', () => {
        const { rerender, getByTestId } = render(
            <Barrita valor={25} maximo={100} etiqueta="25 de 100" />,
        );
        expect(getByTestId('barrita-relleno').style.width).toBe('25%');

        rerender(<Barrita valor={5} maximo={0} etiqueta="sin datos" />);
        expect(getByTestId('barrita-relleno').style.width).toBe('0%');

        rerender(<Barrita valor={150} maximo={100} etiqueta="más" />);
        expect(getByTestId('barrita-relleno').style.width).toBe('100%');
    });

    it('Paginacion muestra el rango y los enlaces que existen', () => {
        render(
            <Paginacion
                paginador={{
                    data: [],
                    from: 51,
                    to: 100,
                    total: 1234,
                    prev_page_url: '/registros?page=1',
                    next_page_url: null,
                }}
            />,
        );

        expect(
            screen.getByRole('navigation', { name: 'Paginación' }),
        ).toHaveTextContent('51–100 de 1.234');
        expect(screen.getByRole('link', { name: /Anterior/ })).toHaveAttribute(
            'href',
            '/registros?page=1',
        );
        expect(
            screen.queryByRole('link', { name: /Siguiente/ }),
        ).not.toBeInTheDocument();
    });

    it('Paginacion sin resultados no dibuja nada', () => {
        const { container } = render(
            <Paginacion
                paginador={{
                    data: [],
                    from: null,
                    to: null,
                    total: 0,
                    prev_page_url: null,
                    next_page_url: null,
                }}
            />,
        );

        expect(container).toBeEmptyDOMElement();
    });
});
