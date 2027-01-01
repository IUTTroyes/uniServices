<?php

// Serveur d'audit : php -S localhost:8765 -t back/public <ce fichier>
// Le serveur intégré de PHP ignore la variable APP_ENV : on la force ici, sinon la base de développement est servie.
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
$_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = '0';
$racine = \dirname(__DIR__, 4).'/back';
if (!str_contains((string) file_get_contents($racine.'/.env.test.local'), '_a11y')) {
    http_response_code(503);
    exit('Refus : back/.env.test.local ne vise pas une base jetable (*_a11y).');
}
$_SERVER['SCRIPT_FILENAME'] = $racine.'/public/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $_SERVER['SCRIPT_FILENAME'];
