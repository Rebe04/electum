import { Head } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { inicio } from '@/routes';

type Props = {
    status: 403 | 404 | 419 | 429 | 500 | 503;
    titulo: string;
    descripcion: string;
};

// Página única de error (doc 03 §8); textos en lang/es/errores.php.
export default function PaginaError({ status, titulo, descripcion }: Props) {
    return (
        <>
            <Head title={titulo} />

            <div className="grid gap-5 text-center">
                <p className="text-sm font-medium text-muted-foreground">
                    Error {status}
                </p>
                <h2 className="text-xl font-semibold">{titulo}</h2>
                <p className="text-base text-muted-foreground">{descripcion}</p>

                {/* Visita completa, no Inertia: un invitado no debe recibir el aviso "Su sesión terminó". */}
                <Button asChild className="h-12 w-full text-base">
                    <a href={inicio.url()}>Volver al inicio</a>
                </Button>
            </div>
        </>
    );
}
