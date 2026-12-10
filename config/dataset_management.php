<?php

return [
    'disk' => env('DATASET_MANAGEMENT_DISK', 'local'),
    'metadata_store' => env('DATASET_MANAGEMENT_METADATA_STORE', 'manifest'),
    'metadata_connection' => env('DATASET_MANAGEMENT_METADATA_CONNECTION'),
    'manifest' => env('DATASET_MANAGEMENT_MANIFEST', 'dataset-management/datasets.json'),
    'upload_directory' => env('DATASET_MANAGEMENT_UPLOAD_DIRECTORY', 'dataset-management/uploads'),
    'max_upload_kb' => (int) env('DATASET_MAX_UPLOAD_KB', 51200),
    'max_records' => (int) env('DATASET_MAX_RECORDS', 100000),
    'max_preview_rows' => (int) env('DATASET_PREVIEW_ROWS', 50),
    'max_validation_errors' => (int) env('DATASET_MAX_VALIDATION_ERRORS', 200),
    'allowed_extensions' => ['csv', 'xlsx'],
];
