<?php

declare(strict_types=1);

use App\Ship\ContainerFactory;

require dirname(__DIR__) . '/vendor/autoload.php';

return (new ContainerFactory(dirname(__DIR__)))->create();
