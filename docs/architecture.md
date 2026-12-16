# Architecture

Browser → Worker HTTPS routes → D1 prepared statements. Bootstrap CSS and jQuery are static assets. HTML is server-rendered with escaped user input. D1 is the durable source of truth.

Routes: GET / (dashboard or login), POST /login and /logout, POST /select-society (active membership required), GET/POST /admin (platform administrator only). GET /install is a legacy redirect only; POST /install is rejected. There is no public installer.

D1 relationships: users 1:N memberships N:1 societies; memberships 1:N membership_roles; users 1:N sessions (optional selected society); legacy initialization singleton; login_attempts keyed by HMAC of client IP. The first administrator is provisioned only after matching operator-configured Worker credentials in the normal login form, and only for a completely empty database. The singleton and D1 batch prevent repeat or concurrent initialization. Existing records and password hashes are preserved. Future business records must include society_id and tenant-scoped access checks.


Operational routes GET/POST /visitors (society_admin or security) and GET/POST /staff (society_admin). The selected active society is resolved on the server, and record lookups and mutations include its ID. Forms also include the society ID to detect stale tabs. Both modules use the existing session and CSRF protections.

Migration 0002 adds chs_visits and chs_staff, with society foreign keys and actor user IDs. Visitor checkout is conditional on a still-open record. Staff status is reversible instead of deleting staff. Dates are stored as Unix seconds and formatted in the society time zone. Directory roles are independent of authentication memberships. No existing schema or user data is altered.

GET/POST /properties and /residents require society_admin membership. Migration 0003 creates chs_units, chs_residents, chs_unit_residents and chs_visit_units. Composite foreign keys enforce society identity for unit/resident relationships; one active assignment per resident/unit pair is enforced by a partial unique index. Active links determine ownership counts and occupancy; ended links remain historical. Status deactivation is guarded by the absence of current links. Visitor arrivals optionally create a unit association in the same transaction as the arrival and retain a text snapshot. Existing visit rows stay unchanged. Property/resident profile registration is independent of user login permissions.
