<?php

declare(strict_types=1);

namespace App\Http\Requests\Almacen;

use App\Actions\Almacen\BuscarPersona;
use App\Concerns\ReglasDeLugar;
use App\Concerns\ReglasDePersona;
use App\Enums\PersonaAlmacen;
use App\Support\Almacen\BusquedaPersona;
use App\Support\Almacen\PersonaEnAlmacen;
use App\Support\Normalizador;
use Illuminate\Support\Str;

/**
 * Entrega (RF-ALM-05, RF-ALM-06): la persona se vuelve a buscar por su cédula; lo escrito a mano
 * (nombre, teléfono y lugar opcional) solo cuenta si la cédula no aparece.
 */
final class GuardarEntregaRequest extends DatosMovimientoRequest
{
    use ReglasDeLugar;
    use ReglasDePersona;

    private ?PersonaEnAlmacen $encontrada = null;

    private bool $buscada = false;

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $texto = fn (string $campo): ?string => ($valor = Str::squish(Normalizador::cadena($this->input($campo)))) === '' ? null : $valor;

        $this->merge([
            'cedula' => Normalizador::cedula($this->input('cedula')),
            'nombre' => Str::squish(Normalizador::cadena($this->input('nombre'))),
            'telefono' => Normalizador::telefono($this->input('telefono')),
            'municipio_id' => $this->filled('municipio_id') ? $this->input('municipio_id') : null,
            'barrio_texto' => $texto('barrio_texto'),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $reglas = [...parent::rules(), 'cedula' => $this->reglasCedula()];

        if ($this->encontrada() !== null) {
            return $reglas;
        }

        $municipio = $this->input('municipio_id');
        $lugar = $municipio === null
            ? ['municipio_id' => ['nullable'], 'barrio_id' => ['exclude'], 'barrio_texto' => ['exclude']]
            : ['municipio_id' => $this->reglasLugar($municipio)['municipio_id'], ...$this->reglasBarrio($municipio)];

        return [...$reglas, 'nombre' => $this->reglasNombre(), 'telefono' => $this->reglasTelefono(), ...$lugar];
    }

    /** La persona encontrada por la cédula o, si no aparece, la escrita a mano (persona externa). */
    public function persona(): PersonaEnAlmacen
    {
        return $this->encontrada() ?? new PersonaEnAlmacen(
            tipo: PersonaAlmacen::Externa,
            cedula: (string) $this->validated('cedula'),
            nombre: (string) $this->validated('nombre'),
            telefono: is_string($t = $this->validated('telefono')) ? $t : null,
            municipioId: is_numeric($m = $this->validated('municipio_id')) ? (int) $m : null,
            barrioId: is_numeric($b = $this->validated('barrio_id')) ? (int) $b : null,
            barrioTexto: is_string($bt = $this->validated('barrio_texto')) ? $bt : null,
        );
    }

    private function encontrada(): ?PersonaEnAlmacen
    {
        if (! $this->buscada) {
            $this->buscada = true;
            $cedula = (string) $this->input('cedula');
            $this->encontrada = preg_match('/^\d{3,11}$/', $cedula) === 1 ? app(BuscarPersona::class)->handle($cedula) : null;
        }

        return $this->encontrada;
    }

    /** Un error vuelve a la pantalla con la persona buscada (su marca), sin depender de la URL anterior. */
    protected function getRedirectUrl(): string
    {
        return BusquedaPersona::url($this->session(), BusquedaPersona::ENTREGA);
    }
}
