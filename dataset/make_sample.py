"""Create dataset/sample_bookings.csv (the catalogue shown in the web app) from the full CSV.

Usage:  python dataset/make_sample.py [path/to/hotel_bookings.csv] [rows]
Keeps the 28 raw model features (+ the true label is_canceled) and applies the same
missing-value rules as training: children=0, agent=0, country="Unknown".
"""
import sys
from pathlib import Path

import pandas as pd

HERE = Path(__file__).resolve().parent
source = Path(sys.argv[1]) if len(sys.argv) > 1 else HERE / "hotel_bookings.csv"
rows = int(sys.argv[2]) if len(sys.argv) > 2 else 300

DROP = ["reservation_status", "reservation_status_date", "company"]  # post-outcome / mostly-missing
df = pd.read_csv(source).drop(columns=DROP)
df["children"] = df["children"].fillna(0)
df["agent"] = df["agent"].fillna(0)
df["country"] = df["country"].fillna("Unknown")

sample = df.sample(n=rows, random_state=42).sort_index()
out = HERE / "sample_bookings.csv"
sample.to_csv(out, index=False)
print(f"Wrote {len(sample)} rows x {sample.shape[1]} columns to {out}")
