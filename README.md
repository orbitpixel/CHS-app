# CHS App — Cloudflare Workers edition

A CMS-style cooperative housing society management foundation. Native JavaScript Worker, Cloudflare D1 (SQLite), HTML, Bootstrap CSS and jQuery. No Docker, PHP, MySQL, React, or application server. Wrangler is a development/deployment tool only.

## Deploy from Cloudflare dashboard

1. In **Workers & Pages**, open the existing **chs-app** Worker (not a Pages project), connect `orbitpixel/CHS-app` to the production branch `main`.
2. Set root directory to the repository root, build command empty, deploy command `npx wrangler deploy`. Use Node 22 or later. Wrangler 4.174 is pinned in the lockfile.
3. Disable non-production branch builds/previews, or set up a separately isolated D1 database and secrets for previews. Do not use the production database for tests.
4. Deploy. Wrangler's automatic D1 provisioning will create or link the named database using the `DB` binding; verify **Settings → Bindings** lists it. If automatic provisioning fails due to permissions, create D1 database `chs-app-db` in the account and add its real UUID as `database_id` in the D1 config entry. The build identity needs Worker deployment and D1 provisioning access. No guessed UUID is committed.
5. Under the Worker **Settings → Variables and Secrets**, add two independent **Secret** values:
   - `CHS_SETUP_TOKEN`: a random string of at least 32 characters, entered in the browser installation wizard.
   - `CHS_AUTH_PEPPER`: a different random string of at least 32 characters; retain securely, never disclose or rotate casually (existing passwords depend on it).
   Generate each separately using a password manager or `openssl rand -hex 32`. Never commit these values.
6. Visit the Worker HTTPS URL. The four-step installation wizard checks the D1 binding, configures your application/society, creates the administrator, and initializes the database in one atomic D1 batch. Installation is blocked without secrets and locks after success. No manual SQL import is required for the initial install.
7. Sign in, open your society, or use Administration to create another society and explicitly grant memberships. Remove the setup token secret after successful installation if desired; retain the authentication pepper.

The Worker uses automatic resource provisioning (Wrangler 4.45+). If provisioning isn't available for your account, specify a real D1 database ID and deploy again. A Cloudflare-only deployment can use a workers.dev URL or a custom domain. Do not upload the source tree as Pages static assets.

## Local development

```sh
npm ci
cp .dev.vars.example .dev.vars
# Fill in both secret values.
npm run dev
npm test
npm run check
```

Local D1 is separate from production. The initial SQL schema lives in `migrations/0001_initial.sql`; it is used directly by the installer. Do not edit deployed migrations: future versions must add forward migrations, reviewed and applied on the relevant database, e.g. `npx wrangler d1 migrations apply DB --remote` after backing up the data. Initial migration SQL is idempotent and can also be applied before installation.

For a fresh local smoke test, start Wrangler using a disposable persistence directory and set the two test-only values from `tests/smoke.mjs`; run `node tests/smoke.mjs` in a separate terminal. Never run against production.

## Security and scope

- Server-rendered pages, same-origin POSTs, CSRF cookie/form validation, HTTPS in production, opaque hashed D1 sessions, explicit society memberships, role checks, and IP-based sign-in rate limit.
- Passwords: Web Crypto HMAC-peppered PBKDF2-SHA256 (100,000 iterations chosen for Workers compatibility). Strong independent secret and rate limit are required. Review KDF and MFA before production. Free Workers CPU budgets may be insufficient for password operations; check actual CPU metrics; a paid plan may be necessary. Local tests do not prove production CPU limits.
- The initial installer and platform account/society administration are implemented. Property, resident, billing, complaint, notice board, visitor, facility, staff and financial modules remain to be implemented.
- No existing PHP/MySQL data migration. Backup and plan import separately if any real data exists. No remote Worker deployment or D1 creation is performed by the GitHub PR itself.
- Bundled Bootstrap and jQuery licenses are under docs/licenses.
