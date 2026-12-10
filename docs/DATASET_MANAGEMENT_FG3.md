# FG.3 dataset management

Dataset Management is a private, local staging workflow. Uploaded CSV/XLSX files are copied to the Laravel local disk under a generated UUID filename and recorded in a JSON manifest at `storage/app/private/dataset-management/datasets.json`. The manifest is atomically replaced and contains no operational crime rows. There is no migration, Supabase write, model upload, or forecast-registry write in FG.3.

The validator maps required fields by normalized header names rather than column position. Required fields are incident date, geographic area, and crime classification. It accepts additional columns, does not require a 96-column workbook, rejects unknown classifications and malformed dates, and reports exact duplicate candidates and repeated blotter groups without silently discarding rows. Previews contain only row number, date, area, classification, duplicate status, and validation reasons.

The local Admin workflow now supports `uploaded`, `validating`, `validation_failed`, `ready_for_import`, `approved`, `processing_completed`, `processing_failed`, `import_completed`, `rejected`, and `discarded`. Approval, processing, and import remain explicitly controlled Admin actions; institutional records are stored in the authoritative database metadata store and local Admin records remain in the private manifest. `observed_records_only` is recorded so missing area-month coverage is not interpreted as confirmed zero incidents.

Configured limits are `DATASET_MAX_UPLOAD_KB`, `DATASET_MAX_RECORDS`, `DATASET_PREVIEW_ROWS`, and `DATASET_MAX_VALIDATION_ERRORS`. XLSX files are read as values only and macro-enabled workbooks are rejected. Original files remain private and are fingerprinted with SHA-256.

## FG.4 requirements

The Task 2 SQL preparation adds durable import provenance and monthly coverage tables for later review. Only reviewed `ready_for_import` data may be approved; staged uploads must never be treated as model-ready or release-authorized merely because validation succeeded. A subsequent task should add richer row-level rejection storage and operator dry-run presentation if required by the official CCPO format.
