<?php

namespace Pos\Infrastructure\Sitio;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nombre
 * @property string $telefono
 * @property string|null $correo
 * @property string|null $local_nombre
 * @property string|null $locales
 * @property string|null $tipo_negocio
 * @property string|null $sistema_actual
 * @property string|null $plan_interes
 * @property string|null $mensaje
 * @property string $origen
 * @property string|null $pagina_origen
 * @property bool $consentimiento_marketing
 * @property string $estado
 * @property string|null $motivo_perdida
 * @property string|null $proximo_contacto
 * @property string $creado_en
 */
final class Prospecto extends Model
{
    public $timestamps = false;

    protected $table = 'prospecto';

    protected $guarded = [];

    protected $casts = ['consentimiento_marketing' => 'boolean'];
}
