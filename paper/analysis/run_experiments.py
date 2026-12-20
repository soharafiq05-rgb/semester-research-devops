"""
Reproduces every number in the paper draft.

Run from the project root inside the project's own Docker backend image
(it already has pandas, scikit-learn and XGBoost):

    docker run --rm -v "${PWD}:/work" -w /work/paper/analysis hotel-ml-service:v1.0.0 python run_experiments.py

Step 1 = base-paper reproduction (Fariha & Rahaman, 2026), same code as
         the semester project notebook 02_base_paper_reproduction.ipynb.
Step 2 = novelty part 1: static and rolling-monthly isotonic recalibration.
Step 3 = novelty part 2: booking-level (value-aware) decision rule vs a
         constant-ratio threshold rule.
All outputs are written to ./results/ as CSV files.
"""
import os, json
import numpy as np, pandas as pd
from sklearn.compose import ColumnTransformer
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import OneHotEncoder, StandardScaler
from sklearn.impute import SimpleImputer
from sklearn.linear_model import LogisticRegression
from sklearn.ensemble import RandomForestClassifier
from sklearn.isotonic import IsotonicRegression
from sklearn.metrics import (roc_auc_score, average_precision_score, brier_score_loss,
                             accuracy_score, precision_score, recall_score, f1_score)
import sklearn, xgboost
from xgboost import XGBClassifier

OUT = "results"
os.makedirs(OUT, exist_ok=True)
raw = pd.read_csv("../../dataset/hotel_bookings.csv")

months = {m: i for i, m in enumerate(["January","February","March","April","May","June","July",
          "August","September","October","November","December"], 1)}
raw["arrival_date"] = pd.to_datetime(dict(year=raw.arrival_date_year,
                                          month=raw.arrival_date_month.map(months),
                                          day=raw.arrival_date_day_of_month))

CAT = ["meal","market_segment","distribution_channel","reserved_room_type","deposit_type","customer_type"]
NUM = ["lead_time","stays_in_weekend_nights","stays_in_week_nights","adults","children","babies",
       "is_repeated_guest","previous_cancellations","previous_bookings_not_canceled","booking_changes",
       "days_in_waiting_list","adr","required_car_parking_spaces","total_of_special_requests"]
ACCRUAL = ["required_car_parking_spaces","total_of_special_requests","booking_changes"]

def make_models():
    def prep(num):
        return ColumnTransformer([
            ("num", make_pipeline(SimpleImputer(strategy="median"), StandardScaler()), num),
            ("cat", make_pipeline(SimpleImputer(strategy="most_frequent"),
                                  OneHotEncoder(handle_unknown="ignore")), CAT)])
    return {
        "Logistic": lambda num: make_pipeline(prep(num), LogisticRegression(class_weight="balanced", max_iter=2000)),
        "RandomForest": lambda num: make_pipeline(prep(num), RandomForestClassifier(n_estimators=400, random_state=42, n_jobs=-1)),
        "XGBoost": lambda num: make_pipeline(prep(num), XGBClassifier(n_estimators=500, max_depth=6, learning_rate=0.05,
                                  subsample=0.9, colsample_bytree=0.9, random_state=42, eval_metric="logloss")),
    }

def split_by_time(d):
    d = d.sort_values("arrival_date", kind="mergesort").reset_index(drop=True)
    cut = int(0.75 * len(d))
    return d.iloc[:cut], d.iloc[cut:]

meta = {"sklearn": sklearn.__version__, "xgboost": xgboost.__version__, "pandas": pd.__version__}

