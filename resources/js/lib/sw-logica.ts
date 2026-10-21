// RF-SIS-08 (doc 06 §8): decisiones del service worker, sin depender de su entorno (se prueban
// con Vitest). El service worker (resources/js/sw.ts) solo las aplica.

/** Almacenes del service worker. */
export const CACHE_PAGINAS = 'paginas';
export const CACHE_MAPAS = 'mapas';
/** Archivos de la app (con hash en el nombre) que pidió una página guardada y no están en el precache. */
export const CACHE_ARCHIVOS = 'archivos';
export const MAXIMO_ARCHIVOS = 300;

/** Con una copia guardada, cuánto se espera a la red antes de abrir la copia (señal débil). */
export const ESPERA_RED_MS = 5_000;

/** Páginas que se abren sin señal: las de quien trabaja en la calle, su Ayuda y el ingreso. */
export const PAGINAS_SIN_SENAL = [
    '/mesas',
    '/mis-barrios',
    '/ayuda',
    '/login',
] as const;

/** Sin señal y sin la página pedida guardada (p. ej. "/", el inicio de la app), se abre la primera de estas. */
export const ORDEN_SUSTITUTA = ['/mis-barrios', '/mesas', '/login'] as const;

export function esPaginaSinSenal(ruta: string): boolean {
    return (PAGINAS_SIN_SENAL as readonly string[]).includes(ruta);
}

/**
 * Bajo qué ruta se guarda una página recibida con éxito, o null si no se guarda: solo una de las
 * páginas sin señal, con estado 200. Si llegó por redirección (p. ej. "/" → "/mis-barrios"), se
 * guarda bajo la ruta final; nunca un ingreso bajo la ruta de otra página.
 */
export function rutaParaGuardar(respuesta: {
    ok: boolean;
    status: number;
    url: string;
}): string | null {
    if (!respuesta.ok || respuesta.status !== 200 || respuesta.url === '') {
        return null;
    }

    const ruta = new URL(respuesta.url).pathname;

    return esPaginaSinSenal(ruta) ? ruta : null;
}

/** Qué copias probar, en orden, para una navegación sin señal. */
export function copiasParaNavegar(ruta: string): string[] {
    return [
        ...(esPaginaSinSenal(ruta) ? [ruta] : []),
        ...ORDEN_SUSTITUTA.filter((r) => r !== ruta),
    ];
}

/** La red respondió, pero con un error del servidor: se prefiere la copia (doc 06 §8). */
export function esFallaDelServidor(status: number): boolean {
    return status >= 500;
}

/** Archivos de Vite con hash: nunca cambian, se pueden guardar para siempre. */
export function esArchivoDeLaApp(ruta: string): boolean {
    return ruta.startsWith('/build/assets/');
}

/** Archivos de la app (con hash) que usa una página guardada: scripts, estilos y precargas. */
export function archivosDeLaPagina(html: string): string[] {
    return [...new Set(html.match(/\/build\/assets\/[\w.-]+/g) ?? [])];
}

/**
 * Guarda aparte los archivos que usa una página guardada (almacén `archivos`, hasta 300): tras una
 * actualización, el precache nuevo borra los de la versión anterior y la copia de la página no
 * podría abrirse sin señal. Sirve en la página y en el service worker.
 */
export async function guardarArchivosDeLaPagina(html: string): Promise<void> {
    const almacen = await caches.open(CACHE_ARCHIVOS);

    for (const url of archivosDeLaPagina(html)) {
        if (!(await almacen.match(url))) {
            try {
                const respuesta = await fetch(url, {
                    credentials: 'same-origin',
                });

                if (respuesta.ok) {
                    await almacen.put(url, respuesta);
                }
            } catch {
                // Sin señal: se intentará la próxima vez que se guarde la página.
            }
        }
    }

    const claves = await almacen.keys();

    for (const vieja of claves.slice(
        0,
        Math.max(0, claves.length - MAXIMO_ARCHIVOS),
    )) {
        await almacen.delete(vieja);
    }
}

/** Datos geográficos estáticos (RF-MAP-04): no son datos de la campaña. */
export function esArchivoDeMapa(ruta: string): boolean {
    return ruta.startsWith('/geo/');
}

/** Meta que el service worker agrega a una página servida desde su copia (sin señal o señal débil). */
export const META_COPIA = 'copia-sin-senal';

/** La página guardada, marcada como copia para que la app sepa que no viene de la red. */
export function marcarComoCopia(html: string): string {
    const meta = `<meta name="${META_COPIA}" content="1">`;

    return html.includes('</head>')
        ? html.replace('</head>', `${meta}</head>`)
        : meta + html;
}

/** Página mínima cuando no hay ninguna copia (primera vez sin señal). */
export const PAGINA_SIN_COPIA = `<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>Sin señal</title></head><body style="font-family:system-ui,sans-serif;background:#0a0f2c;color:#fff;display:grid;place-content:center;min-height:100vh;margin:0;padding:24px;text-align:center"><h1 style="font-size:1.3rem">Sin señal</h1><p>Abra la aplicación una vez con conexión para poder usarla después sin señal.</p></body></html>`;
