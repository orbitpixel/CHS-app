# Parking Management

Admin and Manager can add individual parking numbers or create up to 250 consecutive allocations in one operation. For open four-wheeler parking, each number represents an exclusive car space. Common two-wheeler parking uses numbered capacity allocations, not exclusive physical bays. Each number can have only one active assignment, with the total number of inventory entries controlling capacity.

Approved owners can enter an existing parking number in **My Parking** (also linked from Vehicles), optionally adding the registration number. It is a pending claim until management verifies it using the inventory and assigns it. The owner cannot allocate another space, set a fee or change a confirmed assignment independently. Admin/Manager can assign any free number to an approved flat owner or a current tenant of that owner (the owner can view the tenant's allocation and charges). Tenants do not get separate logins from this module. Security has no access.

Each allocation has a configured amount (zero for free parking), monthly or yearly cycle, currency and first billing month. Yearly charges recur in the anniversary month of the first billing month and cover 12 months; monthly charges cover one calendar month. No pro-rating, late fees, rate changes to active assignments or automatic catch-up for missed periods. Release an assignment when no longer needed; release preserves previous charges and payment history. A new assignment can start billing next month to avoid an unintended second full-period charge. Revoked owners, inactive flats and tenants whose tenancy is no longer current are skipped for new charges; management must release associated parking when appropriate.

## Generate and collect

Use **Accounts & Finance → Parking Charges & Payments → Generate parking charges** to issue the eligible current-month charges for the selected society. Repeating generation is safe: each assignment and billing period has a unique charge. Payments can be recorded, partially paid, and reversed with a reason. No online payment or automatic debit is performed. Parking charges have their own register; do not include the same parking fee in maintenance billing. Parking has not yet been consolidated into the maintenance financial reports.

For automatic generation, after verifying the rates, administrators may explicitly schedule this separate CLI task on Windows Task Scheduler (daily):

```powershell
cd D:\xampp\htdocs\chs-app
D:\xampp\php\php.exe app\generate-parking.php --issue
```

Run with the appropriate local paths and restricted account. It processes the current month for active eligible assignments across all societies and sets the due date to the 28th or today if later. The task issues real charges; without the explicit --issue flag it does not run. A manual charge issued first retains its original due date. Existing maintenance scheduler behavior is unchanged.

Schema installation is additive and automatic; back up the database before pulling the new code. Society Management → Parking Management shows inventory and assignments. Accounts & Finance → Parking Charges & Payments shows charge and payment registers. The admin dashboard displays pending owner parking claims.
