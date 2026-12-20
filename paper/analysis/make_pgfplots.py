"""Writes the three data figures as pgfplots code (plain text, drawn by LaTeX
from the experiment CSVs), so the paper needs no image files."""
import os, pandas as pd
HERE = os.path.dirname(os.path.abspath(__file__)); RES = f"{HERE}/results"; FIG = f"{HERE}/../figures"
mon = pd.read_csv(f"{RES}/calibration_monthly.csv"); rel = pd.read_csv(f"{RES}/reliability_deciles.csv")
sweep = pd.read_csv(f"{RES}/value_aware_sweep.csv")
STY = {"uncalibrated (paper-style)": ("cgray", "uncalibrated (base paper)"), "uncalibrated (80% fit)": ("cblue", "uncalibrated (80\\% fit)"),
       "static isotonic": ("cgreen", "static isotonic"), "rolling monthly isotonic": ("corange", "rolling monthly isotonic")}
def coords(xs, ys): return " ".join(f"({x:.4g},{y:.4g})" for x, y in zip(xs, ys))

# Figure: monthly bias
out = [r"\begin{tikzpicture}", r"\begin{groupplot}[group style={group size=2 by 1, horizontal sep=1.6cm}, width=0.47\linewidth, height=5cm,",
       r"  xtick={0,...,5}, xticklabels={Mar,Apr,May,Jun,Jul,Aug}, xlabel={test month (2017)}, ylabel={expected vs actual (\%)},",
       r"  tick label style={font=\scriptsize}, label style={font=\scriptsize}, title style={font=\small\sffamily}, every axis plot/.append style={mark size=1.3pt}]"]
for i, h in enumerate(["City Hotel", "Resort Hotel"]):
    g = mon[mon.Hotel == h]; months = sorted(g.month.unique())
    leg = ", legend to name=leg:monthly, legend columns=3, legend style={font=\\scriptsize, draw=none}" if i == 0 else ""
    out.append(f"\\nextgroupplot[title={{{h}}}{leg}]")
    out.append(r"\addplot[black, thin, forget plot] coordinates {(-0.3,0) (5.3,0)};")
    for v in ["uncalibrated (paper-style)", "static isotonic", "rolling monthly isotonic"]:
        gv = g[g.Variant == v].set_index("month").reindex(months)
        out.append(f"\\addplot[{STY[v][0]}, thick, mark=*] coordinates {{{coords(range(len(months)), gv.bias_pct)}}};")
        if i == 0: out.append(f"\\addlegendentry{{{STY[v][1]}}}")
out += [r"\end{groupplot}", r"\node at ($(group c1r1.south)!0.5!(group c2r1.south)+(0,-1.45cm)$) {\pgfplotslegendfromname{leg:monthly}};", r"\end{tikzpicture}"]
open(f"{FIG}/pgf_monthly_bias.tex", "w").write("\n".join(out) + "\n")

# Figure: reliability
out = [r"\begin{tikzpicture}", r"\begin{groupplot}[group style={group size=2 by 1, horizontal sep=1.6cm}, width=0.44\linewidth, height=0.44\linewidth,",
       r"  xmin=0, xmax=1, ymin=0, ymax=1, xlabel={mean predicted probability (decile)}, ylabel={observed cancellation rate},",
       r"  tick label style={font=\scriptsize}, label style={font=\scriptsize}, title style={font=\small\sffamily}, every axis plot/.append style={mark size=1.2pt}]"]
for i, h in enumerate(["City Hotel", "Resort Hotel"]):
    leg = ", legend pos=north west, legend style={font=\\tiny, draw=none, fill=none}" if i == 0 else ""
    out.append(f"\\nextgroupplot[title={{{h}}}{leg}]")
    out.append(r"\addplot[black, dashed, forget plot] coordinates {(0,0) (1,1)};")
    for v in ["uncalibrated (80% fit)", "static isotonic", "rolling monthly isotonic"]:
        g = rel[(rel.Hotel == h) & (rel.Variant == v)]
        out.append(f"\\addplot[{STY[v][0]}, thick, mark=*] coordinates {{{coords(g.mean_pred, g.obs_rate)}}};")
        if i == 0: out.append(f"\\addlegendentry{{{STY[v][1]}}}")
out += [r"\end{groupplot}", r"\end{tikzpicture}"]
open(f"{FIG}/pgf_reliability.tex", "w").write("\n".join(out) + "\n")

# Figure: loss sweep (rolling-calibrated probabilities)
out = [r"\begin{tikzpicture}", r"\begin{groupplot}[group style={group size=2 by 2, horizontal sep=1.6cm, vertical sep=1.5cm}, width=0.47\linewidth, height=4.6cm,",
       r"  xmin=5, xmax=100, tick label style={font=\scriptsize}, label style={font=\scriptsize}, title style={font=\small\sffamily}]"]
k = 0
for r in [0.5, 0.8]:
    for h in ["City Hotel", "Resort Hotel"]:
        g = sweep[(sweep.Hotel == h) & (sweep.Probs == "p_roll") & (sweep.r == r)].sort_values("K")
        opts = [f"title={{{h}, $r={r}$}}"]
        if h == "City Hotel": opts.append("ylabel={total loss (thousand euro)}")
        if r == 0.8: opts.append("xlabel={cost of one unnecessary intervention $K$ (euro)}")
        if k == 0: opts.append("legend to name=leg:sweep, legend columns=4, legend style={font=\\scriptsize, draw=none}")
        out.append(f"\\nextgroupplot[{', '.join(opts)}]")
        out.append(f"\\addplot[cgray, densely dotted, thick] coordinates {{{coords(g.K, g.flag_all/1e3)}}};")
        out.append(f"\\addplot[cblue, thick] coordinates {{{coords(g.K, g.ratio_rule/1e3)}}};")
        out.append(f"\\addplot[cblue, dashed] coordinates {{{coords(g.K, g.best_constant_hindsight/1e3)}}};")
        out.append(f"\\addplot[corange, very thick] coordinates {{{coords(g.K, g.value_rule/1e3)}}};")
        if k == 0:
            out += [r"\addlegendentry{flag every booking}", r"\addlegendentry{constant-ratio rule}",
                    r"\addlegendentry{best constant (hindsight)}", r"\addlegendentry{value-aware rule}"]
        k += 1
out += [r"\end{groupplot}", r"\node at ($(group c1r2.south)!0.5!(group c2r2.south)+(0,-1.5cm)$) {\pgfplotslegendfromname{leg:sweep}};", r"\end{tikzpicture}"]
open(f"{FIG}/pgf_loss_sweep.tex", "w").write("\n".join(out) + "\n")
print("pgfplots figures written")
