import type { ZonaDibujo } from '@/components/mapa/mapa-zonas';
import { colorDe } from '@/lib/escala-color';
import { num } from '@/lib/formato';
import type {
    ArchivoDepartamento,
    DatosMapa,
    NivelGeo,
    Punto,
} from '@/types/mapa';

/** Lo que muestra la ficha de una zona al tocarla (RF-MAP-03). */
export type FichaZona = { titulo: string; lineas: string[] };

/** Un nivel listo para dibujar: zonas coloreadas, fichas, leyenda y fuente del plano. */
export type VistaNivel = {
    lienzo: Punto;
    zonas: ZonaDibujo[];
    borde?: string;
    fondo?: string;
    /** Extremo alto de la leyenda (el extremo bajo es 1). */
    maximo: number;
    fichas: Record<string, FichaZona>;
    leyenda: string;
    fuente: string;
    nota?: string;
    descripcion: string;
};

/** Id de la zona "Casco urbano" en el nivel de veredas. */
export const CASCO = '__casco';

export function referidos(n: number): string {
    return `${num(n)} ${n === 1 ? 'referido' : 'referidos'}`;
}

export function lideres(n: number): string {
    return `${num(n)} ${n === 1 ? 'líder' : 'líderes'}`;
}

/**
 * Textos de un mapa: el de la campaña cuenta referidos y líderes; el de entregas del almacén
 * (RF-ALM-10), unidades y personas.
 */
export type TextosMapa = {
    /** "3 referidos", "3 unidades". */
    cantidad: (n: number) => string;
    /** Segunda línea de la ficha: "2 líderes", "2 personas". */
    segunda: (n: number) => string;
    /** Ficha de una zona sin datos. */
    sin: string;
    /** Ficha de un municipio con datos: "3 referidos votan aquí". */
    municipio: (n: number) => string;
    /** Lo que se cuenta, en plural, para las leyendas y descripciones. */
    plural: string;
};

export const TEXTOS_REFERIDOS: TextosMapa = {
    cantidad: referidos,
    segunda: lideres,
    sin: 'Sin referidos',
    municipio: (n) => `${referidos(n)} votan aquí`,
    plural: 'referidos',
};

export const TEXTOS_UNIDADES: TextosMapa = {
    cantidad: (n) => `${num(n)} ${n === 1 ? 'unidad' : 'unidades'}`,
    segunda: (n) => `${num(n)} ${n === 1 ? 'persona' : 'personas'}`,
    sin: 'Sin entregas',
    municipio: (n) =>
        `${num(n)} ${n === 1 ? 'unidad entregada' : 'unidades entregadas'}`,
    plural: 'unidades',
};

const mayuscula = (texto: string) =>
    texto.charAt(0).toUpperCase() + texto.slice(1);

/** De más a menos referidos; así se reparten los rótulos (RF-MAP-03). */
function porValor<T extends { valor: number }>(zonas: T[]): T[] {
    return [...zonas].sort((a, b) => b.valor - a.valor);
}

/** Nivel 1: el departamento por municipios (cuenta dónde votan). */
export function vistaDepartamento(
    geo: ArchivoDepartamento,
    datos: Pick<DatosMapa, 'municipios'>,
    textos: TextosMapa = TEXTOS_REFERIDOS,
): VistaNivel {
    const votan = new Map(
        datos.municipios
            .filter((m) => m.departamento === geo.departamento)
            .map((m) => [m.municipio, m.referidos]),
    );
    const zonas = geo.zonas.map((zona) => ({
        ...zona,
        valor: votan.get(zona.nombre) ?? 0,
    }));
    const maximo = Math.max(1, ...zonas.map((z) => z.valor));
    const conGente = zonas.filter((z) => z.valor > 0).length;

    return {
        lienzo: geo.lienzo,
        zonas: porValor(zonas).map((z) => ({
            id: z.nombre,
            nombre: z.nombre,
            trazado: z.trazado,
            rotulo: z.rotulo,
            color: colorDe(z.valor, maximo),
        })),
        maximo,
        fichas: Object.fromEntries(
            zonas.map((z) => [
                z.nombre,
                {
                    titulo: z.nombre,
                    lineas: [
                        z.valor > 0 ? textos.municipio(z.valor) : textos.sin,
                    ],
                },
            ]),
        ),
        leyenda: `${mayuscula(textos.plural)} por municipio`,
        fuente: `Límites municipales: ${geo.fuente}`,
        descripcion: `Mapa de ${geo.departamento} por municipios: ${num(conGente)} de ${num(zonas.length)} municipios con ${textos.plural}.`,
    };
}

/**
 * Nivel 2: veredas, casco urbano y borde del municipio. El casco suma los barrios; la escala
 * llega hasta el mayor entre su total y la vereda más alta, y sin referidos queda en gris. Se
 * dibuja encima de las veredas.
 */
