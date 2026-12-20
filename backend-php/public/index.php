<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\App;
use App\Config;
use App\Database;
use App\HttpMlClient;
use App\Request;
use App\Store;

$config = Config::fromEnv();
$store = new Store(Database::connect($config->dbPath));
$store->migrate();

$app = new App($config, $store, new HttpMlClient($config->mlUrl));
$app->handle(Request::fromGlobals())->send();
