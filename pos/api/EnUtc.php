<?php

namespace Pos\Api;

use Illuminate\Support\Carbon;

final class EnUtc
{
    public static function de(mixed $momento): ?string
    {
        return is_string($momento) ? Carbon::parse($momento)->toIso8601ZuluString() : null;
    }
}
