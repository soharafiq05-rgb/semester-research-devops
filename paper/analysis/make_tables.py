"""
Turns the CSV files in results/ into the LaTeX tables, number macros and
data figures used by main.tex. Run after run_experiments.py:

    python make_tables.py            (needs pandas + matplotlib)

Writes ../tables/*.tex and ../figures/*.pdf
"""
import os, json
import pandas as pd
import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt

HERE = os.path.dirname(os.path.abspath(__file__))
RES = os.path.join(HERE, "results")
TAB = os.path.join(HERE, "..", "tables")
FIG = os.path.join(HERE, "..", "figures")
os.makedirs(TAB, exist_ok=True); os.makedirs(FIG, exist_ok=True)

rep = pd.read_csv(f"{RES}/reproduction.csv")
sizes = pd.read_csv(f"{RES}/split_sizes.csv")
cal = pd.read_csv(f"{RES}/calibration.csv")
mon = pd.read_csv(f"{RES}/calibration_monthly.csv")
rel = pd.read_csv(f"{RES}/reliability_deciles.csv")
grid = pd.read_csv(f"{RES}/value_aware_grid.csv")
sweep = pd.read_csv(f"{RES}/value_aware_sweep.csv")
bval = pd.read_csv(f"{RES}/booking_value_stats.csv")
info = json.load(open(f"{RES}/run_info.json"))

# values reported in Table 1 of Fariha & Rahaman (2026) (AUC, as recorded) and Table 2 (audited)
PAPER_AUC = {("City Hotel", "as recorded", "XGBoost"): 0.840, ("City Hotel", "as recorded", "RandomForest"): 0.818,
             ("City Hotel", "as recorded", "Logistic"): 0.817, ("Resort Hotel", "as recorded", "XGBoost"): 0.849,
             ("Resort Hotel", "as recorded", "RandomForest"): 0.826, ("Resort Hotel", "as recorded", "Logistic"): 0.833,
             ("City Hotel", "audited", "XGBoost"): 0.794, ("City Hotel", "audited", "RandomForest"): 0.769,
             ("City Hotel", "audited", "Logistic"): 0.778, ("Resort Hotel", "audited", "XGBoost"): 0.784,
             ("Resort Hotel", "audited", "RandomForest"): 0.755, ("Resort Hotel", "audited", "Logistic"): 0.761}
PAPER_SIZES = {"City Hotel": (59497, 0.411, 19833, 0.435), "Resort Hotel": (30045, 0.257, 10015, 0.340)}
HS = {"City Hotel": "City", "Resort Hotel": "Resort"}
MODEL = {"Logistic": "Logistic regression", "RandomForest": "Random forest", "XGBoost": "XGBoost"}

macros = []
def mac(name, val): macros.append(f"\\newcommand{{\\{name}}}{{{val}}}")
def f3(x): return f"{x:.3f}"
def f1(x): return f"{x:.1f}"
def signed1(x): return f"{x:+.1f}".replace("-", "$-$")

mac("NTotal", "119,390")
# ---------------- reproduction ----------------
for h in ["City Hotel", "Resort Hotel"]:
    r = rep[(rep.Hotel == h) & (rep.Spec == "as recorded") & (rep.Model == "XGBoost")].iloc[0]
    mac(f"Rep{HS[h]}XGB", f3(r.AUC))
    r = rep[(rep.Hotel == h) & (rep.Spec == "audited") & (rep.Model == "XGBoost")].iloc[0]
    mac(f"Rep{HS[h]}XGBAud", f3(r.AUC))
maxdiff = max(abs(r.AUC - PAPER_AUC[(r.Hotel, r.Spec, r.Model)]) for r in rep.itertuples())
mac("RepMaxDiff", f3(maxdiff))
sizes_match = all((s.n_train, s.n_test) == PAPER_SIZES[s.Hotel][::2] for s in sizes.itertuples())
mac("RepSizesMatch", "identical" if sizes_match else "different")

lines = [r"\begin{table}[!htbp]", r"\caption{Reproduction of the base benchmark: test-period results by hotel and specification. ``Paper'' is the ROC-AUC reported by \citet{fariha2026}; all other columns are from this study.}\label{tab:repro}",
         r"\footnotesize", r"\setlength{\tabcolsep}{4pt}", r"\begin{tabularx}{\linewidth}{@{}llXrrrrrr@{}}", r"\toprule",
         r"Hotel & Spec. & Model & AUC & Paper & PR-AUC & Brier & Recall & F1 \\", r"\midrule"]
