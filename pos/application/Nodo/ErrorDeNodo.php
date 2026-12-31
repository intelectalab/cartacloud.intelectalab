<?php

namespace Pos\Application\Nodo;

use Core\Api\Problema;

enum ErrorDeNodo: string
{
    case CodigoVencido = 'codigo_vencido';
    case LocalConNodo = 'local_con_nodo';
    case NodoRevocado = 'nodo_revocado';
    case YaRetirado = 'nodo_ya_retirado';
    case Apagado = 'nodo_apagado';

    public function problema(): Problema
    {
        [$estado, $titulo, $detalle] = match ($this) {
            self::CodigoVencido => [410, 'El código ya no sirve', 'Venció, ya se usó o está mal escrito. Pide otro en Configuración, Programa del local.'],
            self::LocalConNodo => [409, 'El local ya tiene su programa', 'Si cambiaste de computadora, retira primero la anterior.'],
            self::NodoRevocado => [403, 'Este programa ya no atiende el local', 'Pide a tu administrador un código nuevo para volver a registrarlo.'],
            self::YaRetirado => [409, 'El programa ya estaba retirado', 'Actualiza la pantalla.'],
            self::Apagado => [409, 'El programa del local está apagado', 'Enciende la computadora del local y vuelve a probar.'],
        };

        return new Problema($this, $estado, $titulo, $detalle);
    }
}
