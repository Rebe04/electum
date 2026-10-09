import { HttpNetworkError } from '@inertiajs/core';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { escucharAvisos } from '@/lib/avisos';
import { TEXTOS } from '@/lib/textos';

const toast = vi.hoisted(() => ({
    success: vi.fn(),
    warning: vi.fn(),
    error: vi.fn(),
}));
vi.mock('sonner', () => ({ toast }));

const manejadores = vi.hoisted(
    () => new Map<string, (evento: unknown) => unknown>(),
);
vi.mock('@inertiajs/react', () => ({
    router: {
        on: (nombre: string, fn: (evento: unknown) => unknown) =>
            manejadores.set(nombre, fn),
    },
}));

describe('avisos globales', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        manejadores.clear();
        escucharAvisos();
    });

    it('un error de red avisa "Sin conexión" con un id fijo y no lanza', () => {
        const resultado = manejadores.get('networkError')!({
            detail: { error: new HttpNetworkError('Network error', '/x') },
        });

        expect(toast.error).toHaveBeenCalledWith(
            TEXTOS.sinConexion,
            expect.objectContaining({ id: 'sin-conexion' }),
        );
        expect(resultado).toBe(false);
    });

    it('un error que no es de red no se disfraza de "Sin conexión"', () => {
        const resultado = manejadores.get('networkError')!({
            detail: { error: new TypeError('fallo al dibujar') },
        });

        expect(toast.error).not.toHaveBeenCalled();
        expect(resultado).not.toBe(false);
    });

    it('muestra el flash toast de la visita', () => {
        manejadores.get('flash')!({
            detail: { flash: { toast: { tipo: 'exito', mensaje: 'Listo.' } } },
        });

        expect(toast.success).toHaveBeenCalledWith('Listo.');
    });
});
