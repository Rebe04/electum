import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { olvidarArchivosDeMapa } from '@/hooks/use-archivo-mapa';
import InicioIndex from '@/pages/Inicio/Index';
import type { ResumenInforme } from '@/types/informes';
import type { PropsInicio } from '@/types/inicio';

const inertia = vi.hoisted(() => ({
    reload: vi.fn(),
    /** Si las props diferidas ya llegaron. */
    cargadas: true,
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
        className,
    }: {
        href: string;
        children: ReactNode;
        className?: string;
    }) => (
        <a href={href} className={className}>
            {children}
        </a>
    ),
    Deferred: ({
        children,
        fallback,
    }: {
        children: ReactNode;
        fallback: ReactNode;
    }) => (inertia.cargadas ? children : fallback),
    router: { reload: inertia.reload },
}));

/** 30 días hasta hoy (2026-10-17): 2 registros cada día y 9 hoy. */
function dias(): ResumenInforme['por_dia'] {
    return Array.from({ length: 30 }, (_, i) => {
        const fecha = new Date(Date.UTC(2026, 8, 18 + i))
            .toISOString()
            .slice(0, 10);

        return { fecha, registros: i === 29 ? 9 : 2 };
    });
}

const resumen: ResumenInforme = {
    registros: 8412,
    personas: 8100,
    personas_duplicadas: 37,
    sin_mesa: 12,
    hoy: 9,
    ultimos_7_dias: 441,
    por_dia: dias(),
    equipo: { total: 64, con_registros: 60, activos_24h: 3 },
};

const supervisor: PropsInicio = {
    supervisor: true,
    admin: true,
    hoy: '2026-10-17',
    actualizado: '2026-10-17T14:38:00+00:00',
    resumen,
    cruces: 37,
    mesas: { con_testigo: 182, definidas: 214 },
    barrios: {
        filas: [
            {
                barrio: 'La Esperanza',
                municipio: 'San Martín (Meta)',
                personas: 120,
            },
            { barrio: 'Centro', municipio: 'San Martín (Meta)', personas: 60 },
        ],
        total: 2,
    },
    lideres: {
        filas: [
            {
                codigo: 'L-014',
                nombre: 'Ana Ruiz',
                coordinador: 'C-003 - Pedro Daza',
                registros: 412,
                duplicados: 3,
                ultimo_registro: '2026-10-17 09:38:00',
                activo: true,
            },
            {
                codigo: 'L-003',
                nombre: 'Marleny Ortiz',
                coordinador: null,
                registros: 270,
                duplicados: 12,
                ultimo_registro: '2026-10-08 10:00:00',
                activo: false,
            },
        ],
        total: 64,
    },
};

const lider: PropsInicio = {
    supervisor: false,
    admin: false,
    hoy: '2026-10-17',
    actualizado: '2026-10-17T14:38:00+00:00',
    resumen: { ...resumen, equipo: null },
    barrios: {
        filas: [
            { barrio: 'Centro', municipio: 'San Martín (Meta)', personas: 7 },
        ],
        total: 1,
    },
};

// Intl usa espacios finos en "a. m."; se normalizan para buscar el texto.
const plano = (texto: string | null) => (texto ?? '').replace(/[  ]/g, ' ');

beforeEach(() => {
    inertia.reload.mockReset();
    inertia.cargadas = true;
});

