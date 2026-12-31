<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pos\Application\IA\CambiarModelo;
use Pos\Infrastructure\IA\ModeloDeIa;

class CambiarModeloDeIa extends Command
{
    private const array RAZONAMIENTOS = ['none', 'low', 'medium', 'high', 'xhigh', 'max'];

    protected $signature = 'ia:cambiar-modelo {modelo : Nombre exacto en OpenAI}
        {--entrada= : Dólares por millón de tokens de entrada}
        {--salida= : Dólares por millón de tokens de salida}
        {--soles-por-dolar= : Tipo de cambio}
        {--razonamiento=none : none, low, medium, high, xhigh o max}
        {--fuente= : Enlace donde se verificaron los precios}';

    protected $description = 'Cambia el modelo de IA, sus precios y el tipo de cambio';

    public function handle(CambiarModelo $modelos): int
    {
        $modelo = (string) $this->argument('modelo');
        $razonamiento = (string) $this->option('razonamiento');
        $fuente = (string) $this->option('fuente');
        $entrada = Decimal::aEntero((string) $this->option('entrada'), 6);
        $salida = Decimal::aEntero((string) $this->option('salida'), 6);
        $cambio = Decimal::aEntero((string) $this->option('soles-por-dolar'), 4);
        if (preg_match('/^[\w.:-]{2,100}$/', $modelo) !== 1 || ! in_array($razonamiento, self::RAZONAMIENTOS, true) || ! str_starts_with($fuente, 'https://')
            || ! self::entre($entrada, 1, 1_000_000_000) || ! self::entre($salida, 1, 1_000_000_000) || ! self::entre($cambio, 10_000, 100_000)) {
            $this->error('Revisa los datos: precios en dólares con punto decimal, tipo de cambio entre 1 y 10, y el enlace de los precios.');

            return self::FAILURE;
        }

        $motivo = $modelos->cambiar(new ModeloDeIa([
            'modelo' => $modelo, 'razonamiento' => $razonamiento, 'precio_entrada' => $entrada, 'precio_salida' => $salida,
            'soles_por_dolar' => $cambio, 'verificado_en' => DB::raw("(now() at time zone 'America/Lima')::date"), 'fuente' => $fuente,
        ]));
        if ($motivo !== null) {
            $this->error('El modelo no respondió a la prueba con la clave guardada, así que no se cambió nada. Revisa su nombre y que tu cuenta tenga acceso.');

            return self::FAILURE;
        }
        $this->info("Desde ahora se usa $modelo.");

        return self::SUCCESS;
    }

    private static function entre(?int $valor, int $minimo, int $maximo): bool
    {
        return $valor !== null && $valor >= $minimo && $valor <= $maximo;
    }
}
