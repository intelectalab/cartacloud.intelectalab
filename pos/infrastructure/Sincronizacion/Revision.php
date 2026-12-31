<?php

namespace Pos\Infrastructure\Sincronizacion;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property array<string, mixed> $detalle
 */
final class Revision extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'bandeja_revision';

    protected $guarded = [];

    protected $casts = ['detalle' => 'array'];
}
