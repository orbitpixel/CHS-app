# SNCHS demo data (XAMPP)

The live application has demo actions disabled by default. Never enable them against your actual society database.

1. After merging the PR, use a second checkout, e.g. `D:\xampp\htdocs\chs-app-demo`.
2. Start Apache and MySQL. In phpMyAdmin create a **new empty** database named `chs_app_demo` with utf8mb4_unicode_ci. Use a database account restricted to this database.
3. Copy `config/config.example.php` to `config/config.local.php` in the second checkout. Set `db_name` to `chs_app_demo`, configure its database credentials and a new application key, set a separate administrator email/password, and set `demo_mode` to `true`. For localhost HTTP only, set `allow_local_http` to `true`.
4. Open http://localhost/chs-app-demo/public/ and sign in as the newly configured administrator.
5. In the sidebar choose **Demo Data Management → Add dummy data**. Save the generated test login password displayed once. Test with `demo-owner01@example.test` and security username `demo-security` (or email `demo-security@example.test`). The last four owners are pending and can be approved in Resident Management.
6. To start over, return as administrator and enter `CLEAR DEMO DATA`. All operational records in the isolated database (including records manually added during testing) and non-management logins are removed. Society profile, logo, administrator and manager accounts remain. Add dummy data again to generate a fresh sample dataset.

No real visitor photos, tenant documents, payment transfers or tax filings are generated. The data is fictional; sample billing, payments and expense vouchers are for UI and reporting tests only. Do not expose this demo publicly. A previously populated database cannot be converted just by renaming it or enabling demo mode.
