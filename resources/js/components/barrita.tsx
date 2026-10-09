type Props = { valor: number; maximo: number; etiqueta: string };

/** Barra proporcional; el ancho va por `style` de React (CSSOM, permitido por la CSP). */
export default function Barrita({ valor, maximo, etiqueta }: Props) {
    const porcentaje =
        maximo > 0 ? Math.min(100, Math.max(0, (valor / maximo) * 100)) : 0;

    return (
        <div
            className="h-2 w-full rounded-full bg-neutro-fondo"
            role="img"
            aria-label={etiqueta}
        >
            <div
                data-testid="barrita-relleno"
                className="h-full rounded-full bg-primario-2"
                style={{ width: `${porcentaje}%` }}
            />
        </div>
    );
}
