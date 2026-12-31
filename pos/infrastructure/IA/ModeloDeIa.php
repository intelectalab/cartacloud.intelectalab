<?php

namespace Pos\Infrastructure\IA;

use Illuminate\Database\Eloquent\Model;
use Pos\Domain\IA\PrecioDeModelo;

/**
 * @property int $id
 * @property string $proveedor
 * @property string $modelo
 * @property string $razonamiento
 * @property int $precio_entrada
 * @property int $precio_salida
 * @property int $soles_por_dolar
 * @property string $verificado_en
 * @property string $fuente
 */
final class ModeloDeIa extends Model
{
    public $timestamps = false;

    protected $table = 'nucleo.ia_modelo';

    protected $guarded = [];

    public static function vigente(string $proveedor): self
    {
        return self::query()->where('proveedor', $proveedor)->orderByDesc('id')->firstOrFail();
    }

    public function precio(): PrecioDeModelo
    {
        return new PrecioDeModelo($this->precio_entrada, $this->precio_salida, $this->soles_por_dolar);
    }
}
