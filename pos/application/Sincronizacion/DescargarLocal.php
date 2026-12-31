<?php

namespace Pos\Application\Sincronizacion;

use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Dispositivos\Dispositivo;
use Pos\Infrastructure\Sincronizacion\DatosDelLocal;

final readonly class DescargarLocal
{
    private const string VERSION = 'v1';

    private const int LARGO_DE_HUELLA = 16;

    public function __construct(private DatosDelLocal $datos) {}

    /** @return array{marca: string, completa: bool, entidades: array<string, list<array<string, mixed>>>} */
    public function desde(Dispositivo $dispositivo, ?string $marca): array
    {
        $entidades = $this->datos->para($dispositivo);
        $huellas = array_map(fn (array $filas): string => substr(hash('sha256', json_encode($filas, JSON_THROW_ON_ERROR)), 0, self::LARGO_DE_HUELLA), $entidades);
        $anteriores = self::leer($marca, array_keys($entidades));
        Dispositivo::query()->whereKey($dispositivo->id)->update(['ultimo_contacto' => DB::raw('now()')]);

        return [
            'marca' => self::VERSION.'.'.implode('.', $huellas),
            'completa' => $anteriores === null,
            'entidades' => array_filter($entidades, fn (string $nombre): bool => ($anteriores[$nombre] ?? null) !== $huellas[$nombre], ARRAY_FILTER_USE_KEY),
        ];
    }

    /**
     * @param  list<string>  $nombres
     * @return array<string, string>|null
     */
    private static function leer(?string $marca, array $nombres): ?array
    {
        $partes = explode('.', $marca ?? '');

        return array_shift($partes) === self::VERSION && count($partes) === count($nombres) ? array_combine($nombres, $partes) : null;
    }
}
