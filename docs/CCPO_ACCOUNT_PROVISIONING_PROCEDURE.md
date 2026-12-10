# CCPO Account Provisioning Procedure

This procedure is prepared for a future authorized administrator. It does not provision an account and contains no credentials.

1. Confirm institutional authorization and the named Cebu City Police Office personnel account.
2. Confirm the Supabase Auth email identity through the approved administrator workflow.
3. Create or invite the Auth user using the Supabase dashboard/approved identity process; do not accept a role from a public registration form.
4. Insert or update the corresponding `public.profiles` row only through the approved administrator SQL/operator workflow, setting `role='ccpo'` and `is_active=true`.
5. Verify the role-protection trigger and profile constraints before activation.
6. Confirm the account can authenticate at `/ccpo/login` only when `CITYPULSE_PORTAL_MODE=ccpo`.
7. Confirm the same account receives 404 for `/admin/login` in CCPO mode and 403/redirect when attempting Admin routes in Admin mode.
8. Confirm the account can access only its own submission history and cannot access tourist profiles, locations, trip history, incidents/evidence, geofences, alerts, or forecast publication controls.
9. Record the provisioning operator, date, authorization reference, role, and deactivation contact in the institution’s approved administrative record.

Deactivation is performed by an authorized administrator setting `profiles.is_active=false` through the protected backend workflow. The application revalidates the trusted profile for protected requests and invalidates sessions when the role or activation state no longer matches.
