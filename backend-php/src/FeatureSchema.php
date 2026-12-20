<?php

declare(strict_types=1);

namespace App;

/**
 * The 28 raw booking features the research model was trained on (Hotel Booking Demand
 * dataset, Antonio et al. 2019, after removing post-outcome and identifier columns).
 * Order matters only for documentation; the ML service re-orders by name.
 */
final class FeatureSchema
{
    public const CATEGORICAL = [
        'hotel', 'arrival_date_month', 'meal', 'country', 'market_segment',
        'distribution_channel', 'reserved_room_type', 'assigned_room_type',
        'deposit_type', 'customer_type',
    ];

    public const INTEGER = [
        'lead_time', 'arrival_date_year', 'arrival_date_week_number', 'arrival_date_day_of_month',
        'stays_in_weekend_nights', 'stays_in_week_nights', 'adults', 'babies', 'is_repeated_guest',
        'previous_cancellations', 'previous_bookings_not_canceled', 'booking_changes',
        'days_in_waiting_list', 'required_car_parking_spaces', 'total_of_special_requests',
    ];

    public const FLOAT = ['children', 'agent', 'adr'];

    /** @return list<string> */
    public static function names(): array
    {
        return array_merge(self::CATEGORICAL, self::INTEGER, self::FLOAT);
    }

    /**
     * Validate and type-cast raw input (JSON values or CSV strings) into model-ready features.
     *
     * @param array<string, mixed> $raw
     * @return array<string, int|float|string>
     * @throws InvalidFeaturesException
     */
    public static function normalise(array $raw): array
    {
        $missing = [];
        $invalid = [];
        $out = [];

        foreach (self::CATEGORICAL as $name) {
            if (!array_key_exists($name, $raw)) {
                $missing[] = $name;
                continue;
            }
            $value = $raw[$name];
            if (!is_string($value) && !is_int($value)) {
                $invalid[] = $name;
                continue;
            }
            $text = trim((string) $value);
            if ($text === '') {
                $invalid[] = $name;
                continue;
            }
            $out[$name] = $text;
        }

        foreach (self::INTEGER as $name) {
            if (!array_key_exists($name, $raw)) {
                $missing[] = $name;
                continue;
            }
            $int = is_bool($raw[$name]) ? false : filter_var($raw[$name], FILTER_VALIDATE_INT);
            if ($int === false || $int < 0) {
                $invalid[] = $name;
                continue;
            }
            $out[$name] = $int;
        }

        foreach (self::FLOAT as $name) {
            if (!array_key_exists($name, $raw)) {
                $missing[] = $name;
                continue;
            }
            $float = is_bool($raw[$name]) ? false : filter_var($raw[$name], FILTER_VALIDATE_FLOAT);
            if ($float === false) {
                $invalid[] = $name;
                continue;
            }
            $out[$name] = $float;
        }

        $unknown = array_values(array_diff(array_keys($raw), self::names()));

        if ($missing !== [] || $invalid !== [] || $unknown !== []) {
            throw new InvalidFeaturesException($missing, $invalid, $unknown);
        }

        return $out;
    }
}
