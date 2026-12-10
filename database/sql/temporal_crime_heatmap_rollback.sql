-- NON-DESTRUCTIVE emergency disable; preserve releases and cells.
BEGIN;
REVOKE ALL ON public.temporal_heatmap_releases, public.temporal_heatmap_release_cells FROM anon, authenticated;
UPDATE public.temporal_heatmap_releases SET publication_status='withdrawn', withdrawn_at=now(), withdrawal_reason='Emergency temporal heatmap delivery disable', updated_at=now() WHERE publication_status='published';
COMMIT;
