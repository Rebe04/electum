import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import {
    CACHE_PAGINAS,
    CLAVE_USUARIO,
    olvidarPaginas,
    vigilarUsuario,
} from '@/lib/paginas-sin-senal';

/** Cache Storage en memoria, suficiente para estas pruebas. */
function almacen() {
    const caches = new Map<string, Map<string, string>>();
    const abrir = async (nombre: string) => {
        const c = caches.get(nombre) ?? new Map<string, string>();
        caches.set(nombre, c);

        return {
            match: async (clave: string) =>
                c.has(clave) ? new Response(c.get(clave)) : undefined,
            put: async (clave: string, r: Response) =>
                void c.set(clave, await r.text()),
        };
    };

    return {
        caches,
        api: { open: abrir, delete: async (n: string) => caches.delete(n) },
    };
}

let falso: ReturnType<typeof almacen>;

beforeEach(() => {
    falso = almacen();
    vi.stubGlobal('caches', falso.api);
});

afterEach(() => vi.unstubAllGlobals());

describe('copias de páginas sin señal (RF-SIS-08)', () => {
    it('sin sesión (salió, venció o lo desactivaron) borra las copias', async () => {
        falso.caches.set(
            CACHE_PAGINAS,
            new Map([['/mis-barrios', 'html de E1']]),
        );

        await vigilarUsuario(null);

        expect(falso.caches.has(CACHE_PAGINAS)).toBe(false);
    });

    it('si ingresa otra persona borra las copias de la anterior y queda como dueña', async () => {
        falso.caches.set(
            CACHE_PAGINAS,
            new Map([
                [CLAVE_USUARIO, '7'],
                ['/mis-barrios', 'html de E1'],
            ]),
        );

        await vigilarUsuario(9);

        expect([...(falso.caches.get(CACHE_PAGINAS)?.entries() ?? [])]).toEqual(
            [[CLAVE_USUARIO, '9']],
        );
    });

    it('el mismo usuario conserva sus copias', async () => {
        falso.caches.set(
            CACHE_PAGINAS,
            new Map([
                [CLAVE_USUARIO, '7'],
                ['/mesas', 'html'],
            ]),
        );

        await vigilarUsuario(7);

        expect(falso.caches.get(CACHE_PAGINAS)?.get('/mesas')).toBe('html');
    });

    it('sin señal no toca nada (no se sabe si la sesión sigue)', async () => {
        vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false);
        falso.caches.set(CACHE_PAGINAS, new Map([['/mesas', 'html']]));

        await vigilarUsuario(null);

        expect(falso.caches.has(CACHE_PAGINAS)).toBe(true);
    });

    it('olvidarPaginas borra el almacén y no falla sin él', async () => {
        falso.caches.set(CACHE_PAGINAS, new Map([['/mesas', 'html']]));
        await olvidarPaginas();
        expect(falso.caches.has(CACHE_PAGINAS)).toBe(false);

        vi.stubGlobal('caches', {
            delete: vi.fn().mockRejectedValue(new Error('x')),
        });
        await expect(olvidarPaginas()).resolves.toBeUndefined();
    });
});
