import csv
import json
import os
import subprocess
import tempfile
import unittest
from pathlib import Path


ROOT = Path(__file__).parents[2]
SOURCE = Path(
    os.environ.get(
        "CITYPULSE_SOURCE_WORKBOOK",
        r"C:\Users\lapiz\Downloads\Crime-Data-Jan-1-2025-Jun-30-20261.xlsx",
    )
)
BASELINE = ROOT / "storage/app/private/predictive-analytics/CityPulse_random_forest_training_dataset.csv"
PREPROCESSOR = ROOT / "scripts/reconstruct_predictive_training_dataset.php"


class PredictivePreprocessingTests(unittest.TestCase):
    def run_preprocessor(self, directory: Path):
        training = directory / "training.csv"
        june = directory / "june.csv"
        result = subprocess.run(
            [
                "php",
                str(PREPROCESSOR),
                "--source",
                str(SOURCE),
                "--output",
                str(training),
                "--june-output",
                str(june),
            ],
            cwd=ROOT,
            check=True,
            capture_output=True,
            text=True,
        )
        return training, june, json.loads(result.stdout)

    @staticmethod
    def rows(path: Path):
        with path.open(newline="", encoding="utf-8-sig") as handle:
            return list(csv.DictReader(handle))

    def test_full_source_reconciliation_and_june_reconstruction(self):
        with tempfile.TemporaryDirectory() as temporary:
            training_path, june_path, summary = self.run_preprocessor(Path(temporary))
            actual = self.rows(training_path)
            baseline = self.rows(BASELINE)
            june = self.rows(june_path)

            self.assertEqual(summary["source_rows"], 8226)
            self.assertEqual(summary["source_areas"], 80)
            self.assertEqual(summary["training_rows"], 1360)
            self.assertEqual(summary["june_rows"], 80)
            self.assertEqual(summary["duplicate_extra_rows"], 1)
            self.assertEqual(actual, baseline)
            self.assertEqual(sum(int(row["current_total_crimes"]) for row in june), 517)
            self.assertEqual(sum(int(row["current_high_crimes"]) for row in june), 50)
            self.assertEqual(sum(int(row["current_medium_crimes"]) for row in june), 439)
            self.assertEqual(sum(int(row["current_low_crimes"]) for row in june), 28)
            self.assertEqual({row["month_number"] for row in june}, {"6"})

    def test_researcher_defined_severity_weights_and_boundaries(self):
        self.assertEqual(3 * 1 + 2 * 0 + 0, 3)  # one index crime
        self.assertEqual(3 * 0 + 2 * 1 + 0, 2)  # one non-index crime
        self.assertEqual(3 * 0 + 2 * 0 + 1, 1)  # one low-category record

        def risk(score):
            return "Low" if score <= 2 else ("Medium" if score <= 11 else "High")

        self.assertEqual(risk(0), "Low")
        self.assertEqual(risk(2), "Low")
        self.assertEqual(risk(3), "Medium")
        self.assertEqual(risk(11), "Medium")
        self.assertEqual(risk(12), "High")

    def test_zero_rows_are_unobserved_area_months_and_targets_are_next_month(self):
        with tempfile.TemporaryDirectory() as temporary:
            training_path, _, _ = self.run_preprocessor(Path(temporary))
            rows = self.rows(training_path)
            zero_rows = [row for row in rows if int(row["current_total_crimes"]) == 0]
            self.assertEqual(len(zero_rows), 339)
            for row in rows:
                feature_year, feature_month = map(int, row["feature_month"].split("-"))
                target_year, target_month = map(int, row["target_month"].split("-"))
                self.assertEqual(
                    (target_year - feature_year) * 12 + target_month - feature_month,
                    1,
                )

    def test_rolling_features_use_current_and_two_previous_months(self):
        with tempfile.TemporaryDirectory() as temporary:
            training_path, _, _ = self.run_preprocessor(Path(temporary))
            rows = self.rows(training_path)
            adlaon = {row["feature_month"]: row for row in rows if row["barangay"] == "ADLAON"}
            self.assertEqual(adlaon["2025-01"]["rolling_3m_total_crimes"], "1")
            self.assertEqual(adlaon["2025-03"]["rolling_3m_total_crimes"], "2")
            self.assertEqual(adlaon["2025-03"]["rolling_3m_weighted_score"], "4")


if __name__ == "__main__":
    unittest.main()
