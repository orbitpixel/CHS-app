# Vendor Management

Admin and Manager can register vendors, search the directory, edit contacts, service category and active status, and optionally record PAN and GSTIN (format and mutual consistency checks, not live government verification). Owners and security cannot access vendor data or attachments. Existing records are preserved when a vendor is deactivated; new contracts and invoices require an active vendor.

## Contracts and AMC
Record a service or annual-maintenance contract with title, dates, agreed value, scope/reference and a supporting document. The dashboard and directory list contracts expiring in the next 30 days. Status is derived from dates, with explicit termination and reason. Renewals are recorded as a new contract; no automatic renewal, email or push notification is sent. Contract value is informational and does not create a payable.

## Supplier invoices and payments
From a vendor's profile choose **Record vendor invoice**. Enter the supplier invoice number/date, due date, expense category, pre-tax amount and optional linked contract/document. The invoice can be unpaid or partly paid, and actual payment entries reduce the outstanding payable. Duplicate active invoice numbers for a vendor, duplicate form submissions and overpayments are prevented. Invoices are immutable; corrections use a reasoned reversal (all active payments must first be reversed), followed by a replacement invoice if appropriate. Reversal does not move money; no online payment is initiated.

Enter only verified GST amounts and explicitly accountant-approved input credits and TDS. GSTIN and PAN are snapshotted at issuance; a changed profile does not alter historical invoices. TDS is recognized at invoice entry for this workflow; net vendor payable is gross less verified withholding. Eligible input GST is posted as a separate asset; noneligible GST remains in expenses. No automatic tax-rate/threshold determination, reconciliation or government filing is performed.

## Accounting integration

Invoices post the expense and eligible GST debit against vendor payable and confirmed TDS liability. Payments debit the payable and credit cash or bank. Reversals create offsetting postings. The financial overview, general journal, income/expenditure, trial balance, balance sheet and tax register include vendor transactions without duplicating the expense when paid. Do not also enter a manual paid expense voucher for the same invoice. Supplier GST entries in the tax register describe invoiced GST, not necessarily paid GST or certified credit entitlement. Existing manual vouchers are not migrated to vendors.

Documents (PDF, JPEG and PNG up to 5 MB) are stored privately and only downloadable by authorized management in the same society. Back up before updating; schema changes are additive. This first release does not generate purchase orders, bank transfers, TDS certificates, reminder emails or vendor self-service accounts; records and reports require local XAMPP browser review.
