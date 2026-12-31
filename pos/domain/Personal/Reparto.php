<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class Reparto
{
    /**
     * @param  list<Participante>  $participantes
     * @return list<LineaDeReparto>
     */
    public static function calcular(int $pozoCent, ReglaDeReparto $regla, array $participantes): array
    {
        self::validar($pozoCent, $participantes);

        $montos = self::repartir($pozoCent, self::pesos($regla, $participantes));

        return array_map(fn (Participante $participante, int $monto) => new LineaDeReparto(
            $participante->personaId,
            $participante->horasMil,
            $regla === ReglaDeReparto::HorasPonderadas ? $participante->factorBp : Participante::FACTOR_NEUTRO_BP,
            $monto,
        ), $participantes, $montos);
    }

    /** @param  list<Participante>  $participantes */
    private static function validar(int $pozoCent, array $participantes): void
    {
        if ($pozoCent < 0) {
            throw new PersonalInvalido(MotivoDePersonal::MontoInvalido);
        }
        if ($participantes === []) {
            throw new PersonalInvalido(MotivoDePersonal::SinParticipantes);
        }
        $personas = array_column($participantes, 'personaId');
        if (count(array_unique($personas)) !== count($personas)) {
            throw new PersonalInvalido(MotivoDePersonal::PersonaRepetida);
        }
    }

    /**
     * @param  list<Participante>  $participantes
     * @return list<int>
     */
    private static function pesos(ReglaDeReparto $regla, array $participantes): array
    {
        $pesos = array_map(fn (Participante $participante) => match ($regla) {
            ReglaDeReparto::Horas => $participante->horasMil,
            ReglaDeReparto::PartesIguales => $participante->horasMil > 0 ? 1 : 0,
            ReglaDeReparto::HorasPonderadas => EnteroExacto::multiplicar($participante->horasMil, $participante->factorBp),
        }, $participantes);

        $divisor = array_reduce($pesos, self::divisorComun(...), 0);
        if ($divisor === 0) {
            throw new PersonalInvalido(MotivoDePersonal::SinBaseDeReparto);
        }

        return array_map(fn (int $peso) => intdiv($peso, $divisor), $pesos);
    }

    private static function divisorComun(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        return $a;
    }

    /**
     * @param  list<int>  $pesos
     * @return list<int>
     */
    private static function repartir(int $pozoCent, array $pesos): array
    {
        $total = EnteroExacto::sumar(...$pesos);
        $productos = array_map(fn (int $peso) => EnteroExacto::multiplicar($pozoCent, $peso), $pesos);
        $montos = array_map(fn (int $producto) => intdiv($producto, $total), $productos);
        $sobrante = $pozoCent - array_sum($montos);

        $fracciones = array_map(fn (int $producto) => $producto % $total, $productos);
        arsort($fracciones);
        foreach (array_slice(array_keys($fracciones), 0, $sobrante) as $posicion) {
            $montos[$posicion]++;
        }

        return array_values($montos);
    }
}
