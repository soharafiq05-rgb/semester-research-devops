<?php

declare(strict_types=1);

namespace App;

/** Loads the research dataset sample (CSV) into the record catalogue. */
final class Seeder
{
    public function __construct(private readonly Store $store, private readonly int $limit = 5000)
    {
    }

    /** @return int number of records inserted */
    public function seedFromCsv(string $path): int
    {
        $handle = is_readable($path) ? fopen($path, 'rb') : false;
        if ($handle === false) {
            return 0;
        }
        $header = fgetcsv($handle, null, ',', '"', '\\');
        if (!is_array($header)) {
            fclose($handle);

            return 0;
        }
        $header = array_map(static fn ($h): string => trim((string) $h), $header);

        $inserted = 0;
        while ($inserted < $this->limit && ($line = fgetcsv($handle, null, ',', '"', '\\')) !== false) {
            if (count($line) !== count($header)) {
                continue;
            }
            /** @var array<string, mixed> $row */
            $row = array_combine($header, $line);
            $label = $row['is_canceled'] ?? '';
            $isCanceled = ($label === '0' || $label === '1') ? (int) $label : null;
            $raw = array_intersect_key($row, array_flip(FeatureSchema::names()));
            try {
                $features = FeatureSchema::normalise($raw);
            } catch (InvalidFeaturesException) {
                continue;
            }
            $this->store->insertRecord($features, $isCanceled);
            $inserted++;
        }
        fclose($handle);

        return $inserted;
    }
}
