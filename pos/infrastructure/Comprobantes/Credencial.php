<?php

namespace Pos\Infrastructure\Comprobantes;

use Core\Auth\Tenancy\PerteneceATenant;
use Core\Sunat\Envio\ClaveSol;
use Core\Sunat\Firma\Certificado;
use Core\Sunat\Firma\CertificadoInvalido;
use Core\Sunat\Firma\MotivoDeCertificado;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $certificado
 * @property string|null $contrasena
 * @property string $usuario_sol
 * @property string|null $clave_sol
 * @property string $titular
 * @property string $vigente_desde
 * @property string $vigente_hasta
 * @property string|null $clave_comprobada_en
 * @property string|null $clave_rechazada_en
 * @property int $guardada_por
 * @property string $guardada_en
 */
final class Credencial extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'credencial_sunat';

    protected $guarded = [];

    protected $hidden = ['certificado', 'contrasena', 'clave_sol'];

    protected $casts = ['certificado' => 'encrypted', 'contrasena' => 'encrypted', 'clave_sol' => 'encrypted'];

    public static function vigente(): ?self
    {
        return self::query()->whereNull('retirada_en')->first();
    }

    public function abrir(): Certificado
    {
        $archivo = base64_decode((string) $this->certificado, true);

        return Certificado::abrir($archivo === false ? throw new CertificadoInvalido(MotivoDeCertificado::ArchivoOClave) : $archivo, (string) $this->contrasena);
    }

    public function claveSol(string $ruc): ClaveSol
    {
        return new ClaveSol($ruc, $this->usuario_sol, (string) $this->clave_sol);
    }
}