for (h, s), g in rep.groupby(["Hotel", "Spec"], sort=False):
    for i, r in enumerate(g.itertuples()):
        lines.append(f"{HS[h] if i == 0 else ''} & {s if i == 0 else ''} & {MODEL[r.Model]} & {f3(r.AUC)} & "
                     f"{f3(PAPER_AUC[(h, s, r.Model)])} & {f3(r.PR_AUC)} & {f3(r.Brier)} & {f3(r.Rec)} & {f3(r.F1)} \\\\")
    lines.append(r"\addlinespace")
lines[-1] = r"\botrule"
lines += [r"\end{tabularx}", r"\end{table}"]
open(f"{TAB}/tab_repro.tex", "w").write("\n".join(lines) + "\n")

lines = [r"\begin{table}[!htbp]", r"\caption{Out-of-time split per hotel: this study against the base paper.}\label{tab:split}", r"\footnotesize", r"\setlength{\tabcolsep}{4pt}",
         r"\begin{tabular}{@{}lrrrrll@{}}", r"\toprule",
         r"Hotel & Train $n$ & Cancelled & Test $n$ & Cancelled & Test arrivals & Base paper \\", r"\midrule"]
for s in sizes.itertuples():
    p = PAPER_SIZES[s.Hotel]
    lines.append(f"{HS[s.Hotel]} & {s.n_train:,} & {100*s.cancel_rate_train:.1f}\\% & {s.n_test:,} & {100*s.cancel_rate_test:.1f}\\% & "
                 f"{s.test_start} to {s.test_end} & {p[0]:,} / {p[2]:,} \\\\")
lines += [r"\botrule", r"\end{tabular}", r"\end{table}"]
open(f"{TAB}/tab_split.tex", "w").write("\n".join(lines) + "\n")
for s in sizes.itertuples():
    mac(f"Split{HS[s.Hotel]}TrainRate", f"{100*s.cancel_rate_train:.1f}")
    mac(f"Split{HS[s.Hotel]}TestRate", f"{100*s.cancel_rate_test:.1f}")
    mac(f"Split{HS[s.Hotel]}TestStart", s.test_start); mac(f"Split{HS[s.Hotel]}TestEnd", s.test_end)

# ---------------- calibration ----------------
VS = {"uncalibrated (paper-style)": "Raw", "uncalibrated (80% fit)": "Eighty", "static isotonic": "Static", "rolling monthly isotonic": "Roll"}
VLAB = {"uncalibrated (paper-style)": "Uncalibrated (base paper, full fit)", "uncalibrated (80% fit)": "Uncalibrated (80\\% fit)",
        "static isotonic": "Static isotonic", "rolling monthly isotonic": "Rolling monthly isotonic"}
lines = [r"\begin{table}[!htbp]", r"\caption{Calibration on the test period (XGBoost, audited specification). Bias is the gap between expected and actual cancellations over the whole test period; daily MAE is the mean absolute error in expected cancellations per arrival date, in rooms.}\label{tab:cal}",
         r"\footnotesize", r"\setlength{\tabcolsep}{4pt}", r"\begin{tabular}{@{}llrrrrr@{}}", r"\toprule",
         r"Hotel & Probabilities & Expected & Actual & Bias (\%) & Daily MAE & Brier \\", r"\midrule"]
for h, g in cal.groupby("Hotel", sort=False):
    for i, r in enumerate(g.itertuples()):
        lines.append(f"{HS[h] if i == 0 else ''} & {VLAB[r.Variant]} & {r.expected:,.0f} & {r.actual:,.0f} & {signed1(r.bias_pct)} & {r.daily_MAE:.2f} & {f3(r.Brier)} \\\\")
        mac(f"Cal{HS[h]}{VS[r.Variant]}Bias", signed1(r.bias_pct))
        mac(f"Cal{HS[h]}{VS[r.Variant]}MAE", f"{r.daily_MAE:.2f}")
        mac(f"Cal{HS[h]}{VS[r.Variant]}AUC", f3(r.AUC))
        mac(f"Cal{HS[h]}{VS[r.Variant]}Brier", f3(r.Brier))
    lines.append(r"\addlinespace")
lines[-1] = r"\botrule"
lines += [r"\end{tabular}", r"\end{table}"]
open(f"{TAB}/tab_cal.tex", "w").write("\n".join(lines) + "\n")
for h in ["City Hotel", "Resort Hotel"]:
    g = cal[cal.Hotel == h].set_index("Variant")
    e, ro = g.loc["uncalibrated (80% fit)", "daily_MAE"], g.loc["rolling monthly isotonic", "daily_MAE"]
    mac(f"Cal{HS[h]}MAERedEighty", f"{100*(e-ro)/e:.0f}")
    e = g.loc["uncalibrated (paper-style)", "daily_MAE"]
    mac(f"Cal{HS[h]}MAERedRaw", f"{100*(e-ro)/e:.0f}")
