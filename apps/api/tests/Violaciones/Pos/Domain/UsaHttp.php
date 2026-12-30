<?php

namespace Violaciones\Pos\Domain;

final class UsaHttp
{
    public function ejecutar(): mixed
    {
        return file_get_contents('https://example.com');
    }
}
