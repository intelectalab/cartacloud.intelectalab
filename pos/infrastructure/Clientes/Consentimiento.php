<?php

namespace Pos\Infrastructure\Clientes;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $cliente_id
 * @property string $finalidad
 * @property bool $otorgado
 * @property string $canal
 * @property string $texto_aceptado
 * @property CarbonImmutable $registrado_en
 */
final class Consentimiento extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'cliente_consentimiento';

    protected $guarded = [];

    protected $casts = ['registrado_en' => 'immutable_datetime'];
}
