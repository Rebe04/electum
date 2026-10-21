import { Trash2 } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { num } from '@/lib/formato';
import type { LineaForm, OpcionInsumo } from '@/types/almacen';

const MAXIMO = 30;

type Props = {
    lineas: LineaForm[];
    onCambiar: (lineas: LineaForm[]) => void;
    opciones: OpcionInsumo[];
    /** Texto de lo disponible junto a cada opción: "quedan 100", "tiene 30"… */
    disponible?: (opcion: OpcionInsumo) => string;
    errores: Record<string, string | undefined>;
};

export const lineaVacia = (): LineaForm => ({ insumo_id: '', cantidad: '' });

/** Líneas convertidas a lo que espera el servidor (RF-ALM-04, RF-ALM-06). */
export function lineasParaEnviar(lineas: LineaForm[]) {
    return lineas.map((l) => ({
        insumo_id: Number(l.insumo_id),
        cantidad: Number(l.cantidad),
    }));
}

/**
 * Las líneas de un movimiento: insumo + cantidad, de 1 a 30 (RF-ALM-04, RF-ALM-06). Un insumo ya
 * elegido en otra línea no se ofrece de nuevo.
 */
export default function LineasInsumo({
    lineas,
    onCambiar,
    opciones,
    disponible,
    errores,
}: Props) {
    const cambiar = (i: number, cambio: Partial<LineaForm>) =>
        onCambiar(lineas.map((l, j) => (j === i ? { ...l, ...cambio } : l)));

    return (
        <fieldset className="grid gap-3">
            <legend className="mb-1 font-semibold">Insumos</legend>
            {lineas.map((linea, i) => {
                const usados = new Set(
                    lineas.filter((_, j) => j !== i).map((l) => l.insumo_id),
                );
                const errorInsumo = errores[`lineas.${i}.insumo_id`];
                const errorCantidad = errores[`lineas.${i}.cantidad`];

                return (
                    <div
                        key={i}
                        className="grid grid-cols-[minmax(0,1fr)_6.5rem_auto] items-start gap-2"
                    >
                        <div className="grid gap-1">
                            <Label
                                htmlFor={`linea-${i}-insumo`}
                                className="sr-only"
                            >
                                Insumo {i + 1}
                            </Label>
                            <NativeSelect
                                id={`linea-${i}-insumo`}
                                value={linea.insumo_id}
                                aria-invalid={errorInsumo ? true : undefined}
                                onChange={(e) =>
                                    cambiar(i, { insumo_id: e.target.value })
                                }
                                required
                            >
                                <option value="">Seleccione el insumo…</option>
                                {opciones
                                    .filter(
                                        (o) =>
                                            !usados.has(String(o.id)) ||
                                            String(o.id) === linea.insumo_id,
                                    )
                                    .map((o) => (
                                        <option key={o.id} value={o.id}>
                                            {o.nombre}
                                            {disponible
                                                ? ` (${disponible(o)})`
                                                : ''}
                                        </option>
                                    ))}
                            </NativeSelect>
                            <InputError message={errorInsumo} />
                        </div>
                        <div className="grid gap-1">
                            <Label
                                htmlFor={`linea-${i}-cantidad`}
                                className="sr-only"
                            >
                                Cantidad {i + 1}
                            </Label>
                            <Input
                                id={`linea-${i}-cantidad`}
                                type="number"
                                inputMode="numeric"
                                min={1}
                                max={100000}
                                placeholder="Cantidad"
                                value={linea.cantidad}
                                aria-invalid={errorCantidad ? true : undefined}
                                onChange={(e) =>
                                    cambiar(i, { cantidad: e.target.value })
                                }
                                required
                            />
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="size-11"
                            aria-label={`Quitar el insumo ${i + 1}`}
                            disabled={lineas.length === 1}
                            onClick={() =>
                                onCambiar(lineas.filter((_, j) => j !== i))
                            }
                        >
                            <Trash2 aria-hidden="true" />
                        </Button>
                        {errorCantidad && (
                            <p
                                role="alert"
                                className="col-span-3 text-sm text-peligro"
                            >
                                {errorCantidad}
                            </p>
                        )}
                    </div>
                );
            })}
            <InputError message={errores.lineas} />
            {lineas.length < MAXIMO && lineas.length < opciones.length && (
                <Button
                    type="button"
                    variant="outline"
                    className="justify-self-start"
                    onClick={() => onCambiar([...lineas, lineaVacia()])}
                >
                    + Agregar insumo
                </Button>
            )}
        </fieldset>
    );
}

/** "100 unidades". */
export function cantidadCon(n: number, unidad: string): string {
    return `${num(n)} ${unidad}`;
}
