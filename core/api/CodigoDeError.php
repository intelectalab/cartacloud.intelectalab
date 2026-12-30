<?php

namespace Core\Api;

enum CodigoDeError: string
{
    case PeticionMalFormada = 'peticion_mal_formada';
    case FaltaClaveDeOperacion = 'falta_clave_de_operacion';
    case NoAutorizado = 'no_autorizado';
    case SinCapacidad = 'sin_capacidad';
    case NoEncontrado = 'no_encontrado';
    case MetodoNoPermitido = 'metodo_no_permitido';
    case YaExiste = 'ya_existe';
    case OperacionEnCurso = 'operacion_en_curso';
    case ClaveVencida = 'clave_vencida';
    case ContenidoMuyGrande = 'contenido_muy_grande';
    case DatosInvalidos = 'datos_invalidos';
    case RelacionInvalida = 'relacion_invalida';
    case CursorInvalido = 'cursor_invalido';
    case ClaveReutilizada = 'clave_reutilizada';
    case DemasiadosIntentos = 'demasiados_intentos';
    case ErrorInterno = 'error_interno';
    case ServicioNoDisponible = 'servicio_no_disponible';

    public function estado(): int
    {
        return match ($this) {
            self::PeticionMalFormada, self::FaltaClaveDeOperacion => 400,
            self::NoAutorizado => 401,
            self::SinCapacidad => 403,
            self::NoEncontrado => 404,
            self::MetodoNoPermitido => 405,
            self::YaExiste, self::OperacionEnCurso, self::ClaveVencida => 409,
            self::ContenidoMuyGrande => 413,
            self::DatosInvalidos, self::RelacionInvalida, self::CursorInvalido, self::ClaveReutilizada => 422,
            self::DemasiadosIntentos => 429,
            self::ErrorInterno => 500,
            self::ServicioNoDisponible => 503,
        };
    }

    public function titulo(): string
    {
        return match ($this) {
            self::PeticionMalFormada => 'Petición mal formada',
            self::FaltaClaveDeOperacion => 'Falta la clave de operación',
            self::NoAutorizado => 'Sesión no válida',
            self::SinCapacidad => 'Sin permiso',
            self::NoEncontrado => 'No encontrado',
            self::MetodoNoPermitido => 'Acción no permitida',
            self::YaExiste => 'Ya existe',
            self::OperacionEnCurso => 'Operación en curso',
            self::ClaveVencida => 'Operación ya realizada',
            self::ContenidoMuyGrande => 'Contenido muy grande',
            self::DatosInvalidos => 'Datos inválidos',
            self::RelacionInvalida => 'Dato relacionado no encontrado',
            self::CursorInvalido => 'Página no válida',
            self::ClaveReutilizada => 'Clave de operación ya usada',
            self::DemasiadosIntentos => 'Demasiados intentos',
            self::ErrorInterno => 'No se completó la operación',
            self::ServicioNoDisponible => 'Servicio no disponible',
        };
    }

    public function detalle(): string
    {
        return match ($this) {
            self::PeticionMalFormada => 'No pudimos leer los datos enviados. Vuelve a intentarlo; si continúa, comunícate con soporte.',
            self::FaltaClaveDeOperacion => 'La operación llegó sin una clave válida que evite repetirla. Actualiza la aplicación y vuelve a intentarlo.',
            self::NoAutorizado => 'Tu sesión no es válida o venció. Inicia sesión otra vez.',
            self::SinCapacidad => 'No tienes permiso para hacer esto. Pídele acceso al administrador.',
            self::NoEncontrado => 'No encontramos lo que buscas. Revisa que siga existiendo y vuelve a intentarlo.',
            self::MetodoNoPermitido => 'Esta acción no está disponible aquí. Actualiza la aplicación y vuelve a intentarlo.',
            self::YaExiste => 'Ya hay un registro con esos datos. Búscalo o usa datos diferentes.',
            self::OperacionEnCurso => 'Esta operación todavía se está procesando. Espera unos segundos y vuelve a intentarlo.',
            self::ClaveVencida => 'Esta operación ya se hizo hace varios días. Busca el registro antes de crear otro.',
            self::ContenidoMuyGrande => 'Lo que enviaste supera el tamaño permitido. Redúcelo y vuelve a intentarlo.',
            self::DatosInvalidos => 'Revisa los campos marcados y vuelve a intentarlo.',
            self::RelacionInvalida => 'Uno de los datos elegidos ya no está disponible. Actualiza la pantalla y elígelo otra vez.',
            self::CursorInvalido => 'No pudimos continuar la lista. Vuelve a abrirla desde el inicio.',
            self::ClaveReutilizada => 'Esta operación ya se envió con otros datos. Actualiza la pantalla y vuelve a registrarla.',
            self::DemasiadosIntentos => 'Hiciste demasiados intentos seguidos. Espera un momento y vuelve a intentarlo.',
            self::ErrorInterno => 'No pudimos completar la operación. Inténtalo de nuevo; si continúa, comunícate con soporte.',
            self::ServicioNoDisponible => 'El servicio no está disponible por ahora. Espera unos minutos y vuelve a intentarlo.',
        };
    }
}