mac("CalSliceCity", f"{info['City Hotel_cal_slice'][0]} to {info['City Hotel_cal_slice'][1]}")
mac("CalSliceResort", f"{info['Resort Hotel_cal_slice'][0]} to {info['Resort Hotel_cal_slice'][1]}")

# ---------------- value-aware decisions ----------------
PL = {"p_raw": "uncalibrated", "p_roll": "rolling-calibrated"}
lines = [r"\begin{table}[!htbp]", r"\caption{Total decision loss on the test period (euro, lower is better) for each cost setting. $r$: share of a missed booking's revenue that is not resold; $K$: cost of one unnecessary intervention. ``Hindsight'' is the best single threshold chosen on the test period itself. Saving is the value rule's reduction in loss against the constant-ratio rule.}\label{tab:value}",
         r"\footnotesize", r"\setlength{\tabcolsep}{2pt}", r"\begin{tabular}{@{}llrrrrrrrr@{}}", r"\toprule",
         r"Hotel & Probabilities & $r$ & $K$ & Flag none & Flag all & Constant ratio & Hindsight & Value rule & Saving (\%) \\", r"\midrule"]
for (h, pc), g in grid.groupby(["Hotel", "Probs"], sort=False):
    for i, r in enumerate(g.itertuples()):
        best = min(r.flag_none, r.flag_all, r.ratio_rule, r.best_constant_hindsight, r.value_rule)
        def b(x): return f"\\textbf{{{x:,.0f}}}" if x == best else f"{x:,.0f}"
        lines.append(f"{HS[h] if i == 0 else ''} & {PL[pc] if i == 0 else ''} & {r.r} & {r.K} & {b(r.flag_none)} & {b(r.flag_all)} & "
                     f"{b(r.ratio_rule)} & {b(r.best_constant_hindsight)} & {b(r.value_rule)} & {r.improve_pct:.1f} \\\\")
    lines.append(r"\addlinespace")
lines[-1] = r"\botrule"
lines += [r"\end{tabular}", r"\end{table}"]
open(f"{TAB}/tab_value.tex", "w").write("\n".join(lines) + "\n")

n = len(grid)
mac("ValNSettings", str(n))
mac("ValWinsRatio", str(int((grid.value_rule < grid.ratio_rule).sum())))
mac("ValWinsHindsight", str(int((grid.value_rule < grid.best_constant_hindsight).sum())))
grid["best_trivial"] = grid[["flag_none", "flag_all"]].min(axis=1)
mac("ValWinsTrivial", str(int((grid.value_rule < grid.best_trivial).sum())))
mac("ValRatioLosesTrivial", str(int((grid.ratio_rule > grid.best_trivial).sum())))
for h in ["City Hotel", "Resort Hotel"]:
    g = grid[grid.Hotel == h]
    mac(f"Val{HS[h]}Range", f"{g.improve_pct.min():.1f} to {g.improve_pct.max():.1f}")
    mac(f"Val{HS[h]}HindMin", f"{g.improve_vs_hindsight_pct.min():.1f}")
    mac(f"Val{HS[h]}HindMax", f"{g.improve_vs_hindsight_pct.max():.1f}")
    for pc in ["p_raw", "p_roll"]:
        gg = g[g.Probs == pc]
        mac(f"Val{HS[h]}{'Raw' if pc == 'p_raw' else 'Roll'}Range", f"{gg.improve_pct.min():.1f} to {gg.improve_pct.max():.1f}")
    # does recalibration lower the value-rule loss?
    a = g[g.Probs == "p_raw"].set_index(["r", "K"]).value_rule
    b_ = g[g.Probs == "p_roll"].set_index(["r", "K"]).value_rule
    mac(f"Val{HS[h]}RollHelps", str(int((b_ < a).sum())))
    mac(f"Val{HS[h]}NPerHotel", str(len(a)))
for s in bval.itertuples():
    mac(f"Rev{HS[s.Hotel]}Mean", f"{s.rev_mean:,.0f}"); mac(f"Rev{HS[s.Hotel]}Median", f"{s.rev_median:,.0f}")
    mac(f"Rev{HS[s.Hotel]}Pninety", f"{s.rev_p90:,.0f}"); mac(f"Rev{HS[s.Hotel]}Zero", f"{100*s.rev_zero_share:.1f}")
    mac(f"Rev{HS[s.Hotel]}MeanTrain", f"{s.rev_mean_train:,.0f}")
gr = grid[grid.Probs == "p_roll"]
mac("ValRollWinsHind", str(int((gr.value_rule < gr.best_constant_hindsight).sum()))); mac("ValRollN", str(len(gr)))
mac("SweepAllWinsRatio", str(int((sweep.value_rule < sweep.ratio_rule).sum()))); mac("SweepAllN", str(len(sweep)))
sw = sweep[(sweep.Probs == "p_roll")]
mac("SweepRollWinsRatio", str(int((sw.value_rule < sw.ratio_rule).sum())))
mac("SweepWinsHind", str(int((sw.value_rule < sw.best_constant_hindsight).sum()))); mac("SweepN", str(len(sw)))

