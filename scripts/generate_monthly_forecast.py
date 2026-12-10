"""Generate a one-month-ahead CityPulse Random Forest forecast.

This script consumes the verified reconstructed feature contract. It does not
parse raw institutional files, publish results, or decide operational
eligibility. Laravel supplies trusted paths and records the run metadata.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import platform
import sys
import csv
import math
import re
from datetime import datetime, timezone
from pathlib import Path

import joblib
import pandas as pd
import sklearn
from sklearn.compose import ColumnTransformer
from sklearn.ensemble import RandomForestClassifier
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder
from sklearn.metrics import accuracy_score, balanced_accuracy_score, classification_report, confusion_matrix, f1_score, precision_score, recall_score


CLASSES = ["Low", "Medium", "High"]
FEATURES = [
    "barangay", "month_number", "current_total_crimes", "current_high_crimes",
    "current_medium_crimes", "current_low_crimes", "current_weighted_score",
    "rolling_3m_total_crimes", "rolling_3m_weighted_score",
]


def add_month(month: str, offset: int) -> str:
    year, number = map(int, month.split("-"))
    index = year * 12 + number - 1 + offset
    return f"{index // 12:04d}-{index % 12 + 1:02d}"


def sha256_file(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for block in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(block)
    return digest.hexdigest()


def make_pipeline() -> Pipeline:
    numeric = [column for column in FEATURES if column != "barangay"]
    preprocessor = ColumnTransformer([
        ("barangay", OneHotEncoder(handle_unknown="ignore"), ["barangay"]),
        ("numeric", "passthrough", numeric),
    ])
    classifier = RandomForestClassifier(
        n_estimators=500,
        random_state=42,
        n_jobs=-1,
        class_weight="balanced",
        min_samples_leaf=2,
    )
    return Pipeline([("preprocess", preprocessor), ("classifier", classifier)])


def metric_bundle(actual: list[str], predicted: list[str]) -> dict:
    return {
        "accuracy": float(accuracy_score(actual, predicted)),
        "balanced_accuracy": float(balanced_accuracy_score(actual, predicted)),
        "macro_precision": float(precision_score(actual, predicted, labels=CLASSES, average="macro", zero_division=0)),
        "macro_recall": float(recall_score(actual, predicted, labels=CLASSES, average="macro", zero_division=0)),
        "macro_f1": float(f1_score(actual, predicted, labels=CLASSES, average="macro", zero_division=0)),
        "per_class": classification_report(actual, predicted, labels=CLASSES, output_dict=True, zero_division=0),
        "confusion_matrix": confusion_matrix(actual, predicted, labels=CLASSES).tolist(),
    }


def evaluate_temporal(frame: pd.DataFrame, cutoff_month: str) -> dict:
    frame = frame[(frame["feature_month"] <= cutoff_month) & (frame["target_month"] <= cutoff_month)].copy()
    targets = sorted(str(value) for value in frame["target_month"].dropna().unique())
    windows = []
    prediction_rows = []
    for target in targets:
        feature_month = add_month(target, -1)
        train = frame[frame["target_month"] <= add_month(feature_month, -1)].copy()
        test = frame[frame["target_month"] == target].copy()
        if len(train["target_month"].unique()) < 5 or test.empty:
            continue
        model = make_pipeline()
        model.fit(train[FEATURES], train["target_risk_level"])
        predicted = model.predict(test[FEATURES]).tolist()
        majority = train["target_risk_level"].mode().iloc[0]
        persistence = test["current_weighted_score"].map(lambda score: "Low" if score <= 2 else ("Medium" if score <= 11 else "High")).tolist()
        prediction_rows.extend(zip(test["target_risk_level"].tolist(), predicted, [majority] * len(test), persistence))
        windows.append({"target_month": target, "feature_month": feature_month, "training_rows": int(len(train)), "test_rows": int(len(test))})
    if not windows:
        return {"status": "insufficient_evidence", "reason": "Fewer than five chronological training target months were available for every candidate window.", "windows": 0, "observations": 0}
    actual = [row[0] for row in prediction_rows]
    return {"status": "sufficient", "windows": len(windows), "observations": len(actual), "windows_detail": windows, "random_forest": metric_bundle(actual, [row[1] for row in prediction_rows]), "majority_class": metric_bundle(actual, [row[2] for row in prediction_rows]), "persistence": metric_bundle(actual, [row[3] for row in prediction_rows]), "reporting_availability_assumption": "Training target months precede evaluation targets with a one-month availability lag."}


def confusion_csv(evaluation: dict) -> str:
    matrix = evaluation.get("random_forest", {}).get("confusion_matrix", [])
    lines = ["actual_class,predicted_Low,predicted_Medium,predicted_High"]
    for label, row in zip(CLASSES, matrix):
        lines.append(",".join([label] + [str(int(value)) for value in row]))
    return "\n".join(lines) + "\n"


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--training", required=True, type=Path)
    parser.add_argument("--candidate", required=True, type=Path)
    parser.add_argument("--output-dir", required=True, type=Path)
    parser.add_argument("--historical-cutoff", required=True)
    parser.add_argument("--run-id", required=True)
    parser.add_argument("--input-mode", choices=["research", "operational"], required=True)
    parser.add_argument("--expected-geographic-identifiers", type=Path)
    parser.add_argument("--geographic-mapping-version")
    parser.add_argument("--geographic-mapping-fingerprint")
    parser.add_argument("--classification-mapping-fingerprint")
    parser.add_argument("--eligible-source-snapshot-fingerprint")
    args = parser.parse_args()

    if not args.training.is_file() or not args.candidate.is_file():
        raise RuntimeError("The trusted feature input files are unavailable.")
    try:
        cutoff_date = pd.Timestamp(args.historical_cutoff)
        if cutoff_date.strftime("%Y-%m-%d") != args.historical_cutoff or cutoff_date.is_month_end is False:
            raise ValueError
    except ValueError:
        raise RuntimeError("Historical cutoff must be a valid calendar month end.")
    cutoff_month = args.historical_cutoff[:7]
    string_columns = {"barangay": "string", "geographic_area": "string", "geographic_identifier": "string"}
    training = pd.read_csv(args.training, dtype=string_columns)
    candidate = pd.read_csv(args.candidate, dtype=string_columns)
    required_training = set(FEATURES) | {"feature_month", "target_month", "target_risk_level"}
    if sorted(required_training - set(training.columns)):
        raise RuntimeError("The training feature schema is incompatible.")
    if sorted(set(FEATURES) - set(candidate.columns)):
        raise RuntimeError("The forecast candidate feature schema is incompatible.")
    if "geographic_area" not in candidate.columns:
        if args.input_mode == "operational":
            raise RuntimeError("The forecast candidate is missing the verified geographic identity contract.")
        candidate["geographic_area"] = candidate["barangay"].astype("string")
    if "geographic_identifier" not in candidate.columns:
        candidate["geographic_identifier"] = pd.Series([""] * len(candidate), dtype="string")
    if candidate.empty:
        raise RuntimeError("The forecast candidate feature set is empty.")
    candidate_months = sorted(str(m) for m in candidate["feature_month"].dropna().unique())
    if candidate_months != [cutoff_month]:
        raise RuntimeError("The candidate feature month must match the requested historical cutoff month exactly.")
    feature_month = cutoff_month
    candidate = candidate[candidate["feature_month"] == feature_month].copy()
    if candidate.empty:
        raise RuntimeError("The selected candidate feature month has no rows.")
    month_pattern = r"^\d{4}-(0[1-9]|1[0-2])$"
    if not training["feature_month"].astype(str).str.match(month_pattern).all() or not training["target_month"].astype(str).str.match(month_pattern).all() or not candidate["feature_month"].astype(str).str.match(month_pattern).all():
        raise RuntimeError("Feature and target months must use strict YYYY-MM calendar values.")
    for frame, label in ((candidate, "candidate"), (training, "training")):
        if "geographic_area" in frame.columns:
            if (frame["geographic_area"].fillna("").astype(str).str.strip() != frame["barangay"].fillna("").astype(str).str.strip()).any():
                raise RuntimeError(f"The {label} geographic_area and legacy barangay values disagree.")
        if args.input_mode == "operational" and "geographic_identifier" in frame.columns and frame["geographic_identifier"].notna().any():
            if frame["geographic_identifier"].fillna("").astype(str).str.strip().eq("").any():
                raise RuntimeError(f"The {label} contains an empty geographic identifier.")
    if candidate["barangay"].duplicated().any() or (args.input_mode == "operational" and candidate["geographic_identifier"].duplicated().any()):
        raise RuntimeError("The candidate contains duplicate geographic identities.")
    if training.duplicated(subset=["barangay", "feature_month"]).any():
        raise RuntimeError("The training features contain duplicate area-month observations.")
    numeric_features = [feature for feature in FEATURES if feature != "barangay"]
    for frame in (training, candidate):
        for feature in numeric_features:
            frame[feature] = pd.to_numeric(frame[feature], errors="raise")
    for frame in (training, candidate):
        if not frame[numeric_features].map(lambda value: pd.notna(value) and math.isfinite(float(value))).all().all():
            raise RuntimeError("Feature inputs contain non-finite numeric values.")
    if training[FEATURES].isnull().any().any() or candidate[FEATURES].isnull().any().any() or not training[numeric_features].map(lambda value: pd.notna(value) and pd.api.types.is_number(value)).all().all() or not candidate[numeric_features].map(lambda value: pd.notna(value) and pd.api.types.is_number(value)).all().all():
        raise RuntimeError("Feature inputs contain missing values.")
    count_columns = ["current_total_crimes", "current_high_crimes", "current_medium_crimes", "current_low_crimes", "rolling_3m_total_crimes"]
    if (training[count_columns] < 0).any().any() or (candidate[count_columns] < 0).any().any() or (training["current_weighted_score"] < 0).any() or (candidate["current_weighted_score"] < 0).any():
        raise RuntimeError("Crime counts and weighted scores must be nonnegative.")
    for frame in (training, candidate):
        if (frame["current_total_crimes"] != frame["current_high_crimes"] + frame["current_medium_crimes"] + frame["current_low_crimes"]).any():
            raise RuntimeError("Current total crimes must equal the sum of severity counts.")
        if (frame["rolling_3m_total_crimes"] < 0).any() or (frame["rolling_3m_weighted_score"] < 0).any():
            raise RuntimeError("Rolling-window values must be finite and nonnegative.")
    if (training["current_weighted_score"] != training["current_high_crimes"] * 3 + training["current_medium_crimes"] * 2 + training["current_low_crimes"]).any() or (candidate["current_weighted_score"] != candidate["current_high_crimes"] * 3 + candidate["current_medium_crimes"] * 2 + candidate["current_low_crimes"]).any():
        raise RuntimeError("Weighted scores are inconsistent with severity totals.")
    for frame in (training, candidate):
        for column in count_columns + ["month_number"]:
            if (frame[column] % 1 != 0).any():
                raise RuntimeError(f"{column} must contain integer values.")
        if (frame["month_number"] != frame["feature_month"].astype(str).str[-2:].astype(int)).any():
            raise RuntimeError("Month number is inconsistent with feature month.")
    if "target_weighted_score" in training.columns:
        if training["target_weighted_score"].isna().any() or (training["target_weighted_score"] < 0).any():
            raise RuntimeError("Training target scores must be present and nonnegative.")
        expected_target_class = training["target_weighted_score"].map(lambda score: "Low" if score <= 2 else ("Medium" if score <= 11 else "High"))
        if (expected_target_class != training["target_risk_level"]).any():
            raise RuntimeError("Target scores and target classifications are inconsistent.")
    if (training.apply(lambda row: add_month(str(row["feature_month"]), 1) != str(row["target_month"]), axis=1)).any():
        raise RuntimeError("Training target months must be exactly one month after feature months.")
    if (training["feature_month"] > cutoff_month).any() or (training["target_month"] > cutoff_month).any():
        raise RuntimeError("Training input contains observations beyond the eligible historical cutoff.")
    if not training["target_risk_level"].isin(CLASSES).all():
        raise RuntimeError("Training targets contain unsupported risk classifications.")
    target_month = add_month(feature_month, 1)
    train = training[(training["target_month"] <= feature_month) & (training["feature_month"] < feature_month)].copy()
    if train.empty:
        raise RuntimeError("No chronological training observations are available.")
    candidate = candidate.copy()
    candidate["barangay"] = candidate["barangay"].astype("string")
    candidate["geographic_area"] = candidate["geographic_area"].astype("string")
    candidate["geographic_identifier"] = candidate["geographic_identifier"].astype("string")
    if args.input_mode == "operational":
        if args.expected_geographic_identifiers is None or not args.expected_geographic_identifiers.is_file():
            raise RuntimeError("Operational generation requires the verified expected geographic identifier set.")
        expected = {line.strip() for line in args.expected_geographic_identifiers.read_text(encoding="utf-8").splitlines() if line.strip()}
        actual = {str(value).strip() for value in candidate["geographic_identifier"].tolist() if str(value).strip()}
        if not expected or actual != expected:
            raise RuntimeError("The candidate geographic identifier set does not exactly match verified evidence.")
        for name, value in (("geographic mapping version", args.geographic_mapping_version), ("geographic mapping fingerprint", args.geographic_mapping_fingerprint), ("classification mapping fingerprint", args.classification_mapping_fingerprint), ("eligible source snapshot fingerprint", args.eligible_source_snapshot_fingerprint)):
            if not value or ("fingerprint" in name and not re.fullmatch(r"[0-9a-fA-F]{64}", value)):
                raise RuntimeError(f"Operational generation requires a valid {name}.")
    model = make_pipeline()
    model.fit(train[FEATURES], train["target_risk_level"])
    predicted = model.predict(candidate[FEATURES]).tolist()
    probabilities = model.predict_proba(candidate[FEATURES])
    classes = list(model.named_steps["classifier"].classes_)
    predictions = []
    for index, label in enumerate(predicted):
        predictions.append({
            "geographic_area": str(candidate.iloc[index]["geographic_area"]),
            "geographic_identifier": str(candidate.iloc[index].get("geographic_identifier", "")),
            "predicted_risk_level": str(label),
            "model_probabilities": {str(key): float(probabilities[index][position]) for position, key in enumerate(classes)},
        })
    args.output_dir.mkdir(parents=True, exist_ok=True)
    model_path = args.output_dir / "model.joblib"
    forecast_path = args.output_dir / "forecast.json"
    prediction_csv_path = args.output_dir / "monthly_predictions.csv"
    evaluation_path = args.output_dir / "evaluation.json"
    confusion_path = args.output_dir / "confusion.csv"
    joblib.dump(model, model_path)
    result = {
        "run_id": args.run_id,
        "status": "generated",
        "input_mode": args.input_mode,
        "forecast_type": "research_only" if args.input_mode == "research" else "operational_candidate",
        "model_version": f"citypulse-rf-monthly-{args.run_id}",
        "historical_input_cutoff": args.historical_cutoff,
        "feature_month": feature_month,
        "target_month": target_month,
        "forecast_horizon_months": 1,
        "training_rows": int(len(train)),
        "geographic_area_count": int(candidate["barangay"].nunique()),
        "feature_schema_version": "reconstructed-monthly-v1",
        "random_forest": {"n_estimators": 500, "random_state": 42, "class_weight": "balanced", "min_samples_leaf": 2},
        "input_fingerprint": hashlib.sha256((sha256_file(args.training) + sha256_file(args.candidate)).encode()).hexdigest(),
        "model_artifact_sha256": sha256_file(model_path),
        "software": {"python": sys.version, "platform": platform.platform(), "pandas": pd.__version__, "scikit_learn": sklearn.__version__, "joblib": joblib.__version__},
        "predictions": predictions,
    }
    with prediction_csv_path.open("w", newline="", encoding="utf-8") as handle:
        writer = csv.DictWriter(handle, fieldnames=["geographic_identifier", "geographic_area", "barangay", "prediction_for_month", "predicted_risk_level", "confidence", "prob_low", "prob_medium", "prob_high", "historical_data_cutoff", "forecast_run_id"])
        writer.writeheader()
        for prediction in predictions:
            probabilities = prediction["model_probabilities"]
            confidence = max(probabilities.values())
            writer.writerow({
                "geographic_identifier": prediction["geographic_identifier"], "geographic_area": prediction["geographic_area"], "barangay": prediction["geographic_area"], "prediction_for_month": target_month,
                "predicted_risk_level": prediction["predicted_risk_level"], "confidence": confidence,
                "prob_low": probabilities.get("Low", 0), "prob_medium": probabilities.get("Medium", 0),
                "prob_high": probabilities.get("High", 0), "historical_data_cutoff": args.historical_cutoff,
                "forecast_run_id": args.run_id,
            })
    evaluation = evaluate_temporal(training, cutoff_month)
    result["evaluation"] = evaluation
    evaluation_path.write_text(json.dumps(evaluation, indent=2), encoding="utf-8")
    confusion_path.write_text(confusion_csv(evaluation), encoding="utf-8")
    generation_completed_at = datetime.now(timezone.utc).isoformat()
    result["generation_completed_at"] = generation_completed_at
    result["issued_at"] = generation_completed_at
    result["geographic_mapping_version"] = args.geographic_mapping_version
    result["geographic_mapping_fingerprint"] = args.geographic_mapping_fingerprint
    result["classification_mapping_fingerprint"] = args.classification_mapping_fingerprint
    result["eligible_source_snapshot_fingerprint"] = args.eligible_source_snapshot_fingerprint
    result["expected_geographic_identifiers"] = sorted({str(value).strip() for value in candidate["geographic_identifier"].tolist() if str(value).strip()})
    result["prediction_csv_sha256"] = sha256_file(prediction_csv_path)
    result["training_artifact_sha256"] = sha256_file(args.training)
    result["candidate_artifact_sha256"] = sha256_file(args.candidate)
    result["evaluation_artifact_sha256"] = sha256_file(evaluation_path)
    result["confusion_artifact_sha256"] = sha256_file(confusion_path)
    forecast_path.write_text(json.dumps(result, indent=2), encoding="utf-8")
    result["forecast_artifact_sha256"] = sha256_file(forecast_path)
    result["prediction_csv_path"] = str(prediction_csv_path)
    (args.output_dir / "run_metadata.json").write_text(json.dumps(result, indent=2), encoding="utf-8")
    print(json.dumps({"run_id": args.run_id, "target_month": target_month, "prediction_count": len(predictions), "output_dir": str(args.output_dir)}))


if __name__ == "__main__":
    main()
