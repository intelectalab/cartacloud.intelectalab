<?php

namespace Pos\Infrastructure\Nodo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $local_id
 * @property int $creado_por
 * @property string $vence_en
 */
final class CodigoDeNodo extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'nodo_codigo';

    protected $guarded = [];

    /** @return Builder<self> */
    public static function vigentes(): Builder
    {
        return self::query()->whereNull('usado_en')->whereNull('anulado_en')->whereRaw('vence_en > now()');
    }
}
