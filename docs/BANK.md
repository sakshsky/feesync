# Bank and UPI reconciliation

## Before the first import

1. Apply the platform and bank migrations. Confirm the web server and PHP both accept the intended upload size. FeeSync limits a statement to 4 MB and 5,000 data rows.
2. Select `BANK_MATCH` in step 4 of setup or in the platform owner's organization settings. Organization administrators and accountants can open `/app/bank`. Administrators can change matching preferences.
3. For a supervised first run, clear **Automatically confirm eligible credits and issue receipts** and save preferences before uploading. The default is enabled in bank matching mode. The original portal's mirrored records stay in its own verification workflow.
4. Use a statement obtained independently from the receiving bank. Upload only the current organization's account. Confirm the date convention and credit/debit meaning with the accountant.

## Prepare and preview

Use a UTF-8 text file with an optional BOM and unique column names. Comma, tab and semicolon delimiters are recognized. The first line must contain the headers. A synthetic example follows.

```csv
Date,Amount,UTR,Sender,Type
2026-12-20,"1,500.00",000123456789,Sam Costa,CR
2026-12-21,100.00,TX90092,Tara Singh,DR
```

Choose the matching date format and statement layout. For **Amount and CR/DR indicator**, map the amount and transaction type. Accepted directions include CR, Credit, Deposit, DR, Debit and Withdrawal. For **Separate credit and debit amounts**, map incoming credits to Credit amount and withdrawals to Debit amount. Each row must have one positive amount. Leave the opposite cell blank or use zero or a dash. Check the direction carefully before importing.

Keep references as text so leading zeroes survive the export. Debits are excluded. Credit amounts must be positive INR values through 99,999,999.99. Empty reference or sender cells are accepted. A missing reference requires a human check.

**Preview credits** validates all rows and shows up to five sample credits. Correct any errors in the source and preview again. **Import and run matching** revalidates the file, binds the preview to the current organization and user, imports credits in a transaction and runs matching. A validated statement can be resubmitted safely after an interruption. The original file and unrelated fields are discarded. The database retains mapped credit details, source row numbers and an import digest.

Identical statement retries reuse the first upload. Matching credits in overlapping exports are skipped when reference, date, amount and sender agree. Repeated identical rows inside one statement are held for review. If an export contains indistinguishable transactions, compare them against the original bank records before manually allocating funds.

## How decisions are made

The matcher normalizes references to uppercase letters and digits. A strong reference match contributes 0.57, an exact amount 0.23, the same date 0.16 and sender name similarity up to 0.04. Each day of difference reduces the date score by 0.01 down to 0.08 within the configured window. A nonzero amount difference within tolerance contributes 0.16 and always requires review. Name comparison tolerates punctuation and reordered words.

| Setting | Default | Available values |
| --- | --- | --- |
| Minimum score for automatic confirmation | 0.95 | 0.50–1.00 |
| Date window | ±2 days | 0–14 |
| Amount tolerance for review suggestions | INR 0 | INR 0–10,000 |
| Automatic confirmation in bank mode | On | On or off |

Automatic confirmation requires a submitted report, active linked account, one sufficiently strong unique reference, exact amount, acceptable date and sufficient score. Competing candidates within 0.05, missing retained statement details, conflicting claims, dissimilar sender names, repeated references, low supplied OCR confidence below 90% and overpayments require review. Blanks in the sender field contribute zero name points. The score measures agreement between fields. Only the bank can establish that a credit occurred.

The matcher prioritizes exact references, examines up to 101 available credits per report and displays up to five suggestions. Missing or different references can still generate suggestions from amount, date and available name evidence. When no usable suggestion appears, inspect the bank record and use the regular manual verification form on **Overview**.

- **Confirm** records the full selected bank credit, including a partial payment when it is below the remaining balance. A reason is required. One receipt is issued and the payer receives the configured notifications.
- **Reject this suggestion** dismisses only that pairing. The payment report remains open for another credit or a manual decision.
- **Conflicts** hold competing claims. Review both reports and identify the correct account independently. Record the override reason, then resolve the other report from Overview. A used bank reference cannot receive a second receipt.

## Daily close

The daily report groups credits by first import day in India time and displays their current status. Matched credits have a confirmed report. Ambiguous credits include pending suggestions and repeated rows. Unmatched credits have no open match. The all-day review queue is separate from the day filter. **Download CSV** exports every unique credit for the selected day. **Matching activity** shows decisions and actor details for that day. Restrict downloaded statements and exports to authorized personnel.

The Laravel scheduler runs `php artisan feesync:match` every five minutes for eligible pilot and live organizations. This also handles reports received after a statement. Configure the host to run `php artisan schedule:run` every minute. Use **Run matching again** to apply updated settings immediately. Switching to `ADMIN` stops bank matching and preserves the ledger.

## Optional Razorpay UPI feed

Apply the bank feed migration. The owner must enable **API** and `BANK_MATCH` for a pilot or live organization. Open `/app/bank` over HTTPS as its administrator. The feed is unavailable in demos, support sessions and legacy workspaces. Keep request-body logging and production debugging off. Use the organization's own Razorpay merchant account.

1. Review matching preferences. For a supervised pilot, disable automatic confirmation first. A captured payment represents the gross UPI amount processed by the PSP. Its creation date can differ from the date the net amount reaches your bank. Reconcile merchant settlement separately.
2. Open **Sync Razorpay UPI payments**. Enter the date of payment creation in India time, live key ID and secret. Only live credentials are accepted, keeping simulated captures out of the ledger. The connector makes read-only GET requests. Merchant credentials can have broader privileges. FeeSync uses them for this request only and does not store them in the database.
3. Run the import. It retrieves up to 1,000 payments for one day in pages of 100. If a page fails, the batch is discarded. Retry later or use CSV for higher volumes. The daily reconciliation view uses the import day. A previously imported credit remains on its original import day.
4. Check holds and previous days periodically. The feed runs only on manual request. Scheduled matching uses already imported records. Re-sync the original payment creation day to detect later refunds.

Only captured, unrefunded INR UPI payments with a clear 12-digit retrieval reference number from `acquirer_data.rrn` can enter normal matching. Missing or uncertain references and incomplete refund information require separate verification against the provider and bank. These appear as ambiguous holds. Use the regular manual verification flow once independently verified. Payment IDs prevent duplicate imports. A matching reference links existing CSV and provider records, with inconsistent amounts or payment identities held for review. Without a usable shared reference, separate source rows can require manual reconciliation.

Partial and full refunds are held. A later refund raises an office alert when observed and marks the original provider record for investigation. Existing receipts and balances are preserved. The accountant must handle any correction separately. This connector does not initiate payments, captures, refunds or reversals. It does not monitor disputes.

The implementation follows Razorpay's [Fetch All Payments](https://razorpay.com/docs/api/payments/fetch-all-payments/), [Payments Entity](https://razorpay.com/docs/api/payments/entity/) and [API Authentication](https://razorpay.com/docs/api/authentication/) documentation. Run `php tests/bank-feed.php` for simulated transport, pagination, source deduplication and refund checks. A real merchant trial is still required.

## Acceptance checks

Run `php tests/bank.php` and `php tests/bank-routes.php` with the installed dependencies and SQLite extension. The checks use synthetic data in memory. On staging, independently label a representative sample of valid proofs against actual statement layouts. Measure the share with a correct automatic confirmation or a correct suggestion and record false approvals separately. Verify the target of at least 90% with the accountant before relying on it. Test duplicate exports, partial amounts, missing references, overlapping reports, audit access and receipt delivery on the intended devices.