export function vistaVeredas(
    nivel: NivelGeo,
    datos: Pick<DatosMapa, 'veredas' | 'casco'>,
    municipio: string,
    textos: TextosMapa = TEXTOS_REFERIDOS,
): VistaNivel {
    const porNombre = new Map((datos.veredas ?? []).map((v) => [v.nombre, v]));
    const zonas = nivel.zonas.map((zona) => ({
        ...zona,
        valor: porNombre.get(zona.nombre)?.referidos ?? 0,
        lideres: porNombre.get(zona.nombre)?.lideres ?? 0,
    }));
    const casco = datos.casco ?? 0;
    const masAlta = Math.max(0, ...zonas.map((z) => z.valor));
    const maximo = Math.max(1, masAlta, casco);
    const conGente = zonas.filter((z) => z.valor > 0).length;

    const fichas: Record<string, FichaZona> = Object.fromEntries(
        zonas.map((z) => [
            z.nombre,
            {
                titulo: `Vereda ${z.nombre}`,
                lineas:
                    z.valor > 0
                        ? [textos.cantidad(z.valor), textos.segunda(z.lideres)]
                        : [textos.sin],
            },
        ]),
    );
    fichas[CASCO] = {
        titulo: 'Casco urbano',
        lineas: [
            `${textos.cantidad(casco)} en barrios`,
            'Vea el detalle en la pestaña del casco urbano',
        ],
    };

    const cascoDibujo: ZonaDibujo[] = nivel.casco
        ? [
              {
                  id: CASCO,
                  nombre: 'Casco urbano',
                  trazado: nivel.casco.trazado,
                  rotulo: nivel.casco.rotulo,
                  color: colorDe(casco, maximo),
                  encima: true,
              },
          ]
        : [];

    return {
        lienzo: nivel.lienzo,
        // El casco va primero: siempre lleva rótulo si cabe.
        zonas: [
            ...cascoDibujo,
            ...porValor(zonas).map((z) => ({
                id: z.nombre,
                nombre: z.nombre,
                trazado: z.trazado,
                rotulo: z.rotulo,
                color: colorDe(z.valor, maximo),
            })),
        ],
        borde: nivel.borde,
        maximo,
        fichas,
        leyenda: `${mayuscula(textos.plural)} por vereda`,
        fuente: nivel.fuente,
        nota: nivel.nota,
        descripcion: `Mapa de ${municipio} por veredas: ${num(conGente)} de ${num(zonas.length)} veredas con ${textos.plural} y ${textos.cantidad(casco)} en el casco urbano.`,
    };
}

/** Nivel 3: barrios del casco urbano sobre el plano oficial. */
export function vistaBarrios(
    nivel: NivelGeo,
    datos: Pick<DatosMapa, 'barrios'>,
    municipio: string,
    archivo: string,
    textos: TextosMapa = TEXTOS_REFERIDOS,
): VistaNivel {
    const porNombre = new Map(datos.barrios.map((b) => [b.nombre, b]));
    const zonas = nivel.zonas.map((zona) => ({
        ...zona,
        valor: porNombre.get(zona.nombre)?.referidos ?? 0,
        lideres: porNombre.get(zona.nombre)?.lideres ?? 0,
    }));
    const maximo = Math.max(1, ...zonas.map((z) => z.valor));
    const conGente = zonas.filter((z) => z.valor > 0).length;

    return {
        lienzo: nivel.lienzo,
        zonas: porValor(zonas).map((z) => ({
            id: z.nombre,
            nombre: z.nombre,
            trazado: z.trazado,
            rotulo: z.rotulo,
            color: colorDe(z.valor, maximo),
        })),
        // El plano va junto al JSON del municipio.
        fondo: nivel.fondo
            ? new URL(nivel.fondo, new URL(archivo, window.location.origin))
                  .pathname
            : undefined,
        maximo,
        fichas: Object.fromEntries(
            zonas.map((z) => [
                z.nombre,
                {
                    titulo: `Barrio ${z.nombre}`,
                    lineas:
                        z.valor > 0
                            ? [
                                  textos.cantidad(z.valor),
                                  textos.segunda(z.lideres),
                              ]
                            : [textos.sin],
                },
            ]),
        ),
        leyenda: `${mayuscula(textos.plural)} por barrio`,
        fuente: nivel.fuente,
        nota: nivel.nota,
        descripcion: `Mapa del casco urbano de ${municipio}: ${num(conGente)} de ${num(zonas.length)} barrios con ${textos.plural}.`,
    };
}

/** Las 10 primeras filas; si `fija` no quedó entre ellas, ocupa el último lugar. */
export function primeras<T>(filas: T[], fija?: T, cuantas = 10): T[] {
    const lista = filas.slice(0, cuantas);

    if (fija !== undefined && !lista.includes(fija)) {
        lista.splice(Math.min(lista.length, cuantas - 1), 1, fija);
    }

    return lista;
}
