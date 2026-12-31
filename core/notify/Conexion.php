<?php

namespace Core\Notify;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $modo
 * @property string|null $secreto
 * @property string|null $usuario
 * @property int|null $puerto
 * @property string $remitente
 * @property string $nombre
 * @property string $creado_en
 * @property string|null $retirada_en
 */
final class Conexion extends Model
{
    public $timestamps = false;

    protected $table = 'nucleo.correo_conexion';

    protected $guarded = [];

    protected $hidden = ['secreto'];

    public static function vigente(): ?self
    {
        return self::query()->whereNull('retirada_en')->first();
    }

    public function datos(): ?DatosDeConexion
    {
        try {
            $secreto = $this->secreto === null ? null : Crypt::decryptString($this->secreto);
        } catch (DecryptException $falla) {
            report($falla);

            return null;
        }

        return $secreto === null ? null : new DatosDeConexion(
            ModoDeConexion::from($this->modo), $secreto, $this->remitente, $this->nombre, $this->usuario, $this->puerto,
        );
    }

    public static function reemplazar(DatosDeConexion $datos): void
    {
        DB::transaction(function () use ($datos): void {
            self::retirar();
            self::query()->create([
                'modo' => $datos->modo->value, 'secreto' => Crypt::encryptString($datos->secreto), 'remitente' => $datos->remitente,
                'nombre' => $datos->nombre, 'usuario' => $datos->usuario, 'puerto' => $datos->puerto,
            ]);
        });
    }

    public static function retirar(): bool
    {
        return self::query()->whereNull('retirada_en')->update(['secreto' => null, 'retirada_en' => DB::raw('now()')]) > 0;
    }
}
