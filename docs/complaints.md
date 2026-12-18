# Complaint management
Approved flat owners can file complaints with a subject, category, priority, description and one optional PDF/JPEG/PNG attachment (up to 5 MB), then view their own complaint history. Admin and Manager can list complaints in their selected society, assign active maintenance staff, set priority and status, and provide resolution notes. The staff assignment is a record, not a maintenance staff login or notification.

Lifecycle: Open → In progress → Resolved. The owner can accept the resolution and close the complaint (optional 1–5 rating and feedback), or reopen it with a reason. Management can reopen a resolved complaint with a note. Closed complaints are immutable. Every update is recorded with actor, status, time and note; all notes are visible to the owner. Attachments are served as authenticated downloads, not public files.

The dashboard shows the number of unresolved complaints. The three complaint tables are created by the existing additive migration, retaining all existing records. Security, pending/revoked owners and other societies cannot access complaints.

Navigation cleanup: Resident Management opens the Flat Owners tab; Tenants and the legacy resident directory are still accessible from its tabs. Reports and recurring settings remain linked from Maintenance Billing. Society switching is shown only if needed. No functional endpoints or resident records have been deleted.
