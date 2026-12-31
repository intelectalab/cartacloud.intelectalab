<?php

namespace Pos\Application\Permisos;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\PersonaActual;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Permisos\PermisosDePersona;
use Pos\Domain\Permisos\ReglasDeEntrega;
use Pos\Domain\Permisos\Topes;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;

final readonly class Autoridad
{
    private function __construct(public int $personaId, private PermisosDePersona $permisos) {}

    public static function actual(AsignacionesGuardadas $asignaciones): self
    {
        $id = PersonaActual::exigir();

        return new self($id, $asignaciones->permisosDe($id));
    }

    public function exigir(Capacidad $capacidad, ?int $localId): void
    {
        self::cumplir($this->permisos->tiene($capacidad, $localId));
    }

    /** @param  list<Capacidad>  $capacidades */
    public function exigirQuePuedaEntregar(?int $localId, array $capacidades, Topes $topes): void
    {
        self::cumplir(ReglasDeEntrega::permiten($this->permisos, $localId, $capacidades, $topes));
    }

    public function exigirQueNoSeaSuRol(int $rolId): void
    {
        if ($this->permisos->usaElRol($rolId)) {
            throw ErrorDePermisos::PermisosPropios->problema();
        }
    }

    public function exigirQueSeaOtra(int $personaId): void
    {
        if ($personaId === $this->personaId) {
            throw ErrorDePermisos::PermisosPropios->problema();
        }
    }

    public static function motivo(string $motivo): string
    {
        $motivo = trim($motivo);

        return $motivo !== '' ? $motivo : throw Problema::de(CodigoDeError::DatosInvalidos, ['motivo' => 'Escribe el motivo.']);
    }

    private static function cumplir(bool $cumple): void
    {
        if (! $cumple) {
            throw Problema::de(CodigoDeError::SinCapacidad);
        }
    }
}
