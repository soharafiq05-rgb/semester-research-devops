<?php

declare(strict_types=1);

namespace App;

/**
 * The paper's booking-level, value-aware decision rule (Extension 2).
 *
 * A missed cancellation costs r * ADR * nights; an unnecessary intervention costs K.
 * Act on a booking when its cancellation probability exceeds its own threshold
 * K / (K + r * ADR * nights). The constant rule uses the hotel's average booking value instead.
 */
final class ValueRule
{
    /** Mean ADR * nights in the training period (paper/analysis booking_value_stats.csv). */
    public const TRAIN_MEAN_VALUE = ['City Hotel' => 290.005, 'Resort Hotel' => 372.553];

    /**
     * @param float $lostShare r: share of the booking's revenue lost when a cancellation is missed
     * @param float $interventionCost K: cost in euro of one unnecessary intervention
     */
    public function __construct(
        public readonly float $lostShare = 0.5,
        public readonly float $interventionCost = 25.0,
    ) {
        if ($lostShare < 0 || $lostShare > 1 || $interventionCost <= 0) {
            throw new \InvalidArgumentException('VALUE_RULE_R must be in [0, 1] and VALUE_RULE_K above 0');
        }
    }

    /**
     * @param array<string, int|float|string> $features
     * @return array{act: bool, threshold: float, booking_value: float, revenue_at_risk: float,
     *               constant_rule: array{act: bool, threshold: float}|null, r: float, k: float}
     */
    public function decide(float $pCancel, array $features): array
    {
        $nights = (int) $features['stays_in_weekend_nights'] + (int) $features['stays_in_week_nights'];
        $value = max(0.0, (float) $features['adr']) * $nights;
        $threshold = $this->threshold($value);
        $average = self::TRAIN_MEAN_VALUE[(string) $features['hotel']] ?? null;
        $constant = $average === null ? null : $this->threshold($average);

        return [
            'act' => $pCancel > $threshold,
            'threshold' => $threshold,
            'booking_value' => $value,
            'revenue_at_risk' => $this->lostShare * $value,
            'constant_rule' => $constant === null ? null : ['act' => $pCancel > $constant, 'threshold' => $constant],
            'r' => $this->lostShare,
            'k' => $this->interventionCost,
        ];
    }

    private function threshold(float $bookingValue): float
    {
        return $this->interventionCost / ($this->interventionCost + $this->lostShare * $bookingValue);
    }
}
