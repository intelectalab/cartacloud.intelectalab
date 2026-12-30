<?php

use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

conDosEmpresas();
beforeEach(fn () => $this->salirDeLaTransaccionDePrueba());
afterEach(fn () => borrarLoConfirmado($this->a));

function enviarALaVez(int $esperaMs, string $soltar): array
{
    $clave = (string) Str::uuid();
    $crear = fn () => new Process(
        [PHP_BINARY, __DIR__.'/peticion-simultanea.php', (string) test()->a->id, $clave, (string) $esperaMs, $soltar],
        timeout: 20,
    );

    $primera = $crear();
    $primera->start();
    $entro = $primera->waitUntil(fn (string $tipo, string $salida) => str_contains($salida, 'dentro'));
    expect($entro)->toBeTrue($primera->getOutput().$primera->getErrorOutput());
    $segunda = $crear();
    $segunda->run();
    $primera->wait();

    return array_map(
        fn (Process $proceso) => json_decode(Str::afterLast(trim($proceso->getOutput()), "\n"), true),
        [$primera, $segunda],
    );
}

it('dos peticiones simultáneas dejan un solo registro y la misma respuesta', function () {
    [$primera, $segunda] = enviarALaVez(5000, 'al-esperar');

    expect($primera['estado'])->toBe(201)
        ->and($segunda)->toBe($primera)
        ->and(guardados($this->a))->toBe([1, 1]);
});

it('si la primera tarda demasiado, la segunda responde operacion_en_curso', function () {
    [$primera, $segunda] = enviarALaVez(200, 'al-rendirse');

    expect($primera['estado'])->toBe(201)
        ->and($segunda['estado'])->toBe(409)
        ->and(json_decode($segunda['contenido'], true)['codigo'])->toBe('operacion_en_curso')
        ->and(guardados($this->a))->toBe([1, 1]);
});
