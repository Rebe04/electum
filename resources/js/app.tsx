import { createInertiaApp } from '@inertiajs/react';
import { setNonce } from 'get-nonce';
import { Toaster } from '@/components/ui/sonner';
import AppLayout from '@/layouts/app-layout';
import AccesoLayout from '@/layouts/acceso-layout';
import { escucharAvisos } from '@/lib/avisos';
import { registrarServiceWorker } from '@/lib/pwa';
import type { AppInfo } from '@/types';

// Nonce de la CSP (doc 06 §7): el navegador oculta el atributo pero lo expone en la propiedad.
const nonce =
    document.querySelector<HTMLScriptElement>('script[nonce]')?.nonce ||
    undefined;

// Radix (react-style-singleton) inyecta <style>: necesita el nonce.
if (nonce) {
    setNonce(nonce);
}

escucharAvisos();
registrarServiceWorker();

function tieneApp(props: object): props is { app: AppInfo } {
    return (
        'app' in props &&
        typeof props.app === 'object' &&
        props.app !== null &&
        'nombre' in props.app &&
        typeof props.app.nombre === 'string'
    );
}

void createInertiaApp({
    nonce,
    // El mismo nombre que el <title> de Blade: config('app.name').
    title: (title, page) => {
        // `title` recibe la página sin las props compartidas tipadas: se comprueba la forma, no se fuerza.
        const nombre = tieneApp(page.props) ? page.props.app.nombre : '';

        return title && nombre ? `${title} - ${nombre}` : title || nombre;
    },
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
            case name === 'error':
                return AccesoLayout;
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <>
                {app}
                <Toaster />
            </>
        );
    },
    progress: {
        color: '#27c4ff',
    },
});
