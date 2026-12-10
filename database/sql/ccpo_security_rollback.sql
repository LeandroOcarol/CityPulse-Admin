-- REVIEW REQUIRED. Rollback only after reviewing current ACL/policy snapshots.
-- This file intentionally does not blindly restore broad grants. Reapply only
-- the exact privileges recorded by ccpo_security_preflight.sql.
BEGIN;
DO $$
BEGIN
    RAISE EXCEPTION 'Manual rollback required: restore reviewed ACLs/policies from the preflight snapshot; no blind privilege escalation is permitted';
END
$$;
ROLLBACK;
