# Architecture

Browser → Worker HTTPS routes → D1 prepared statements. Bootstrap CSS, jQuery and progressive setup JS are static assets. HTML is rendered by the Worker with escaped user input. D1 is the durable source of truth; no in-memory session dependency.

Routes: GET / (dashboard or login), GET/POST /install (first-run only), POST /login and /logout, POST /select-society (active membership required), GET/POST /admin (platform administrator only). Future REST API routes will use the same authorization and tenant scoping.

D1 relationships: users 1:N memberships N:1 societies; memberships 1:N membership_roles; users 1:N sessions (optional selected society); installation singleton; login_attempts keyed by HMAC of client IP. Schema initialization and first administrator creation are one D1 batch. Primary keys use random UUIDs, secrets never live in SQL. Future business records must include society_id and tenant-scoped access checks.
