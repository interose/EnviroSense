<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

// recreate the test database (envirosense_test) with schema and fixtures before every run
$env = 'test';

passthru(
    sprintf(
        'php bin/console doctrine:database:drop --if-exists  --force --env=%s -q',
        $env
    )
);

passthru(
    sprintf(
        'php bin/console doctrine:database:create --env=%s -q',
        $env
    )
);

passthru(
    sprintf(
        'php bin/console doctrine:schema:create --env=%s -q',
        $env
    )
);

passthru(
    sprintf(
        'php bin/console doctrine:fixtures:load --env=%s -q',
        $env
    )
);
