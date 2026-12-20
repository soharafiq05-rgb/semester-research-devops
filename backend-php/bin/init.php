<?php

declare(strict_types=1);

// Run once at container start: create the SQLite schema and load the dataset sample.
require __DIR__ . '/../vendor/autoload.php';

use App\Config;
use App\Database;
use App\Seeder;
use App\Store;

$config = Config::fromEnv();
$store = new Store(Database::connect($config->dbPath));
$store->migrate();

if ($config->seedCsv !== null && $store->recordCount() === 0) {
    $n = (new Seeder($store))->seedFromCsv($config->seedCsv);
    fwrite(STDOUT, sprintf("Seeded %d records from %s\n", $n, $config->seedCsv));
} else {
    fwrite(STDOUT, sprintf("Database ready (%d records)\n", $store->recordCount()));
}
