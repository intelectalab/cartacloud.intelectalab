<?php

namespace Violaciones\IA;

use Illuminate\Support\Facades\Http;

final class LlamaPorSuCuenta
{
    public static function resumir(string $texto): mixed
    {
        return Http::post('https://api.openai.com/v1/responses', ['input' => $texto])->json();
    }
}
