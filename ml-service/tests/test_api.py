"""API contract tests for the research model service (run with the real model bundle in models/)."""
import math

import pytest

import app as service

PAYLOAD = {
    "hotel": "Resort Hotel", "lead_time": 342, "arrival_date_year": 2015, "arrival_date_month": "July",
    "arrival_date_week_number": 27, "arrival_date_day_of_month": 1, "stays_in_weekend_nights": 0,
    "stays_in_week_nights": 0, "adults": 2, "children": 0.0, "babies": 0, "meal": "BB", "country": "PRT",
    "market_segment": "Direct", "distribution_channel": "Direct", "is_repeated_guest": 0,
    "previous_cancellations": 0, "previous_bookings_not_canceled": 0, "reserved_room_type": "C",
    "assigned_room_type": "C", "booking_changes": 3, "deposit_type": "No Deposit", "agent": 0.0,
    "days_in_waiting_list": 0, "customer_type": "Transient", "adr": 0.0, "required_car_parking_spaces": 0,
    "total_of_special_requests": 0,
}


@pytest.fixture()
def client():
    service.app.config["TESTING"] = True
    return service.app.test_client()


def test_health(client):
    res = client.get("/health")
    assert res.status_code == 200
    assert res.get_json()["status"] == "ok"
    assert res.get_json()["features"] == 28


def test_valid_prediction(client):
    res = client.post("/predict", json=PAYLOAD)
    assert res.status_code == 200
    body = res.get_json()
    assert body["prediction"] in (0, 1)
    assert len(body["probabilities"]) == 2
    assert math.isclose(sum(body["probabilities"]), 1.0, abs_tol=1e-5)


def test_missing_feature_is_rejected(client):
    payload = dict(PAYLOAD)
    del payload["lead_time"]
    res = client.post("/predict", json=payload)
    assert res.status_code == 400
    assert res.get_json()["missing"] == ["lead_time"]


def test_extra_feature_is_rejected(client):
    res = client.post("/predict", json={**PAYLOAD, "surprise": 1})
    assert res.status_code == 400
    assert res.get_json()["extra"] == ["surprise"]


def test_invalid_json_is_rejected(client):
    res = client.post("/predict", data="not json", content_type="application/json")
    assert res.status_code == 400
