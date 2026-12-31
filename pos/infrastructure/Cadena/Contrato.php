<?php

namespace Pos\Infrastructure\Cadena;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $matriz_empresa_id
 * @property string $matriz_nombre
 * @property bool $comparte_reportes
 * @property string $aceptado_en
 * @property int|null $carta_numero
 * @property string|null $carta_adoptada_en
 * @property string|null $terminado_en
 */
final class Contrato extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'franquicia_contrato';

    protected $guarded = [];
}
