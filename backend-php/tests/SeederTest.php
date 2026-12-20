<?php

declare(strict_types=1);

namespace Tests;

use App\Database;
use App\Seeder;
use App\Store;
use PHPUnit\Framework\TestCase;

final class SeederTest extends TestCase
{
    public function testSeedsValidRowsAndSkipsBadOnes(): void
    {
        $store = new Store(Database::connect(':memory:'));
        $store->migrate();

        $good = SampleData::booking() + ['is_canceled' => 1];
        $bad = $good;
        $bad['lead_time'] = 'not-a-number';

        $path = tempnam(sys_get_temp_dir(), 'seed');
        $this->assertIsString($path);
        $fh = fopen($path, 'wb');
        $this->assertIsResource($fh);
        fputcsv($fh, array_keys($good), ',', '"', '\\');
        fputcsv($fh, array_values($good), ',', '"', '\\');
        fputcsv($fh, array_values($bad), ',', '"', '\\');
        fclose($fh);

        $inserted = (new Seeder($store))->seedFromCsv($path);
        unlink($path);

        $this->assertSame(1, $inserted);
        $this->assertSame(1, $store->recordCount());
        $record = $store->findRecord(1);
        $this->assertNotNull($record);
        $this->assertSame(1, $record['is_canceled']);
        $this->assertSame('Resort Hotel', $record['hotel']);
    }

    public function testMissingFileSeedsNothing(): void
    {
        $store = new Store(Database::connect(':memory:'));
        $store->migrate();

        $this->assertSame(0, (new Seeder($store))->seedFromCsv('/no/such/file.csv'));
    }
}
