<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

enum MotivoDePersonal: string
{
    case MontoInvalido = 'monto_invalido';
    case HoraInvalida = 'hora_invalida';
    case HorasInvalidas = 'horas_invalidas';
    case TurnoSinDuracion = 'turno_sin_duracion';
    case FactorInvalido = 'factor_invalido';
    case SinParticipantes = 'sin_participantes';
    case SinBaseDeReparto = 'sin_base_de_reparto';
    case PersonaRepetida = 'persona_repetida';
    case TrabajadorExcluido = 'trabajador_excluido';
    case PersonaAjenaAlLocal = 'persona_ajena_al_local';
}
