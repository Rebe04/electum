import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { mostrarAviso } from '@/lib/avisos';
import { normalizarCedula } from '@/lib/cedula';

/**
 * RF-REF-10: abre la consulta oficial en otra pestaña y copia la cédula (solo dígitos) para
 * pegarla allí. La aplicación no consulta ni guarda nada de esa página.
 */
export default function BotonRegistraduria({
    id,
    url,
    cedula,
}: {
    id: string;
    url: string;
    cedula: string;
}) {
    const [, copiar] = useClipboard();

    async function copiarCedula() {
        const digitos = normalizarCedula(cedula);

        if (digitos !== '' && (await copiar(digitos))) {
            mostrarAviso({
                tipo: 'exito',
                mensaje:
                    'Cédula copiada: péguela en la página de la Registraduría',
            });
        }
    }

    return (
        <div className="grid gap-1.5 sm:col-span-2">
            <Button
                asChild
                variant="outline"
                className="w-full text-center whitespace-normal"
            >
                <a
                    href={url}
                    target="_blank"
                    rel="noopener noreferrer"
                    aria-describedby={`${id}-nota`}
                    onClick={() => void copiarCedula()}
                >
                    Consultar puesto y mesa en la Registraduría ↗
                </a>
            </Button>
            <p id={`${id}-nota`} className="text-sm text-suave">
                Abre la consulta oficial en otra pestaña. Copie allí la cédula
                de la persona y anote el puesto y la mesa.
            </p>
        </div>
    );
}
