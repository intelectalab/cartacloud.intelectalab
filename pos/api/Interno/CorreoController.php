<?php

namespace Pos\Api\Interno;

use Core\Api\CodigoDeError;
use Core\Api\Orden;
use Core\Api\Pagina;
use Core\Api\Problema;
use Core\Auth\Acceso\Cuenta;
use Core\Auth\Interno\EquipoInterno;
use Core\Auth\Interno\Operador;
use Core\Auth\Interno\RegistroDelEquipo;
use Core\Notify\Conexion;
use Core\Notify\DatosDeConexion;
use Core\Notify\Envio;
use Core\Notify\GuardarConexion;
use Core\Notify\ModoDeConexion;
use Core\Notify\MotivoDeFallo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Pos\Application\Interno\AccionInterna;

final readonly class CorreoController
{
    public function __construct(private GuardarConexion $conexiones) {}

    public function ver(): JsonResponse
    {
        $conexion = Conexion::vigente();

        return new JsonResponse([
            'conexion' => $conexion === null ? null : [
                ...$conexion->only(['modo', 'remitente', 'nombre', 'usuario', 'puerto']),
                'guardada_en' => Carbon::parse($conexion->creado_en)->toIso8601ZuluString(),
                'sirve' => $conexion->datos() !== null,
            ],
            'mi_correo' => Cuenta::query()->findOrFail(Operador::query()->findOrFail(EquipoInterno::exigir())->cuenta_id)->correo,
            'detenidos' => Envio::query()->whereNull('terminado_en')->whereRaw("proximo_intento_en < now() - interval '10 minutes'")->count(),
        ]);
    }

    public function envios(Request $peticion): JsonResponse
    {
        $peticion->validate(['estado' => ['nullable', 'string', 'in:por_salir,enviado,fallido,incierto']]);
        $consulta = Envio::query();
        if ($peticion->filled('estado')) {
            $estado = $peticion->string('estado')->value();
            $consulta->whereIn('estado', $estado === 'por_salir' ? ['pendiente', 'enviando'] : [$estado]);
        }

        return Pagina::de($peticion, $consulta, new Orden('correos', ['creado_en' => 'desc'], 'id'), fn (Envio $envio): array => [
            'id' => $envio->id,
            'tipo' => $envio->tipo,
            'destino' => $envio->destino,
            'estado' => $envio->terminado_en === null ? 'por_salir' : $envio->estado,
            'motivo' => $envio->motivo === null ? null : MotivoDeFallo::from($envio->motivo)->explicacion(),
            'intentos' => $envio->intentos,
            'creado_en' => Carbon::parse($envio->creado_en)->toIso8601ZuluString(),
        ]);
    }

    public function conectar(#[\SensitiveParameter] Request $peticion): Response
    {
        $peticion->validate([
            'modo' => ['required', 'string', 'in:api,smtp'],
            'secreto' => ['nullable', 'string', 'max:500'],
            'usuario' => ['nullable', 'required_if:modo,smtp', 'string', 'max:254'],
            'puerto' => ['nullable', 'required_if:modo,smtp', 'integer:strict', 'in:465,587,2525'],
            'remitente' => ['required', 'string', 'email', 'max:254'],
            'nombre' => ['required', 'string', 'max:80'],
            'correo_de_prueba' => ['required', 'string', 'email', 'max:254'],
        ]);
        $modo = ModoDeConexion::from($peticion->string('modo')->value());
        $usuario = $modo === ModoDeConexion::Smtp ? $peticion->string('usuario')->value() : null;
        $datos = new DatosDeConexion(
            $modo,
            self::secreto($peticion, $modo, $usuario),
            $peticion->string('remitente')->value(),
            $peticion->string('nombre')->value(),
            $usuario,
            $modo === ModoDeConexion::Smtp ? $peticion->integer('puerto') : null,
        );
        $motivo = $this->conexiones->guardar($datos, $peticion->string('correo_de_prueba')->value());
        if ($motivo !== null) {
            throw Problema::de(CodigoDeError::DatosInvalidos, [$motivo->campo() => $motivo->explicacion().' No se guardó nada.']);
        }
        RegistroDelEquipo::anotar(AccionInterna::ConectarCorreo, 'correo', ['modo' => $modo->value, 'remitente' => $datos->remitente]);

        return response()->noContent();
    }

    public function apagar(Request $peticion): Response
    {
        $peticion->validate(['motivo' => ['required', 'string', 'max:200']]);
        DB::transaction(function () use ($peticion): void {
            if (Conexion::retirar()) {
                RegistroDelEquipo::anotar(AccionInterna::ApagarCorreo, 'correo', ['motivo' => $peticion->string('motivo')->value()]);
            }
        });

        return response()->noContent();
    }

    private static function secreto(#[\SensitiveParameter] Request $peticion, ModoDeConexion $modo, ?string $usuario): string
    {
        if ($peticion->filled('secreto')) {
            return trim($peticion->string('secreto')->value());
        }
        $guardada = Conexion::vigente()?->datos();
        if ($guardada === null || $guardada->modo !== $modo || $guardada->usuario !== $usuario) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['secreto' => $modo === ModoDeConexion::Api ? 'Pega la clave.' : 'Escribe la contraseña.']);
        }

        return $guardada->secreto;
    }
}
