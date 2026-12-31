<?php

namespace Pos\Application\Cadena;

use Core\Audit\Bitacora;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Cadena\CartaRecibida;
use Pos\Infrastructure\Cadena\Contrato;
use Pos\Infrastructure\Cadena\PuertaDeLaRed;

final class AdoptarCarta
{
    /** @return array{numero: int, publicada_en: string, cambios: list<array{tipo: string, nombre: string, cambio: string, precio_cent: int|null}>}|null */
    public static function revisar(): ?array
    {
        $contrato = AdministrarRed::contrato();
        $carta = PuertaDeLaRed::cartaDe($contrato);

        return $carta === null ? null : [
            'numero' => $carta->numero,
            'publicada_en' => $carta->publicadaEn,
            'cambios' => ComparacionDeCarta::ver($contrato->matriz_empresa_id, $carta),
        ];
    }

    public static function adoptar(int $numero): int
    {
        return DB::transaction(function () use ($numero): int {
            $contrato = Contrato::query()->whereKey(AdministrarRed::contrato()->id)->lockForUpdate()->firstOrFail();
            $carta = PuertaDeLaRed::cartaDe($contrato) ?? throw ErrorDeCadena::SinCartaPublicada->problema();
            self::exigirLaRevisada($carta, $numero);
            $cambios = ComparacionDeCarta::aplicar($contrato->matriz_empresa_id, $carta);
            Contrato::query()->whereKey($contrato->id)->update(['carta_numero' => $carta->numero, 'carta_adoptada_en' => DB::raw('now()')]);
            Bitacora::registrar(AccionDeCadena::AdoptarCarta, 'carta_maestra', $contrato->id, ['numero' => $carta->numero, 'cambios' => count($cambios)]);

            return count($cambios);
        });
    }

    private static function exigirLaRevisada(CartaRecibida $carta, int $numero): void
    {
        if ($carta->numero !== $numero) {
            throw ErrorDeCadena::CartaCambio->problema();
        }
    }
}
