# CHS App — Cloudflare Workers edition

A normal login-based cooperative housing society management application. Native JavaScript Worker, Cloudflare D1 (SQLite), HTML, Bootstrap CSS and jQuery. No Docker, PHP, MySQL, React, CMS installer or application server.

## Deploy from Cloudflare dashboard

1. In **Workers & Pages**, open the **chs-app** Worker and connect `orbitpixel/CHS-app` to production branch `main`.
2. Root directory: repository root. Build command: empty. Deploy command: `npx wrangler deploy`. Use Node 22 or later.
3. Keep non-production builds isolated from production D1 and secrets. Confirm **Settings → Bindings** contains D1 binding `DB` for the intended database. The committed Wrangler config targets the existing CHS database; change its UUID for other deployments.
4. In **Settings → Variables and Secrets**, retain the existing `CHS_AUTH_PEPPER` secret (random, at least 32 characters). For a completely empty database, add:
   - `CHS_ADMIN_EMAIL`: first administrator email (Secret recommended).
   - `CHS_ADMIN_PASSWORD`: unique strong initial password, minimum 12 characters (Secret).
   - `CHS_SOCIETY_NAME`: society display name (Text variable); defaults to Housing Society. Initial timezone/currency are Asia/Kolkata and INR.
5. Deploy or save changes to the Worker. Visit its HTTPS root URL. D1 tables are created idempotently. Sign in with the configured administrator credentials; the first successful sign-in atomically creates the administrator, society and membership. There is no public setup form or self-registration.
6. Once the first sign-in succeeds, remove the temporary `CHS_ADMIN_PASSWORD` and `CHS_ADMIN_EMAIL` secrets; the stored salted password hash is used on subsequent sign-ins. The old `CHS_SETUP_TOKEN` is no longer used and may be removed. Keep `CHS_AUTH_PEPPER` unchanged; existing password verification depends on it.
7. Use Administration to create additional societies and grant memberships.

Existing accounts, societies, password hashes, roles and sessions are preserved. Neither changing bootstrap credentials nor visiting the former installation route overwrites an existing administrator. `/install` redirects to the home page for old bookmarks.

Never commit real secrets or passwords. Use a password manager to generate the initial password and pepper separately.

## Local development

```sh
npm ci
cp .dev.vars.example .dev.vars
# Set local-only credentials and pepper in .dev.vars.
npm run dev
npm test
npm run check
```

Local D1 is separate from production. Initial schema is in `migrations/0001_initial.sql`; the Worker applies it only when the users table is absent. Do not edit deployed migrations. Add forward migrations and review/apply them on the relevant database (e.g. `npx wrangler d1 migrations apply DB --remote`) after backup. For a fresh local smoke test, use a disposable persistence directory and the test-only environment values from the CI workflow, then run `node tests/smoke.mjs`. Never run smoke tests against production.

## Security and scope

- HTTPS, same-origin POSTs, CSRF checks, opaque hashed D1 sessions, tenant membership and role checks, IP-based sign-in rate limiting.
- Passwords use salted HMAC-peppered PBKDF2-SHA256 (100,000 iterations). Review KDF and MFA before production. Free Workers CPU budgets may be insufficient for password operations; check actual CPU metrics.
- Login, platform account/society administration, visitor management, staff directory, property and resident management are implemented. Billing, complaint, notice board, facility and financial modules remain to be implemented.
- No PHP/MySQL data migration. Bundled Bootstrap and jQuery licenses are in docs/licenses.

## Visitors and staff

Navigate to a selected society on your dashboard. Society administrators can use both modules; security-role members can register visitors and check them out. Residents, maintenance-role members and other roles have no access to these operational records. Platform administrators must also have an appropriate active society membership.

- **Visitors:** name, optional phone, registered property or other free-text destination, purpose, arrival and departure times, search and status filters. Arrival/departure times use the society time zone for display. Checkout is one-time; historical records remain available.
- **Staff:** names, optional contact, security/maintenance department, optional shift, editing, deactivation/reactivation, search and status filters. Directory entries do not automatically create login accounts; use platform Administration to grant credentials and memberships.
- The additive D1 migration `0002_visitor_staff.sql` initializes the two new tables on the first authorized module access. It does not drop or change existing records. It may also be applied using the normal D1 migrations command. All reads/writes are society-scoped; changing societies invalidates old mutation forms.
- Visitor contact information is optional; access is restricted to authorized staff and administrators. No government ID or photos are collected. Establish an appropriate record retention/deletion policy before using with real residents and visitors; automated retention is not yet implemented.

## Properties and residents

Society administrators can register a unit by wing/building and flat or shop number, type and optional area. Each wing/unit combination is unique within a society. Create resident profiles with optional phone and email, then assign residents to active properties with their relationship (owner, tenant, family or other) and whether they occupy the unit. A resident can be linked to multiple units and a unit can have multiple residents. End an assignment to preserve its history and change ownership or occupancy. Occupancy reflects at least one current assignment marked as living there; non-resident ownership alone does not mark a flat occupied. Deactivation is blocked while current assignments remain.

The visitor register offers active property selection; linked arrivals retain the historical destination label and a unit reference. Security users see property labels only, not resident profiles. Free-text destinations remain available. No previous visitors are retroactively matched. Directory profiles do not create authentication accounts.

Migration `0003_property_residents.sql` is additive and applied on first authorized property, resident or visitor page access. It creates new tables and does not alter existing tables or records. No new bindings/secrets are needed. Review personal-data retention before production use; automated retention and resident self-service are future work.
