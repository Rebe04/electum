import { useSyncExternalStore } from 'react';

const consulta = '(min-width: 640px)';

function suscribir(avisar: () => void): () => void {
    const medios = window.matchMedia(consulta);
    medios.addEventListener('change', avisar);

    return () => medios.removeEventListener('change', avisar);
}

/** ≥ 640 px (doc 06 §2): modales como Dialog; por debajo, bottom sheet. */
export function useEsEscritorio(): boolean {
    return useSyncExternalStore(
        suscribir,
        () => window.matchMedia(consulta).matches,
        () => false,
    );
}
