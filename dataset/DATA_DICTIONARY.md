# Data dictionary

Source: Antonio, Almeida & Nunes (2019), *Hotel booking demand datasets*, Data in Brief 22, 41-49
(City Hotel and Resort Hotel, Portugal, 2015-2017, 119,390 bookings). Check the dataset licence and
cite it before redistributing the full file.

`hotel_bookings.csv` is the full file (17 MB). `sample_bookings.csv` holds 300 randomly sampled bookings (seed 42) for the web catalogue. The
paper's experiments use the full file.

| Column | Type | Meaning |
|---|---|---|
| hotel | categorical | City Hotel or Resort Hotel |
| lead_time | int | Days between booking and arrival |
| arrival_date_year / _month / _week_number / _day_of_month | int / cat | Arrival date parts |
| stays_in_weekend_nights / stays_in_week_nights | int | Nights booked |
| adults / children / babies | int / float | Guests (children blank in source = 0) |
| meal | categorical | BB, HB, FB, SC, Undefined |
| country | categorical | ISO-3 code (blank = Unknown) |
| market_segment / distribution_channel | categorical | How the booking was sold |
| is_repeated_guest | 0/1 | Returning guest |
| previous_cancellations / previous_bookings_not_canceled | int | Guest history |
| reserved_room_type / assigned_room_type | categorical | Room codes |
| booking_changes | int | Amendments after booking |
| deposit_type | categorical | No Deposit, Non Refund, Refundable |
| agent | float | Agent ID (blank = 0, no agent) |
| days_in_waiting_list | int | Days before confirmation |
| customer_type | categorical | Transient, Contract, Group, Transient-Party |
| adr | float | Average daily rate (EUR) |
| required_car_parking_spaces / total_of_special_requests | int | Requests |
| **is_canceled** | 0/1 | Target: booking was cancelled |

## Preprocessing (dataset/make_sample.py and the training notebook)
1. Drop leakage columns `reservation_status` and `reservation_status_date` (known only after the outcome).
2. Drop `company` (about 94% missing).
3. Fill `children` = 0, `agent` = 0, `country` = "Unknown".
4. Paper experiments: out-of-time split per hotel, first 75% of arrivals train, last 25% test.
5. Deployed demonstration model: random train/test split on the 28 fields listed above.
