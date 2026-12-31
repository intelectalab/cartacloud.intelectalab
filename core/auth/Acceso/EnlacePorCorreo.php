<?php

namespace Core\Auth\Acceso;

use Core\Notify\Correo;
use Core\Notify\Mensaje;

final class EnlacePorCorreo
{
    public static function encolar(string $clave, string $correo, #[\SensitiveParameter] string $direccion): void
    {
        $horas = config()->integer('acceso.horas_de_enlace');
        Correo::encolar($clave, 'acceso', new Mensaje($correo, 'Crea tu contraseña', [
            'Te dieron acceso. Toca el botón para crear tu contraseña y entrar.',
            "El enlace sirve una sola vez y vence en $horas horas. Si no esperabas este correo, no hagas nada.",
        ], 'Crear mi contraseña', $direccion));
    }
}
