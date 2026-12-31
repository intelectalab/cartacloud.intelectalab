<?php

namespace Pos\Application\Comprobantes;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Core\Sunat\Envio\ClaveSol;
use Core\Sunat\Envio\FalloDeEnvio;
use Core\Sunat\Envio\MotivoDeFallo;
use Core\Sunat\Envio\ServicioDeSunat;
use Core\Sunat\Firma\Certificado;
use Core\Sunat\Firma\CertificadoInvalido;
use Core\Sunat\Firma\MotivoDeCertificado;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Comprobantes\ConexionConSunat;
use Pos\Infrastructure\Comprobantes\Credencial;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Reloj;
use SensitiveParameter;

final readonly class AdministrarCredencial
{
    public function guardar(
        #[SensitiveParameter] string $certificado,
        #[SensitiveParameter] string $contrasena,
        string $usuarioSol,
        #[SensitiveParameter] string $claveSol,
    ): Credencial {
        $ruc = Empresa::actual()->ruc;
        $abierto = self::comprobarCertificado($certificado, $contrasena, $ruc);
        $comprobada = self::comprobarClave(new ClaveSol($ruc, $usuarioSol, $claveSol));

        return DB::transaction(function () use ($certificado, $contrasena, $usuarioSol, $claveSol, $abierto, $comprobada): Credencial {
            self::vaciarVigente();
            $credencial = Credencial::query()->create([
                'certificado' => $certificado, 'contrasena' => $contrasena, 'usuario_sol' => $usuarioSol, 'clave_sol' => $claveSol,
                'titular' => $abierto->titular, 'vigente_desde' => $abierto->desde->format('Y-m-d H:i:sP'), 'vigente_hasta' => $abierto->hasta->format('Y-m-d H:i:sP'),
                'clave_comprobada_en' => $comprobada ? Reloj::ahora() : null, 'guardada_por' => PersonaActual::exigir(), 'guardada_en' => Reloj::ahora(),
            ]);
            Bitacora::registrar(AccionDeComprobantes::GuardarCredencial, 'credencial_sunat', $credencial->id, [
                'titular' => $abierto->titular, 'vence_el' => $abierto->hasta->format('Y-m-d'), 'clave_comprobada' => $comprobada,
            ]);

            return $credencial;
        });
    }

    public function retirar(string $motivo): void
    {
        DB::transaction(function () use ($motivo): void {
            $id = self::vaciarVigente() ?? throw Problema::de(CodigoDeError::NoEncontrado);
            Bitacora::registrar(AccionDeComprobantes::RetirarCredencial, 'credencial_sunat', $id, ['motivo' => $motivo]);
        });
    }

    private static function vaciarVigente(): ?int
    {
        $vigente = Credencial::query()->whereNull('retirada_en')->lockForUpdate()->first();
        if ($vigente !== null) {
            Credencial::query()->whereKey($vigente->id)->update([
                'certificado' => null, 'contrasena' => null, 'clave_sol' => null, 'retirada_en' => Reloj::ahora(), 'retirada_por' => PersonaActual::exigir(),
            ]);
        }

        return $vigente?->id;
    }

    private static function comprobarCertificado(#[SensitiveParameter] string $certificado, #[SensitiveParameter] string $contrasena, string $ruc): Certificado
    {
        try {
            $archivo = base64_decode($certificado, true);
            $abierto = Certificado::abrir($archivo === false ? throw new CertificadoInvalido(MotivoDeCertificado::ArchivoOClave) : $archivo, $contrasena);
            $abierto->exigirUtil($ruc, now()->toDateTimeImmutable());

            return $abierto;
        } catch (CertificadoInvalido $falla) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['certificado' => $falla->motivo->explicacion()]);
        }
    }

    private static function comprobarClave(ClaveSol $clave): bool
    {
        if (ConexionConSunat::ambiente() === null) {
            return false;
        }
        try {
            app(ServicioDeSunat::class)->comprobarClave($clave);

            return true;
        } catch (FalloDeEnvio $fallo) {
            throw $fallo->motivo === MotivoDeFallo::Credenciales
                ? Problema::de(CodigoDeError::DatosInvalidos, ['clave_sol' => 'SUNAT no aceptó el usuario o la clave SOL. Revisa que estén bien escritos.'])
                : ErrorDeComprobantes::SunatNoResponde->problema();
        }
    }
}
