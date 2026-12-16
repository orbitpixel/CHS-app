# Cloudflare Container deployment (optional)

CHS App also supports Docker Compose on a conventional VPS. Cloudflare is an additional path: a Worker routes the canonical HTTPS hostname to one named Durable Object/Container. The existing Dockerfile serves the compiled React assets and Django on port 8000. The Container uses a basic instance (1 GiB memory), starts on demand and idles after two minutes. This limits initial complexity/cost; this is not high-availability architecture.

## Prerequisites

- Cloudflare Workers Paid account and a configured workers.dev subdomain, or a custom hostname already mapped to the Worker.
- External PostgreSQL with persistent storage, public TLS connectivity from Containers, a dedicated application database/user with migration privileges, and a certificate chain trusted by the system CA. Do **not** run Postgres or store application state on ephemeral container disk. Use an appropriate database region and backup policy.
- Node 22+, Docker for local packaging/deploy, or GitHub-hosted Actions with Docker. Review the paid plan/usage costs before activating anything.

See [Cloudflare Containers](https://developers.cloudflare.com/containers/), [deploy guide](https://developers.cloudflare.com/containers/guides/deploy/), [pricing](https://developers.cloudflare.com/containers/platform/pricing/), and [container secrets](https://developers.cloudflare.com/containers/examples/env-vars-and-secrets/).

## GitHub deployment (manual only)

1. Merge the installer and Cloudflare PRs. In repository Settings → Environments, create an environment named `cloudflare-production`. Configure required reviewers (if available on your GitHub plan); never expose credentials to untrusted pull requests.
2. Create these environment **secrets**, with a scoped Cloudflare API token permitted to deploy Workers/Containers and manage associated Durable Objects/registry resources as required by your account. Never commit actual values.
   - `CLOUDFLARE_ACCOUNT_ID`, `CLOUDFLARE_API_TOKEN`
   - `POSTGRES_HOST`, `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD`
   - `DJANGO_SECRET_KEY` (generate at least 50 random characters and reuse across deploys)
   - `CHS_SETUP_TOKEN` (optional; generate at least 32 random characters and use only on new installation)
3. Environment **variables**: `CHS_PUBLIC_HOST` (exact hostname, no scheme/path, e.g. `chs-app.YOUR-SUBDOMAIN.workers.dev`); optional `POSTGRES_PORT` (default 5432). The Worker name is `chs-app` in wrangler.jsonc. Configure a custom domain separately before using it.
4. GitHub Actions → **Deploy CHS App to Cloudflare** → Run workflow on main. Only set `enable_setup=true` for the initial private setup. It defaults to false. The workflow passes server config through temporary Worker secrets, deploys the Container/Worker, then deletes the temp file. It never runs automatically on a push.
5. Wait for provisioning; visit the exact HTTPS hostname. If starting the install wizard, restrict access to authorized operators (for example using Cloudflare Access on the custom domain), use your setup token and finish the install. The database lock prevents repeat setup. Re-run the workflow with enable_setup=false and remove the token from GitHub. Edge checks close the mutation routes even if an old Container is warm. Let the old instance stop or restart it from the dashboard for runtime secret rotation. Never use real resident records until production hardening and access review.
6. Verify `/api/v1/health/`, sign-in, HTTPS-only cookies, installation lock, and a restart against the same database. Check logs without logging credentials or setup data. First deployment may take several minutes. A 503 during startup can be normal; retry, do not reinstall an existing database.

For a manual local deployment instead, prepare a private JSON secrets file outside the repo (same eight CHS/Django/Postgres values as above, with setup token set to disabled unless needed), protect it with mode 600, authenticate Wrangler, install packages (`npm ci`), then run `npm run cloudflare:deploy -- --secrets-file /private/path/to/secrets.json`. Delete the temporary file when done. No credentials in shell history or source.

## Testing and operational boundaries
- `npm run test:cloudflare`: pure config/forwarding tests, no network/account.
- `npm run cloudflare:check`: Wrangler dry run, requires Docker to build the image but does not deploy. Normal PR CI also exercises PostgreSQL and the Docker CMS installation.
- Cloudflare Django settings require TLS with verified server hostname and public CA. The Worker removes user-supplied forwarding headers and sets the allowed public hostname and HTTPS; Django depends on this private proxy. No direct public HTTP origin.
- One named Container uses external PostgreSQL for sessions, tenant data, and installation lock. Docker migrations run before Gunicorn on cold start. Back up before upgrades; ensure migration compatibility before restarting. Do not assume a rollback of code reverses migrations.
- R2 is reserved for future private document storage; no bucket binding or upload feature yet. No Hyperdrive integration: Django connects using native PostgreSQL TLS. MFA/audit/rate limits and operational modules remain pending. The container path has not been deployed to a real Cloudflare account yet.
