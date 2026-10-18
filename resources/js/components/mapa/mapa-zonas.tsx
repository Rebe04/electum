import { Maximize, Minus, Plus } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { KeyboardEvent, PointerEvent as EventoPuntero } from 'react';
import { Button } from '@/components/ui/button';
import { parteMayor, seTocan } from '@/lib/trazado';
import type { Caja } from '@/lib/trazado';
import { cn } from '@/lib/utils';
import type { Punto } from '@/types/mapa';

/** Zona que se dibuja, en el orden en que se reparten los rótulos (la primera, primero). */
export type ZonaDibujo = {
    id: string;
    nombre: string;
    trazado: string;
    rotulo: Punto;
    color: string;
    /**
     * Se dibuja sobre las demás aunque su rótulo vaya primero: el casco urbano queda dentro de
     * las veredas y, si no, no se vería ni se podría tocar.
     */
    encima?: boolean;
};

type Props = {
    lienzo: Punto;
    zonas: ZonaDibujo[];
    /** Contorno del municipio, solo para dibujar. */
    borde?: string;
    /** URL del plano de fondo (en gris). */
    fondo?: string;
    /** Texto alternativo del mapa. */
    descripcion: string;
    seleccionada: string | null;
    /** Zona tocada; `null` al tocar fuera de las zonas. */
    onSeleccionar: (id: string | null) => void;
    className?: string;
};

type Vista = { k: number; cx: number; cy: number };

/** "+" y "−" acercan o alejan un 60 %. */
const ZOOM_BOTON = 1.6;
const ZOOM_RUEDA = 1.25;
const ZOOM_MAXIMO = 8;
/** Píxeles que hay que mover para que sea arrastre y no toque. */
const UMBRAL_ARRASTRE = 3;
/** Tamaño de los rótulos en pantalla, igual con cualquier zoom. */
const LETRA = 12;

/** Entre 1× (todo el mapa) y 8×, sin salirse del lienzo. */
function ajustar(vista: Vista, [ancho, alto]: Punto): Vista {
    const k = Math.min(ZOOM_MAXIMO, Math.max(1, vista.k));
    const mitadX = ancho / k / 2;
    const mitadY = alto / k / 2;

    return {
        k,
        cx: Math.min(ancho - mitadX, Math.max(mitadX, vista.cx)),
        cy: Math.min(alto - mitadY, Math.max(mitadY, vista.cy)),
    };
}

/** Acerca o aleja dejando quieto el punto del lienzo que está bajo el puntero. */
function zoomEn(
    vista: Vista,
    factor: number,
    [px, py]: Punto,
    lienzo: Punto,
): Vista {
    const k = Math.min(ZOOM_MAXIMO, Math.max(1, vista.k * factor));
    const f = vista.k / k;

    return ajustar(
        { k, cx: px - (px - vista.cx) * f, cy: py - (py - vista.cy) * f },
        lienzo,
    );
}

/** Píxeles de pantalla por unidad del lienzo (`preserveAspectRatio` meet). */
function escalaDe(
    rect: { width: number; height: number },
    vista: Vista,
    [ancho, alto]: Punto,
): number {
    return (
        Math.min(
            rect.width / (ancho / vista.k),
            rect.height / (alto / vista.k),
        ) || 1
    );
}

/** Punto de la pantalla en unidades del lienzo. */
function aLienzo(
    svg: SVGSVGElement,
    vista: Vista,
    lienzo: Punto,
    x: number,
    y: number,
): Punto {
    const rect = svg.getBoundingClientRect();
    const escala = escalaDe(rect, vista, lienzo);
    const vw = lienzo[0] / vista.k;
    const vh = lienzo[1] / vista.k;

    return [
        vista.cx -
            vw / 2 +
            (x - rect.left - (rect.width - vw * escala) / 2) / escala,
        vista.cy -
            vh / 2 +
            (y - rect.top - (rect.height - vh * escala) / 2) / escala,
    ];
}

