-- Isolated PostgreSQL/PostGIS fixture extension for the consent rehearsal.
-- Run this file in a new database, then the migration and verification.

-- Supply the existing isolated Laravel fixture as psql variable authorization_fixture.
\i :authorization_fixture

INSERT INTO auth.users(id, email)
VALUES
    ('00000000-0000-4000-8000-000000000010', 'group4-1'),
    ('00000000-0000-4000-8000-000000000011', 'group4-2'),
    ('00000000-0000-4000-8000-000000000012', 'group4-3'),
    ('00000000-0000-4000-8000-000000000013', 'group4-4'),
    ('00000000-0000-4000-8000-000000000014', 'group5-1'),
    ('00000000-0000-4000-8000-000000000015', 'group5-2'),
    ('00000000-0000-4000-8000-000000000016', 'group5-3'),
    ('00000000-0000-4000-8000-000000000017', 'group5-4'),
    ('00000000-0000-4000-8000-000000000018', 'group5-5');

INSERT INTO public.profiles(id, role, is_active)
SELECT id, 'tourist', true
FROM auth.users
WHERE id >= '00000000-0000-4000-8000-000000000010'
  AND id <= '00000000-0000-4000-8000-000000000018';

INSERT INTO public.geofence_zones(zone_id, zone_name, center, radius_meters)
VALUES (
    2,
    'Synthetic five-person zone',
    extensions.ST_SetSRID(extensions.ST_MakePoint(123.95, 10.35), 4326)::extensions.geography,
    1000
);

-- The imported fixture already contains an explicit pre-migration location
-- for account 00000000-0000-4000-8000-000000000001.
