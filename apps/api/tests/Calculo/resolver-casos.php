<?php

use Tests\Calculo\AdaptadorDeCasos;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$casos = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);

echo json_encode(array_map(AdaptadorDeCasos::resolver(...), $casos), JSON_THROW_ON_ERROR);
