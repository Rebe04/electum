import { HttpNetworkError } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { TEXTOS } from '@/lib/textos';
import type { Toast } from '@/types';

/** Duración de los avisos (doc 06 §2): 3,5 s; los de error, 6 s. */
export const DURACION_AVISO = 3500;
export const DURACION_ERROR = 6000;

export function mostrarAviso({ tipo, mensaje }: Toast): void {
    switch (tipo) {
        case 'exito':
            toast.success(mensaje);
            break;
        case 'aviso':
            toast.warning(mensaje);
            break;
        case 'error':
            toast.error(mensaje, { duration: DURACION_ERROR });
            break;
    }
}

/**
 * Avisos globales: el `flash.toast` de cada visita (también el de la primera carga) y la
 * falta de conexión. Se registran una sola vez, antes de montar la aplicación, para no
 * perder el aviso de la primera página; sonner muestra los avisos creados antes de que
 * su `<Toaster />` se monte.
 */
export function escucharAvisos(): void {
    router.on('flash', (event) => {
        const aviso = event.detail.flash.toast;

        if (aviso) {
            mostrarAviso(aviso);
        }
    });

    router.on('networkError', (event) => {
        // Solo la falta de conexión: un error al dibujar la página no es "sin conexión" y debe verse.
        if (!(event.detail.error instanceof HttpNetworkError)) {
            return;
        }

        toast.error(TEXTOS.sinConexion, {
            id: 'sin-conexion',
            duration: DURACION_ERROR,
        });

        // Ya se avisó: la visita no se rechaza con un error sin capturar.
        return false;
    });
}
