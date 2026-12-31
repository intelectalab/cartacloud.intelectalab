<?php

namespace Pos\Application\IA;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Pos\Domain\IA\AnonimizacionImposible;
use Pos\Domain\IA\Anonimizador;
use Pos\Domain\IA\Consulta;
use Pos\Domain\IA\PeticionAnonima;
use Pos\Domain\IA\Uso;
use Pos\Infrastructure\IA\Clave;
use Pos\Infrastructure\IA\ClaveGuardada;
use Pos\Infrastructure\IA\ConsumoDelMes;
use Pos\Infrastructure\IA\FalloDelProveedor;
use Pos\Infrastructure\IA\Inferencia;
use Pos\Infrastructure\IA\ModeloDeIa;
use Pos\Infrastructure\IA\MotivoDeFallo;
use Pos\Infrastructure\IA\PersonasDeLaEmpresa;
use Pos\Infrastructure\IA\Proveedor;
use Pos\Infrastructure\IA\RespuestaDelProveedor;
use Throwable;

final readonly class PreguntarALaIa
{
    private const int TOKENS_DEL_FORMATO = 500;

    public function __construct(private Proveedor $proveedor) {}

    public function responder(#[\SensitiveParameter] Consulta $consulta): RespuestaDeIa
    {
        if (app('db.transactions')->callbackApplicableTransactions()->isNotEmpty()) {
            throw new LlamadaDentroDeTransaccion;
        }

        try {
            $clave = ClaveGuardada::vigente($this->proveedor->nombre());

            return $clave === null ? RespuestaDeIa::sinClave() : $this->preguntar($consulta, $clave);
        } catch (AnonimizacionImposible) {
            Log::warning('La IA no se usó: el texto o la respuesta no se pudo anonimizar', ['funcion' => $consulta->funcion]);
        } catch (Throwable $falla) {
            report($falla);
        }

        return RespuestaDeIa::fallo();
    }

    private function preguntar(#[\SensitiveParameter] Consulta $consulta, Clave $clave): RespuestaDeIa
    {
        $modelo = ModeloDeIa::vigente($this->proveedor->nombre());
        $anonimizador = new Anonimizador(...$consulta->personas, ...PersonasDeLaEmpresa::mencionadas($consulta->instrucciones.' '.$consulta->texto));
        $peticion = PeticionAnonima::desde($consulta, $anonimizador);
        $bytes = strlen($peticion->instrucciones.$peticion->texto.json_encode($peticion->esquema->definicion, JSON_THROW_ON_ERROR));
        if ($bytes > config()->integer('ia.maximo_de_entrada_bytes')) {
            Log::warning('La IA no se usó: el texto es demasiado largo', ['funcion' => $consulta->funcion, 'bytes' => $bytes]);

            return RespuestaDeIa::fallo();
        }

        $consumo = ConsumoDelMes::actual();
        $reservado = $modelo->precio()->costoMc(new Uso($bytes + self::TOKENS_DEL_FORMATO, $consulta->maximoDeSalida));
        if (! $consumo->reservar($reservado)) {
            self::registrar($consulta, $modelo, new Uso, 0, 0, 'tope_alcanzado');

            return RespuestaDeIa::topeAlcanzado($consumo->mes);
        }

        $inicio = hrtime(true);
        $respuesta = $this->intentar($peticion, $clave, $modelo);
        $datos = $respuesta->motivo === null ? self::leer($respuesta, $peticion, $anonimizador) : null;
        $motivo = $respuesta->motivo ?? ($datos === null ? MotivoDeFallo::RespuestaInvalida : null);

        $sinDetalle = $respuesta->uso->entrada === 0 && $motivo?->pudoCobrarse() === true;
        $costo = $sinDetalle ? $reservado : $modelo->precio()->costoMc($respuesta->uso);
        self::liquidar($consumo, $reservado, $costo, fn () => self::registrar($consulta, $modelo, $respuesta->uso, $costo, self::milisegundosDesde($inicio), match ($motivo) {
            null => 'ok',
            MotivoDeFallo::Tiempo => 'timeout',
            default => 'error',
        }));

        if ($motivo !== null) {
            Log::warning('La IA no dio una respuesta útil', ['funcion' => $consulta->funcion, 'motivo' => $motivo->value]);
        }

        return $datos === null ? RespuestaDeIa::fallo() : RespuestaDeIa::con($datos);
    }

    private function intentar(PeticionAnonima $peticion, Clave $clave, ModeloDeIa $modelo): RespuestaDelProveedor
    {
        $limite = config()->integer('ia.segundos_en_total') * 1000;
        $inicio = hrtime(true);

        for ($intento = 1; ; $intento++) {
            $restante = $limite - self::milisegundosDesde($inicio);
            try {
                $segundos = max(1, min(config()->integer('ia.segundos_por_intento'), intdiv($restante, 1000)));

                return $this->proveedor->responder($peticion, $clave, $modelo, $segundos);
            } catch (FalloDelProveedor $falla) {
                $espera = $falla->esperaMs ?? 500 * 2 ** ($intento - 1) + random_int(0, 250);
                $restante = $limite - self::milisegundosDesde($inicio);
                if (! $falla->motivo->seReintenta() || $intento >= config()->integer('ia.intentos') || $espera + 1000 > $restante) {
                    return new RespuestaDelProveedor(null, new Uso, $falla->motivo);
                }
                Sleep::for($espera)->milliseconds();
            } catch (Throwable $falla) {
                report($falla);

                return new RespuestaDelProveedor(null, new Uso, MotivoDeFallo::RespuestaInvalida);
            }
        }
    }

    /** @return array<string, mixed>|null */
    private static function leer(RespuestaDelProveedor $respuesta, PeticionAnonima $peticion, Anonimizador $anonimizador): ?array
    {
        $datos = json_decode((string) $respuesta->texto, true);
        if (! $peticion->esquema->cumple($datos)) {
            return null;
        }
        try {
            return $anonimizador->restituir($datos);
        } catch (AnonimizacionImposible) {
            return null;
        }
    }

    private static function liquidar(ConsumoDelMes $consumo, int $reservado, int $costo, Closure $registrar): void
    {
        try {
            DB::transaction(function () use ($consumo, $reservado, $costo, $registrar): void {
                $consumo->ajustar($reservado, $costo);
                $registrar();
            });
        } catch (Throwable $falla) {
            report($falla);
        }
    }

    private static function registrar(Consulta $consulta, ModeloDeIa $modelo, Uso $uso, int $costo, int $latencia, string $resultado): void
    {
        Inferencia::query()->create([
            'funcion' => $consulta->funcion, 'proveedor' => $modelo->proveedor, 'modelo' => $modelo->modelo,
            'tokens_entrada' => $uso->entrada, 'tokens_salida' => $uso->salida, 'costo_mc' => $costo,
            'latencia_ms' => $latencia, 'resultado' => $resultado,
        ]);
    }

    private static function milisegundosDesde(int $inicio): int
    {
        return intdiv(hrtime(true) - $inicio, 1_000_000);
    }
}
