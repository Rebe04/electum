import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { CACHE_PAGINAS, olvidarPaginas } from '@/lib/paginas-sin-senal';

afterEach(() => vi.unstubAllGlobals());

describe('olvidarPaginas (RF-SIS-08)', () => {
    it('borra solo el almacén de páginas', async () => {
        const borrar = vi.fn().mockResolvedValue(true);
        vi.stubGlobal('caches', { delete: borrar });

        await olvidarPaginas();

        expect(borrar).toHaveBeenCalledWith(CACHE_PAGINAS);
    });

    it('sin Cache Storage o con error, no falla', async () => {
        vi.stubGlobal('caches', {
            delete: vi.fn().mockRejectedValue(new Error('x')),
        });
        await expect(olvidarPaginas()).resolves.toBeUndefined();
    });
});
