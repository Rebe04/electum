import { Link } from '@inertiajs/react';
import { index } from '@/routes/almacen';

/** Enlace de regreso a las existencias. */
export default function VolverAlmacen() {
    return (
        <Link
            href={index.url()}
            className="text-sm font-semibold text-primario"
        >
            ‹ Almacén
        </Link>
    );
}
