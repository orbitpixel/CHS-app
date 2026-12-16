# Install CHS App (self-hosted)

This first release provides a CMS-style installer with a private first-run browser wizard. It requires Docker Engine and the Compose v2 plugin (or Python/Django, PostgreSQL and Node for manual setup). PHP-only shared hosting is not supported.

## 1. Configure the private server

Clone the repository or download its source ZIP and enter the project directory. Keep the initial setup port bound to loopback; use an SSH tunnel for a remote server. Do not expose the installer or its HTTP mode to the internet.

```sh
cp .env.example .env
chmod 600 .env
# Run separately three times; assign each different generated value in .env:
python3 -c "import secrets; print(secrets.token_urlsafe(48))"
```

Set DJANGO_SECRET_KEY (at least 50 characters), POSTGRES_PASSWORD and CHS_SETUP_TOKEN (at least 32 characters) to separate generated values. Keep the token private. Never paste server credentials into a public issue, client bundle or URL.

```sh
docker compose up -d --build
docker compose logs -f app
```

The entrypoint checks/applies migrations before serving the application. PostgreSQL data is stored in the named volume. Do not run `docker compose down -v` unless you intend to destroy the data. For a remote server, use `ssh -L 8080:127.0.0.1:8080 user@server` and open http://127.0.0.1:8080 on your own computer.

## 2. Browser wizard

Open http://localhost:8080/install/ (the homepage also detects first-run mode).

1. **System check:** enter the setup token. Django verifies connectivity and applied migrations against the server-configured database.
2. **Society settings:** enter application name, first society name/identifier, time zone and currency.
3. **Administrator:** enter email and a strong password. The installer creates the platform superuser and explicitly grants society-admin membership for the initial society.
4. **Complete:** creation and lock occur in a single database transaction. Continue to sign in.

The check and completion endpoints require the private token and CSRF. Database credentials stay in the server environment instead of being sent to a web form; the wizard never initiates arbitrary remote database connections. A pre-existing account or society prevents takeover. The persistent database lock prevents reruns, even after service restarts. On successful installation, clear CHS_SETUP_TOKEN in .env and run `docker compose up -d app`. Do not reset the lock to perform upgrades.

## 3. Upgrades, backups and HTTPS

Back up and test restoration of PostgreSQL before updates. Pull/review a new release, then run `docker compose up -d --build`. The migration entrypoint upgrades the schema without reinstalling. Backups and updates are currently operator-managed, not browser controls.

For public service, configure a trusted HTTPS reverse proxy in front of the loopback port; it must discard client-supplied forwarding headers and set X-Forwarded-Proto itself. Use config.settings.production, the exact public domain as DJANGO_ALLOWED_HOSTS, https origin in DJANGO_CSRF_TRUSTED_ORIGINS, and DJANGO_TRUST_PROXY=1 only with that trusted proxy. Set CHS_SETUP_TOKEN empty. HTTP selfhost settings are explicitly for local setup only.

MFA, rate limiting, comprehensive audit and recovery tooling, operational modules and security review remain prerequisites before a real-customer public launch. No public deployment is part of this change.

## 4. Manual developer setup

Use the README local setup with config.settings.dev, set a private CHS_SETUP_TOKEN and run migrations. Start Vite and the Django dev server; open the Vite URL. SQLite is supported only for developer tests. The CLI createsuperuser path remains available if you prefer not to enable the wizard.
