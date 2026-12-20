"""Measure real deployment metrics for the paper (works on Windows, Linux and EC2).

Usage:
    python scripts/measure_metrics.py --api http://localhost:8080 --label laptop
    python scripts/measure_metrics.py --api http://<EC2-IP>:8080 --label ec2

Writes evidence/metrics-<label>.json and paper/metrics-<label>.tex (LaTeX macros used by the paper).
Docker figures (image sizes, memory) are measured only if the `docker` CLI can see the containers.
"""
import argparse
import json
import statistics
import subprocess
import time
import urllib.error
import urllib.request
import uuid
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent


def call(method, url, body=None, token=None):
    data = None if body is None else json.dumps(body).encode()
    req = urllib.request.Request(url, data=data, method=method)
    req.add_header("Content-Type", "application/json")
    if token:
        req.add_header("Authorization", f"Bearer {token}")
    start = time.perf_counter()
    with urllib.request.urlopen(req, timeout=30) as res:
        payload = json.loads(res.read() or b"{}")
    return payload, (time.perf_counter() - start) * 1000


def summarise(samples):
    ordered = sorted(samples)
    p95 = ordered[min(len(ordered) - 1, int(round(0.95 * (len(ordered) - 1))))]
    return {"n": len(samples), "median_ms": round(statistics.median(samples), 1), "p95_ms": round(p95, 1)}


def docker_json(args):
    try:
        out = subprocess.run(["docker", *args], capture_output=True, text=True, timeout=60)
    except (OSError, subprocess.TimeoutExpired):
        return None
    return out.stdout if out.returncode == 0 else None


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--api", default="http://localhost:8080")
    parser.add_argument("--label", default="local")
    parser.add_argument("--requests", type=int, default=30)
    args = parser.parse_args()
    api = args.api.rstrip("/")

    email = f"metrics-{uuid.uuid4().hex[:8]}@example.com"
    call("POST", f"{api}/api/register", {"email": email, "name": "Metrics", "password": "correct-horse"})
    token = call("POST", f"{api}/api/login", {"email": email, "password": "correct-horse"})[0]["token"]

    health = [call("GET", f"{api}/api/health")[1] for _ in range(args.requests)]
    listing = [call("GET", f"{api}/api/records?per_page=15", token=token)[1] for _ in range(args.requests)]
    predict = [call("POST", f"{api}/api/records/1/predict", {}, token=token)[1] for _ in range(args.requests)]

    result = {
        "label": args.label,
        "api": api,
        "requests_per_endpoint": args.requests,
        "latency": {
            "health": summarise(health),
            "records_list": summarise(listing),
            "predict_via_php_and_ml": summarise(predict),
        },
        "images_mb": {},
        "memory_mib": {},
    }

    for image in ("hotel-php-api", "hotel-ml-service", "hotel-frontend"):
        size = docker_json(["image", "inspect", f"{image}:v1.0.0", "--format", "{{.Size}}"])
        if size and size.strip().isdigit():
            result["images_mb"][image] = round(int(size) / 1_000_000, 1)

    stats = docker_json(["stats", "--no-stream", "--format", "{{json .}}"])
    for line in (stats or "").splitlines():
        try:
            row = json.loads(line)
        except json.JSONDecodeError:
            continue
        used = row.get("MemUsage", "").split("/")[0].strip()
        if row.get("Name", "").startswith("hotel-") and used:
            result["memory_mib"][row["Name"]] = used

    out_json = ROOT / "evidence" / f"metrics-{args.label}.json"
    out_json.parent.mkdir(exist_ok=True)
    out_json.write_text(json.dumps(result, indent=2))

    key = "".join(ch for ch in args.label.title().replace("2", "Two") if ch.isalpha())
    lat = result["latency"]
    macros = [
        f"\\newcommand{{\\metric{key}HealthMedian}}{{{lat['health']['median_ms']}}}",
        f"\\newcommand{{\\metric{key}HealthPNinetyFive}}{{{lat['health']['p95_ms']}}}",
        f"\\newcommand{{\\metric{key}PredictMedian}}{{{lat['predict_via_php_and_ml']['median_ms']}}}",
        f"\\newcommand{{\\metric{key}PredictPNinetyFive}}{{{lat['predict_via_php_and_ml']['p95_ms']}}}",
        f"\\newcommand{{\\metric{key}Requests}}{{{args.requests}}}",
    ]
    (ROOT / "paper" / f"metrics-{args.label}.tex").write_text("\n".join(macros) + "\n")

    print(json.dumps(result, indent=2))
    print(f"\nWrote {out_json.relative_to(ROOT)} and paper/metrics-{args.label}.tex")


if __name__ == "__main__":
    main()
