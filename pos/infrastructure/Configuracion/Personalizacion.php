<?php

namespace Pos\Infrastructure\Configuracion;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $seccion
 * @property array<string, string|null> $valores
 */
final class Personalizacion extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'personalizacion';

    protected $guarded = [];

    protected $casts = ['valores' => 'array'];

    /** @return array<string, string|null> */
    public static function de(string ...$secciones): array
    {
        return array_merge([], ...self::query()->whereIn('seccion', $secciones)->get()->map(fn (self $una): array => $una->valores)->all());
    }
}
