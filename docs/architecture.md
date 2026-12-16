# Architecture decision record — initial Phase 1 increment
- React/TypeScript/Vite/Tailwind, modular Django REST Framework, PostgreSQL. SQLite is only a development fallback.
- Same-origin cookie session authentication; login/logout require CSRF (including anonymous login). Frontend has no tokens in local storage.
- User (global) -> Membership (society-scoped) -> MembershipRole (fixed role codes). Society state and membership state both checked. Only active membership grants API visibility; platform superuser has no automatic tenant API bypass.
- Fixed role enum is an initial simplification of the SRS Role table; later permission mapping must remain explicit and scopes enforced at object/query level. No role mutation API yet. Trusted Django admin used for synthetic bootstrap.
- All future tenant resources must use tenant-scoped querysets and validate related tenant IDs before writes. Never rely on UI role filtering.
- Routes (trailing slash): GET /api/v1/health/, GET /api/v1/auth/csrf/, POST /api/v1/auth/login/, POST /api/v1/auth/logout/, GET /api/v1/me/, GET /api/v1/me/societies/, GET /api/v1/societies/{uuid}/.
- Status: session auth denies unauthenticated DRF requests with 403; inaccessible society returns 404. Full consistent SRS error envelope and pagination are deferred. Login error response is generic.
- Before pilot: add MFA, login throttling, audit events, invite/password reset flow, tenant-scoped admin operations, role assignment policy, production deployment checks, backups, monitoring, privacy review, accessibility and end-to-end tests.
- Next: building/unit/occupancy models and APIs, admin resident onboarding, tenant-safe tests. Billing only after charging rules confirmed. No real data.

## CMS install decision
- Operator configures PostgreSQL and token through environment; a browser wizard checks schema readiness and configures the first society and superuser. No arbitrary database connection or credential writes from the browser.
- Installer row and tenant creation use an atomic transaction and PostgreSQL row lock. Existing data prevents takeover. Disable token after setup. Docker binds HTTP to loopback; use production settings and trusted HTTPS reverse proxy for public service.
