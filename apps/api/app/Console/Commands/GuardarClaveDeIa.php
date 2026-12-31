<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Pos\Application\IA\GuardarClave;
use Pos\Infrastructure\IA\Clave;
use Pos\Infrastructure\IA\ClaveMalEscrita;

class GuardarClaveDeIa extends Command
{
    protected $signature = 'ia:guardar-clave';

    protected $description = 'Pide la clave de OpenAI sin mostrarla, la prueba y la guarda cifrada';

    public function handle(GuardarClave $claves): int
    {
        try {
            $clave = new Clave(trim((string) $this->secret('Clave de OpenAI (no se verá mientras la escribes)', false)));
        } catch (ClaveMalEscrita) {
            $this->error('La clave no parece completa. Cópiala entera desde OpenAI y vuelve a intentarlo. No se guardó nada.');

            return self::FAILURE;
        }

        $this->line('Probando la clave con OpenAI...');
        $motivo = $claves->guardar($clave);
        if ($motivo === null) {
            $this->info('La clave funciona y quedó guardada. La inteligencia artificial ya está activada.');

            return self::SUCCESS;
        }

        $this->error($motivo->alProbarLaClave());
        $this->line('No se guardó nada. Si ya había una clave, sigue siendo la misma.');

        return self::FAILURE;
    }
}
