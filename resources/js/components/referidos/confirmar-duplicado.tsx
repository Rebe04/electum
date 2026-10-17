import Confirmar from '@/components/confirmar';

/**
 * RF-REF-03: si el servidor responde `errors.confirmar_duplicado`, se pide confirmación con su
 * mensaje (nunca dice quién tiene a la persona) y se reenvía con `confirmar_duplicado: true`.
 */
export default function ConfirmarDuplicado({
    mensaje,
    onCerrar,
    onConfirmar,
}: {
    /** Mensaje del servidor; `null` con el diálogo cerrado. */
    mensaje: string | null;
    onCerrar: () => void;
    onConfirmar: () => Promise<unknown>;
}) {
    return (
        <Confirmar
            abierto={mensaje !== null}
            onCerrar={onCerrar}
            titulo="Persona ya registrada"
            mensaje={mensaje ?? ''}
            textoConfirmar="Registrar como duplicado"
            onConfirmar={onConfirmar}
        />
    );
}
