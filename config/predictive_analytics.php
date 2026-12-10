<?php

return [
    'python_executable' => env('CITYPULSE_PYTHON_EXECUTABLE', base_path('.venv/Scripts/python.exe')),
    'forecast_script' => env('CITYPULSE_FORECAST_SCRIPT', base_path('scripts/generate_monthly_forecast.py')),
    'training_feature_path' => env('CITYPULSE_TRAINING_FEATURE_PATH', storage_path('app/private/predictive-analytics/reconstruction-audit/CityPulse_random_forest_training_dataset_rebuilt.csv')),
    'candidate_feature_path' => env('CITYPULSE_CANDIDATE_FEATURE_PATH', storage_path('app/private/predictive-analytics/reconstruction-audit/June_2026_candidate_features_rebuilt.csv')),
    'run_directory' => env('CITYPULSE_PREDICTIVE_RUN_DIRECTORY', storage_path('app/private/predictive-analytics/monthly-runs')),
    'timeout_seconds' => (int) env('CITYPULSE_PREDICTIVE_TIMEOUT_SECONDS', 900),
    'timezone' => 'Asia/Manila',
];
