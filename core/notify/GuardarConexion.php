<?php

namespace Core\Notify;

use Illuminate\Support\Str;

final readonly class GuardarConexion
{
    public function __construct(private Transporte $transporte) {}

    public function guardar(DatosDeConexion $datos, string $correoDePrueba): ?MotivoDeFallo
    {
        $entrega = $this->transporte->enviar($datos, new Mensaje(
            $correoDePrueba,
            'El correo quedó conectado',
            ['Este es un correo de prueba. Si lo estás leyendo, los avisos ya pueden salir.'],
        ), Str::uuid()->toString());
        if ($entrega->motivo === null) {
            Conexion::reemplazar($datos);
        }

        return $entrega->motivo;
    }
}
