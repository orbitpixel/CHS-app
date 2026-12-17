# CHS App — XAMPP edition

A standalone plain PHP 8.2+ / MySQL or MariaDB / Bootstrap / jQuery housing society app. No Node, Docker, CMS installer or Composer is needed.

## Windows XAMPP installation

1. Clone the `main` branch directly into `C:\xampp\htdocs\chs-app`. Start Apache and MySQL in XAMPP Control Panel.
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
- Role isolation: active society admin can access all modules; security can access visitors and active property labels only. Managers can access staff and visitor operations; other roles do not get access to private operational records.

DB tables are created via PDO/InnoDB using idempotent DDL. Existing local data is not overwritten. Resident profiles are separate from login accounts. Security staff records can be linked to dedicated login accounts. This edition starts with a fresh MySQL/MariaDB database. Importing records from other systems requires a separate reviewed migration. Future modules (billing, complaints, notices, facility booking, financial reports), MFA, account recovery, complete audit and automated data retention remain out of scope.

## Security staff logins

- Sign in as an active society administrator or manager and open Staff Management.
- On an active Security staff member, choose **Create login**. Enter a unique username, unique email and password, then confirm the password. Share credentials privately; passwords are hashed and never displayed.
- The security account can sign in with its username or email on the same login page and access only Visitor Management for its assigned society.
- Open **Manage login** to add or change the username without changing the email or password; existing accounts keep email sign-in until a username is set. Use **Reset password** to invalidate existing sessions. Deactivating staff or transferring them out of Security also invalidates sessions and blocks sign-in until reactivated as Security.
- A platform administrator can create a manager in Administration → Grant society membership → Manager. Managers can access Staff and Visitor Management only; they cannot grant memberships or access private resident/property modules.
- Existing records are preserved: the staff-account and username tables and manager role are added automatically. Existing unlinked user accounts are not automatically linked; use a unique email for each new security login.

## Mobile security desk and visitor photos

Security-only users with one society land directly on Visitor Management. The security workspace uses a compact single-column mobile layout and card-based log. Admins and managers retain the regular layout.

All new check-ins require a visitor photo (camera capture on supported phones, or file selection). Supported input: JPEG, PNG or WebP, up to 8 MB and 16 megapixels. PHP GD resizes and re-encodes the photo to JPEG, adds a visible server-generated check-in timestamp in the society's time zone, and strips image metadata. The JPEG, exact Unix check-in timestamp, time zone and watermark text are stored together in the database in the check-in transaction. The timestamp is the server registration time, not a verified camera shutter time. Existing visitor records remain available with no photo. Photo access requires an authorized society visitor-management session.

For XAMPP, open PHP's php.ini (from the XAMPP Apache Config menu), enable the gd extension (remove the leading semicolon from extension=gd if necessary), optionally enable exif for phone orientation, set upload_max_filesize=8M and post_max_size=12M, and restart Apache. PHP memory_limit of 128M or higher is recommended. Keep the computer's date/time synchronized. Phone camera use depends on the device/browser; a camera picker or file picker may be presented. For physical phones accessing the server over Wi-Fi, configure trusted HTTPS and authenticated access; localhost HTTP is allowed only on the host itself. Do not expose a development XAMPP installation to the Internet.

Inform visitors before capture, limit photo access to authorized staff, and define an appropriate local retention policy. Automated photo deletion/retention is not included.

## Tests

GitHub PHP CI performs syntax checks, unit checks and a disposable native MySQL integration test. MariaDB on the XAMPP installation must also be validated. To test locally, use a separate disposable database, never real society records.
