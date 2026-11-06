<?php

declare(strict_types=1);

namespace App\Http\Requests\Usuarios;

use App\Enums\Rol;
use App\Models\ConsultaRevision;
use App\Models\Usuario;
use Illuminate\Validation\Validator;
use LogicException;

/** Edición de un usuario (RF-USU-05, RN-20). La autorización la da `can:update,usuario` en la ruta. */
final class ActualizarUsuarioRequest extends DatosUsuarioRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function usuarioEditado(): Usuario
    {
        $usuario = $this->route('usuario');

        if (! $usuario instanceof Usuario) {
            throw new LogicException('La ruta no trae el usuario.');
        }

        return $usuario;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), 'activo' => ['required', 'boolean']];
    }

    /**
     * Reglas de negocio sobre la cuenta (RF-USU-05): nadie se quita el rol de admin ni se desactiva;
     * quien tiene registros a su nombre no pasa a encuestador ni a almacenista (el soporte sí puede, RN-20) y un encuestador
     * con respuestas de consultas no deja de serlo (nadie puede).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var Usuario $quien */
            $quien = $this->user();
            $usuario = $this->usuarioEditado();
            $rol = $this->enum('rol', Rol::class);

            if ($quien->is($usuario) && $rol !== null && $rol !== Rol::Admin) {
                $validator->errors()->add('rol', __('usuarios.no_quitarse_admin'));
            }

            if ($quien->is($usuario) && ! $this->boolean('activo')) {
                $validator->errors()->add('activo', __('usuarios.no_desactivarse'));
            }

            if ($rol === Rol::Encuestador && $usuario->rol !== Rol::Encuestador && ! $quien->soporte && $usuario->referidos()->exists()) {
                $validator->errors()->add('rol', __('usuarios.encuestador_con_registros'));
            }

            // RF-USU-05 / RF-ALM-01: igual para el almacenista, que tampoco es líder de nadie.
            if ($rol === Rol::Almacenista && $usuario->rol !== Rol::Almacenista && ! $quien->soporte && $usuario->referidos()->exists()) {
                $validator->errors()->add('rol', __('usuarios.almacenista_con_registros'));
            }

            if ($rol === Rol::CoordinadorAgenda && $usuario->rol !== Rol::CoordinadorAgenda && ! $quien->soporte && $usuario->referidos()->exists()) {
                $validator->errors()->add('rol', __('usuarios.agenda_con_registros'));
            }

            if ($rol === Rol::Candidato && $usuario->rol !== Rol::Candidato && ! $quien->soporte && $usuario->referidos()->exists()) {
                $validator->errors()->add('rol', __('usuarios.candidato_con_registros'));
            }

            // Ni el soporte: las respuestas de las consultas quedan siempre a nombre de un encuestador.
            if ($usuario->rol === Rol::Encuestador && $rol !== null && $rol !== Rol::Encuestador && ($usuario->respuestasConsulta()->exists() || ConsultaRevision::query()->where('encuestador_id', $usuario->id)->exists())) {
                $validator->errors()->add('rol', __('usuarios.encuestador_con_respuestas'));
            }
        }];
    }

    /** @return array{rol: Rol, nombre: string, codigo: string|null, telefono: string|null, correo: string|null, coordinador_id: int|null, activo: bool} */
    public function datos(): array
    {
        return [...parent::datos(), 'activo' => $this->boolean('activo')];
    }
}
