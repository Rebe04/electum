// RF-SIS-08: registro del service worker (solo en producción) y aviso de versión nueva.
import { toast } from 'sonner';

/** El service worker vive en la raíz para que su alcance sea toda la app (vite.config.ts). */
const SERVICE_WORKER = '/sw.js';

/**
 * Registra el service worker. Una versión nueva no recarga sola (doc 06 §8: no se interrumpe un
 * reporte ni una consulta a medias): se avisa y la persona actualiza cuando termine.
 */
export function registrarServiceWorker(): void {
    if (!('serviceWorker' in navigator) || import.meta.env.DEV) {
        return;
    }

    void import('workbox-window').then(({ Workbox }) => {
        const wb = new Workbox(SERVICE_WORKER, { scope: '/' });

        wb.addEventListener('waiting', () => {
            toast.info('Hay una versión nueva de la aplicación.', {
                id: 'version-nueva',
                description: 'Actualice cuando termine lo que está haciendo.',
                duration: Number.POSITIVE_INFINITY,
                action: {
                    label: 'Actualizar',
                    onClick: () => {
                        wb.addEventListener('controlling', () =>
                            window.location.reload(),
                        );
                        wb.messageSkipWaiting();
                    },
                },
            });
        });

        void wb.register();
    });
}
