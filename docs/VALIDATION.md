# FeeSync 2.0 · Release validation

See the [30 December implementation audit](GAP-REGISTER.md) for coverage by file, the consent renewal and adoption-count findings, and the remaining pilot checks. The automated suites passed without detecting those two discrepancies.

Local validation used synthetic data on Windows, PHP 8.5.10, Laravel 12.73, disposable MySQL 8.0.46, in-memory SQLite and Chrome. These checks do not certify live provider delivery or production capacity.

## Checked locally

- Fresh MySQL application and Passport migrations, and upgrade from the previous office SQL fixture. Another legacy sync preserved the two source receipt records in the projection.
- Chrome tested the original family and school flow, browser Tesseract OCR using a synthetic image, structured-only transport, lost acknowledgment retry, sibling choice, conflict handling, statement and receipt downloads. A separate two-process approval test produced one receipt and one notice.
- Chrome tested desktop and narrow layouts, lead capture, the sample workspace, self-service society onboarding, CSV preview and commit, payer setup, submission, accountant approval, partial balance and two PDF downloads. The loopback SQLite preview also opened, displayed analytics and reset successfully.
- The owner access suite used an in-memory mail transport. It checked password plus code, invalid code rejection, organization creation, audit download, support entry and exit, viewer restrictions and a second organization.
- Ten strong synthetic bank credits matched ten reports. The suite also covers conflicting and uncertain cases. Real-world match coverage must be measured on representative customer statements.
- Finance tests covered four billing models, idempotent invoice issue, two recurrence intervals, arrears, month-end anchors, family statements and pilot, invoice, case study and investor PDFs.
- The MySQL backup drill used a newly provisioned restore schema with restricted database credentials. Restored and original snapshots both contained three receipts totaling INR 2,650.00. The SQLite backup suite separately checked authenticated archives and private-file restoration.
- Meta, Razorpay and Zoho calls used simulated responses. No customer payment, real account import, message delivery or accounting post was performed.

## Reproduce automated checks

Prepare the directories and install the locked dependencies. The isolated suites below create their own SQLite fixtures. Run all from the release root on a clean copy with no configuration cache or real provider settings.

```sh
php tests/platform.php
php tests/office.php
php tests/legacy.php
php tests/bank.php
php tests/bank-routes.php
php tests/bank-feed.php
php tests/chat.php
php tests/finance.php
php tests/operations.php
php tests/backup.php
php tests/referral.php
php tests/accounting.php
```

Enable Sodium and Zip for backups. See [original test instructions](../tests/README.md) for the MySQL upgrade, concurrency, MCP and OCR checks. For the new browser flow, use the complete MySQL staging app on 127.0.0.1 with FEESYNC_DEMO=true, array mailer, file sessions and no provider keys. Set APP_URL to the loopback origin with its port, FEESYNC_TEST_ALLOW_CREATE=1 and PLAYWRIGHT_MODULE and CHROME_BIN if needed. Run `node tests/platform-browser.cjs`. This writes synthetic rows to the test database.

## Acceptance still required

- Complete [the original pilot checklist](../PILOT.md) and a new workspace pilot on the target host. Verify HTTPS, scheduler, PHP extensions, configured email, authorized real phones, local Tesseract CLI, signed provider events, WhatsApp templates and actual PDF delivery after a real credit. Confirm the old callback has a separate sender.
- Time a customer-led setup against the 30-minute goal. Measure valid proof coverage against the 90% target, independently review false confirmations, and reconcile the billing invoice with the accountant. Repeat backup and recovery on the actual host.
- Connect one authorized PSP or accounting tenant and review the real result. Razorpay is a manually requested, read-only UPI import. Zoho creates a reviewed draft journal. Tally and QuickBooks use manual imports. Partner payouts are recorded after an external transfer.
- Test production load for at least 50 organizations, Lighthouse scores, real mobile devices, and public legal and service wording. Uptime samples require a running scheduler and external monitoring. Sample data and approval placeholders are not endorsements.
- The brief gates voice calls and voice notes on a proven chat loop, a public ERP API and outbound partner webhooks on partner demand, and risk prediction on six months of evidence. These items are deferred. Existing private MCP tools and signed Meta callbacks remain distinct from a partner API. Only English UI copy ships. Template language selection is available.
- There has been no production rollout or independent privacy or security assessment. The legacy portal continues to be a separate source of truth. Review access provisioning and credential rotation, provider permissions and data retention for the chosen customer before collecting real information.
