-- REVIEW ONLY. Run after an approved migration in an isolated database first.
SELECT to_regclass('public.temporal_heatmap_releases') IS NOT NULL AS releases_present,
       to_regclass('public.temporal_heatmap_release_cells') IS NOT NULL AS cells_present;
SELECT relrowsecurity FROM pg_class WHERE oid IN ('public.temporal_heatmap_releases'::regclass, 'public.temporal_heatmap_release_cells'::regclass);
