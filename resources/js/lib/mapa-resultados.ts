// Mapa de resultados de una consulta (RF-CON-09): color de cada zona por quién va adelante.
import type { ZonaDibujo } from '@/components/mapa/mapa-zonas';
import { dec1, num } from '@/lib/formato';
import type { FichaZona } from '@/lib/mapa';
import type { ResumenZona } from '@/types/consultas';
import type { NivelGeo, Punto } from '@/types/mapa';

/** Paleta por posición en la lista de candidatos (doc 06 §1); vuelve a empezar. */
export const PALETA = [
    '#1E5BFF',
    '#E0582B',
    '#0E9F8E',
    '#8A4DFF',
    '#D69A00',
    '#D63C8A',
    '#2F8F3A',
];
export const GRIS_NEUTRO = '#8A94AA';
export const SIN_CONSULTAS = '#E6EAF2';
export const POCAS = '#C3CCDB';
export const MINIMO = 30;
/** Ventaja (en puntos) con la que el color llega a su intensidad máxima. */
const VENTAJA_PLENA = 25;

const normal = (texto: string) =>
    texto
        .toLocaleLowerCase('es')
        .replace(/\s*\/\s*/g, '/')
        .trim();
const NEUTRAS = new Set(['ninguno', 'ninguna', 'no sabe/no responde']);

/** Color fijo de un candidato: "Ninguno" y "No sabe / No responde" en gris. */
export function colorCandidato(candidatos: string[], opcion: string): string {
    if (NEUTRAS.has(normal(opcion))) {
        return GRIS_NEUTRO;
    }

    const posicion = Math.max(0, candidatos.indexOf(opcion));

    return PALETA[posicion % PALETA.length] ?? GRIS_NEUTRO;
}

function rgb(hex: string): [number, number, number] {
    const n = Number.parseInt(hex.slice(1), 16);

    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
}

/** Mezcla `color` sobre `base` con intensidad `t` (0 = base, 1 = color). */
export function mezclar(base: string, color: string, t: number): string {
    const [a, b] = [rgb(base), rgb(color)];

    return `#${a
        .map((x, i) =>
            Math.round(x + ((b[i] ?? x) - x) * t)
                .toString(16)
                .padStart(2, '0'),
        )
        .join('')}`;
}

/**
 * Sin respuestas gris claro; con menos de 30, gris medio; si no, el color de quien va adelante,
 * más fuerte entre más ventaja: 0,35 + 0,65 × mín(1, ventaja ÷ 25).
 */
export function colorZona(
    candidatos: string[],
    zona: ResumenZona | undefined,
): string {
    if (!zona || zona.n === 0 || zona.lider === null) {
        return SIN_CONSULTAS;
    }

    if (zona.n < MINIMO) {
        return POCAS;
    }

    const intensidad = 0.35 + 0.65 * Math.min(1, zona.ventaja / VENTAJA_PLENA);

    return mezclar(
        SIN_CONSULTAS,
        colorCandidato(candidatos, zona.lider),
        intensidad,
    );
}

/** Lo que dice la ficha de una zona al tocarla. */
export function lineasFicha(zona: ResumenZona | undefined): string[] {
    if (!zona || zona.n === 0) {
        return ['Sin consultas'];
    }

    if (zona.n < MINIMO) {
        return [`${num(zona.n)} consultas (mínimo ${MINIMO})`];
    }

    return [
        `Adelante: ${zona.lider} (${dec1(zona.pct_lider)} %)`,
        `Ventaja: ${dec1(zona.ventaja)} pts · margen ± ${dec1(zona.margen ?? 0)}`,
        `${num(zona.n)} consultas · voto blando ${dec1(zona.blando_pct)} %`,
    ];
}

export type VistaResultados = {
    lienzo: Punto;
    zonas: ZonaDibujo[];
    borde?: string;
    fondo?: string;
    fichas: Record<string, FichaZona>;
    fuente: string;
    nota?: string;
    descripcion: string;
};

export const CASCO_RESULTADOS = '__casco';

/**
 * Un nivel listo para dibujar. En el de veredas, el casco urbano va encima con los resultados de
 * todos los barrios juntos.
 */
export function vistaResultados(
    nivel: NivelGeo,
    zonas: (ResumenZona & { nombre: string })[],
    candidatos: string[],
    titulo: string,
    casco?: ResumenZona,
    fondo?: string,
): VistaResultados {
    const porNombre = new Map(zonas.map((z) => [z.nombre, z]));
    const fichas: Record<string, FichaZona> = Object.fromEntries(
        nivel.zonas.map((z) => [
            z.nombre,
            { titulo: z.nombre, lineas: lineasFicha(porNombre.get(z.nombre)) },
        ]),
    );
    const cascoDibujo: ZonaDibujo[] =
        casco && nivel.casco
            ? [
                  {
                      id: CASCO_RESULTADOS,
                      nombre: 'Casco urbano',
                      trazado: nivel.casco.trazado,
                      rotulo: nivel.casco.rotulo,
                      color: colorZona(candidatos, casco),
                      encima: true,
                  },
              ]
            : [];

    if (casco) {
        fichas[CASCO_RESULTADOS] = {
            titulo: 'Casco urbano',
            lineas: lineasFicha(casco),
        };
    }

    const conDatos = nivel.zonas.filter(
        (z) => (porNombre.get(z.nombre)?.n ?? 0) > 0,
    ).length;

    return {
        lienzo: nivel.lienzo,
        zonas: [
            ...cascoDibujo,
            ...[...nivel.zonas]
                .sort(
                    (a, b) =>
                        (porNombre.get(b.nombre)?.n ?? 0) -
                        (porNombre.get(a.nombre)?.n ?? 0),
                )
                .map((z) => ({
                    id: z.nombre,
                    nombre: z.nombre,
                    trazado: z.trazado,
                    rotulo: z.rotulo,
                    color: colorZona(candidatos, porNombre.get(z.nombre)),
                })),
        ],
        borde: nivel.borde,
        fondo,
        fichas,
        fuente: nivel.fuente,
        nota: nivel.nota,
        descripcion: `${titulo}: ${num(conDatos)} de ${num(nivel.zonas.length)} zonas con consultas.`,
    };
}

/** Candidatos que van adelante en alguna zona con 30 o más, para la leyenda. */
export function lideresDeLeyenda(
    candidatos: string[],
    zonas: (ResumenZona | undefined)[],
): string[] {
    const lideres = new Set(
        zonas
            .filter(
                (z): z is ResumenZona =>
                    !!z && z.n >= MINIMO && z.lider !== null,
            )
            .map((z) => z.lider as string),
    );

    return candidatos.filter((c) => lideres.has(c));
}
