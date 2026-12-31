<?php

namespace Core\Notify;

final readonly class Transporte
{
    public function __construct(private PorApi $api, private PorSmtp $smtp) {}

    public function enviar(DatosDeConexion $conexion, Mensaje $mensaje, string $id): Entrega
    {
        return match ($conexion->modo) {
            ModoDeConexion::Api => $this->api->enviar($conexion, $mensaje, $id),
            ModoDeConexion::Smtp => $this->smtp->enviar($conexion, $mensaje, $id),
        };
    }
}
