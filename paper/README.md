# Paper (Overleaf, Springer Nature template)

1. In Overleaf open your existing project that uses the Springer Nature template.
2. Upload `sections/system_architecture.tex` and `metrics-ec2.tex`; in the preamble add
   `\usepackage{tikz,booktabs}`, `\usetikzlibrary{positioning,arrows.meta,shapes.geometric,fit,backgrounds}`
   and `\input{metrics-ec2}`.
3. Where you want the section: `\input{sections/system_architecture}`. Change `\ref{sec:method}` to your real
   method-section label.
4. After the EC2 run, `python scripts/measure_metrics.py --api http://<EC2-IP>:8080 --label ec2` overwrites
   `metrics-ec2.tex` with measured numbers (they show `TBD` until then).
5. Download the LaTeX source (Menu > Download > Source) into this folder and the compiled PDF as
   `Journal_Manuscript.pdf`. Both are required by the brief.
