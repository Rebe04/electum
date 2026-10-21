import { describe, expect, it } from 'vite-plus/test';
import {
    copiasParaNavegar,
    esArchivoDeLaApp,
    esArchivoDeMapa,
    esFallaDelServidor,
    archivosDeLaPagina,
    marcarComoCopia,
    rutaParaGuardar,
} from '@/lib/sw-logica';

const respuesta = (url: string, status = 200) => ({
    ok: status >= 200 && status < 300,
    status,
    url,
});

describe('service worker (RF-SIS-08)', () => {
    it('guarda solo Mis mesas, Mis barrios e ingreso, con estado 200, bajo la ruta final', () => {
        expect(rutaParaGuardar(respuesta('https://x.co/mis-barrios'))).toBe(
            '/mis-barrios',
        );
        expect(rutaParaGuardar(respuesta('https://x.co/mesas'))).toBe('/mesas');
        expect(rutaParaGuardar(respuesta('https://x.co/ayuda'))).toBe('/ayuda');
        expect(rutaParaGuardar(respuesta('https://x.co/login'))).toBe('/login');
        // "/" redirige a la pantalla de entrada: se guarda como esa pantalla.
        expect(rutaParaGuardar(respuesta('https://x.co/mis-barrios?x=1'))).toBe(
            '/mis-barrios',
        );
        expect(rutaParaGuardar(respuesta('https://x.co/registros'))).toBeNull();
        expect(
            rutaParaGuardar(respuesta('https://x.co/consultas/3')),
        ).toBeNull();
        expect(
            rutaParaGuardar(respuesta('https://x.co/mesas', 500)),
        ).toBeNull();
        expect(rutaParaGuardar(respuesta(''))).toBeNull();
    });

    it('sin señal prueba la página pedida y luego la de entrada guardada', () => {
        expect(copiasParaNavegar('/mesas')).toEqual([
            '/mesas',
            '/mis-barrios',
            '/login',
        ]);
        expect(copiasParaNavegar('/')).toEqual([
            '/mis-barrios',
            '/mesas',
            '/login',
        ]);
        expect(copiasParaNavegar('/registros')).toEqual([
            '/mis-barrios',
            '/mesas',
            '/login',
        ]);
    });

    it('reconoce los archivos de mapa', () => {
        expect(esArchivoDeMapa('/geo/meta/san-martin.json')).toBe(true);
        expect(esArchivoDeMapa('/mis-barrios/datos')).toBe(false);
    });

    it('un 5xx usa la copia; los archivos con hash de la app se guardan', () => {
        expect(esFallaDelServidor(503)).toBe(true);
        expect(esFallaDelServidor(404)).toBe(false);
        expect(esArchivoDeLaApp('/build/assets/app-abc.js')).toBe(true);
        expect(esArchivoDeLaApp('/sw.js')).toBe(false);
    });

    it('marca la copia servida sin señal', () => {
        expect(
            marcarComoCopia(
                '<html><head><title>x</title></head><body></body></html>',
            ),
        ).toBe(
            '<html><head><title>x</title><meta name="copia-sin-senal" content="1"></head><body></body></html>',
        );
    });

    it('encuentra los archivos con hash que usa una página, sin repetir', () => {
        const html =
            '<script type="module" src="/build/assets/app-Ab1_c.js" nonce="x"></script><link rel="modulepreload" href="/build/assets/app-Ab1_c.js"><link rel="stylesheet" href="/build/assets/app-9z.css">';

        expect(archivosDeLaPagina(html)).toEqual([
            '/build/assets/app-Ab1_c.js',
            '/build/assets/app-9z.css',
        ]);
    });
});
