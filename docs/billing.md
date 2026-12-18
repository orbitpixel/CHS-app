# Maintenance billing — phase 1

Admin and Manager can open Maintenance Billing & Payments from the society dashboard. An approved flat owner can open Maintenance bills from their own navigation.

1. Select an individual active flat or all active flats, billing month and due date.
2. Enter maintenance, parking, sinking fund, repair fund and optional other charges. Bulk issuance uses identical amounts; issue exceptions individually first.
3. Generate bills. One invoice per flat and month is enforced in the database; existing invoices are never changed by repeated issuance.
4. Open an invoice, record any cleared receipt (cash, cheque, bank transfer or UPI). Partial receipts are supported. Non-cash receipts require a reference. Overpayment is rejected. Mistaken receipts can be reversed with a reason; they remain in the ledger.
5. Review outstanding amounts by billing month and individual invoice. The invoice and receipt history can be printed or saved to PDF using the browser.

All amounts use integer minor units. Invoice ownership, flat label, currency and charges are captured at issuance. Only the approved owner recorded at issuance may read that invoice; if no owner exists at issuance, the bill stays staff-only. This intentionally avoids exposing a previous occupant's bills. Owners have read-only access. Managers and admins can only access selected authorized societies. Security has no access. Billing tables are added automatically without dropping existing data.

This phase does not schedule recurring invoice issuance, calculate percentage/area charges or late fees, accept online payments, adjust issued invoices, provide standalone PDFs or implement full accounting. Payment reversal corrects the ledger, not a bank transaction. Review bills before issuing them.
