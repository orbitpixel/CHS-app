# CHS App — PHP / MySQL Edition

Cooperative Housing Society Application. A traditional shared-hosting-compatible CMS foundation built with plain PHP, MySQL, Bootstrap CSS and jQuery. No Docker, Node/npm build, React, Python, Django, PostgreSQL or Cloudflare Containers required.

## Requirements
- PHP 8.2+ with PDO MySQL and session support (PHP 8.3+ recommended).
- MySQL 8.0+ (InnoDB); MariaDB compatibility is not yet verified.
- Apache or another PHP-capable web server, SSL certificate, pre-created database and limited database user. Cloudflare may proxy DNS/HTTPS, but cannot execute this PHP app on Free Workers or Pages.
- Bundled Bootstrap 5.3.9 and jQuery 3.7.1; no external CDN or dependency installation.

## Install on shared hosting
1. Upload the application directory to hosting, keeping **app/** and **config/** outside the public document root. In cPanel/Enhance or your host, point the domain/subdomain document root to the repository's **public/** directory. Do not serve the repository root. For an existing public_html deployment, place private folders one directory above public_html and deploy only the contents of public/ there; adjust the require paths if your directory layout differs.
2. Create a new MySQL database and user with schema-creation and data privileges limited to that database. Do not use the root database account.
3. Copy `config/config.example.php` to `config/config.local.php` (owner-readable only); populate database details. Generate **separate** private application and setup tokens:
   ```sh
   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
   ```
   Run twice, or use a secure password generator. Leave allow_local_http false. Remote databases require a trusted MySQL CA file on the server. Never commit this config or share tokens.
4. Open your HTTPS domain or `/install.php`. The installer checks database connectivity, accepts the setup token, collects the first society and administrator details, creates tables and locks installation. If interrupted before records are committed, retry with the same empty database; if data exists, setup refuses takeover.
5. Sign in. Clear the setup token in the private config after successful installation. Keep the database and secure configuration backed up.
6. Open **Administration** as platform administrator to add a society and grant membership to existing/new users. For a new account, communicate its password securely; password reset/invitation workflow is a future feature.

For local development only, set allow_local_http=true and run `php -S 127.0.0.1:8080 -t public`. Never expose the development server.

## What is implemented
Installer authorization and CSRF, MySQL transaction + advisory lock, email/password hashing, database-backed login attempt throttling, HTTP-only sessions, society membership/role isolation, platform administration for society creation and membership grants, responsive Bootstrap styles and enhanced jQuery setup flow. Native PHP/MySQL CI uses a disposable database, no Docker.

## Scope and safety
This replaces the previous technical foundation, not all nine operational modules. Full resident/property/billing/complaints/notices/visitors/facilities/staff/reports, complete role policies, account recovery/MFA, role revocation management, audit logs, privacy review, backups/upgrades UI and production safeguards remain follow-ups. Do not use real resident or payment data before security review. The SRS features remain the target, but its earlier React/Python architecture is superseded; no automatic data migration from old PostgreSQL or SQLite environments. Back up any actual legacy data before replacing an installation.

See [architecture](docs/architecture.md) and vendor licenses under docs/licenses/.
