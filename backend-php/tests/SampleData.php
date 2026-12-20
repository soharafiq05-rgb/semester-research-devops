<?php

declare(strict_types=1);

namespace Tests;

final class SampleData
{
    /**
     * One real raw booking (the project's standard test booking from the Hotel Booking Demand dataset).
     *
     * @return array<string, int|float|string>
     */
    public static function booking(): array
    {
        return [
            'hotel' => 'Resort Hotel', 'lead_time' => 342, 'arrival_date_year' => 2015,
            'arrival_date_month' => 'July', 'arrival_date_week_number' => 27, 'arrival_date_day_of_month' => 1,
            'stays_in_weekend_nights' => 0, 'stays_in_week_nights' => 0, 'adults' => 2, 'children' => 0.0,
            'babies' => 0, 'meal' => 'BB', 'country' => 'PRT', 'market_segment' => 'Direct',
            'distribution_channel' => 'Direct', 'is_repeated_guest' => 0, 'previous_cancellations' => 0,
            'previous_bookings_not_canceled' => 0, 'reserved_room_type' => 'C', 'assigned_room_type' => 'C',
            'booking_changes' => 3, 'deposit_type' => 'No Deposit', 'agent' => 0.0, 'days_in_waiting_list' => 0,
            'customer_type' => 'Transient', 'adr' => 0.0, 'required_car_parking_spaces' => 0,
            'total_of_special_requests' => 0,
        ];
    }
}
