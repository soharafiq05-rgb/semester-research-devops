<?php

declare(strict_types=1);

namespace Tests;

use App\FeatureSchema;
use App\InvalidFeaturesException;
use PHPUnit\Framework\TestCase;

final class FeatureSchemaTest extends TestCase
{
    public function testSchemaHasTwentyEightFeatures(): void
    {
        $this->assertCount(28, FeatureSchema::names());
        $this->assertSame(28, count(array_unique(FeatureSchema::names())));
    }

    public function testCsvStringsAreCastToModelTypes(): void
    {
        $raw = array_map(static fn ($v): string => (string) $v, SampleData::booking());
        $out = FeatureSchema::normalise($raw);

        $this->assertSame(342, $out['lead_time']);
        $this->assertSame(0.0, $out['adr']);
        $this->assertSame('Resort Hotel', $out['hotel']);
    }

    public function testMissingAndUnknownFeaturesAreReported(): void
    {
        $data = SampleData::booking();
        unset($data['lead_time']);
        $data['surprise'] = 1;

        try {
            FeatureSchema::normalise($data);
            $this->fail('Expected InvalidFeaturesException');
        } catch (InvalidFeaturesException $e) {
            $this->assertSame(['lead_time'], $e->missing);
            $this->assertSame(['surprise'], $e->unknown);
        }
    }

    public function testNegativeOrNonNumericValuesAreInvalid(): void
    {
        $data = SampleData::booking();
        $data['lead_time'] = -5;
        $data['adr'] = 'abc';
        $data['meal'] = '';

        try {
            FeatureSchema::normalise($data);
            $this->fail('Expected InvalidFeaturesException');
        } catch (InvalidFeaturesException $e) {
            $this->assertEqualsCanonicalizing(['lead_time', 'adr', 'meal'], $e->invalid);
        }
    }
}
