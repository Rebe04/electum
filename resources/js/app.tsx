import { createInertiaApp, router } from '@inertiajs/react';
import type { ResolvedComponent } from '@inertiajs/react';
import { setNonce } from 'get-nonce';
import { Toaster } from '@/components/ui/sonner';
import AppLayout from '@/layouts/app-layout';
import AccesoLayout from '@/layouts/acceso-layout';
import { escucharAvisos } from '@/lib/avisos';
import { iniciarMonitoreo } from '@/lib/errores';
import { vigilarUsuario } from '@/lib/paginas-sin-senal';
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

void iniciarMonitoreo();
escucharAvisos();
registrarServiceWorker();

// RF-SIS-08: las copias sin señal son del usuario actual; sin sesión u otro usuario, se borran.
router.on('navigate', (evento) => {
    const usuario = (
        evento.detail.page.props as { auth?: { user?: { id: number } | null } }
    ).auth?.user?.id;
    void vigilarUsuario(usuario ?? null);
});

function tieneApp(props: object): props is { app: AppInfo } {
    return (
        'app' in props &&
        typeof props.app === 'object' &&
        props.app !== null &&
        'nombre' in props.app &&
        typeof props.app.nombre === 'string'
    );
}

// Las pruebas de cada página (*.test.tsx) viven a su lado: sin excluirlas, el build y el
// precache del service worker las incluirían y cada celular las descargaría.
const paginas = import.meta.glob<{ default: ResolvedComponent }>([
    './pages/**/*.tsx',
    '!./pages/**/*.test.tsx',
]);

void createInertiaApp({
    nonce,
    resolve: async (name) => {
        const pagina = paginas[`./pages/${name}.tsx`];

        if (!pagina) {
            throw new Error(`Page not found: ${name}`);
        }

        return (await pagina()).default;
    },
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