# ---------------- Step 1: base-paper reproduction ----------------
rows, splits, sizes = [], {}, []
for hotel in ["City Hotel", "Resort Hotel"]:
    tr, te = split_by_time(raw[raw.hotel == hotel])
    splits[hotel] = (tr, te)
    sizes.append(dict(Hotel=hotel, n_train=len(tr), cancel_rate_train=round(tr.is_canceled.mean(), 4),
                      n_test=len(te), cancel_rate_test=round(te.is_canceled.mean(), 4),
                      train_start=str(tr.arrival_date.min().date()), train_end=str(tr.arrival_date.max().date()),
                      test_start=str(te.arrival_date.min().date()), test_end=str(te.arrival_date.max().date())))
    for spec, num in [("as recorded", NUM), ("audited", [c for c in NUM if c not in ACCRUAL])]:
        for name, build in make_models().items():
            m = build(num)
            m.fit(tr[num + CAT], tr.is_canceled)
            pr = m.predict_proba(te[num + CAT])[:, 1]
            p = (pr >= 0.5).astype(int)
            y = te.is_canceled
            rows.append(dict(Hotel=hotel, Spec=spec, Model=name,
                AUC=roc_auc_score(y, pr), PR_AUC=average_precision_score(y, pr), Brier=brier_score_loss(y, pr),
                Acc=accuracy_score(y, p), Prec=precision_score(y, p), Rec=recall_score(y, p), F1=f1_score(y, p)))
            print(hotel, spec, name, round(rows[-1]["AUC"], 3), flush=True)
pd.DataFrame(sizes).to_csv(f"{OUT}/split_sizes.csv", index=False)
pd.DataFrame(rows).round(3).to_csv(f"{OUT}/reproduction.csv", index=False)

# ---------------- Step 2: calibration (novelty part 1) ----------------
SPEC_NUM = [c for c in NUM if c not in ACCRUAL]          # audited spec
def iso():  return IsotonicRegression(out_of_bounds="clip", y_min=0, y_max=1)

out = {}
for hotel, (tr, te) in splits.items():
    k = int(0.8 * len(tr))
    fit_part, cal_part = tr.iloc[:k], tr.iloc[k:]
    m_full = make_models()["XGBoost"](SPEC_NUM).fit(tr[SPEC_NUM + CAT], tr.is_canceled)
    m_80   = make_models()["XGBoost"](SPEC_NUM).fit(fit_part[SPEC_NUM + CAT], fit_part.is_canceled)
    te = te.copy()
    te["p_raw"] = m_full.predict_proba(te[SPEC_NUM + CAT])[:, 1]
    te["p80"]   = m_80.predict_proba(te[SPEC_NUM + CAT])[:, 1]
    cal_scores  = m_80.predict_proba(cal_part[SPEC_NUM + CAT])[:, 1]
    te["p_static"] = iso().fit(cal_scores, cal_part.is_canceled).predict(te["p80"])
    pool = pd.DataFrame({"date": cal_part.arrival_date.values, "s": cal_scores, "y": cal_part.is_canceled.values})
    te["month"] = te.arrival_date.dt.to_period("M")
    p_roll = pd.Series(index=te.index, dtype=float)
    for mth, g in te.groupby("month"):
        start = mth.to_timestamp()
        past = te.loc[te.arrival_date < start, ["arrival_date", "p80", "is_canceled"]]
        past = past.rename(columns={"arrival_date": "date", "p80": "s", "is_canceled": "y"})
        known = pd.concat([pool, past])
        recent = known[known.date >= start - pd.Timedelta(days=120)]
        if len(recent) < 500: recent = known
        p_roll.loc[g.index] = iso().fit(recent.s, recent.y).predict(g.p80)
    te["p_roll"] = p_roll
    out[hotel] = te
    meta[f"{hotel}_cal_slice"] = [str(cal_part.arrival_date.min().date()), str(cal_part.arrival_date.max().date()), len(cal_part)]
    print("calibrated", hotel, flush=True)

VARIANTS = [("p_raw", "uncalibrated (paper-style)"), ("p80", "uncalibrated (80% fit)"),
            ("p_static", "static isotonic"), ("p_roll", "rolling monthly isotonic")]
def cal_report(te, col):
    d = te.groupby("arrival_date").agg(exp=(col, "sum"), act=("is_canceled", "sum"))
    return dict(AUC=roc_auc_score(te.is_canceled, te[col]), Brier=brier_score_loss(te.is_canceled, te[col]),
                expected=te[col].sum(), actual=te.is_canceled.sum(),
                bias_pct=100 * (te[col].sum() / te.is_canceled.sum() - 1),
                daily_MAE=(d.exp - d.act).abs().mean(), n_days=len(d))
