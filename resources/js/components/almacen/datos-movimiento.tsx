import Campo from '@/components/campo';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

type Datos = { fecha: string; acta: string; nota: string };

type Props = {
    valor: Datos;
    hoy: string;
    onCambiar: (cambio: Partial<Datos>) => void;
    errores: Partial<Record<keyof Datos, string>>;
};

/** Fecha (no futura), acta o soporte y nota de un movimiento (RF-ALM-04). */
export default function DatosMovimiento({
    valor,
    hoy,
    onCambiar,
    errores,
}: Props) {
    return (
        <div className="grid gap-3 sm:grid-cols-2">
            <Campo id="mov-fecha" etiqueta="Fecha" error={errores.fecha}>
                {(control) => (
                    <Input
                        {...control}
                        type="date"
                        max={hoy}
                        value={valor.fecha}
                        onChange={(e) => onCambiar({ fecha: e.target.value })}
                        required
                    />
                )}
            </Campo>
            <Campo
                id="mov-acta"
                etiqueta="Acta o soporte"
                opcional
                error={errores.acta}
            >
                {(control) => (
                    <Input
                        {...control}
                        value={valor.acta}
                        onChange={(e) => onCambiar({ acta: e.target.value })}
                        maxLength={40}
                    />
                )}
            </Campo>
            <Campo
                id="mov-nota"
                etiqueta="Nota"
                opcional
                error={errores.nota}
                className="sm:col-span-2"
            >
                {(control) => (
                    <Textarea
                        {...control}
                        value={valor.nota}
                        onChange={(e) => onCambiar({ nota: e.target.value })}
                        maxLength={300}
                        rows={2}
                    />
                )}
            </Campo>
        </div>
    );
}
