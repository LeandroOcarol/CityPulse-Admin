<?php

return [
    'default_period' => 'all',
    'timezone' => 'Asia/Manila',
    // Fail closed until the new, explicitly versioned methodology evidence is
    // installed and independently verified. This is not the legacy generator.
    'methodology_verified' => env('CITYPULSE_TEMPORAL_METHODOLOGY_VERIFIED', false),
    'methodology_evidence_path' => env('CITYPULSE_TEMPORAL_METHODOLOGY_EVIDENCE_PATH', ''),
    'methodology_evidence_sha256' => env('CITYPULSE_TEMPORAL_METHODOLOGY_EVIDENCE_SHA256', ''),
    'methodology_version' => 'cebu-utm51n-250m-v1',
    'grid_crs' => 'EPSG:32651',
    'grid_size_meters' => 250,
    'grid_origin_easting' => 500000.0,
    'grid_origin_northing' => 1100000.0,
    'require_verified_boundary' => true,
    'minimum_cell_weight' => 5,
];
