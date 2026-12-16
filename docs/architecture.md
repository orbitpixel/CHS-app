# Architecture

Browser → Worker HTTPS routes → D1 prepared statements. Bootstrap CSS and jQuery are static assets. HTML is server-rendered with escaped user input. D1 is the durable source of truth.

Routes: GET / (dashboard or login), POST /login and /logout, POST /select-society (active membership required), GET/POST /admin (platform administrator only). GET /install is a legacy redirect only; POST /install is rejected. There is no public installer.

D1 relationships: users 1:N memberships N:1 societies; memberships 1:N membership_roles; users 1:N sessions (optional selected society); legacy initialization singleton; login_attempts keyed by HMAC of client IP. The first administrator is provisioned only after matching operator-configured Worker credentials in the normal login form, and only for a completely empty database. The singleton and D1 batch prevent repeat or concurrent initialization. Existing records and password hashes are preserved. Future business records must include society_id and tenant-scoped access checks.
