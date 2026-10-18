<?php

declare(strict_types=1);

namespace App\Support;

/**
 * scrypt (RFC 7914), para verificar las claves del sistema anterior (RF-SIS-10). En PHP: ≈ 2 s con
 * N = 16384 sin JIT y ≈ 0,5 s con JIT, una sola vez por cuenta (al ingresar se guarda con Argon2id).
 */
final class Scrypt
{
    /**
     * @param  positive-int  $n  potencia de 2
     * @param  positive-int  $r
     * @param  positive-int  $p
     * @param  positive-int  $largo
     */
    public static function derivar(string $clave, string $sal, int $n, int $r, int $p, int $largo): string
    {
        $bloque = 128 * $r;
        $b = hash_pbkdf2('sha256', $clave, $sal, 1, $p * $bloque, true);
        $mezcla = '';

        for ($i = 0; $i < $p; $i++) {
            $mezcla .= self::roMix(substr($b, $i * $bloque, $bloque), $n, $r);
        }

        return hash_pbkdf2('sha256', $clave, $mezcla, 1, $largo, true);
    }

    private static function roMix(string $bloque, int $n, int $r): string
    {
        /** @var array<int, int> $x */
        $x = array_values((array) unpack('V*', $bloque));
        $v = [];

        for ($i = 0; $i < $n; $i++) {
            $v[] = pack('V*', ...$x);
            $x = self::blockMix($x, $r);
        }

        $ultimo = (2 * $r - 1) * 16;
        $palabras = 32 * $r;

        for ($i = 0; $i < $n; $i++) {
            /** @var array<int, int> $vj */
            $vj = unpack('V*', $v[$x[$ultimo] & ($n - 1)]);

            for ($k = 0; $k < $palabras; $k++) {
                $x[$k] ^= $vj[$k + 1];
            }

            $x = self::blockMix($x, $r);
        }

        return pack('V*', ...$x);
    }

    /**
     * @param  array<int, int>  $b
     * @return list<int>
     */
    private static function blockMix(array $b, int $r): array
    {
        $x = array_slice($b, (2 * $r - 1) * 16, 16);
        $pares = [];
        $impares = [];

        for ($i = 0; $i < 2 * $r; $i++) {
            $o = $i * 16;

            for ($k = 0; $k < 16; $k++) {
                $x[$k] ^= $b[$o + $k];
            }

            $x = self::salsa($x);

            if ($i % 2 === 0) {
                array_push($pares, ...$x);
            } else {
                array_push($impares, ...$x);
            }
        }

        return [...$pares, ...$impares];
    }

    /**
     * Salsa20/8 sobre 16 palabras de 32 bits.
     *
     * @param  array<int, int>  $b
     * @return list<int>
     */
    private static function salsa(array $b): array
    {
        [$x0, $x1, $x2, $x3, $x4, $x5, $x6, $x7, $x8, $x9, $x10, $x11, $x12, $x13, $x14, $x15] = $b;

        for ($i = 0; $i < 4; $i++) {
            $t = ($x0 + $x12) & 0xFFFFFFFF;
            $x4 ^= (($t << 7) | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x4 + $x0) & 0xFFFFFFFF;
            $x8 ^= (($t << 9) | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x8 + $x4) & 0xFFFFFFFF;
            $x12 ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x12 + $x8) & 0xFFFFFFFF;
            $x0 ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;
            $t = ($x5 + $x1) & 0xFFFFFFFF;
            $x9 ^= (($t << 7) | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x9 + $x5) & 0xFFFFFFFF;
            $x13 ^= (($t << 9) | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x13 + $x9) & 0xFFFFFFFF;
            $x1 ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x1 + $x13) & 0xFFFFFFFF;
            $x5 ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;
            $t = ($x10 + $x6) & 0xFFFFFFFF;
            $x14 ^= (($t << 7) | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x14 + $x10) & 0xFFFFFFFF;
            $x2 ^= (($t << 9) | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x2 + $x14) & 0xFFFFFFFF;
            $x6 ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x6 + $x2) & 0xFFFFFFFF;
            $x10 ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;
            $t = ($x15 + $x11) & 0xFFFFFFFF;
            $x3 ^= (($t << 7) | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x3 + $x15) & 0xFFFFFFFF;
            $x7 ^= (($t << 9) | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x7 + $x3) & 0xFFFFFFFF;
            $x11 ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x11 + $x7) & 0xFFFFFFFF;
            $x15 ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;

            $t = ($x0 + $x3) & 0xFFFFFFFF;
            $x1 ^= (($t << 7) | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x1 + $x0) & 0xFFFFFFFF;
            $x2 ^= (($t << 9) | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x2 + $x1) & 0xFFFFFFFF;
            $x3 ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x3 + $x2) & 0xFFFFFFFF;
            $x0 ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;
            $t = ($x5 + $x4) & 0xFFFFFFFF;
            $x6 ^= (($t << 7) | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x6 + $x5) & 0xFFFFFFFF;
            $x7 ^= (($t << 9) | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x7 + $x6) & 0xFFFFFFFF;
            $x4 ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x4 + $x7) & 0xFFFFFFFF;
            $x5 ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;
            $t = ($x10 + $x9) & 0xFFFFFFFF;
            $x11 ^= (($t << 7) | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x11 + $x10) & 0xFFFFFFFF;
            $x8 ^= (($t << 9) | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x8 + $x11) & 0xFFFFFFFF;
            $x9 ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x9 + $x8) & 0xFFFFFFFF;
            $x10 ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;
            $t = ($x15 + $x14) & 0xFFFFFFFF;
            $x12 ^= (($t << 7) | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x12 + $x15) & 0xFFFFFFFF;
            $x13 ^= (($t << 9) | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x13 + $x12) & 0xFFFFFFFF;
            $x14 ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x14 + $x13) & 0xFFFFFFFF;
            $x15 ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;
        }

        return [
            ($x0 + $b[0]) & 0xFFFFFFFF, ($x1 + $b[1]) & 0xFFFFFFFF, ($x2 + $b[2]) & 0xFFFFFFFF, ($x3 + $b[3]) & 0xFFFFFFFF,
            ($x4 + $b[4]) & 0xFFFFFFFF, ($x5 + $b[5]) & 0xFFFFFFFF, ($x6 + $b[6]) & 0xFFFFFFFF, ($x7 + $b[7]) & 0xFFFFFFFF,
            ($x8 + $b[8]) & 0xFFFFFFFF, ($x9 + $b[9]) & 0xFFFFFFFF, ($x10 + $b[10]) & 0xFFFFFFFF, ($x11 + $b[11]) & 0xFFFFFFFF,
            ($x12 + $b[12]) & 0xFFFFFFFF, ($x13 + $b[13]) & 0xFFFFFFFF, ($x14 + $b[14]) & 0xFFFFFFFF, ($x15 + $b[15]) & 0xFFFFFFFF,
        ];
    }
}
