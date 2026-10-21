import type { ErrorEvent } from '@sentry/browser';
import { describe, expect, it } from 'vite-plus/test';
import {
    enmascarar,
    iniciarMonitoreo,
    limpiarEvento,
    limpiarMiga,
} from '@/lib/errores';

// RNF-11: nada de datos personales hacia Sentry.
describe('monitoreo de errores del navegador', () => {
    it('enmascara cédulas, teléfonos y correos', () => {
        expect(
            enmascarar(
                'Cédula 1023456789 de ana.perez@correo.co, tel 3001234567',
            ),
        ).toBe('Cédula [número] de [correo], tel [número]');
        expect(enmascarar('Cédula 1.023.456.789, tel 300-123-4567')).toBe(
            'Cédula [número], tel [número]',
        );
        expect(enmascarar('Mesa 12 del puesto 3')).toBe('Mesa 12 del puesto 3');
    });

    it('quita usuario, extras, datos de la petición y parámetros de la URL', () => {
        const evento = limpiarEvento({
            type: undefined,
            user: { id: 7, username: 'L-001' },
            extra: { formulario: { cedula: '1023456789' } },
            request: {
                url: 'https://campana.co/registros?buscar=1023456789',
                headers: { Cookie: 'sesion=x' },
                data: { cedula: '1023456789' },
            },
            exception: {
                values: [{ type: 'Error', value: 'Falló 1023456789' }],
            },
            breadcrumbs: [
                { category: 'console', message: 'cedula 1023456789' },
                { category: 'ui.click', message: 'input#cedula' },
                {
                    category: 'navigation',
                    data: {
                        from: '/registros?buscar=1023456789',
                        to: '/inicio',
                    },
                },
                {
                    category: 'fetch',
                    data: { url: '/referidos/verificar?cedula=1023456789' },
                },
            ],
        } as ErrorEvent);

        expect(evento.user).toBeUndefined();
        expect(evento.extra).toBeUndefined();
        expect(evento.request).toEqual({ url: 'https://campana.co/registros' });
        expect(evento.exception?.values?.[0].value).toBe('Falló [número]');
        expect(evento.breadcrumbs).toEqual([
            {
                category: 'navigation',
                data: { from: '/registros', to: '/inicio' },
                message: undefined,
            },
            {
                category: 'fetch',
                data: { url: '/referidos/verificar' },
                message: undefined,
            },
        ]);
    });

    it('descarta las migas de consola y de clics', () => {
        expect(limpiarMiga({ category: 'console', message: 'x' })).toBeNull();
        expect(limpiarMiga({ category: 'ui.input' })).toBeNull();
    });

    it('sin DSN no carga nada', async () => {
        await expect(iniciarMonitoreo(undefined)).resolves.toBeUndefined();
        await expect(iniciarMonitoreo('')).resolves.toBeUndefined();
    });
});
