import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vite-plus/test';
import { PAQUETES_CON_ESTILO, sinEstiloEnLinea } from './sin-estilo-en-linea';

type Contexto = { error: (m: string) => never };
const contexto: Contexto = {
    error: (m: string) => {
        throw new Error(m);
    },
};

function transformar(id: string, code: string) {
    const plugin = sinEstiloEnLinea(PAQUETES_CON_ESTILO);
    const transform = plugin.transform as (
        this: Contexto,
        code: string,
        id: string,
    ) => { code: string } | null;

    return transform.call(contexto, code, id);
}

describe('RNF-04 sin <style> en línea (sonner y vaul)', () => {
    it.each([
        ['sonner', 'node_modules/sonner/dist/index.mjs'],
        ['vaul', 'node_modules/vaul/dist/index.mjs'],
    ])('quita la inserción de CSS de %s', (_nombre, archivo) => {
        const salida = transformar(
            `/app/${archivo}`,
            readFileSync(archivo, 'utf8'),
        );

        expect(salida?.code).not.toMatch(/__insertCSS\("/);
    });

    it('no toca otros módulos', () => {
        expect(transformar('/app/resources/js/app.tsx', 'x')).toBeNull();
    });

    it('falla si una versión nueva cambia la llamada', () => {
        expect(() =>
            transformar(
                '/app/node_modules/vaul/dist/index.mjs',
                'nada que quitar',
            ),
        ).toThrow(/vaul/);
    });

    it('falla al terminar la compilación si no vio un paquete', () => {
        const plugin = sinEstiloEnLinea(PAQUETES_CON_ESTILO);
        const buildEnd = plugin.buildEnd as (this: Contexto) => void;

        expect(() => buildEnd.call(contexto)).toThrow(/sonner|vaul/);
    });
});
