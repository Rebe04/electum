import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

type Props = {
    id: string;
    marcada: boolean;
    onCambiar: (marcada: boolean) => void;
    error?: string;
};

/** Autorización de datos del líder (RN-12, RF-FIC-03): en su ficha y al crearlo (RF-USU-03). */
export default function AutorizacionLider({
    id,
    marcada,
    onCambiar,
    error,
}: Props) {
    return (
        <div className="grid gap-1.5 sm:col-span-2">
            <div className="flex min-h-11 items-start gap-3">
                <Checkbox
                    id={id}
                    className="mt-1"
                    checked={marcada}
                    onCheckedChange={(valor) => onCambiar(valor === true)}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? `${id}-error` : undefined}
                />
                <Label htmlFor={id} className="leading-snug font-normal">
                    La persona autorizó el tratamiento de sus datos personales y
                    su foto para fines de la campaña (Ley 1581 de 2012).
                </Label>
            </div>
            {error && (
                <p
                    id={`${id}-error`}
                    role="alert"
                    className="text-sm text-peligro"
                >
                    {error}
                </p>
            )}
        </div>
    );
}
