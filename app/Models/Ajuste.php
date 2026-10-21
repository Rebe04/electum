<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Ajuste de la campaña que cambia el administrador desde la app (doc 04 §2.19), p. ej. el
 * interruptor de los recordatorios de la agenda (RF-AGE-08).
 *
 * @property string $clave
 * @property mixed $valor
 * @property CarbonImmutable $actualizado_en
 */
class Ajuste extends Model
{
    public const CREATED_AT = null;

    public const UPDATED_AT = 'actualizado_en';

    /** RF-AGE-08: enviar los recordatorios de la agenda (encendido si no se ha tocado). */
    public const string RECORDATORIOS_AGENDA = 'agenda.recordatorios';

    public $incrementing = false;

    protected $table = 'ajustes';

    protected $primaryKey = 'clave';

    protected $keyType = 'string';

    protected $fillable = ['clave', 'valor'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['valor' => 'json', 'actualizado_en' => 'immutable_datetime'];
    }

    public static function valor(string $clave, mixed $predeterminado = null): mixed
    {
        $ajuste = self::query()->find($clave);

        return $ajuste === null ? $predeterminado : $ajuste->valor;
    }

    public static function guardar(string $clave, mixed $valor): void
    {
        self::query()->updateOrCreate(['clave' => $clave], ['valor' => $valor]);
    }

    public static function recordatoriosAgenda(): bool
    {
        return self::valor(self::RECORDATORIOS_AGENDA, true) === true;
    }
}
