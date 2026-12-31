<?php

namespace Pos\Application\IA;

use Closure;
use Illuminate\Support\Carbon;

final readonly class RespuestaDeIa
{
    /** @param  array<string, mixed>|null  $datos */
    private function __construct(
        public EstadoDeIa $estado,
        #[\SensitiveParameter] public ?array $datos = null,
        public ?string $aviso = null,
    ) {}

    /** @param  array<string, mixed>  $datos */
    public static function con(#[\SensitiveParameter] array $datos): self
    {
        return new self(EstadoDeIa::Respondida, $datos);
    }

    public static function topeAlcanzado(string $mes): self
    {
        $regreso = Carbon::parse($mes)->addMonth()->settings(['locale' => 'es'])->translatedFormat('j \d\e F');

        return new self(EstadoDeIa::TopeAlcanzado, aviso: "Ya se usó la inteligencia artificial que tu plan incluye este mes. Volverá a funcionar el $regreso. Mientras tanto, puedes seguir trabajando con normalidad.");
    }

    public static function sinClave(): self
    {
        return new self(EstadoDeIa::SinClave, aviso: 'La inteligencia artificial todavía no está activada. Puedes seguir trabajando con normalidad.');
    }

    public static function fallo(): self
    {
        return new self(EstadoDeIa::Fallo, aviso: 'La inteligencia artificial no respondió. Puedes seguir trabajando con normalidad e intentarlo más tarde.');
    }

    /**
     * @param  Closure(): array<string, mixed>  $reserva
     * @return array<string, mixed>
     */
    public function datosO(Closure $reserva): array
    {
        return $this->datos ?? $reserva();
    }
}
