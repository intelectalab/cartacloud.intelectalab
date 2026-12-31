<?php

namespace Pos\Infrastructure\Caja;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $numero
 */
final class DeclaracionDeArqueo extends Model
{
    use HasUuids, PerteneceATenant;

    public $timestamps = false;

    protected $table = 'arqueo_declaracion';

    protected $guarded = [];
}
