import { createInertiaApp } from '@inertiajs/react';
import { setNonce } from 'get-nonce';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AccesoLayout from '@/layouts/acceso-layout';
import { escucharAvisos } from '@/lib/avisos';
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

void createInertiaApp({
    nonce,
    // El mismo nombre que el <title> de Blade: config('app.name').
    title: (title, page) => {
        const { nombre } = page.props.app as AppInfo;

        return title ? `${title} - ${nombre}` : nombre;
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
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
