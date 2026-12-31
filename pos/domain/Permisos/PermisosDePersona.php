<?php

declare(strict_types=1);

namespace Pos\Domain\Permisos;

final readonly class PermisosDePersona
{
    /** @param  list<Asignacion>  $asignaciones */
    public function __construct(public array $asignaciones, public AjustesDeSeguridad $propios = new AjustesDeSeguridad) {}

    public function tiene(Capacidad $capacidad, ?int $localId): bool
    {
        $lugar = $capacidad->alcance() === Alcance::Empresa ? null : $localId;

        return in_array($capacidad, $this->capacidadesEn($lugar), true);
    }

    public function tieneEnAlgunLugar(Capacidad $capacidad): bool
    {
        return array_any(
            $this->asignaciones,
            fn (Asignacion $asignacion): bool => $this->tiene($capacidad, $asignacion->localId),
        );
    }

    /** @return list<int>|null */
    public function localesCon(Capacidad $capacidad): ?array
    {
        if ($this->tiene($capacidad, null)) {
            return null;
        }
        $locales = array_map(fn (Asignacion $asignacion): ?int => $asignacion->localId, $this->asignaciones);

        return array_values(array_unique(array_filter($locales, fn (?int $localId): bool => $localId !== null && $this->tiene($capacidad, $localId))));
    }

    /** @return list<Capacidad> */
    public function capacidadesEn(?int $localId): array
    {
        return array_merge(...array_map(
            fn (Asignacion $asignacion): array => $asignacion->capacidades,
            $this->asignacionesEn($localId),
        ));
    }

    public function topesEn(?int $localId): Topes
    {
        return array_reduce(
            $this->asignacionesEn($localId),
            fn (Topes $topes, Asignacion $asignacion): Topes => $topes->elMasAlto($asignacion->topes),
            new Topes,
        );
    }

    public function pidePin(?int $localId): bool
    {
        $asignaciones = $this->asignacionesEn($localId);

        return $this->propios->pidePin
            ?? ($asignaciones === [] || array_any($asignaciones, fn (Asignacion $asignacion): bool => $asignacion->pidePin));
    }

    public function puedeAutorizarse(Capacidad $capacidad, ?int $localId): bool
    {
        return $this->tiene($capacidad, $localId) && ($this->propios->autorizaLoPropio ?? array_any(
            $this->asignacionesEn($localId),
            fn (Asignacion $asignacion): bool => $asignacion->autorizaLoPropio && in_array($capacidad, $asignacion->capacidades, true),
        ));
    }

    public function usaElRol(int $rolId): bool
    {
        return array_any($this->asignaciones, fn (Asignacion $asignacion): bool => $asignacion->rolId === $rolId);
    }

    /** @return list<Asignacion> */
    private function asignacionesEn(?int $localId): array
    {
        return array_values(array_filter(
            $this->asignaciones,
            fn (Asignacion $asignacion): bool => $asignacion->localId === null || $asignacion->localId === $localId,
        ));
    }
}
