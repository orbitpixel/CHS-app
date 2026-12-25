# Dummy data in SNCHS
Use the existing XAMPP checkout and database. No second installation, special database name or demo configuration is needed.

1. Pull the latest main branch.
2. Sign in as the society administrator and open **Dummy Data Management**.
3. Type **ADD DUMMY DATA** and click Add dummy data. The sample account credentials appear once. Test accounts, property wings and parking numbers are clearly named Dummy.
4. Test workflows. The sample records appear in normal reports and dashboard totals, so do not use reports for live society business while they exist.
5. Type **CLEAR DUMMY DATA** and click Clear dummy data. The application removes only rows inserted by the dummy data generator, in a transaction. All other rows remain. If new records such as payments, approvals, attachments or bookings depend on samples, clearance stops without partial deletions; remove the linked test records first. Do not repurpose a dummy record as real data.

Sample bills and vouchers are fictional, with no GST entries, real payments, visitor photos or documents. Existing records are not modified. Never use a sample account for real society work. Take a database backup before testing. The obsolete isolated-demo setup is no longer required; any previously seeded legacy demo database cannot be cleared by the new feature because its rows were never individually tracked.
