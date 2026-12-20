"""Research model inference service (Flask).

Serves the XGBoost hotel-booking cancellation model trained in the semester research project.
The PHP gateway calls this service over the Docker network; it is not meant to be public.
"""
import os
from pathlib import Path

import joblib
import pandas as pd
from flask import Flask, jsonify, request

BASE = Path(__file__).resolve().parent
BUNDLE_PATH = Path(os.environ.get("MODEL_PATH", BASE / "models" / "model_bundle.joblib"))
BUNDLE = joblib.load(BUNDLE_PATH)
MODEL = BUNDLE["model"]
ENCODERS = BUNDLE["encoders"]
FEATURES = BUNDLE["features"]
TASK = BUNDLE.get("task", "classification")
MODEL_VERSION = BUNDLE.get("model_version", "unknown")

app = Flask(__name__)


@app.get("/health")
def health():
    return jsonify(status="ok", features=len(FEATURES), task=TASK, model_version=MODEL_VERSION)


@app.post("/predict")
def predict():
    data = request.get_json(silent=True)
    if not isinstance(data, dict):
        return jsonify(error="Expected a JSON object"), 400

    missing = [f for f in FEATURES if f not in data]
    extra = [f for f in data if f not in FEATURES]
    if missing or extra:
        return jsonify(error="Input schema mismatch", missing=missing, extra=extra), 400

    frame = pd.DataFrame([[data[f] for f in FEATURES]], columns=FEATURES)
    try:
        for col, encoder in ENCODERS.items():
            frame[col] = encoder.transform(frame[col].astype(str))
        prediction = MODEL.predict(frame)[0]
        prediction = prediction.item() if hasattr(prediction, "item") else prediction
        result = {
            "prediction": prediction,
            "task": TASK,
            "model_version": MODEL_VERSION,
            "disclaimer": "Research/teaching prototype only.",
        }
        if TASK == "classification" and hasattr(MODEL, "predict_proba"):
            result["probabilities"] = MODEL.predict_proba(frame)[0].tolist()
        return jsonify(result)
    except ValueError as exc:
        return jsonify(error="Invalid input", detail=str(exc)), 400
    except Exception:  # noqa: BLE001 - never leak internals to the caller
        app.logger.exception("Prediction failed")
        return jsonify(error="Prediction processing failed"), 500


if __name__ == "__main__":
    app.run(host=os.environ.get("HOST", "127.0.0.1"), port=int(os.environ.get("PORT", "5000")), debug=False)
