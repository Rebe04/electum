import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { descargarArchivo, nombreDeArchivo } from '@/lib/descargas';

const XLSX =
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

function respuesta(
    estado: number,
    cabeceras: Record<string, string> = {},
    redirigida = false,
): Response {
    const r = new Response(estado === 204 ? null : 'x', {
        status: estado,
        headers: cabeceras,
    });
    Object.defineProperty(r, 'redirected', { value: redirigida });

    return r;
}

describe('nombreDeArchivo', () => {
    it('prefiere filename* (UTF-8) y si no, filename', () => {
        expect(
            nombreDeArchivo(
                "attachment; filename=referenciados-completo.xlsx; filename*=UTF-8''referenciados-completo-a%C3%B1o.xlsx",
                'x.xlsx',
            ),
        ).toBe('referenciados-completo-año.xlsx');
        expect(
            nombreDeArchivo('attachment; filename="fichas.xlsx"', 'x.xlsx'),
        ).toBe('fichas.xlsx');
        expect(nombreDeArchivo(null, 'x.xlsx')).toBe('x.xlsx');
    });
});

describe('descargarArchivo', () => {
    beforeEach(() => {
        URL.createObjectURL = vi.fn(() => 'blob:prueba');
        URL.revokeObjectURL = vi.fn();
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('guarda el archivo con el nombre que manda el servidor', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(async () =>
                respuesta(200, {
                    'Content-Type': XLSX,
                    'Content-Disposition':
                        'attachment; filename=referenciados-completo.xlsx',
                }),
            ),
        );
        const clic = vi
            .spyOn(HTMLAnchorElement.prototype, 'click')
            .mockImplementation(function (this: HTMLAnchorElement) {
                expect(this.download).toBe('referenciados-completo.xlsx');
                expect(this.href).toBe('blob:prueba');
            });

        expect(await descargarArchivo('/exportar/completo')).toBe('ok');
        expect(clic).toHaveBeenCalledOnce();
        expect(fetch).toHaveBeenCalledWith(
            '/exportar/completo',
            expect.objectContaining({ credentials: 'same-origin' }),
        );
    });

    it.each([
        ['demasiadas descargas (429)', respuesta(429), 'limite'],
        ['sin sesión (401)', respuesta(401), 'sesion'],
        ['debe cambiar la contraseña (403)', respuesta(403), 'sesion'],
        ['página vencida (419)', respuesta(419), 'sesion'],
        [
            'redirigida al ingreso',
            respuesta(200, { 'Content-Type': 'text/html' }, true),
            'sesion',
        ],
        ['error del servidor', respuesta(500), 'error'],
        [
            'una página en vez del archivo',
            respuesta(200, { 'Content-Type': 'text/html; charset=UTF-8' }),
            'error',
        ],
    ])('%s', async (_caso, r, esperado) => {
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => r),
        );

        expect(await descargarArchivo('/exportar/completo')).toBe(esperado);
    });

    it('sin red es un error', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => {
                throw new TypeError('Failed to fetch');
            }),
        );

        expect(await descargarArchivo('/exportar/completo')).toBe('error');
    });
});
