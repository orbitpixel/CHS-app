# Financial Reports & Accounting

Admin and Manager have access to a selected society's financial workspace. Owners continue to see their own maintenance and parking records in the existing modules. Security and other unauthorized roles cannot open the workspace or supporting documents.

## Accounting model

The internal journal derives balanced postings directly from existing CHS data, without copying or changing invoices:

- Maintenance invoice: debit member receivables; credit each invoice category (maintenance, parking, sinking fund contribution, repair fund contribution, other billed income).
- Parking charge: debit member receivables, credit parking income.
- Recorded maintenance/parking payment: debit cash (for cash) or bank (for noncash), credit receivables.
- Reversals create offsetting postings on the reversal date, preserving original history. Invoices post on the actual issue date in society time. Receipts dated before an invoice issue date post on the invoice issue date in this ledger; original recorded payment dates remain in the source register.
- Manual receipt voucher: actual cash/bank receipt for facility booking, bank interest or other income. Never enter maintenance or parking collections a second time.
- Manual expense voucher: debit expense category, credit cash or bank. This records an actual paid expense, not an unpaid supplier invoice. For supplier invoices and payables, use Vendor Management; the invoice accrues the expense and payment reduces the payable.
- Transfer voucher: debit destination cash/bank account, credit source.
- Opening voucher: verified initial cash, bank, other assets or other liabilities against opening equity. Only one unreversed opening per account and currency. Existing member receivables are derived from invoices rather than manually added.
- Supporting documents (PDF, JPEG, PNG up to 5 MB) are private to authorized management. Manual vouchers are immutable once recorded; use a reasoned reversal and a replacement to correct errors. Reversals do not move actual money.

All monetary values are integer minor units and currencies are kept separate. The financial year is April 1–March 31; the current year is reported through today. Reports use the data currently recorded (backdating or correction can change an earlier report; there is no period closing). The trial balance shows cumulative ledger balances and the balance sheet includes cumulative surplus/deficit. Cash/bank books include opening and closing balances, but require reconciliation with real cash/bank statements. Member reports show invoice-wise opening, billing, net collection, balance and overdue amounts; select a flat to see its journal.

## Exports

Each report can be exported to Excel-compatible CSV (formula-like text values escaped). Print / Save as PDF uses browser printing; dedicated PDF and XLSX generators are not included.

## Limitations

This is an internal accounting foundation, not a statutory or audited accounting package. Sinking and repair contributions are tracked as separate income categories; their final statutory treatment, restricted fund accounting, opening balances, tax, depreciation, broader accrual adjustments, bank reconciliation, year-end closing, accountant approval, and a fully configured chart of accounts require further review and implementation. No automatic facility booking charge, online payment, payroll or supplier payment is initiated. Large journals are currently generated in memory; further pagination and performance testing are needed for large societies. Existing data is preserved and tables are added by schema bootstrap; back up before pulling changes.
