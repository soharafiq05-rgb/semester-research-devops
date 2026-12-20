<?php

declare(strict_types=1);

namespace Tests;

use App\ValueRule;
use PHPUnit\Framework\TestCase;

final class ValueRuleTest extends TestCase
{
    /** @return array<string, int|float|string> */
    private function booking(float $adr, int $weekend, int $week, string $hotel = 'City Hotel'): array
    {
        return array_replace(SampleData::booking(), [
            'hotel' => $hotel, 'adr' => $adr, 'stays_in_weekend_nights' => $weekend, 'stays_in_week_nights' => $week,
        ]);
    }

    public function testThresholdFollowsThePaperFormula(): void
    {
        // value = 100 * 3 = 300, at risk = 150, threshold = 25 / (25 + 150)
        $d = (new ValueRule(0.5, 25))->decide(0.2, $this->booking(100, 1, 2));

        $this->assertEqualsWithDelta(300, $d['booking_value'], 1e-9);
        $this->assertEqualsWithDelta(150, $d['revenue_at_risk'], 1e-9);
        $this->assertEqualsWithDelta(25 / 175, $d['threshold'], 1e-9);
        $this->assertTrue($d['act']);
    }

    public function testSameProbabilityDifferentValueGivesDifferentDecision(): void
    {
        $rule = new ValueRule(0.5, 25);
        $cheap = $rule->decide(0.12, $this->booking(50, 0, 1));
        $valuable = $rule->decide(0.12, $this->booking(200, 2, 5));

        $this->assertFalse($cheap['act']);
        $this->assertTrue($valuable['act']);
        // the constant rule cannot tell them apart
        $this->assertNotNull($cheap['constant_rule']);
        $this->assertSame($cheap['constant_rule'], $valuable['constant_rule']);
        $this->assertEqualsWithDelta(25 / (25 + 0.5 * 290.005), $cheap['constant_rule']['threshold'], 1e-9);
    }

    public function testZeroOrNegativeValueIsNeverFlagged(): void
    {
        $rule = new ValueRule();
        $this->assertFalse($rule->decide(1.0, $this->booking(0, 1, 1))['act']);
        $this->assertFalse($rule->decide(1.0, $this->booking(-6.38, 1, 1))['act']);
    }

    public function testUnknownHotelHasNoConstantRule(): void
    {
        $this->assertNull((new ValueRule())->decide(0.5, $this->booking(100, 1, 1, 'Other'))['constant_rule']);
    }

    public function testInvalidCostsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ValueRule(0.5, 0);
    }
}
