<?php

namespace Tests\IA\Servidor;

use Closure;
use Pos\Domain\IA\PeticionAnonima;
use Pos\Domain\IA\Uso;
use Pos\Infrastructure\IA\Clave;
use Pos\Infrastructure\IA\FalloDelProveedor;
use Pos\Infrastructure\IA\ModeloDeIa;
use Pos\Infrastructure\IA\MotivoDeFallo;
use Pos\Infrastructure\IA\Proveedor;
use Pos\Infrastructure\IA\RespuestaDelProveedor;
use RuntimeException;

final class ProveedorFalso implements Proveedor
{
    /** @var list<PeticionAnonima> */
    public array $recibidas = [];

    /** @var list<string> */
    public array $claves = [];

    /** @var list<Closure(PeticionAnonima): RespuestaDelProveedor> */
    private array $guion = [];

    public function nombre(): string
    {
        return 'openai';
    }

    public function contesta(string $texto, int $entrada = 2000, int $salida = 500): self
    {
        $this->guion[] = fn () => new RespuestaDelProveedor($texto, new Uso($entrada, $salida));

        return $this;
    }

    public function repite(): self
    {
        $this->guion[] = fn (PeticionAnonima $peticion) => new RespuestaDelProveedor(json_encode(['texto' => $peticion->texto]), new Uso(2000, 500));

        return $this;
    }

    public function falla(MotivoDeFallo $motivo, ?int $esperaMs = null): self
    {
        $this->guion[] = fn () => throw new FalloDelProveedor($motivo, $esperaMs);

        return $this;
    }

    public function hace(Closure $accion): self
    {
        $this->guion[] = $accion;

        return $this;
    }

    public function responder(PeticionAnonima $peticion, Clave $clave, ModeloDeIa $modelo, int $segundos): RespuestaDelProveedor
    {
        $this->recibidas[] = $peticion;
        $this->claves[] = $clave->revelar();
        $paso = array_shift($this->guion) ?? throw new RuntimeException('El proveedor falso no esperaba otra llamada.');

        return $paso($peticion);
    }
}
