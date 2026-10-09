import { describe, expect, it } from 'vite-plus/test';
import { esActual } from '@/lib/navegacion';

describe('RF-SIS-07 pantalla actual', () => {
    it('marca la misma ruta, con o sin query', () => {
        expect(esActual('/registros', '/registros')).toBe(true);
        expect(esActual('/registros', '/registros?pagina=2&q=ana')).toBe(true);
    });

    it('marca las subrutas de la pantalla', () => {
        expect(esActual('/usuarios', '/usuarios/12')).toBe(true);
    });

    it('no confunde pantallas con prefijo común', () => {
        expect(esActual('/registros', '/registrar')).toBe(false);
        expect(esActual('/mesas', '/mesas-x')).toBe(false);
    });

    it('ignora la barra final en el enlace y en la URL', () => {
        expect(esActual('/registros/', '/registros')).toBe(true);
        expect(esActual('/registros/', '/registros/12')).toBe(true);
        expect(esActual('/registros', '/registros/')).toBe(true);
    });

    it('acepta href absoluto', () => {
        expect(esActual('http://localhost/cuenta', '/cuenta')).toBe(true);
    });
});
