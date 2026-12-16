# Phase 1.5 implementation status

## Implemented in this change

- Role-aware dashboard landing for Super Admin, Admin, Customer Relations, and Department Staff. Authenticated `/` routes to the dashboard; guest `/` routes to login.
- Login ignores and clears a previously stored `url.intended`, then resolves the current account's dashboard. Logout continues to invalidate the session and regenerate the CSRF token.
- Distinct Admin, Customer Relations, and Department Staff dashboard pages using real staff/department counts and explicit empty states for unavailable operational data. The existing Super Admin dashboard remains in place.
- Seven Customer Relations workspace routes and pages. Each route is server-authorized; Customer Relations can use the workspace, Admin and Super Admin can view its empty read-only surfaces, and ordinary Department Staff cannot.
- Explicit CR permission grants are limited to one workspace scope. Super Admin can manage eligible Department Staff grants system-wide; Admin can grant or revoke only for eligible CR Department Staff while assigned to canonical Customer Relations. Grants record the grantor, reason, scope, timestamps, and revocation details. Role changes, department transfers, and deactivation revoke active grants; each page checks its own scope against the user's current assignment.
- Admin staff editing cannot assign the `cr` role. That assignment remains a Super Admin governance action.
- Self-service profile and password controls are available to every active staff role.
- Internal Admin/Super Admin messages support direct and group recipients, announcements, priority, inbox and sent folders, search, unread filtering, read receipts, acknowledgment timestamps, and per-recipient archival. Message content is visible only to the sender and listed recipients. The schema retains records; archive does not delete them.
- Regression coverage was added or revised for role dashboards, stale intended URLs, account switching after logout, Customer Relations workspace access, and administrative message privacy and receipts.

## Existing functionality verified by source inspection

The existing implementation includes staff identity authentication, active-account middleware, Super Admin provisioning, staff management and governance requests, department management, canonical Customer Relations department marking, governance audit records, and Super Admin dashboard/profile pages. Existing account and department rules are enforced in the staff model, governance controller, database constraints, and department management screens.

## Outstanding Phase 1.5 gaps

- A unified activity history across operational records does not exist. The current audit history covers staff and governance actions only.
- Notifications for administrative actions affecting CR-managed work are not implemented. Phase 2 work records and workflows do not exist yet.
- Admin/Super Admin messaging currently provides an in-app unread count and message inbox. Email, push notifications, and message-edit version history are not implemented. Messages cannot be edited or deleted.
- The department dashboard has no operational assignment/history queries because ticket, task, and event models are Phase 2 dependencies.
- Dark-mode styling is not complete across the existing screens.
- Role-specific loading and data-fetch error states remain dependent on application-wide handling and were not exercised.

## Phase 2 dependencies

Customer submissions, tickets, assignments/transfers, completion submissions, Resolution Reports and revisions, CR review transactions, customer communication records, ticket-linked history, and escalation notifications remain outside this Phase 1.5 implementation. CR pages intentionally show empty states until those models and workflows are added. They do not create fake counts, records, decisions, or action controls.

## Migration and deployment

`2026_12_16_000000_create_admin_messages.php` creates the message and recipient tables. `2026_12_16_000001_create_customer_relations_permission_grants.php` creates the scoped permission grant history. Neither migration was **executed**. Deploy them through the normal controlled migration process after reviewing the target database and migration state. Do not run them against the configured production database as part of this change session. Existing department migrations remain subject to [phase-1.5-migration.md](phase-1.5-migration.md).

## Verification status

- PHP, Composer, and Herd are unavailable in the current shell. Laravel Boost setup, PHPUnit/Laravel tests, PHP syntax checks, and route inspection through Artisan could not be run. Test results: **not run; 0 passed, 0 failed, 0 assertions reported** (the count is unavailable, not a passing result).
- The added or replaced feature test names are `test_dashboard_routes_each_active_role_to_its_own_workspace`, `test_admin_dashboard_resolves_after_stale_super_admin_intended_url`, `test_login_discards_a_stale_unauthorized_destination_and_switches_account_context`, `test_customer_relations_workspace_pages_are_real_routes_and_department_staff_are_denied`, `test_each_staff_role_can_access_its_own_profile_and_password_controls`, `test_active_admins_and_super_admins_can_send_private_messages_and_recipients_get_receipts`, `test_private_messages_are_not_visible_to_nonrecipients_or_other_roles`, `test_department_membership_does_not_grant_cr_scopes_and_grant_is_narrow_and_revocable`, `test_admin_outside_customer_relations_cannot_grant_permissions_and_department_transfer_revokes_scope`, and `test_super_admin_can_manage_scoped_permissions_without_granting_the_cr_role`. The existing `test_admin_can_manage_ordinary_roles_and_departments_but_cannot_grant_privileged_roles` also now checks that Admin cannot assign the `cr` role.
- `npm.cmd run build`: passed with Vite 8.4.2. Vite emitted an optional `fontaine` package warning for optimized font fallbacks.
- `git diff --check`: passed.
- No migrations were run and no `.env` file was modified.
