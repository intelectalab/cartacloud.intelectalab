<?php

use Pos\Domain\IA\AnonimizacionImposible;
use Pos\Domain\IA\Anonimizador;
use Pos\Domain\IA\DatoPersonal;
use Pos\Domain\IA\TipoDeDato;

it('oculta cada tipo de dato y lo restituye igual', function (string $texto, string $oculto) {
    $anonimizador = new Anonimizador;

    expect($anonimizador->ocultar($texto))->toBe($oculto)
        ->and($anonimizador->restituir($oculto))->toBe($texto);
})->with([
    'celular' => ['Llama al 987654321.', 'Llama al [TEL_1].'],
    'celular con espacios' => ['Llama al 987 654 321', 'Llama al [TEL_1]'],
    'celular con guiones y país' => ['Es +51 987-654-321', 'Es [TEL_1]'],
    'celular con país sin signo' => ['Es 51987654321', 'Es [TEL_1]'],
    'celular con cortes raros' => ['Es 987 65 43 21 o 98765-4322', 'Es [TEL_1] o [TEL_2]'],
    'fijo con código' => ['Es (01) 445-6789', 'Es [TEL_1]'],
    'fijo anunciado' => ['Teléfono: 4456789', 'Teléfono: [TEL_1]'],
    'extranjero' => ['Es +1 305 555 0123', 'Es [TEL_1]'],
    'correo' => ['Escribe a ana.perez+1@correo.com.pe.', 'Escribe a [CORREO_1].'],
    'correo con espacios' => ['Es ana @ correo.pe', 'Es [CORREO_1]'],
    'correo disimulado' => ['Es ana (arroba) correo.pe', 'Es [CORREO_1]'],
    'DNI' => ['Con 45678912 pago', 'Con [DOC_1] pago'],
    'DNI con puntos' => ['DNI 45.678.912', 'DNI [DOC_1]'],
    'RUC' => ['Factura a 20512345678', 'Factura a [DOC_1]'],
    'carné de extranjería' => ['CE: 001234567', 'CE: [DOC_1]'],
    'pasaporte' => ['Pasaporte AB123456', 'Pasaporte [DOC_1]'],
    'tarjeta' => ['Pagó con 4111 1111 1111 1111', 'Pagó con [DOC_1]'],
    'avenida' => ['Envía a Av. José Larco 345, dpto 301, por favor', 'Envía a [DIR_1], por favor'],
    'jirón' => ['Vivo en jirón de la unión 1020', 'Vivo en [DIR_1]'],
    'manzana y lote' => ['Es Mz. B Lt. 12', 'Es [DIR_1]'],
    'calle sin número' => ['Es en Calle Los Pinos', 'Es en [DIR_1]'],
    'presentación' => ['Me llamo zoraida huamaní', 'Me llamo [CLIENTE_1]'],
    'a nombre de' => ['Reserva a nombre de yuri ccopa para cuatro', 'Reserva a nombre de [CLIENTE_1] para cuatro'],
    'etiqueta' => ['Cliente: brandon tapia, dos menús', 'Cliente: [CLIENTE_1], dos menús'],
    'señora en minúsculas' => ['la señora quispe llamó', 'la señora [CLIENTE_1] llamó'],
    'tratamiento' => ['La Sra. Quispe reclamó', 'La Sra. [CLIENTE_1] reclamó'],
    'nombre frecuente' => ['Hoy vino María de la Cruz Soto a cenar', 'Hoy vino [CLIENTE_1] a cenar'],
]);

it('no toca las cifras ni los platos', function (string $texto) {
    expect((new Anonimizador)->ocultar($texto))->toBe($texto);
})->with([
    'Ventas S/ 12,345.60 en 230 cuentas, 15% más que ayer.',
    'Lomo Saltado 42, Ají de Gallina 38, Jugo de Manzana 12',
    'Soy alérgico al maní y quiero 2 pollos a la brasa',
    'El 31/12/2026 a las 20:30 en la mesa 12',
]);

it('usa la misma referencia para el mismo dato', function () {
    $anonimizador = new Anonimizador;

    expect($anonimizador->ocultar('987654321, 912345678 y 987 654 321'))->toBe('[TEL_1], [TEL_2] y [TEL_1]')
        ->and($anonimizador->ocultar('Otra vez 912345678'))->toBe('Otra vez [TEL_2]');
});

it('oculta a las personas declaradas aunque cambien tildes, mayúsculas u orden', function () {
    $anonimizador = new Anonimizador(new DatoPersonal(TipoDeDato::Trabajador, 'Yéssica Ñahui Ccopa'));

    expect($anonimizador->ocultar('yessica nahui atendió; luego YÉSSICA salió con Ccopa'))
        ->toBe('[TRABAJADOR_1] atendió; luego [TRABAJADOR_2] salió con [TRABAJADOR_3]')
        ->and($anonimizador->restituir('[TRABAJADOR_1] y [TRABAJADOR_3]'))->toBe('yessica nahui y Ccopa');
});

it('una persona encontrada sola se oculta por palabra suelta solo si va con mayúscula', function () {
    $anonimizador = new Anonimizador(new DatoPersonal(TipoDeDato::Cliente, 'Salomé Palta', declarada: false));

    expect($anonimizador->ocultar('Palta pidió causa de palta; salome palta pagó'))
        ->toBe('[CLIENTE_2] pidió causa de palta; [CLIENTE_1] pagó');
});

it('oculta un dato declarado que ningún patrón reconoce', function () {
    $anonimizador = new Anonimizador(new DatoPersonal(TipoDeDato::Direccion, 'frente al parque Kennedy, puerta verde'));

    expect($anonimizador->ocultar('Llevar frente al parque Kennedy, puerta verde.'))->toBe('Llevar [DIR_1].');
});

it('no se deja engañar por caracteres invisibles', function () {
    expect((new Anonimizador)->ocultar("987\u{200B}654\u{200B}321 y ana\u{00AD}@correo.pe"))->toBe('[TEL_1] y [CORREO_1]')
        ->and((new Anonimizador)->ocultar("987\u{00A0}654\u{00A0}321"))->toBe('[TEL_1]');
});

it('un texto que imita una referencia no se confunde con un dato', function () {
    $anonimizador = new Anonimizador;
    $oculto = $anonimizador->ocultar('Escribió [TEL_1] y su número es 987654321');

    expect($oculto)->toBe('Escribió [TEXTO_1] y su número es [TEL_1]')
        ->and($anonimizador->restituir($oculto))->toBe('Escribió [TEL_1] y su número es 987654321');
});

it('restituye dentro de listas y deja lo que no es texto', function () {
    $anonimizador = new Anonimizador;
    $anonimizador->ocultar('987654321');

    expect($anonimizador->restituir(['a' => ['Al [TEL_1]', 5, null, true]]))->toBe(['a' => ['Al 987654321', 5, null, true]]);
});

it('rechaza una referencia que nunca se envió', function () {
    (new Anonimizador)->restituir('Llama al [TEL_9]');
})->throws(AnonimizacionImposible::class);

it('ante un texto ilegible se detiene en lugar de dejarlo pasar', function () {
    (new Anonimizador)->ocultar("987654321 \xFF");
})->throws(AnonimizacionImposible::class);

it('la correspondencia no se puede guardar ni mostrar', function () {
    $anonimizador = new Anonimizador;
    $anonimizador->ocultar('987654321');

    expect(print_r($anonimizador, true))->not->toContain('987654321')
        ->and(json_encode($anonimizador))->toBe('{}')
        ->and(fn () => serialize($anonimizador))->toThrow(AnonimizacionImposible::class);
});
