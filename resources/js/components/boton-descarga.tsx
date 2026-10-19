import { Download } from 'lucide-react';
import { useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { mostrarAviso } from '@/lib/avisos';
import { descargarArchivo } from '@/lib/descargas';
import { TEXTOS } from '@/lib/textos';

type Props = {
    href: string;
    children: ReactNode;
    variant?: ComponentProps<typeof Button>['variant'];
    /** Sin el ícono de descarga (cuando el texto ya lo trae). */
    sinIcono?: boolean;
};

/**
 * Enlace de descarga de Excel con aspecto de botón: al pulsarlo, mientras el servidor arma el archivo
 * muestra "Generando el Excel…" y no deja volver a pulsar; si se pasa el límite de descargas o algo
 * falla, lo avisa. Con la sesión vencida abre el enlace normal, que lleva al ingreso.
 */
export default function BotonDescarga({
    href,
    children,
    variant = 'outline',
    sinIcono = false,
}: Props) {
    const [generando, setGenerando] = useState(false);

    async function descargar() {
        setGenerando(true);

        try {
            const resultado = await descargarArchivo(href);

            if (resultado === 'limite') {
                mostrarAviso({ tipo: 'aviso', mensaje: TEXTOS.descargaLimite });
            } else if (resultado === 'error') {
                mostrarAviso({ tipo: 'error', mensaje: TEXTOS.descargaError });
            } else if (resultado === 'sesion') {
                window.location.assign(href);
            }
        } finally {
            setGenerando(false);
        }
    }

    return (
        <Button asChild variant={variant}>
            <a
                href={href}
                aria-disabled={generando}
                aria-busy={generando}
                className={
                    generando ? 'pointer-events-none opacity-70' : undefined
                }
                onClick={(e) => {
                    // Un clic normal descarga con aviso de espera; con Ctrl o el botón del medio, el
                    // navegador abre el enlace como siempre.
                    if (
                        e.ctrlKey ||
                        e.metaKey ||
                        e.shiftKey ||
                        e.button !== 0
                    ) {
                        return;
                    }

                    e.preventDefault();

                    if (!generando) {
                        void descargar();
                    }
                }}
            >
                {generando ? (
                    <Spinner aria-hidden="true" />
                ) : (
                    !sinIcono && <Download aria-hidden="true" />
                )}
                {generando ? TEXTOS.generandoExcel : children}
            </a>
        </Button>
    );
}
