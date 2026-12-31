<?php

use App\Providers\AppServiceProvider;
use App\Providers\CartaServiceProvider;
use App\Providers\IaServiceProvider;
use App\Providers\PermisosServiceProvider;
use App\Providers\SunatServiceProvider;
use App\Providers\TenancyServiceProvider;

return [
    AppServiceProvider::class,
    CartaServiceProvider::class,
    IaServiceProvider::class,
    PermisosServiceProvider::class,
    SunatServiceProvider::class,
    TenancyServiceProvider::class,
];
