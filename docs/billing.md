# Maintenance billing — phase 1

Admin and Manager can open Maintenance Billing & Payments from the society dashboard. An approved flat owner can open Maintenance bills from their own navigation.

1. Select an individual active flat or all active flats, billing month and due date.
2. Enter maintenance, parking, sinking fund, repair fund and optional other charges. Bulk issuance uses identical amounts; issue exceptions individually first.
3. Generate bills. One invoice per flat and month is enforced in the database; existing invoices are never changed by repeated issuance.
4. Open an invoice, record any cleared receipt (cash, cheque, bank transfer or UPI). Partial receipts are supported. Non-cash receipts require a reference. Overpayment is rejected. Mistaken receipts can be reversed with a reason; they remain in the ledger.
5. Review outstanding amounts by billing month and individual invoice. The invoice and receipt history can be printed or saved to PDF using the browser.

All amounts use integer minor units. Invoice ownership, flat label, currency and charges are captured at issuance. Only the approved owner recorded at issuance may read that invoice; if no owner exists at issuance, the bill stays staff-only. This intentionally avoids exposing a previous occupant's bills. Owners have read-only access. Managers and admins can only access selected authorized societies. Security has no access. Billing tables are added automatically without dropping existing data.

This phase does not schedule recurring invoice issuance, calculate percentage/area charges or late fees, accept online payments, adjust issued invoices, provide standalone PDFs or implement full accounting. Payment reversal corrects the ledger, not a bank transaction. Review bills before issuing them.

## Phase 2 — recurring schedule and billing reports

Open **Maintenance Billing & Payments → Recurring billing settings** as an Admin or Manager. Set the first billing month, issue day and due day (1–28), plus the uniform monthly charge amounts. Recurring generation is disabled by default. Enable only after verifying the rates, and issue exceptions manually before the scheduled day. Enabling a schedule does not itself create bills.

On XAMPP, test the CLI command from PowerShell after reviewing all enabled schedules (it creates actual invoices for eligible societies):

```powershell
cd D:\xampp\htdocs\chs-app
D:\xampp\php\php.exe app\generate-bills.php
```

For automatic runs, open Windows Task Scheduler → Create Basic Task → Daily (e.g. 06:00) → Start a program. Program/script: `D:\xampp\php\php.exe`, Arguments: `D:\xampp\htdocs\chs-app\app\generate-bills.php`, Start in: `D:\xampp\htdocs\chs-app`. Use actual paths, run with a restricted Windows account able to read the application config and access the database; ensure MySQL is running. Check task exit status/history. No HTTP endpoint exposes the runner. On Linux, use cron with the absolute PHP and script paths and capture logs securely.

The task uses each society's timezone, processes only the current month on or after the issue day, skips already-issued invoices, and runs once per month. If late, the new due date is not earlier than the generation date. An issue with no active flats is reported as a failure, so the task can retry. Newly added flats after a successful run require manual invoices; missed prior months also require manual issuance. Editing or disabling the schedule does not modify historical invoices. The settings page records the last successful generation. No direct debit or actual payment is initiated.

**Billing reports** provides monthly billed, paid, outstanding and overdue totals, a flat-wise invoice register, collection totals grouped by receipt method and currency, plus CSV download. It shows today's balances for the selected invoice month, not a historical month-end snapshot. Collections report uses recorded payment date and excludes all reversed receipts. This is a billing report, not a full accounting ledger.

Remaining: variable/area-based scheduled rates, catch-up approval workflow, late fees, standalone PDFs, online payments, general accounting.
