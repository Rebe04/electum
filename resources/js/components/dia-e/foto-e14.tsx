import { Camera, ImageUp } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { prepararFotoE14 } from '@/lib/e14';
import { num } from '@/lib/formato';

type Props = {
    foto: Blob | null;
    /** La mesa ya tiene una foto enviada (corrección). */
    hayFotoEnviada: boolean;
    error?: string;
    onFoto: (foto: Blob) => void;
    onError: (mensaje: string) => void;
};

/**
 * Paso 1 del E-14 (RF-DIA-04): cámara trasera o galería; la foto se reduce en el celular antes de
 * enviarla y se muestra para revisar que se lea.
 */
export default function FotoE14({
    foto,
    hayFotoEnviada,
    error,
    onFoto,
    onError,
}: Props) {
    const id = useId();
    const camara = useRef<HTMLInputElement>(null);
    const galeria = useRef<HTMLInputElement>(null);
    const [procesando, setProcesando] = useState(false);
    const [vista, setVista] = useState<string | null>(null);

    useEffect(() => {
        if (!foto) {
            setVista(null);

            return;
        }

        const url = URL.createObjectURL(foto);
        setVista(url);

        return () => URL.revokeObjectURL(url);
    }, [foto]);

    async function elegir(archivo: File | undefined) {
        if (!archivo) {
            return;
        }

        setProcesando(true);

        try {
            onFoto(await prepararFotoE14(archivo));
        } catch (e) {
            onError(e instanceof Error ? e.message : String(e));
        } finally {
            setProcesando(false);

            for (const entrada of [camara.current, galeria.current]) {
                if (entrada) {
                    entrada.value = '';
                }
            }
        }
    }

    return (
        <section
            aria-labelledby={`${id}-titulo`}
            className="grid gap-3 rounded-tarjeta bg-superficie p-4 shadow-tarjeta"
        >
            <h2
                id={`${id}-titulo`}
                className="font-display text-lg font-semibold"
            >
                1. Foto del formulario E-14
            </h2>
            <input
                ref={camara}
                type="file"
                accept="image/*"
                capture="environment"
                className="sr-only"
                tabIndex={-1}
                aria-hidden="true"
                data-testid="foto-camara"
                onChange={(e) => void elegir(e.target.files?.[0])}
            />
            <input
                ref={galeria}
                type="file"
                accept="image/jpeg,image/png,image/webp,image/heic,image/heif"
                className="sr-only"
                tabIndex={-1}
                aria-hidden="true"
                data-testid="foto-galeria"
                onChange={(e) => void elegir(e.target.files?.[0])}
            />
            <div className="grid gap-2 sm:grid-cols-2">
                <Button
                    type="button"
                    size="lg"
                    disabled={procesando}
                    onClick={() => camara.current?.click()}
                    aria-describedby={error ? `${id}-error` : undefined}
                >
                    {procesando ? <Spinner /> : <Camera aria-hidden="true" />}
                    {foto ? 'Tomar otra foto' : 'Tomar foto del E-14'}
                </Button>
                <Button
                    type="button"
                    size="lg"
                    variant="outline"
                    disabled={procesando}
                    onClick={() => galeria.current?.click()}
                >
                    <ImageUp aria-hidden="true" />
                    Subir desde la galería
                </Button>
            </div>
            {vista && foto ? (
                <figure className="grid gap-2">
                    <img
                        src={vista}
                        alt="Foto del formulario E-14 que se va a enviar"
                        className="max-h-[60vh] w-full rounded-control border border-borde object-contain"
                    />
                    <figcaption className="text-sm text-suave">
                        Revise que se lean los números y las firmas. Si sale
                        borrosa, tómela de nuevo. (
                        {num(Math.round(foto.size / 1024))} KB)
                    </figcaption>
                </figure>
            ) : (
                <p className="text-sm text-suave">
                    {hayFotoEnviada
                        ? 'Ya hay una foto enviada. Tome otra solo si necesita reemplazarla.'
                        : 'Aún no ha tomado la foto.'}
                </p>
            )}
            <p className="text-sm text-suave">
                Que se vea completo, derecho y legible, con las firmas. Solo el
                formulario E-14: no fotografíe tarjetones.
            </p>
            <InputError id={`${id}-error`} role="alert" message={error} />
        </section>
    );
}
