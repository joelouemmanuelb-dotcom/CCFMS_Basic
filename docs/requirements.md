# CCFMS_Basic Requirements

## Accounts and submission channels

- Customers do not register or log in. They submit cases through a public page and later access case details only through a unique secure access link or token; a ticket number is never authorization.
- Staff use authenticated accounts created and managed only by Super Admin. No public staff registration is provided.
- Public customer submissions capture the customer's own identity and contact information.
- A separate staff-only submission channel is available to all active staff roles for recording cases received through Facebook, phone, walk-in visits, or other sources.
- A staff-encoded case keeps the customer/complainant, authenticated staff encoder, and submission source as distinct values. The staff encoder must never be represented as the customer.

## Department routing

- A wrong department selection does not block submission. The ticket is initially accepted by the selected department and flagged for department review; it is not silently rerouted.
- Authorized staff can transfer a ticket to the correct department with a required reason.
- Preserve the original department, destination department, staff actor, transfer timestamp, receiving acknowledgment, original submission, and complete transfer history.
- Department transfers are distinct from Customer Relations (CR) report-review returns and do not reset the original SLA start time.

## CR review and report revisions

- CR reviews department submissions and Resolution Reports. When information is missing or inadequate, CR returns the report with specific feedback and required corrections.
- CR can send or resend correction requests. Department staff review feedback, revise, and resubmit; CR may approve or return each revision again.
- Preserve every submitted report version, review decision, and feedback. Record who submitted, returned, revised, resubmitted, and approved each version in chronological order.
- A CR return for revision is distinct from a department transfer. CR must not silently rewrite a department's report.

## Approved business-hours requirement

These operating hours are the authoritative future requirement for business-hours calculations:

- Monday through Friday: 8:00 AM to 5:00 PM.
- Saturday: 7:00 AM to 12:00 PM.
- Sunday: closed.
- Timezone: Asia/Manila.
- Holidays are excluded from working-time calculations.
- Each day's operating period is continuous.

This requirement is recorded for a later phase. The escalation engine and schedule configuration are outside the current design-system and department-management phase.