describe('RF-INF-06 Inicio del administrador', () => {
    it('muestra las cuatro cifras con sus enlaces', () => {
        render(<InicioIndex {...supervisor} />);

        expect(
            screen.getByRole('heading', { name: 'Resumen de la campaña' }),
        ).toBeInTheDocument();
        expect(screen.getByText('8.412')).toBeInTheDocument();
        expect(
            screen.getByText('+441 en los últimos 7 días'),
        ).toBeInTheDocument();
        expect(screen.getByText('8.100 personas únicas')).toBeInTheDocument();
        expect(screen.getByText('64')).toBeInTheDocument();
        expect(
            screen.getByText('3 ingresaron en las últimas 24 h'),
        ).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Revisar' })).toHaveAttribute(
            'href',
            '/duplicados',
        );
        expect(screen.getByText('182 / 214')).toBeInTheDocument();
        expect(
            screen.getByRole('img', { name: '182 de 214 mesas con testigo' }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: /Exportar a Excel/ }),
        ).toHaveAttribute('href', '/exportar/completo');
    });

    it('dice "Actualizado a las …" y vuelve a pedir las cifras con Actualizar', async () => {
        render(<InicioIndex {...supervisor} />);

        expect(
            plano(screen.getByText(/Actualizado a las/).textContent),
        ).toContain('Actualizado a las 9:38 a. m.');
        await userEvent.click(
            screen.getByRole('button', { name: 'Actualizar' }),
        );
        expect(inertia.reload).toHaveBeenCalledOnce();
    });

    it('muestra los líderes con coordinador, último registro relativo y estado', () => {
        render(<InicioIndex {...supervisor} />);
        const tabla = screen.getByRole('table');

        expect(
            within(tabla).getByRole('columnheader', { name: 'Coordinador' }),
        ).toBeInTheDocument();
        const filas = within(tabla).getAllByRole('row').slice(1);
        expect(
            filas.map((fila) =>
                within(fila)
                    .getAllByRole('cell')
                    .map((celda) => plano(celda.textContent)),
            ),
        ).toEqual([
            [
                'L-014',
                'Ana Ruiz',
                'C-003 - Pedro Daza',
                '412',
                '3',
                'hoy, 9:38 a. m.',
                'Activo',
            ],
            [
                'L-003',
                'Marleny Ortiz',
                '—',
                '270',
                '12',
                'hace 9 días',
                'Inactivo',
            ],
        ]);
        expect(screen.getByText('2 de 64')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Ver todos' })).toHaveAttribute(
            'href',
            '/informes?tipo=lideres',
        );
    });

    it('muestra los barrios con barras proporcionales al primero', () => {
        render(<InicioIndex {...supervisor} />);

        expect(
            screen.getByRole('img', { name: 'La Esperanza: 120 personas' }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'Ver informe' }),
        ).toHaveAttribute('href', '/informes?tipo=barrios');
    });

    it('sin cruces ni mesas definidas lo dice en vez de mostrar ceros', () => {
        render(
            <InicioIndex
                {...supervisor}
                cruces={0}
                mesas={{ con_testigo: 0, definidas: 0 }}
            />,
        );

        expect(screen.getByText('Sin cruces pendientes')).toBeInTheDocument();
        expect(
            screen.queryByRole('link', { name: 'Revisar' }),
        ).not.toBeInTheDocument();
        expect(screen.getByText('Sin mesas definidas')).toBeInTheDocument();
    });

    it('mientras llegan los líderes, el mapa y los barrios muestra bloques de carga', () => {
        inertia.cargadas = false;
        render(
            <InicioIndex
                {...supervisor}
                lideres={undefined}
                barrios={undefined}
            />,
        );

        expect(
            screen.getAllByRole('status', { name: 'Cargando' }),
        ).toHaveLength(3);
        expect(screen.queryByRole('table')).not.toBeInTheDocument();
    });
});

describe('RF-INF-06 Inicio del coordinador', () => {
    it('dice "Resumen de mi equipo" y no muestra la columna de coordinador', () => {
        render(<InicioIndex {...supervisor} admin={false} />);

        expect(
            screen.getByRole('heading', { name: 'Resumen de mi equipo' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('columnheader', { name: 'Coordinador' }),
        ).not.toBeInTheDocument();
    });
});

describe('RF-INF-06 Inicio del líder', () => {
    it('muestra sus cifras y Registrar persona, sin nada de otros líderes ni exportación', () => {
        render(<InicioIndex {...lider} />);

        expect(
            screen.getByRole('heading', { name: 'Mis referidos' }),
        ).toBeInTheDocument();
        expect(screen.getByText('Personas únicas')).toBeInTheDocument();
        expect(screen.getByText('Personas duplicadas')).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: /Registrar persona/ }),
        ).toHaveAttribute('href', '/registrar');
        expect(
            screen.queryByText('Líderes con más referidos'),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByText('Duplicados por resolver'),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByRole('link', { name: /Exportar/ }),
        ).not.toBeInTheDocument();
    });
});

