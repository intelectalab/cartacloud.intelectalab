<?php

namespace Pos\Infrastructure\Exportacion;

use DateTimeImmutable;
use DateTimeZone;
use Pos\Domain\Reportes\TipoDeDato;
use Pos\Infrastructure\Costeo\Calendario;

final class Valores
{
    private const int SEGUNDOS_POR_DIA = 86_400;

    private const int DIAS_DE_EXCEL_HASTA_1970 = 25_569;

    public static function escrito(int|string|null $valor, TipoDeDato $tipo): string
    {
        if ($valor === null) {
            return '—';
        }

        return match ($tipo) {
            TipoDeDato::Soles => self::soles((int) $valor, 100, 2),
            TipoDeDato::CostoFino => self::soles((int) $valor, 100_000, 5),
            TipoDeDato::Milesimas => self::sinCeros(self::decimales((int) $valor, 1000, 3)),
            TipoDeDato::Porcentaje => self::decimales((int) $valor, 100, 2).'%',
            TipoDeDato::Horas => self::horas((int) $valor),
            TipoDeDato::Entero => number_format((int) $valor),
            TipoDeDato::Dia => self::dia($valor)?->format('d/m/Y') ?? '—',
            TipoDeDato::Momento => self::momento($valor)?->format('d/m/Y H:i') ?? '—',
            TipoDeDato::HoraDelDia => sprintf('%02d:00', (int) $valor),
            TipoDeDato::Texto => (string) $valor,
        };
    }

    public static function numeroDeExcel(int|string $valor, TipoDeDato $tipo): ?string
    {
        if ($tipo->esNumero()) {
            return self::enDecimal((int) $valor, $tipo->divisor());
        }
        $fecha = match ($tipo) {
            TipoDeDato::Dia => self::dia($valor),
            TipoDeDato::Momento => self::momento($valor),
            default => null,
        };
        if ($fecha === null) {
            return null;
        }
        $segundos = $fecha->getTimestamp() + $fecha->getOffset();

        return self::enDecimal($segundos + self::DIAS_DE_EXCEL_HASTA_1970 * self::SEGUNDOS_POR_DIA, self::SEGUNDOS_POR_DIA);
    }

    private static function enDecimal(int $valor, int $divisor): string
    {
        return bcdiv((string) $valor, (string) $divisor, 10);
    }

    private static function soles(int $valor, int $divisor, int $cifras): string
    {
        return ($valor < 0 ? '-' : '').'S/ '.self::decimales(abs($valor), $divisor, $cifras);
    }

    private static function decimales(int $valor, int $divisor, int $cifras): string
    {
        $entero = number_format(intdiv(abs($valor), $divisor));

        return ($valor < 0 ? '-' : '').$entero.'.'.str_pad((string) (abs($valor) % $divisor), $cifras, '0', STR_PAD_LEFT);
    }

    private static function sinCeros(string $numero): string
    {
        return rtrim(rtrim($numero, '0'), '.');
    }

    private static function horas(int $segundos): string
    {
        $minutos = intdiv(abs($segundos), 60);

        return ($segundos < 0 ? '-' : '').intdiv($minutos, 60).' h '.str_pad((string) ($minutos % 60), 2, '0', STR_PAD_LEFT).' min';
    }

    private static function dia(int|string $valor): ?DateTimeImmutable
    {
        return DateTimeImmutable::createFromFormat('!Y-m-d', (string) $valor, new DateTimeZone('UTC')) ?: null;
    }

    private static function momento(int|string $valor): ?DateTimeImmutable
    {
        return is_string($valor) ? new DateTimeImmutable($valor)->setTimezone(new DateTimeZone(Calendario::ZONA)) : null;
    }
}
