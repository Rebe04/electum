<?php

declare(strict_types=1);

namespace App\Http\Requests\Usuarios;

use App\Actions\Usuarios\CargarUsuariosMasivo;
use App\Actions\Usuarios\GenerarCodigo;
use App\Enums\Rol;
use App\Models\Usuario;
use App\Support\LineasCargaMasiva;
use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Carga masiva de usuarios (RF-USU-04): cada línea recibe solo su primer error, en el orden
 * rol, código, nombre, teléfono y coordinador. Si alguna línea tiene error no se crea nadie.
 *
 * @phpstan-import-type LineaCarga from CargarUsuariosMasivo
 */
final class CargaMasivaUsuariosRequest extends FormRequest
{
    /** Líneas con contenido por carga, incluido el encabezado. */
    public const int MAXIMO = 1000;

    /** Rol escrito en la línea (en minúsculas; vacío ⇒ líder). */
    private const array ROLES = ['' => Rol::Lider, 'lider' => Rol::Lider, 'líder' => Rol::Lider, 'coordinador' => Rol::Coordinador];

    /** @var list<LineaCarga> */
    private array $validas = [];

    /** @var array<string, true> códigos y usuarios ya tomados (en minúsculas), también por líneas válidas anteriores */
    private array $ocupados = [];

    /** @var array<string, int> id de cada coordinador activo por código en minúsculas */
    private array $coordinadores = [];

    /** @var array<string, int> mayor sufijo numérico tomado por prefijo */
    private array $maximos = [];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['lineas' => ['required', 'string']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['lineas.required' => __('usuarios.carga.minimo')];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                $this->validarLineas($validator);
            }
        }];
    }

    /**
     * Líneas válidas, con el código ya asignado, en el orden del texto.
     *
     * @return list<LineaCarga>
     */
    public function lineas(): array
    {
        return $this->validas;
    }

    private function validarLineas(Validator $validator): void
    {
        $lineas = LineasCargaMasiva::leer((string) $this->input('lineas'));

        if (count($lineas) > self::MAXIMO) {
            $validator->errors()->add('lineas', __('usuarios.carga.maximo', ['maximo' => self::MAXIMO]));

            return;
        }

        if ($lineas !== [] && LineasCargaMasiva::esEncabezado($lineas[0]['valores'])) {
            array_shift($lineas);
        }

        if ($lineas === []) {
            $validator->errors()->add('lineas', __('usuarios.carga.minimo'));

            return;
        }

        $this->cargarExistentes();
        $errores = [];

        foreach ($lineas as ['linea' => $numero, 'valores' => $valores]) {
            $linea = $this->validarLinea($numero, $valores);

            if (is_string($linea)) {
                $errores[$numero] = $linea;
            } else {
                $this->ocupar($linea['codigo']);
                $this->validas[] = $linea;
            }
        }

        if ($errores !== []) {
            $this->validas = [];
            $validator->errors()->add('lineas', __('usuarios.carga.sin_crear'));

            foreach ($errores as $numero => $motivo) {
                $validator->errors()->add("lineas.{$numero}", __('usuarios.carga.linea', ['linea' => $numero, 'motivo' => $motivo]));
            }
        }
    }

    /** Códigos y usuarios existentes, coordinadores activos y mayores sufijos: dos consultas por carga. */
    private function cargarExistentes(): void
    {
        $this->maximos = [Rol::Lider->prefijo() => 0, Rol::Coordinador->prefijo() => 0];

        foreach (Usuario::query()->toBase()->get(['codigo', 'usuario']) as $usuario) {
            $this->ocupar((string) $usuario->codigo);
            $this->ocupar((string) $usuario->usuario);
        }

        $this->coordinadores = Usuario::query()->deRol(Rol::Coordinador)->activos()->get(['id', 'codigo'])
            ->mapWithKeys(fn (Usuario $c): array => [Str::lower($c->codigo) => $c->id])
            ->all();
    }

    private function ocupar(string $codigo): void
    {
        $this->ocupados[Str::lower($codigo)] = true;

        foreach ($this->maximos as $prefijo => $maximo) {
            $this->maximos[$prefijo] = max($maximo, GenerarCodigo::sufijo($prefijo, $codigo));
        }
    }

    /**
     * La línea lista para crear, o el motivo de su primer error.
     *
     * @param  list<string>  $valores  código, nombre, teléfono, coordinador, rol
     * @return LineaCarga|string
     */
    private function validarLinea(int $numero, array $valores): array|string
    {
        [$codigo, $nombre, $telefono, $coordinador, $rol] = $valores;

        $rol = self::ROLES[Str::lower($rol)] ?? null;

        if ($rol === null) {
            return __('usuarios.carga.rol');
        }

        // Código vacío ⇒ automático, contando los existentes y las líneas válidas anteriores (RF-USU-01).
        $automatico = $codigo === '';
        $codigo = $automatico ? GenerarCodigo::formatear($rol->prefijo(), $this->maximos[$rol->prefijo()] + 1) : Str::upper($codigo);

        if (preg_match(DatosUsuarioRequest::FORMATO_CODIGO, $codigo) !== 1) {
            return __('usuarios.carga.codigo_formato', ['codigo' => $codigo]);
        }

        if (isset($this->ocupados[Str::lower($codigo)])) {
            return __('usuarios.carga.codigo_repetido', ['codigo' => $codigo]);
        }

        $nombre = Str::squish($nombre);

        if ($nombre === '') {
            return __('usuarios.carga.nombre_falta');
        }

        if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 100) {
            return __('usuarios.carga.nombre_largo');
        }

        $telefono = Normalizador::telefono($telefono);

        if ($telefono !== null && preg_match('/^\d{7,10}$/', $telefono) !== 1) {
            return __('usuarios.carga.telefono');
        }

        // Solo para líderes, y entre los coordinadores ya existentes y activos.
        $coordinadorId = null;

        if ($rol === Rol::Lider && $coordinador !== '') {
            $coordinadorId = $this->coordinadores[Str::lower($coordinador)] ?? null;

            if ($coordinadorId === null) {
                return __('usuarios.carga.coordinador', ['codigo' => Str::upper($coordinador)]);
            }
        }

        return [
            'linea' => $numero,
            'rol' => $rol,
            'codigo' => $codigo,
            'automatico' => $automatico,
            'nombre' => $nombre,
            'telefono' => $telefono,
            'coordinador_id' => $coordinadorId,
        ];
    }
}