describe('RF-INF-06 Registros por día', () => {
    it('muestra 14 días por defecto con su promedio y cambia de período sin pedir datos', async () => {
        render(<InicioIndex {...supervisor} />);

        // 13 días con 2 y hoy con 9: 35 / 14 = 2,5 ⇒ 3.
        expect(screen.getByText('Promedio: 3 por día')).toBeInTheDocument();
        expect(
            screen.getByRole('img', {
                name: 'Registros por día (últimos 14 días)',
            }),
        ).toBeInTheDocument();

        await userEvent.selectOptions(
            screen.getByRole('combobox', { name: 'Período' }),
            '7',
        );

        // 6 × 2 + 9 = 21 / 7 = 3.
        expect(screen.getByText('Promedio: 3 por día')).toBeInTheDocument();
        expect(
            screen.getByRole('img', {
                name: 'Registros por día (últimos 7 días)',
            }),
        ).toBeInTheDocument();
        expect(screen.getByTestId('linea-promedio')).toBeInTheDocument();

        await userEvent.selectOptions(
            screen.getByRole('combobox', { name: 'Período' }),
            '30',
        );

        // 29 × 2 + 9 = 67 / 30 = 2,23 ⇒ 2.
        expect(screen.getByText('Promedio: 2 por día')).toBeInTheDocument();
        expect(inertia.reload).not.toHaveBeenCalled();
    });
});

describe('RF-INF-06 Mapa del municipio en Inicio', () => {
    const cuadro = (x: number) => `M${x},0H${x + 30}V30H${x}Z`;
    const archivo = {
        formato: 1,
        departamento: 'Meta',
        municipio: 'San Martín',
        veredas: {
            fuente: 'Plano de veredas',
            lienzo: [100, 30],
            borde: 'M0,0H100V30H0Z',
            casco: { trazado: cuadro(60), rotulo: [75, 15] },
            zonas: [
                { nombre: 'Altamira', trazado: cuadro(0), rotulo: [15, 15] },
            ],
        },
        barrios: {
            fuente: 'Plano de barrios',
            lienzo: [100, 30],
            zonas: [
                { nombre: 'El Prado', trazado: cuadro(0), rotulo: [15, 15] },
            ],
        },
    };
    const mapa: PropsInicio['mapa'] = {
        municipio: 'San Martín',
        niveles: [
            {
                clave: 'barrios',
                titulo: 'Casco urbano',
                archivo: '/geo/meta/san-martin.json?v=1',
            },
            {
                clave: 'veredas',
                titulo: 'Veredas',
                archivo: '/geo/meta/san-martin.json?v=1',
            },
        ],
        datos: {
            barrios: [{ nombre: 'El Prado', referidos: 3, lideres: 2 }],
            veredas: [{ nombre: 'Altamira', referidos: 1, lideres: 1 }],
            casco: 3,
        },
    };

    beforeEach(() => {
        olvidarArchivosDeMapa();
        vi.stubGlobal(
            'fetch',
            vi.fn(() =>
                Promise.resolve({
                    ok: true,
                    status: 200,
                    json: () => Promise.resolve(archivo),
                }),
            ),
        );
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('el supervisor ve el mapa con Casco urbano y Veredas encima de la lista, y el enlace Ver mapa', async () => {
        const usuario = userEvent.setup();
        render(<InicioIndex {...supervisor} mapa={mapa} />);

        const tarjeta = screen.getByRole('region', {
            name: 'Personas por barrio o vereda',
        });
        expect(
            within(tarjeta).getByRole('link', { name: 'Ver mapa' }),
        ).toHaveAttribute('href', '/mapa');
        expect(
            within(tarjeta).getByRole('tab', { name: 'Casco urbano' }),
        ).toHaveAttribute('aria-selected', 'true');
        expect(
            await within(tarjeta).findByRole('img', {
                name: /casco urbano de San Martín/,
            }),
        ).toBeInTheDocument();
        expect(within(tarjeta).getByText('La Esperanza')).toBeInTheDocument();

        await usuario.click(
            within(tarjeta).getByRole('tab', { name: 'Veredas' }),
        );

        expect(
            await within(tarjeta).findByRole('img', {
                name: /San Martín por veredas/,
            }),
        ).toBeInTheDocument();
    });

    it('sin mapa del municipio la tarjeta queda solo con la lista', () => {
        render(<InicioIndex {...supervisor} mapa={null} />);

        const tarjeta = screen.getByRole('region', {
            name: 'Personas por barrio o vereda',
        });
        expect(within(tarjeta).queryByRole('tablist')).not.toBeInTheDocument();
        expect(
            within(tarjeta).queryByRole('img', { name: /Mapa/ }),
        ).not.toBeInTheDocument();
        expect(within(tarjeta).getByText('La Esperanza')).toBeInTheDocument();
    });

    it('el líder no ve el mapa ni el enlace', () => {
        render(<InicioIndex {...lider} />);

        expect(
            screen.queryByRole('link', { name: 'Ver mapa' }),
        ).not.toBeInTheDocument();
        expect(screen.queryByRole('tablist')).not.toBeInTheDocument();
    });
});
