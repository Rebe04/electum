<?php

declare(strict_types=1);

use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** @return TestResponse<Response> */
function subirFoto(Usuario $como, Usuario $de, UploadedFile $foto): TestResponse
{
    return ingresarComo($como)->from(route('usuarios.index'))->post(route('fichas.foto.store', $de), ['foto' => $foto]);
}

beforeEach(function () {
    Storage::fake('local');
});

describe('RF-FIC-04 Subir foto', function () {
    it('guarda la foto en el disco privado, con nombre al azar, como JPEG de hasta 720 px y sin metadatos', function () {
        $e = escenarioFichas();

        $respuesta = subirFoto($e['c1'], $e['l1'], UploadedFile::fake()->image('mi foto.png', 1200, 900))
            ->assertRedirect(route('usuarios.index'))->assertSessionHasNoErrors();

        $ruta = $e['l1']->refresh()->foto;
        expect((string) $ruta)->toStartWith('fotos/lideres/')->toEndWith('.jpg')
            ->and(str_contains((string) $ruta, 'mi foto'))->toBeFalse()
            ->and(Storage::disk('local')->exists((string) $ruta))->toBeTrue();

        $contenido = (string) Storage::disk('local')->get((string) $ruta);
        [$ancho, $alto, $tipo] = getimagesizefromstring($contenido) ?: [0, 0, 0];
        expect([$ancho, $alto, $tipo])->toBe([720, 540, IMAGETYPE_JPEG])
            ->and($contenido)->not->toContain('Exif')
            ->and(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Foto guardada'])
            ->and(detallesDeAuditoria('foto_lider'))->toBe(['L-001']);
    });

    it('una foto pequeña no se agranda', function () {
        $e = escenarioFichas();

        subirFoto($e['admin'], $e['l1'], UploadedFile::fake()->image('a.webp', 300, 400))->assertSessionHasNoErrors();

        expect(array_slice(getimagesizefromstring((string) Storage::disk('local')->get((string) $e['l1']->refresh()->foto)) ?: [], 0, 2))->toBe([300, 400]);
    });

    it('reemplaza la foto y borra la anterior', function () {
        $e = escenarioFichas();
        subirFoto($e['admin'], $e['l1'], UploadedFile::fake()->image('a.jpg', 200, 200));
        $anterior = (string) $e['l1']->refresh()->foto;

        subirFoto($e['admin'], $e['l1'], UploadedFile::fake()->image('b.jpg', 200, 200))->assertSessionHasNoErrors();

        expect($e['l1']->refresh()->foto)->not->toBe($anterior)
            ->and(Storage::disk('local')->exists($anterior))->toBeFalse();
    });

    it('rechaza lo que no es una imagen JPG, PNG o WEBP, la de 100 bytes o menos y la de más de 1,5 MB', function (Closure $archivo) {
        $e = escenarioFichas();

        subirFoto($e['admin'], $e['l1'], $archivo())->assertSessionHasErrors('foto');

        expect($e['l1']->refresh()->foto)->toBeNull();
    })->with([
        'PDF' => [fn () => UploadedFile::fake()->create('a.pdf', 50, 'application/pdf')],
        'texto con extensión de imagen' => [fn () => UploadedFile::fake()->createWithContent('a.jpg', str_repeat('no soy una imagen ', 20))],
        'SVG' => [fn () => UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
        'GIF' => [fn () => UploadedFile::fake()->image('a.gif', 50, 50)],
        'diminuta' => [fn () => UploadedFile::fake()->createWithContent('a.jpg', "\xFF\xD8\xFF".str_repeat('x', 50))],
        'más de 1,5 MB' => [fn () => UploadedFile::fake()->image('a.jpg', 100, 100)->size(1600)],
    ]);

    it('fuera del alcance no se sube (404) y el líder no puede (403)', function () {
        $e = escenarioFichas();

        subirFoto($e['c1'], $e['l2'], UploadedFile::fake()->image('a.jpg'))->assertNotFound();
        subirFoto($e['l1'], $e['l1'], UploadedFile::fake()->image('a.jpg'))->assertForbidden();
    });
});

describe('RF-FIC-04 Quitar foto', function () {
    it('borra el archivo y lo audita', function () {
        $e = escenarioFichas();
        subirFoto($e['admin'], $e['l1'], UploadedFile::fake()->image('a.jpg', 200, 200));
        $ruta = (string) $e['l1']->refresh()->foto;

        $respuesta = ingresarComo($e['c1'])->from(route('usuarios.index'))->delete(route('fichas.foto.destroy', $e['l1']));

        expect($e['l1']->refresh()->foto)->toBeNull()
            ->and(Storage::disk('local')->exists($ruta))->toBeFalse()
            ->and(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Foto eliminada'])
            ->and(detallesDeAuditoria('foto_lider_eliminada'))->toBe(['L-001']);
    });

    it('sin foto no hace nada ni lo audita', function () {
        $e = escenarioFichas();

        ingresarComo($e['admin'])->from(route('usuarios.index'))->delete(route('fichas.foto.destroy', $e['l1']))->assertRedirect();

        expect(detallesDeAuditoria('foto_lider_eliminada'))->toBe([]);
    });
});

describe('RF-FIC-04 Ver foto', function () {
    it('el administrador ve la foto: una imagen privada y sin caché', function () {
        $e = escenarioFichas();
        subirFoto($e['admin'], $e['l1'], UploadedFile::fake()->image('a.jpg', 200, 200));

        $respuesta = ingresarComo($e['admin'])->get(route('fichas.foto.show', $e['l1']))->assertOk();

        expect($respuesta->headers->get('Content-Type'))->toBe('image/jpeg')
            ->and($respuesta->headers->get('Cache-Control'))->toContain('private')->toContain('no-store')
            ->and($respuesta->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    });

    it('otro coordinador no la ve (404), el líder tampoco (403) y sin foto no hay nada (404)', function () {
        $e = escenarioFichas();
        subirFoto($e['admin'], $e['l1'], UploadedFile::fake()->image('a.jpg', 200, 200));

        ingresarComo($e['c2'])->get(route('fichas.foto.show', $e['l1']))->assertNotFound();
        ingresarComo($e['l1'])->get(route('fichas.foto.show', $e['l1']))->assertForbidden();
        ingresarComo($e['admin'])->get(route('fichas.foto.show', $e['l2']))->assertNotFound();
    });

    it('ver una foto no cambia la página a la que vuelve back()', function () {
        $e = escenarioFichas();
        subirFoto($e['admin'], $e['l1'], UploadedFile::fake()->image('a.jpg', 200, 200));
        $caso = ingresarComo($e['admin']);

        $caso->get(route('usuarios.index'))->assertOk();
        $caso->get(route('fichas.foto.show', $e['l1']))->assertOk();

        $caso->delete(route('fichas.foto.destroy', $e['l1']))->assertRedirect(route('usuarios.index'));
    });
});
