<?php

namespace App\Console\Commands;

use Core\Auth\Interno\EquipoInterno;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Pos\Application\Sitio\EditarSitio;
use Pos\Infrastructure\Sitio\Documento;

class CargarSitio extends Command
{
    protected $signature = 'sitio:cargar';

    protected $description = 'Carga las páginas iniciales del sitio de venta, sin tocar las que ya existen';

    public function handle(): int
    {
        $creados = EquipoInterno::ejecutar(function (): int {
            $creados = 0;
            foreach (File::json(database_path('sitio/contenido-inicial.json')) as ['tipo' => $tipo, 'ruta' => $ruta, 'titulo' => $titulo, 'contenido' => $contenido]) {
                if (Documento::query()->where('tipo', $tipo)->where('ruta', $ruta)->doesntExist()) {
                    EditarSitio::cambiarEstado(EditarSitio::crear($tipo, $ruta, $titulo, $contenido)->id, 'publicar', null);
                    $creados++;
                }
            }

            return $creados;
        });
        $this->info($creados === 0 ? 'El sitio ya estaba cargado.' : "Se cargaron $creados páginas y artículos.");

        return self::SUCCESS;
    }
}
