# FeeSync 2.0 · Installation and operator guide

This release adds workspaces to the original Laravel application. Keep the original application and database together during the upgrade. The new screens are server-rendered Blade, using the bundled client-side OCR assets. The original Vue screens and the family MCP tools still use the school portal.

## Try the interface on Windows

Use a clean copy with PHP 8.4.1 or later and PDO SQLite. Run the following in PowerShell from the release root.

```powershell
.\Start-Demo.ps1
```

If PHP is outside PATH, pass the path to php.exe with the -Php parameter. Open http://127.0.0.1:8028/ and choose **Explore demo**. The controller creates an isolated housing society. **Reset demo** opens fresh sample records. This loopback preview blocks external services and uses a separate SQLite file under storage/app/private on each launch. Stop it with Ctrl+C. Use invented records only. Delete stale sandbox databases when finished. The original school portal needs the full MySQL installation.

## Prepare staging

Use an isolated MySQL 8 database with InnoDB, utf8mb4, routine privileges for the historical migrations, and PHP 8.4.1+ with PDO MySQL, mbstring, DOM, fileinfo, OpenSSL, curl, Sodium, Zip and XMLWriter. Tesseract CLI is needed for WhatsApp image extraction. Browser OCR uses the bundled local model. Some cPanel plans restrict subprocesses. Check Tesseract and MySQL client access before promising these features.

1. Preserve a coordinated database, file, application key and Passport key backup. Test a restore. Use a new directory and a separate staging database. Never import sample SQL over an existing register.
2. Extract the release ZIP and then extract install/fresh-runtime.zip into the release root. The inner archive supplies vendor and the matching Composer lock. Alternatively use Composer install with the supplied lock after preparing the directories. Do not run a dependency update during the upgrade.
3. Run `php install/prepare.php`. Copy .env.example to .env for a fresh installation. On upgrade preserve the existing .env and keys privately and merge the new settings. Use the real HTTPS origin in APP_URL, production environment, APP_DEBUG=false, SESSION_SECURE_COOKIE=true, SESSION_DRIVER=file, CACHE_STORE=file or an atomic shared cache, and the correct database. Keep the application clock in UTC. Schedules use Asia/Kolkata where indicated.
4. Set the web root to **public**. Allow writes to storage and bootstrap/cache only where needed. Retain the hidden public/.htaccess. Confirm rewrites and MIME types for WASM and traineddata. Keep all private data and backups outside any document root. Apply equivalent multipart restrictions at the proxy. Disable body logging on authentication, inbound webhooks, bank import and provider configuration.
5. Configure a real delivery mailer, MAIL_FROM_ADDRESS and FEESYNC_OWNER_EMAIL. The local log mailer cannot unlock owner access. Leave FEESYNC_DEMO=false outside dedicated demos. The original WhatsApp channel remains disabled unless the original environment enables it.

### Fresh installation only

```sh
php artisan key:generate
php artisan migrate --path=database/standalone --force
php artisan migrate --path=vendor/laravel/passport/database/migrations --force
php artisan migrate --force
php artisan passport:keys
```

### Existing installation only

Read [cPanel migration notes](../CPANEL.md) first. Point the staged application at the cloned database, confirm its name, preserve old keys and then run the following.

```sh
php artisan optimize:clear
php artisan migrate --force
php artisan feesync:sync-legacy
```

The first platform migration projects the original register into a read-only workspace. Later changes are reflected by the daily sync at 01:00 IST or the command above. Student IDs, original invoice IDs, guardian links, pending cases, existing receipts and decisions are mapped in place. The original tables remain authoritative. Existing office staff continue at /school/login and families at /login. The old number's callback remains /webhooks/whatsapp. Continue resolving those items in the old office. Do not import the same open balances as new workspace entries. A fully writable cutover for an existing customer requires a separately reconciled opening register and a new workspace. Suspending a projected workspace cannot disable its separate original portal.

### Both installation paths

```sh
php artisan route:list
php artisan schedule:list
php artisan feesync:owner owner@example.org
```

