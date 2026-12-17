# CHS App — XAMPP edition

A standalone plain PHP 8.2+ / MySQL or MariaDB / Bootstrap / jQuery housing society app. No Node, Docker, Cloudflare Worker, CMS installer or Composer is needed. The existing Cloudflare edition stays separate.

## Windows XAMPP installation

1. Copy this entire `xampp` directory to `C:\xampp\htdocs\chs-app`. Start Apache and MySQL in XAMPP Control Panel.
2. Visit http://localhost/phpmyadmin/ and create database `chs_app` with collation `utf8mb4_unicode_ci`. No SQL import is required. A fresh XAMPP installation commonly uses root with no password; this config is accepted only on loopback. Prefer a dedicated local database user; never expose XAMPP to the Internet.
3. Copy `config/config.example.php` to `config/config.local.php`. Generate an application key in PowerShell:
   
   ```powershell
   C:\xampp\php\php.exe -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```

   Fill in the returned random string as `app_key`, your initial administrator email and strong password (12–72 bytes), and society name. Adjust DB credentials/port as required. Do not commit the private file. 
4. Visit http://localhost/chs-app/public/ (or http://localhost/chs-app/ which redirects). The app creates its tables safely, then shows a normal login page. Sign in using the private config credentials; the first successful sign-in creates the administrator and society in a transaction. Existing accounts cannot be overwritten by bootstrap credentials.
5. Clear `admin_email` and `admin_password` in config.local.php after successful login; retain app_key and DB credentials. Sign in normally thereafter.

Private app/config/tests/docs directories contain Apache deny rules. For nonlocal deployment, point the Apache virtual host DocumentRoot directly to `public/`, configure HTTPS, set allow_local_http=false and use a dedicated DB user; never deploy development XAMPP or the repo root to the Internet.

## Included functionality
- Society dashboard, login/logout, secure password hashes, rate limiting, CSRF protection, society selection, admin membership and role grants.
- Visitor arrival, checkout, open count, history, search and filter, registered flat linking or free-text destinations.
- Staff directory for security and maintenance, shift/contact, edit and status changes.
- Property management: wing/flat, property type, area, unique units, ownership counts and occupied/vacant filters.
- Resident profiles, ownership and occupancy assignments (multiple properties per resident and residents per flat), assignment history, and deactivation guards.
- Role isolation: active society admin can access all modules; security can access visitors and active property labels only. Other roles do not get access to private operational records.

DB tables are created via PDO/InnoDB using idempotent DDL. Existing local data is not overwritten. Profile entries are separate from login accounts. No Cloudflare D1 data/password migration is included; this is a fresh standalone MySQL/MariaDB database. Cloudflare password hashes and UUIDs differ; migration needs a separate reviewed import and credential reset. Future modules (billing, complaints, notices, facility booking, financial reports), MFA, account recovery, complete audit and automated data retention remain out of scope.

## Tests

GitHub PHP CI performs syntax checks, unit checks and a disposable native MySQL integration test. MariaDB on the XAMPP installation must also be validated. To test locally, use a separate disposable database, never real society records.
