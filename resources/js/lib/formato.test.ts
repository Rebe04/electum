import { describe, expect, it } from 'vite-plus/test';
import {
    fechaAnio2,
    fechaCorta,
    fechaHora,
    horaCorta,
    num,
} from '@/lib/formato';

// Intl usa espacios finos (U+202F/U+00A0) en "p. m."; se normalizan para comparar.
const plano = (texto: string) => texto.replace(/[  ]/g, ' ');

describe('RNF-09 formato es-CO', () => {
    it('separa miles con punto', () => {
        expect(num(1234567)).toBe('1.234.567');
        expect(num(0)).toBe('0');
    });

    it('muestra la fecha local de Colombia (UTC-5)', () => {
        // 04:30 UTC del 10 de octubre = 23:30 del 9 de octubre en Bogotá.
        expect(fechaCorta('2026-10-10T04:30:00Z')).toBe('09/10/2026');
        expect(fechaAnio2('2026-10-10T04:30:00Z')).toBe('09/10/26');
        expect(fechaAnio2(null)).toBe('');
    });

    it('muestra la hora local de Colombia en formato de 12 horas', () => {
        expect(plano(horaCorta('2026-10-10T04:30:00Z'))).toBe('11:30 p. m.');
        expect(plano(horaCorta('2026-10-09T13:05:00Z'))).toBe('8:05 a. m.');
    });

    it('sin fecha o con una fecha inválida no muestra nada', () => {
        expect(fechaCorta(null)).toBe('');
        expect(horaCorta(null)).toBe('');
        expect(fechaHora(null)).toBe('');
        expect(fechaCorta('no-es-fecha')).toBe('');
    });

    it('une fecha y hora', () => {
        expect(plano(fechaHora('2026-10-10T04:30:00Z'))).toBe(
            '09/10/2026 11:30 p. m.',
        );
    });
});