open(f"{TAB}/numbers.tex", "w").write("% generated by analysis/make_tables.py -- do not edit by hand\n" + "\n".join(macros) + "\n")

# ---------------- figures (data plots, drawn from the CSVs) ----------------
plt.rcParams.update({"font.family": "DejaVu Sans", "font.size": 8, "axes.spines.top": False, "axes.spines.right": False,
                     "axes.titlesize": 9, "legend.fontsize": 7, "legend.frameon": False})
COL = {"uncalibrated (paper-style)": "#8c8c8c", "uncalibrated (80% fit)": "#4f81bd",
       "static isotonic": "#9bbb59", "rolling monthly isotonic": "#c85a1e"}
SHORT = {"uncalibrated (paper-style)": "uncalibrated (base paper)", "uncalibrated (80% fit)": "uncalibrated (80% fit)",
         "static isotonic": "static isotonic", "rolling monthly isotonic": "rolling monthly isotonic"}

fig, axes = plt.subplots(1, 2, figsize=(6.6, 2.8))
for ax, h in zip(axes, ["City Hotel", "Resort Hotel"]):
    g = mon[mon.Hotel == h]
    months = sorted(g.month.unique())
    for v in ["uncalibrated (paper-style)", "static isotonic", "rolling monthly isotonic"]:
        gv = g[g.Variant == v].set_index("month").reindex(months)
        ax.plot(range(len(months)), gv.bias_pct, marker="o", ms=3, lw=1.4, color=COL[v], label=SHORT[v])
    ax.axhline(0, color="black", lw=0.6)
    ax.set_xticks(range(len(months))); ax.set_xticklabels([m[2:] for m in months], rotation=45, ha="right")
    ax.set_title(h); ax.set_ylabel("expected vs actual (%)")
h_, l_ = axes[0].get_legend_handles_labels()
fig.legend(h_, l_, loc="lower center", ncol=3, bbox_to_anchor=(0.5, -0.01))
fig.tight_layout(rect=(0, 0.08, 1, 1)); fig.savefig(f"{FIG}/fig_monthly_bias.pdf"); plt.close(fig)

fig, axes = plt.subplots(1, 2, figsize=(6.2, 2.9))
for ax, h in zip(axes, ["City Hotel", "Resort Hotel"]):
    for v in ["uncalibrated (80% fit)", "static isotonic", "rolling monthly isotonic"]:
        g = rel[(rel.Hotel == h) & (rel.Variant == v)]
        ax.plot(g.mean_pred, g.obs_rate, marker="o", ms=3, lw=1.2, color=COL[v], label=SHORT[v])
    ax.plot([0, 1], [0, 1], ls="--", lw=0.7, color="black")
    ax.set_xlim(0, 1); ax.set_ylim(0, 1); ax.set_aspect("equal")
    ax.set_xlabel("mean predicted probability (decile)"); ax.set_ylabel("observed cancellation rate"); ax.set_title(h)
axes[0].legend(loc="upper left")
fig.tight_layout(); fig.savefig(f"{FIG}/fig_reliability.pdf"); plt.close(fig)

fig, axes = plt.subplots(2, 2, figsize=(6.6, 4.6), sharex=True)
for row, r in enumerate([0.5, 0.8]):
    for col, h in enumerate(["City Hotel", "Resort Hotel"]):
        ax = axes[row, col]
        g = sweep[(sweep.Hotel == h) & (sweep.Probs == "p_roll") & (sweep.r == r)].sort_values("K")
        ax.plot(g.K, g.flag_all / 1e3, color="#8c8c8c", lw=1.0, ls=":", label="flag every booking")
        ax.plot(g.K, g.ratio_rule / 1e3, color="#4f81bd", lw=1.4, label="constant-ratio rule")
        ax.plot(g.K, g.best_constant_hindsight / 1e3, color="#4f81bd", lw=1.0, ls="--", label="best constant (hindsight)")
        ax.plot(g.K, g.value_rule / 1e3, color="#c85a1e", lw=1.8, label="value-aware rule")
        ax.set_title(f"{h}, r = {r}")
        if col == 0: ax.set_ylabel("total loss (thousand euro)")
        if row == 1: ax.set_xlabel("cost of one unnecessary intervention, K (euro)")
axes[0, 0].legend(loc="upper left")
fig.tight_layout(); fig.savefig(f"{FIG}/fig_loss_sweep.pdf"); plt.close(fig)
print("tables, macros and figures written;", len(macros), "macros")
