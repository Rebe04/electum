<?php

declare(strict_types=1);

/*
 * Foto de prueba del E-14 para el simulacro (doc 08 §8): JPEG de 1500 × 2000 px con ruido, de
 * ≈ 780 KB, como la que deja el celular después de comprimir (lado mayor 2.000 px, ≤ 1,5 MB).
 *
 * Uso: php tests/Carga/foto-e14.php  ⇒  tests/Carga/e14.jpg (no se versiona).
 */

$ancho = 1500;
$alto = 2000;
$imagen = imagecreatetruecolor($ancho, $alto);

if ($imagen === false) {
    fwrite(STDERR, "No se pudo crear la imagen (GD).\n");
    exit(1);
}

mt_srand(14);

// Bloques de 4 px con tonos de papel y tinta: comprime como una foto real de un formulario.
for ($y = 0; $y < $alto; $y += 4) {
    for ($x = 0; $x < $ancho; $x += 4) {
        $tono = mt_rand(150, 250);
        $color = imagecolorallocate($imagen, $tono, $tono, max(0, $tono - mt_rand(0, 25)));

        if ($color !== false) {
            imagefilledrectangle($imagen, $x, $y, $x + 3, $y + 3, $color);
        }
    }
}

$destino = __DIR__.'/e14.jpg';
imagejpeg($imagen, $destino, 80);

printf("%s: %d KB\n", $destino, (int) round((int) filesize($destino) / 1024));
