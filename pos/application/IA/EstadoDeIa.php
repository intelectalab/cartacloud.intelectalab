<?php

namespace Pos\Application\IA;

enum EstadoDeIa
{
    case Respondida;
    case TopeAlcanzado;
    case SinClave;
    case Fallo;
}
