import { describe, expect, it } from 'vite-plus/test';
import {
    dec1,
    fechaAnio2,
    fechaCorta,
    fechaHora,
    haceCuanto,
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

describe('RF-INF-06 último registro relativo a hoy', () => {
    it.each([
        ['2026-10-17 09:38:00', 'hoy, 9:38 a. m.'],
        ['2026-10-17 00:05:00', 'hoy, 12:05 a. m.'],
        ['2026-10-17 12:00:00', 'hoy, 12:00 p. m.'],
        ['2026-10-16 18:15:00', 'ayer, 6:15 p. m.'],
        ['2026-10-08 11:40:00', 'hace 9 días'],
        // Cruza el fin de mes y el cambio de año sin depender de la zona del navegador.
        ['2025-12-31 23:59:59', 'hace 290 días'],
    ])('%s ⇒ %s', (local, esperado) => {
        expect(haceCuanto(local, '2026-10-17')).toBe(esperado);
    });

    it('sin fecha, o con una que no se puede leer, muestra una raya', () => {
        expect(haceCuanto(null, '2026-10-17')).toBe('—');
        expect(haceCuanto('ayer', '2026-10-17')).toBe('—');
    });
});

describe('dec1 (RF-CON-08)', () => {
    it('escribe un decimal con coma', () => {
        expect(dec1(64)).toBe('64,0');
        expect(dec1(15.05)).toBe('15,1');
        expect(dec1(1234.5)).toBe('1.234,5');
    });
});
