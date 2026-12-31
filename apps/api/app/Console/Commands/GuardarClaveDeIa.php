<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Pos\Application\IA\GuardarClave;
use Pos\Infrastructure\IA\Clave;
use Pos\Infrastructure\IA\ClaveMalEscrita;
use Pos\Infrastructure\IA\MotivoDeFallo;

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

        $this->error(match ($motivo) {
            MotivoDeFallo::ClaveRechazada => 'OpenAI no aceptó la clave. Revisa que esté completa, que siga activa y que tenga permiso de escritura en Responses.',
            MotivoDeFallo::SinSaldo => 'La cuenta de OpenAI no tiene saldo o llegó a su límite de gasto. Agrega saldo y vuelve a intentarlo.',
            MotivoDeFallo::ModeloNoDisponible => 'La cuenta de OpenAI no tiene acceso al modelo configurado. Habilítalo en el proyecto de OpenAI y vuelve a intentarlo.',
            MotivoDeFallo::PeticionRechazada => 'OpenAI rechazó la prueba. Revisa el modelo configurado con el equipo de desarrollo.',
            default => 'No se pudo comprobar la clave porque OpenAI no respondió. Revisa la conexión a internet y vuelve a intentarlo.',
        });
        $this->line('No se guardó nada. Si ya había una clave, sigue siendo la misma.');

        return self::FAILURE;
    }
}
