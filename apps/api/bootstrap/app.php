<?php

use Core\Api\EvitarRepetidos;
use Core\Api\ExigirJsonValido;
use Core\Api\TraductorDeErrores;
use Core\Api\VaciarRespuestas;
use Core\Auth\Tenancy\LimpiarTenancy;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Pos\Api\ExigirPermiso;
use Symfony\Component\HttpKernel\Exception\HttpException;

ini_set('zend.exception_ignore_args', '1');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/v1.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'v1',
    )
    ->withCommands([VaciarRespuestas::class])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(LimpiarTenancy::class);
        $middleware->api(prepend: [ExigirJsonValido::class]);
        $middleware->alias(['evitar-repetidos' => EvitarRepetidos::class]);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ExigirPermiso::class);
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->stopIgnoring([HttpException::class, HttpResponseException::class]);
        $exceptions->dontReportWhen(TraductorDeErrores::esEsperada(...));
        $exceptions->context(fn (Throwable $falla): array => ['referencia' => TraductorDeErrores::referencia($falla)]);
        $exceptions->report(fn (Throwable $falla): bool => TraductorDeErrores::registrarSinDatos($falla));
        $exceptions->render(fn (Throwable $falla, Request $peticion): ?JsonResponse => $peticion->is('v1', 'v1/*')
            ? TraductorDeErrores::traducir($falla)->toResponse($peticion)
            : null);
    })
    ->create();
