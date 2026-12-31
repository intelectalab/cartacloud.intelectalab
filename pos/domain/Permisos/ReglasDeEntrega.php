<?php

declare(strict_types=1);

namespace Pos\Domain\Permisos;

final class ReglasDeEntrega
{
    /** @param  list<Capacidad>  $capacidades */
    public static function permiten(PermisosDePersona $quien, ?int $localId, array $capacidades, Topes $topes): bool
    {
        $propias = $quien->capacidadesEn($localId);
        $propios = $quien->topesEn($localId)->comoDatos();

        return array_all($capacidades, fn (Capacidad $capacidad): bool => in_array($capacidad, $propias, true))
            && array_all($topes->comoDatos(), fn (int $pedido, string $tope): bool => $pedido <= $propios[$tope] || in_array(Topes::SIN_LIMITE[$tope], $propias, true));
    }
}