rep, monthly, rel = [], [], []
for hotel, te in out.items():
    for col, label in VARIANTS:
        rep.append(dict(Hotel=hotel, Variant=label, **cal_report(te, col)))
        g = te.groupby("month").agg(exp=(col, "sum"), act=("is_canceled", "sum"), n=("is_canceled", "size"))
        for mth, r in g.iterrows():
            monthly.append(dict(Hotel=hotel, Variant=label, month=str(mth), expected=r.exp, actual=r.act, n=r.n,
                                bias_pct=100 * (r.exp / r.act - 1)))
        q = pd.qcut(te[col].rank(method="first"), 10, labels=False)
        for b, g2 in te.groupby(q):
            rel.append(dict(Hotel=hotel, Variant=label, decile=int(b) + 1, mean_pred=g2[col].mean(),
                            obs_rate=g2.is_canceled.mean(), n=len(g2)))
pd.DataFrame(rep).round(4).to_csv(f"{OUT}/calibration.csv", index=False)
pd.DataFrame(monthly).round(4).to_csv(f"{OUT}/calibration_monthly.csv", index=False)
pd.DataFrame(rel).round(4).to_csv(f"{OUT}/reliability_deciles.csv", index=False)

# ---------------- Step 3: value-aware decisions (novelty part 2) ----------------
te_rev = lambda d: d.adr.clip(lower=0) * (d.stays_in_weekend_nights + d.stays_in_week_nights)
THR = np.linspace(0, 1, 1001)

def run_grid(r_list, K_list, fname):
    rows = []
    for hotel, te in out.items():
        tr = splits[hotel][0]
        rev_train_mean = te_rev(tr).mean()
        rev = te_rev(te).values
        y = te.is_canceled.values
        for pcol in ["p_raw", "p_roll"]:
            p = te[pcol].values
            for r in r_list:
                for K in K_list:
                    c_miss = r * rev
                    loss = lambda flag: (c_miss * ((y == 1) & ~flag)).sum() + K * ((y == 0) & flag).sum()
                    R = r * rev_train_mean / K
                    t_ratio = 1 / (1 + R)
                    flag_ratio = p > t_ratio
                    flag_value = p * c_miss > (1 - p) * K
                    # strongest possible constant threshold: chosen on the TEST period itself (hindsight upper bound)
                    oracle = min(loss(p > t) for t in THR)
                    L_ratio, L_value = loss(flag_ratio), loss(flag_value)
                    rows.append(dict(Hotel=hotel, Probs=pcol, r=r, K=K, R=R, t_ratio=t_ratio,
                                     flag_none=loss(np.zeros(len(y), bool)), flag_all=loss(np.ones(len(y), bool)),
                                     ratio_rule=L_ratio, best_constant_hindsight=oracle, value_rule=L_value,
                                     improve_pct=100 * (L_ratio - L_value) / L_ratio,
                                     improve_vs_hindsight_pct=100 * (oracle - L_value) / oracle,
                                     flag_share_ratio=flag_ratio.mean(), flag_share_value=flag_value.mean(),
                                     recall_value=flag_value[y == 1].mean(),
                                     revenue_protected_value=(rev * ((y == 1) & flag_value)).sum() / (rev * (y == 1)).sum(),
                                     revenue_protected_ratio=(rev * ((y == 1) & flag_ratio)).sum() / (rev * (y == 1)).sum()))
    pd.DataFrame(rows).round(4).to_csv(f"{OUT}/{fname}", index=False)

run_grid([0.5, 0.8], [10, 25, 50], "value_aware_grid.csv")
run_grid([0.5, 0.8], list(range(5, 105, 5)), "value_aware_sweep.csv")

# descriptive stats of booking value used in the paper
desc = []
for hotel, te in out.items():
    v = te_rev(te)
    desc.append(dict(Hotel=hotel, rev_mean=v.mean(), rev_median=v.median(), rev_p90=v.quantile(0.9),
                     rev_zero_share=(v == 0).mean(), rev_mean_train=te_rev(splits[hotel][0]).mean()))
pd.DataFrame(desc).round(3).to_csv(f"{OUT}/booking_value_stats.csv", index=False)
json.dump(meta, open(f"{OUT}/run_info.json", "w"), indent=2)
print("DONE", meta)
