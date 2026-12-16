# System history infrastructure

Phase 4 adds an append-only operational event ledger and a separate private account-change store. It does not add a history UI or synthesize events from existing mutable records.

## Deployment and dependencies

The additive migrations are `2026_12_16_000003_create_system_history_events.php` and `2026_12_16_000004_create_private_account_change_history.php`. The first depends on the existing `users` and `departments` tables. Its source type and source ID are descriptive idempotency references, not foreign keys, so it does not depend on the Phase 3 Admin account-change request table. The second depends on `users`. Both migrations are ordered after the Phase 3 migration, but remain structurally independent of its request table. These files were not executed as part of Phase 4 implementation.

## Writer and event data

`SystemHistoryWriter` is the sole application writer. Event types and detail keys are allowlisted; identity snapshots contain only ID, name, employee ID, username, role, and active status. Department snapshots contain ID, name, code, and active status. Free-text reasons, message subjects and bodies, email addresses, credentials, password hashes, tokens, and session values are excluded. Password changes remain private metadata and are not sent to the system ledger.

The writer requires an authenticated actor or an explicit system identity, a persisted source record for idempotency, and an active transaction. Event timestamps are stored in UTC. Application presentation can convert them to Asia/Manila. The unique deduplication key makes retries for a source transition return the original event. Workflows must write the event in the same transaction as the underlying operation.

Current instrumentation covers staff and governance audit actions through `StaffGovernanceAudit`, department create/update/activation, message creation/recipient/read/acknowledgment/archive transitions, and CR permission grant/revocation. Governance audit bridging uses a strict allowlist and does not copy audit reasons. No unsupported historic events are backfilled.

## Private account history

Profile and password self-changes are stored in `private_account_change_history`, separately from `system_history_events`. Only safe profile before/after fields and a boolean password-change marker are accepted. Owners retain their private history; existing active Super Admin cross-account authorization remains unchanged; Admins cannot view another user's private self-events. The protected history endpoint combines legacy private self-event audit rows with new private rows, preserving historical access without moving or duplicating old events into the operational ledger.

## Append-only limits

Models reject ordinary update and delete operations, and PostgreSQL/SQLite triggers reject row mutation and deletion. Foreign-key `ON DELETE SET NULL` can clear a reference while immutable snapshots remain. These safeguards protect against ordinary application behavior and accidental direct SQL. A database owner or sufficiently privileged administrator can alter schema objects, disable or replace triggers, or otherwise tamper with the database; this design is not absolute tamper-proof storage.

## Viewing and audience rules

Phase 5 exposes the ledger through authenticated `system-history.index` and `system-history.show` routes. Both routes use the `view-system-history` gate and start from `SystemHistoryAccess::queryFor()`, which applies `SystemHistoryEvent::visibleTo()` before filters, pagination, or detail lookup.

- Super Admins can view system-wide operational and governance events.
- Admins can view system-wide operational events, plus their own Admin account-change request submissions. Super Admin promotion/recommendation decisions and Admin change approval/rejection/stale outcomes are excluded from Admin results.
- Customer Relations accounts can view real events attributed to the canonical Customer Relations department in department and CR permission domains, plus transfers into the current department. No CR review events are generated until real review transactions exist.
- Department Staff can view department lifecycle events attributed to their current department, plus transfers into that department. In the canonical Customer Relations department, CR permission events are additionally included only while the current `department_events` grant is active. Other staff identity and governance events remain unavailable to Department Staff.

Department transfers are attributed to the destination department in `department_id`. Staff in the destination department may see the transfer and its immutable previous/new department labels; staff in the former department do not receive the event through their department-scoped query. This uses current membership for access while preserving the original event attribution in snapshots.

Filters, search, pagination, dashboard feeds, and event detail lookup all operate on the authorized query. Unauthorized event IDs return 404. Admin and Super Admin can filter actors and subjects; CR and Department Staff receive only department choices in their authorized scope. The general event interface never reads private account history. Private history remains a separate owner/Super Admin feature.
