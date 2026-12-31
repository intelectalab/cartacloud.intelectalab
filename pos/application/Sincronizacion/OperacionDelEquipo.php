<?php

namespace Pos\Application\Sincronizacion;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Factory;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Domain\Sincronizacion\TipoDeOperacion;
use Pos\Infrastructure\Dispositivos\Dispositivo;
use Throwable;

final readonly class OperacionDelEquipo
{
    public const string INSTANTE = 'Y-m-d\TH:i:sp,Y-m-d\TH:i:s.vp,Y-m-d\TH:i:sP,Y-m-d\TH:i:s.vP';

    /** @param  array<string, mixed>  $original */
    public function __construct(public Dispositivo $dispositivo, public array $original, public int $desfaseMs) {}

    public function uuid(): string
    {
        return strtolower((string) $this->original['operacion_uuid']);
    }

    public function secuencia(): int
    {
        return (int) $this->original['secuencia_local'];
    }

    public function nombreDelTipo(): string
    {
        $tipo = $this->original['tipo'] ?? null;

        return is_string($tipo) ? mb_substr($tipo, 0, 60) : 'desconocida';
    }

    public function tipo(): TipoDeOperacion
    {
        return TipoDeOperacion::tryFrom($this->nombreDelTipo()) ?? throw new OperacionRechazada(MotivoDeRechazo::TipoNoDisponible);
    }

    public function hora(): ?CarbonImmutable
    {
        try {
            $hora = $this->original['hora_dispositivo'] ?? null;

            return is_string($hora) ? CarbonImmutable::parse($hora) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function enHoraDelServidor(CarbonImmutable $instante): CarbonImmutable
    {
        return $instante->subMilliseconds($this->desfaseMs);
    }

    public function personaId(): int
    {
        return (int) $this->original['usuario_id'];
    }

    /** @return list<string> */
    public function dependeDe(): array
    {
        return array_values(array_map(strtolower(...), $this->original['depende_de'] ?? []));
    }

    public function revisarSobre(): void
    {
        $this->revisar($this->original, [
            'tipo' => ['required', 'string'],
            'hora_dispositivo' => ['required', 'date_format:'.self::INSTANTE],
            'usuario_id' => ['required', 'integer:strict', 'min:1'],
            'depende_de' => ['nullable', 'list', 'max:20'],
            'depende_de.*' => ['required', 'uuid'],
            'datos' => ['required', 'array'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $reglas
     * @return array<string, mixed>
     */
    public function validate(array $reglas): array
    {
        return $this->revisar($this->original['datos'], $reglas);
    }

    public function huella(): string
    {
        $partes = [$this->dispositivo->id, $this->original['usuario_id'] ?? null, $this->original['tipo'] ?? null, self::ordenar($this->original['datos'] ?? null)];

        return hash('sha256', json_encode($partes, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private static function ordenar(mixed $valor): mixed
    {
        if (! is_array($valor)) {
            return $valor;
        }
        if (! array_is_list($valor)) {
            ksort($valor);
        }

        return array_map(self::ordenar(...), $valor);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  array<string, mixed>  $reglas
     * @return array<string, mixed>
     */
    private function revisar(array $datos, array $reglas): array
    {
        $revision = app(Factory::class)->make($datos, $reglas);
        if ($revision->fails()) {
            throw OperacionRechazada::porDatos(array_map(fn (array $mensajes): string => (string) $mensajes[0], $revision->errors()->toArray()));
        }

        return $revision->validated();
    }
}
