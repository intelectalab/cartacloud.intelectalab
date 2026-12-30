<?php

namespace Violaciones\Pos\Domain;

final class UsaPdo
{
    public function ejecutar(): mixed
    {
        return new \PDO('sqlite::memory:');
    }
}