function distancia([ax, ay]: Punto, [bx, by]: Punto): number {
    return Math.hypot(ax - bx, ay - by);
}

/**
 * Mapa de zonas en SVG (RF-MAP-03, doc 06 §4): zonas coloreadas, rótulos que caben y no se
 * enciman, zona tocada resaltada, botones "+", "−" y "Todo", rueda centrada en el puntero,
 * arrastre (umbral de 3 px) y pellizco con dos dedos. Lo usan Mapa, Inicio y Consultas.
 */
export default function MapaZonas({
    lienzo,
    zonas,
    borde,
    fondo,
    descripcion,
    seleccionada,
    onSeleccionar,
    className,
}: Props) {
    const [ancho, alto] = lienzo;
    const svg = useRef<SVGSVGElement>(null);
    const [vista, setVista] = useState<Vista>({
        k: 1,
        cx: ancho / 2,
        cy: alto / 2,
    });
    const [tamano, setTamano] = useState<Punto>([360, 400]);
    const gesto = useRef({
        punteros: new Map<number, Punto>(),
        movido: 0,
        zona: null as string | null,
        distancia: 0,
    });

    useEffect(() => {
        const elemento = svg.current;

        if (!elemento) {
            return;
        }

        const medir = () => {
            const rect = elemento.getBoundingClientRect();

            if (rect.width > 0 && rect.height > 0) {
                setTamano([rect.width, rect.height]);
            }
        };
        const observador = new ResizeObserver(medir);

        medir();
        observador.observe(elemento);

        return () => observador.disconnect();
    }, []);

    const zoomActual = useRef(1);

    useEffect(() => {
        zoomActual.current = vista.k;
    }, [vista.k]);

    // La rueda necesita un oyente no pasivo para no desplazar la página.
    useEffect(() => {
        const elemento = svg.current;

        if (!elemento) {
            return;
        }

        const rueda = (evento: WheelEvent) => {
            const acercar = evento.deltaY < 0;

            // Si el zoom no cambia (desplazamiento horizontal, o ya en el tope), la página se mueve.
            if (
                evento.deltaY === 0 ||
                (acercar && zoomActual.current >= ZOOM_MAXIMO) ||
                (!acercar && zoomActual.current <= 1)
            ) {
                return;
            }

            evento.preventDefault();
            const factor = acercar ? ZOOM_RUEDA : 1 / ZOOM_RUEDA;

            setVista((v) =>
                zoomEn(
                    v,
                    factor,
                    aLienzo(
                        elemento,
                        v,
                        [ancho, alto],
                        evento.clientX,
                        evento.clientY,
                    ),
                    [ancho, alto],
                ),
            );
        };

        elemento.addEventListener('wheel', rueda, { passive: false });

        return () => elemento.removeEventListener('wheel', rueda);
    }, [ancho, alto]);

    const partes = useMemo(
        () => new Map(zonas.map((z) => [z.id, parteMayor(z.trazado).caja])),
        [zonas],
    );

    const vw = ancho / vista.k;
    const vh = alto / vista.k;
    const letra =
        LETRA /
        escalaDe({ width: tamano[0], height: tamano[1] }, vista, lienzo);

    const rotulos = useMemo(() => {
        const ocupados: Caja[] = [];
        const lista: ZonaDibujo[] = [];

        for (const zona of zonas) {
            const parte = partes.get(zona.id);
            const anchoTexto = zona.nombre.length * letra * 0.56;
            const altoTexto = letra * 1.25;

            if (
                !parte ||
                anchoTexto > parte.ancho * 0.95 ||
                altoTexto > parte.alto
            ) {
                continue;
            }

            const caja = {
                x: zona.rotulo[0] - anchoTexto / 2,
                y: zona.rotulo[1] - altoTexto / 2,
                ancho: anchoTexto,
                alto: altoTexto,
            };

            if (!ocupados.some((otra) => seTocan(otra, caja))) {
                ocupados.push(caja);
                lista.push(zona);
            }
        }

        return lista;
    }, [zonas, partes, letra]);

    // Las de `encima` (el casco) sobre las demás y la zona resaltada al final, con su borde encima.
    const orden = [
        ...zonas.filter((z) => !z.encima && z.id !== seleccionada),
        ...zonas.filter((z) => z.encima && z.id !== seleccionada),
        ...zonas.filter((z) => z.id === seleccionada),
    ];

    function zoom(factor: number) {
        setVista((v) => zoomEn(v, factor, [v.cx, v.cy], lienzo));
    }

    function verTodo() {
        setVista({ k: 1, cx: ancho / 2, cy: alto / 2 });
    }

    function mover(dx: number, dy: number, escala: number) {
        setVista((v) =>
            ajustar(
                { ...v, cx: v.cx - dx / escala, cy: v.cy - dy / escala },
                lienzo,
            ),
        );
    }

    function alBajar(evento: EventoPuntero<SVGSVGElement>) {
        const g = gesto.current;

        if (g.punteros.size === 0) {
            g.movido = 0;
            g.zona =
                (evento.target as Element)
                    .closest('[data-zona]')
                    ?.getAttribute('data-zona') ?? null;
        }

        g.punteros.set(evento.pointerId, [evento.clientX, evento.clientY]);

        if (g.punteros.size === 2) {
            const [a, b] = [...g.punteros.values()];
            g.distancia = distancia(a, b);
            // Un pellizco nunca abre la ficha.
            g.movido = Number.POSITIVE_INFINITY;
        }

        evento.currentTarget.setPointerCapture?.(evento.pointerId);
    }

    function alMover(evento: EventoPuntero<SVGSVGElement>) {
        const g = gesto.current;
        const previo = g.punteros.get(evento.pointerId);
        const elemento = svg.current;

        if (!previo || !elemento) {
            return;
        }

        const actual: Punto = [evento.clientX, evento.clientY];
        g.punteros.set(evento.pointerId, actual);

        if (g.punteros.size === 1) {
            const dx = actual[0] - previo[0];
            const dy = actual[1] - previo[1];
            g.movido += Math.abs(dx) + Math.abs(dy);

            if (g.movido > UMBRAL_ARRASTRE) {
                mover(
                    dx,
                    dy,
                    escalaDe(elemento.getBoundingClientRect(), vista, lienzo),
                );
            }

            return;
        }

        const [a, b] = [...g.punteros.values()];
        const ahora = distancia(a, b);

        if (g.distancia > 0 && ahora > 0) {
            const factor = ahora / g.distancia;
            const medio: Punto = [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2];

            setVista((v) =>
                zoomEn(
                    v,
                    factor,
                    aLienzo(elemento, v, lienzo, medio[0], medio[1]),
                    lienzo,
                ),
            );
        }

        g.distancia = ahora;
    }

    function alSubir(evento: EventoPuntero<SVGSVGElement>, cancelado = false) {
        const g = gesto.current;

        if (!g.punteros.delete(evento.pointerId)) {
            return;
        }

        if (cancelado) {
            g.movido = Number.POSITIVE_INFINITY;
        }

        if (g.punteros.size === 0 && g.movido <= UMBRAL_ARRASTRE) {
            onSeleccionar(g.zona);
        }

        if (g.punteros.size < 2) {
            g.distancia = 0;
        }
    }

    function teclas(evento: KeyboardEvent<HTMLDivElement>) {
        const paso = 40;
        const acciones: Record<string, () => void> = {
            '+': () => zoom(ZOOM_BOTON),
            '=': () => zoom(ZOOM_BOTON),
            '-': () => zoom(1 / ZOOM_BOTON),
            '0': verTodo,
            ArrowLeft: () =>
                mover(
                    paso,
                    0,
                    escalaDe(
                        { width: tamano[0], height: tamano[1] },
                        vista,
                        lienzo,
                    ),
                ),
            ArrowRight: () =>
                mover(
                    -paso,
                    0,
                    escalaDe(
                        { width: tamano[0], height: tamano[1] },
                        vista,
                        lienzo,
                    ),
                ),
            ArrowUp: () =>
                mover(
                    0,
                    paso,
                    escalaDe(
                        { width: tamano[0], height: tamano[1] },
                        vista,
                        lienzo,
                    ),
                ),
            ArrowDown: () =>
                mover(
                    0,
                    -paso,
                    escalaDe(
                        { width: tamano[0], height: tamano[1] },
                        vista,
                        lienzo,
                    ),
                ),
            Escape: () => onSeleccionar(null),
        };
        const accion = acciones[evento.key];

        if (accion) {
            evento.preventDefault();
            accion();
        }
    }

    return (
        <div
            className={cn(
                'relative min-h-60 w-full overflow-hidden rounded-tarjeta border border-borde bg-neutro-fondo',
                className,
            )}
            // Toma la proporción del lienzo: un municipio ancho no deja espacio vacío en el celular.
            // El alto máximo lo pone quien lo usa.
            style={{ aspectRatio: `${ancho} / ${alto}` }}
            role="group"
            aria-label="Mapa: + y − acercan o alejan, las flechas lo mueven, 0 vuelve a todo el mapa"
            tabIndex={0}
            onKeyDown={teclas}
        >
            <svg
                ref={svg}
                role="img"
                aria-label={descripcion}
                viewBox={`${vista.cx - vw / 2} ${vista.cy - vh / 2} ${vw} ${vh}`}
                preserveAspectRatio="xMidYMid meet"
                className="h-full w-full cursor-grab touch-none select-none"
                onPointerDown={alBajar}
                onPointerMove={alMover}
                onPointerUp={(e) => alSubir(e)}
                onPointerCancel={(e) => alSubir(e, true)}
            >
                {fondo && (
                    <image
                        href={fondo}
                        x={0}
                        y={0}
                        width={ancho}
                        height={alto}
                        preserveAspectRatio="none"
                        className="pointer-events-none opacity-60 grayscale"
                    />
                )}
                {orden.map((zona) => (
                    <path
                        key={zona.id}
                        d={zona.trazado}
                        data-zona={zona.id}
                        fill={zona.color}
                        fillOpacity={fondo ? 0.8 : 1}
                        fillRule="evenodd"
                        stroke={
                            zona.id === seleccionada ? '#0e1530' : '#ffffff'
                        }
                        strokeWidth={zona.id === seleccionada ? 2.5 : 1}
                        vectorEffect="non-scaling-stroke"
                        className="cursor-pointer"
                    />
                ))}
                {borde && (
                    <path
                        d={borde}
                        fill="none"
                        stroke="#55607a"
                        strokeWidth={1.5}
                        vectorEffect="non-scaling-stroke"
                        className="pointer-events-none"
                    />
                )}
                <g aria-hidden="true" className="pointer-events-none">
                    {rotulos.map((zona) => (
                        <text
                            key={zona.id}
                            x={zona.rotulo[0]}
                            y={zona.rotulo[1]}
                            fontSize={letra}
                            textAnchor="middle"
                            dominantBaseline="central"
                            stroke="#ffffff"
                            strokeWidth={letra * 0.22}
                            strokeLinejoin="round"
                            paintOrder="stroke"
                            className="fill-texto font-semibold"
                        >
                            {zona.nombre}
                        </text>
                    ))}
                </g>
            </svg>
            <div className="absolute top-2 right-2 grid gap-1.5">
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    className="size-11 bg-superficie"
                    aria-label="Acercar"
                    onClick={() => zoom(ZOOM_BOTON)}
                >
                    <Plus aria-hidden="true" />
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    className="size-11 bg-superficie"
                    aria-label="Alejar"
                    onClick={() => zoom(1 / ZOOM_BOTON)}
                >
                    <Minus aria-hidden="true" />
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    className="size-11 bg-superficie"
                    aria-label="Ver todo el mapa"
                    onClick={verTodo}
                >
                    <Maximize aria-hidden="true" />
                </Button>
            </div>
        </div>
    );
}
