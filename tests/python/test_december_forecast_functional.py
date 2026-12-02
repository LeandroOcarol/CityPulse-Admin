import importlib.util
import json
import unittest
from pathlib import Path

import joblib
import numpy as np
import pandas as pd


ROOT = Path(__file__).parents[2]
MODEL = ROOT / "storage/app/private/predictive-analytics/experimental-december-2026/six_month_random_forest_final_all_history.joblib"
INPUT = ROOT / "storage/app/private/predictive-analytics/reconstruction-audit/June_2026_candidate_features_rebuilt.csv"
ORIGINAL = ROOT / "storage/app/private/predictive-analytics/experimental-december-2026/experimental_december_2026_predictions.csv"
METADATA = ROOT / "storage/app/private/predictive-analytics/experimental-december-2026/six_month_evaluation.json"


def forecast_module():
    spec = importlib.util.spec_from_file_location("six_month_forecast", ROOT / ".codex/experiments/six_month_forecast.py")
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


class DecemberForecastFunctionalTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.forecast = forecast_module()
        cls.model = joblib.load(MODEL)
        cls.inputs = pd.read_csv(INPUT)
        cls.original = pd.read_csv(ORIGINAL)
        cls.metadata = json.loads(METADATA.read_text(encoding="utf-8"))
        cls.features = cls.inputs[cls.forecast.FEATURE_COLUMNS]

    def test_artifact_pipeline_and_schema_are_compatible(self):
        self.assertEqual(type(self.model).__name__, "Pipeline")
        self.assertEqual(type(self.model.named_steps["classifier"]).__name__, "RandomForestClassifier")
        self.assertEqual(self.model.named_steps["classifier"].n_estimators, 500)
        self.assertEqual(list(self.model.classes_), ["High", "Low", "Medium"])
        self.assertEqual(self.model.n_features_in_, len(self.forecast.FEATURE_COLUMNS))

    def test_input_coverage_and_target_alignment(self):
        self.assertEqual(len(self.inputs), 80)
        self.assertEqual(self.inputs["barangay"].nunique(), 80)
        self.assertEqual(set(self.inputs["feature_month"]), {"2026-06"})
        self.assertEqual(set(self.inputs["month_number"]), {6})
        self.assertEqual(set(self.original["prediction_for_month"]), {"2026-12"})
        self.assertEqual((2026 - 2026) * 12 + 12 - 6, 6)
        self.assertFalse(self.features.isna().any().any())
        self.assertTrue(np.isfinite(self.features.select_dtypes(include=[np.number])).all().all())

    def test_predictions_probabilities_and_repeatability(self):
        prediction_a = self.model.predict(self.features)
        probability_a = self.model.predict_proba(self.features)
        prediction_b = self.model.predict(self.features)
        probability_b = self.model.predict_proba(self.features)
        self.assertTrue(set(prediction_a).issubset({"Low", "Medium", "High"}))
        self.assertTrue(np.array_equal(prediction_a, prediction_b))
        self.assertTrue(np.array_equal(probability_a, probability_b))
        self.assertTrue(np.all(probability_a >= 0))
        self.assertTrue(np.all(probability_a <= 1))
        self.assertTrue(np.allclose(probability_a.sum(axis=1), 1.0))
        self.assertTrue(np.array_equal(prediction_a, np.array([self.model.classes_[i] for i in probability_a.argmax(axis=1)])))

    def test_matches_preserved_experimental_output(self):
        prediction = self.model.predict(self.features)
        probability = self.model.predict_proba(self.features)
        original = self.original.set_index("barangay").loc[self.inputs["barangay"]]
        self.assertTrue(np.array_equal(prediction, original["predicted_risk_level"].to_numpy()))
        for index, class_name in enumerate(self.model.classes_):
            self.assertTrue(np.allclose(probability[:, index], original[f"prob_{class_name.lower()}"].to_numpy(), atol=0.00051))

    def test_experimental_release_label_is_preserved(self):
        self.assertEqual(self.metadata["model_id"], "CityPulse-RF-six-month-experimental-202612")
        self.assertTrue(set(self.original["experimental"]) == {True})
        self.assertTrue(all("experimental" in value for value in self.original["model_id"]))
        self.assertNotIn("approved", self.original.columns)


if __name__ == "__main__":
    unittest.main()
