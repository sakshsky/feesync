# FeeSync 2.0

FeeSync helps organizations collect recurring dues and reconcile payments made directly to them. A payer reports a payment, the office verifies the bank credit or uses configured matching rules, and FeeSync records the credit and issues a numbered PDF receipt. Multiple units can share a payer, and a partial payment leaves the remaining balance open.

**Local verification on 30 December 2026** covered 31 requirements and 17 runnable test scripts. All scripts passed. The [verification register](docs/GAP-REGISTER.md) documents 22 implemented items, seven partial items and two deferred workflows, with source references and pilot checks. No live provider or paid-pilot results are implied.

## Start here

- **Windows demo** · Use a clean extracted copy with PHP 8.4.1+ and PDO SQLite. Run `.\Start-Demo.ps1` from PowerShell, then open [the local preview](http://127.0.0.1:8028/) and choose **Explore demo**. Use sample records only. The preview runs in isolation and restricts provider configuration. Reset opens a new sample workspace.
- **New installation or upgrade** · Follow the [installation and operator guide](docs/PLATFORM.md) for the bundled runtime, MySQL migrations, owner provisioning, mail and scheduler. Use a separate staging database and rehearse recovery first. Preserve the original keys, database and application on upgrade.
- **Validation** · Follow [the test instructions](docs/VALIDATION.md) in a disposable environment. The [test coverage table](docs/GAP-REGISTER.md#test-coverage-by-file) explains which paths each script exercises and which checks remain manual.

## Where to find each workflow

| User | Entry points | What is connected |
|---|---|---|
| Visitor or new administrator | `/`, `/signup`, `/access`, `/app/setup` | Pilot requests, six organization presets, terminology, CSV preview, transactional import and initial setup. |
| Payer | `/app`, `/app/finance/statement`, `/app/cases` | Linked balances, screenshot reporting, receipts, consolidated statements, consent and disputes. |
| Office and support | `/app/office`, `/app/team`, `/app/cases` | Charges, manual follow-up, account roles, assigned cases, 24-hour deadlines and alerts. |
| Authorized messaging administrator | `/app/chat` | Sender settings, drafts, submission to Meta, approval tracking, opt-outs and incoming WhatsApp proof. |
| Accountant or administrator | `/app/bank`, `/app/quality`, `/app/accounting` | Bank CSV, a read-only Razorpay UPI pull, configurable matching, conflict review, accuracy sampling and accounting handoff. |
| Organization finance | `/app/finance` | Monthly and quarterly charges, linked arrears, recovery cohorts, pilot comparisons, case studies and invoice PDFs. |
| Platform owner | `/owner`, `/owner/finance/update.pdf`, `/owner/referrals` | Email-code sign-in after password, organizations, support sessions, audit export, billing, estimates, investor draft and award tracking. |
| Referral partner | `/partners` | Partner access, referral link and payout status. Transfers occur outside FeeSync. |

Workspaces share database tables. Membership checks and organization filters enforce access in the application. The workspace screens use Laravel and Blade. The original Vue school portal remains available at `/school/login` and `/login`, with its own family MCP integration. The legacy register remains authoritative and its workspace projection is read-only. Keep settling existing school charges in the original office. Avoid reimporting projected balances into a new workspace.

## Before a customer pilot

1. **Resolve consent renewal.** Changing the consent wording increments the policy version. In local testing, a payer who accepted version 1 remained eligible after version 2 was published, and a repeated opt-in left the acceptance at version 1. Define and test the renewal rule before real reminders.
2. **Reconcile adoption counts.** A blank installation counted the empty legacy workspace as a pilot. Verify the owner’s adoption total against actual organizations before using the investor draft. Report paying customers separately.
3. **Check the customer workflow.** A second complete template language, labels on every screen and distinct preset retention policies remain incomplete. Manual approval requires checking a real credit. Voice calls and a public partner API with outbound webhooks are deferred pending demand. Prediction needs historical data.
4. **Collect live evidence.** Run the [pilot checks](docs/GAP-REGISTER.md#pilot-checks-awaiting-evidence) on the target host with an authorized customer, phone and accountant. Verify delivery, restore, payment matching and integrations. The local suites use synthetic data and simulated provider calls.

## Operator guides

- [WhatsApp and OCR](docs/CHAT.md) · [Bank reconciliation](docs/BANK.md) · [Finance and reports](docs/FINANCE.md)
- [Accounting](docs/ACCOUNTING.md) · [Referral awards](docs/PARTNERS.md) · [Privacy and operations](docs/OPERATIONS.md) · [Backup and recovery](docs/BACKUP.md)
- [Original school portal](docs/ORIGINAL-PORTAL.md) · [cPanel notes](CPANEL.md)
