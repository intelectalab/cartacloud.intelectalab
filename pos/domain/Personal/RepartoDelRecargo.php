<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

final readonly class RepartoDelRecargo
{
    /**
     * @param  list<int>  $personalDelLocal
     * @param  list<Participante>  $participantes
     * @return list<LineaDeReparto>
     */
    public static function calcular(
        int $recaudadoCent,
        array $personalDelLocal,
        array $participantes,
        ReglaDeReparto $regla = ReglaDeReparto::Horas,
    ): array {
        $incluidos = array_column($participantes, 'personaId');
        if (array_diff($personalDelLocal, $incluidos) !== []) {
            throw new PersonalInvalido(MotivoDePersonal::TrabajadorExcluido);
        }
        if (array_diff($incluidos, $personalDelLocal) !== []) {
            throw new PersonalInvalido(MotivoDePersonal::PersonaAjenaAlLocal);
        }

        return Reparto::calcular($recaudadoCent, $regla, $participantes);
    }
}
