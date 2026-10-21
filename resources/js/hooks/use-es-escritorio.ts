import { useSyncExternalStore } from 'react';

function usarConsulta(consulta: string): boolean {
    return useSyncExternalStore(
        (avisar) => {
            const medios = window.matchMedia(consulta);
            medios.addEventListener('change', avisar);

            return () => medios.removeEventListener('change', avisar);
        },
        () => window.matchMedia(consulta).matches,
        () => false,
    );
}

/** ≥ 640 px (doc 06 §2): modales como Dialog; por debajo, bottom sheet. */
export function useEsEscritorio(): boolean {
    return usarConsulta('(min-width: 640px)');
}

/** ≥ 1024 px (`lg:`): vistas amplias, como el mes de la agenda (RF-AGE-02). */
export function useEsPantallaAncha(): boolean {
    return usarConsulta('(min-width: 1024px)');
}
