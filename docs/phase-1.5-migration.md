# Phase 1.5 staff department migration

The revised policy requires departments for Admin and Department Staff accounts, and assigns Customer Relations accounts to the canonical Customer Relations department. The migrations preserve account identities, passwords, governance history, and department records.

For an existing PostgreSQL database, take the normal verified backup and apply the migrations during the deployment window. `000000_relax_legacy_staff_department_check` removes the old role/department check. **`000001_add_customer_relations_department_marker` adds `departments.is_customer_relations`**, which is the column currently missing in Supabase. `000002_provision_customer_relations_department` safely provisions/reuses Customer Relations and assigns existing CR accounts to it. This makes the new application model query safe. `000003_enforce_staff_department_rules` validates existing assignments and installs final constraints. If Admin or Department Staff rows have no department, it stops with their user IDs and does not invent assignments. Assign the correct existing department through Staff Management, then rerun the final migration.

From PowerShell, in the application directory, first inspect the configured database's migration state. Continue only when the earlier CCFMS migrations are already `Ran`:

```powershell
Set-Location 'C:\Users\Joelou Bioc\Herd\CCFMS_Basic\ccfms_basic'
herd php artisan migrate:status
herd php artisan down
herd php artisan migrate --path=database/migrations/2026_12_15_000000_relax_legacy_staff_department_check.php --force
herd php artisan migrate --path=database/migrations/2026_12_15_000001_add_customer_relations_department_marker.php --force
herd php artisan migrate --path=database/migrations/2026_12_15_000002_provision_customer_relations_department.php --force
herd php artisan up
```

Then run the final enforcement migration while the app is available. If its preflight reports user IDs, it has rolled back only that final migration; the marker column and canonical department remain in place. Use Staff Management to assign each listed Admin or Department Staff account to its correct active department. Do not infer or bulk-assign departments. Rerun the same enforcement command after those reviewed assignments:

```powershell
herd php artisan migrate --path=database/migrations/2026_12_15_000003_enforce_staff_department_rules.php --force
herd php artisan migrate:status
```

These commands use the connection configured for this app by Herd; verify `migrate:status` is showing the intended Supabase project before applying them. Do not use `migrate:fresh`, `migrate:refresh`, or `db:wipe`.

Provisioning reuses a unique department whose trimmed, case-folded name is `Customer Relations`. If multiple matches exist, the match is inactive, or code `CR` is occupied when creation is needed, the migration stops with a conflict report. It does not rename or recode an unrelated department. The canonical department is then protected from deactivation or identity changes.

The SQLite preparation migration rebuilds only the legacy `users` table definition when its inline role/department check blocks the new rules. It copies the existing columns and rows, restores identity indexes and registry triggers, and checks foreign keys before committing. Tests use the isolated in-memory SQLite connection from `phpunit.xml`; the production PostgreSQL database is never used by the test suite.
