import { describe, expect, it } from 'vite-plus/test';
import { iniciales, prepararFoto, TEXTO_NO_ES_IMAGEN } from '@/lib/fotos';

describe('fotos (RF-FIC-04)', () => {
    it('rechaza lo que no es una imagen con el texto para el usuario', async () => {
        await expect(
            prepararFoto(
                new File(['x'], 'a.pdf', { type: 'application/pdf' }),
                720,
                0.82,
            ),
        ).rejects.toThrow(TEXTO_NO_ES_IMAGEN);
    });

    it('saca dos iniciales del nombre', () => {
        expect(iniciales('Ana María Pérez')).toBe('AP');
        expect(iniciales('  beto  ')).toBe('BE');
        expect(iniciales('Ñ')).toBe('Ñ');
        expect(iniciales('')).toBe('');
    });
});
