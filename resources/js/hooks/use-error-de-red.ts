import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/** Texto del legado cuando la petición no llega al servidor (public/app.js:87). */
export const SIN_CONEXION =
    'Sin conexión. Revise el internet e intente de nuevo.';

/**
 * Aviso de red para formularios Inertia: devuelve el texto de "sin conexión" cuando
 * una visita falla por la red y lo limpia al iniciar la siguiente visita.
 */
export function useErrorDeRed(): string | null {
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        const quitarInicio = router.on('start', () => setError(null));
        const quitarError = router.on('networkError', () => {
            setError(SIN_CONEXION);

            // Ya se avisa en pantalla: no propagar el rechazo de la promesa.
            return false;
        });

        return () => {
            quitarInicio();
            quitarError();
        };
    }, []);

    return error;
}