Replace the example address with an authorized, reachable owner mailbox. The command prompts for a password. Configure a cPanel cron every minute using the actual application's PHP CLI and absolute artisan path with `schedule:run`. Test /up, /status and the owner dashboard. Review failed jobs, test mail delivery and confirm the callback URL before a pilot. Keep the old application, database and files together as the rollback unit. Pause jobs and writes first, preserve new transactions for reconciliation and restore that unit. Platform migrations deliberately refuse destructive financial rollback.

## Operating roles

| Role | Starting point | Work |
|---|---|---|
| Platform owner | /access then /owner | Password and email code. Each code is consumed once, expires in five minutes and creates a 30-minute owner session. Review leads, organizations, channels, billing terms, partner awards, audit CSV and service checks. Open a support session from an organization and use the banner to exit. |
| Organization admin | /signup or /access | Create and configure a workspace, import records, provision logins, set privacy policy and verify payment details. Use an identity-checked channel to deliver initial passwords privately. |
| Staff | /app/office | Create charges and import a register. Record offline reports, assign cases and check manual follow-up. Staff cannot settle reports. |
| Accountant | /app and /app/bank | Compare credits, resolve claims with notes, reject unverified entries, review automatic matches and export accounting data. |
| Viewer | /app | Read operational dashboards. No workspace mutations. |
| Payer | /access | Select a linked account, pay the organization, submit a screenshot or help request, download a receipt or combined statement and control consent. |
| Referral partner | /partners | Activate a separate account, obtain a referral link and review award status. |

Use the office register to escalate a balance, resume reminders after investigation or waive an untouched entry. An escalation starts a 24-hour support case. Resolve that case separately with a written outcome. Reported partial payments produce one receipt per actual credit and reduce the outstanding balance. Duplicate references never produce a second receipt in the same workspace. A dispute after confirmation preserves the original financial record and requires an accountant to handle any correction.

## First cycle

1. Choose one of six presets. Edit the three labels and default cycle. Verify the UPI, QR and bank destination on an authorized device.
2. Choose channels. Start with ADMIN. BANK_MATCH adds suggested decisions and a configurable auto-confirm threshold. The platform owner can lock these settings and set the workspace rate limit.
3. Download the CSV template from Setup. Use the nine headings in order. Use E.164 contact numbers as text, positive decimal INR, ISO dates and one row per item. Preserve leading zeros. The file limit is 2 MiB or 2,000 rows. Reuse a phone for multiple units. A second verified contact may be linked with a different phone and the same unit reference. Manage access carefully because shared units expose balances. Preview validation and commit are separate. A conflict during commit rolls back the whole import.
4. Save template drafts. If WhatsApp is enabled, configure a dedicated sender, obtain approvals and verify the callback. Use the portal independently while waiting. Go live only after a pilot. Use People & privacy for access and consent.
5. Review payment reports, notices, support cases and bank reconciliation. Automatic recommendations never override a reference conflict. Check a sample at /app/quality. The owner dashboard calculates accuracy only on independently reviewed automatic decisions. Reported errors create investigation cases without financial reversal.
6. The scheduler creates monthly and quarterly instances at 00:05 IST and checks new reports against imported credits every five minutes. Custom schedules require manual entries. Arrears carry outstanding information without creating a second collectible balance. The finance screen reruns the current month only. For an earlier missed month, reconcile the affected charges with the accountant before making any manual entries.
7. At month close, confirm billing rates and volumes, then issue the invoice once. Export the pilot and case study PDFs, add a customer-approved quote and review the owner monthly report.

## Detailed guides

- [WhatsApp setup and receipt delivery](CHAT.md)
- [Statement mapping and Razorpay](BANK.md)
- [Finance, recurrence and PDFs](FINANCE.md)
- [Accounting handoff](ACCOUNTING.md)
- [Partners and award tracking](PARTNERS.md)
- [Consent, service checks and retention](OPERATIONS.md)
- [Backups and isolated recovery](BACKUP.md)
- [Validation results and outstanding work](VALIDATION.md)
- [Verification register and pilot checks](GAP-REGISTER.md)
