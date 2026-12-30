# Accounting exports

Admins and accountants of live and pilot organizations can open `/app/accounting`. Demo, support, legacy, staff, viewer and payer sessions have no access. The module never changes payment decisions or issues another receipt.

Select a month and check totals before continuing. Assessments are standard INR entries by due date, excluding waivers, legacy projections and arrears. Payments are issued INR receipts by verification date in India time, including partial payments and older balances. Matching bank lines supply reconciliation context only. An edited month requires a fresh preview.

## TallyPrime

Choose three existing ledgers with the accountant. Use the exact receivables, income and bank ledger names. Download the XML, back up the target company, then test the import in a disposable copy. The batch creates one sales voucher per assessment and one receipt voucher per payment. Check the stable reference, ledger signs, bank line IDs in receipt narrations, voucher count and totals against the preview. Repeated downloads are possible. Importing the same file twice can duplicate vouchers. No tax, inventory or bill-wise allocation is calculated.

Official reference — [TallyPrime voucher XML and import prerequisites](https://help.tallysolutions.com/sample-xml/).

## QuickBooks Online

Use exact chart names and choose an accountant-approved clearing account that allows journal lines without contact names. Select **Download QuickBooks CSV**. In a test company, use **Import Data → Journal Entries** and map all six columns. Choose MM/DD/YYYY. Check that each journal number has two equal and opposite lines. Full subaccount names should include the parent. Accounts requiring a named customer or vendor need a separate mapping outside this export. Compare the imported entries against the month preview and avoid importing the same journals twice.

Official reference — [Intuit journal entry imports](https://quickbooks.intuit.com/learn-support/en-us/help-article/import-export-data-files/import-journal-entries-quickbooks-online/L4tQBwbs7_US_en_US).

## Zoho Books

The owner must enable API access on the organization. Use a closed month, HTTPS, and a test Zoho company with INR as the base currency. Confirm the destination region and company ID, three journal-compatible account IDs and the financial mapping. Supply a fresh OAuth access token scoped to `ZohoBooks.accountants.READ` and `ZohoBooks.accountants.CREATE`. Tokens are used once in memory. Keep request-body logging and debug middleware off. No automatic background synchronization is enabled.

The connector searches journals by a stable reference before reserving the cycle and requesting one draft journal dated on the month's last day. It sends aggregate amount entries and counts, with no individual contacts, payment references or screenshots. It does not publish drafts or call a bank reconciliation endpoint. Review the returned journal in Zoho and confirm the counts against FeeSync. For imported charges use receivable debit and income credit. For receipts use bank debit and receivable credit. Use a clearing account if the organization's chart requires a customer for its receivables account.

A duplicate reference, interrupted request or unconfirmed response blocks repeat creation. Check the recorded reference directly in Zoho. If no draft exists after the request is conclusively resolved, use the accountant's manual correction workflow. Keep the local history intact. Corrections to an already synced period require manual adjustments in the accounting system.

Official reference — [Zoho Books journals, create and search](https://www.zoho.com/books/api/v3/journals/).

Run `php tests/accounting.php` for isolated XML, CSV, account isolation and fake HTTP tests. Actual Tally import and Zoho company behavior require a staging check.
