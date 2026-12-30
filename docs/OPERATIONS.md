# Workspace operations and privacy

## Scheduler and monitoring

Use the PHP runtime and working directory of the installed app. Configure `APP_URL` to the site's HTTPS origin, a working cache with atomic locks, and a delivery mailer. Set `FEESYNC_OWNER_EMAIL` to the authorized operations mailbox. Run `php artisan schedule:run` once a minute. Check `php artisan schedule:list` and the owner dashboard for recent runs.

| Command | Frequency | Purpose |
| --- | --- | --- |
| `feesync:operations` | Each minute | Overdue case alerts and queued email |
| `feesync:chat` | Each minute | Scoped inbound work and outbound messages |
| `feesync:uptime` | Every five minutes | Request the configured site's `/up` endpoint |
| `feesync:purge` | Daily at 02:10 India time | Apply retention, confirmed account erasure and demo expiry |

Prefix each command with `php artisan`. Manual runs can send mail, send messages or permanently minimize records. Use an isolated staging installation for drills.

The uptime check expects a direct successful response without redirects. The dashboard percentage counts successful samples over the last day. A stopped scheduler cannot report its own outage. Add an independent external monitor for the public health endpoint and a missing scheduler heartbeat. Investigate gaps, failed runs, repeated provider errors and a growing manual queue. Worker failures log short error classes, and service alert emails are throttled by task for 30 minutes. Job history is kept for 90 days.

## Case handling and delivery

Open a complaint, dispute, escalation, false confirmation, export or deletion request in **Support**. The initial owner is an administrator. Assign a staff member, accountant or administrator and resolve with a written outcome. An unresolved case crossing its 24-hour deadline generates one additional office alert. The workspace shows overdue counts. A false-confirmation report leaves financial history intact for an accountant to investigate.

Enable email for the workspace to deliver new alerts. The application supports the configured SMTP, SES, Mailgun, Postmark and Resend mailers with their respective dependencies. The default log mailer does not deliver. Use a test mailbox in staging and confirm receipt. Payer alerts use the linked address. Office alerts use administrator and accountant addresses. Emails link to the sign-in page and omit financial details. Demo workspaces never send.

Failed mail is retried after 1, 2 and 4 minutes. After the fourth unsuccessful attempt it moves to `failed` and an in-app task calls for manual follow-up. Missing recipients are marked `no_address`. An interrupted delivery becomes `review` after 20 minutes to avoid a duplicate send. Check the mail provider before contacting the recipient. Audit events include `mail.sent`, `mail.failed` and `mail.interrupted`. Never publish delivery credentials, contact lists, raw screenshots or support exports.

## Export and retention

- A signed-in payer can download their JSON record. A workspace administrator can fulfill a verified request by payer ID at `/app/privacy/{id}`. Impersonated support sessions cannot export. Check identity and transfer the download privately. A shared balance does not grant access to someone else's reports, receipts or contact details.
- In **People & privacy**, set the consent text, retention period from 1 to 3,650 days and exit behavior. Text changes increment the consent version. Review the business's retention needs before reducing a period.
- The daily purge clears expired alerts, unassigned drafts, chat payloads and message identifiers, closed-report OCR fields and rejection text, resolved case text, and raw bank details and payer names. The chat worker can expire unanswered selections earlier, after at most 30 days. Contact profiles stay active until a confirmed removal or exit. Consent events, audit records, the settlement ledger, bank references, billing and minimum delivery metrics are retained. Existing legacy records are managed separately.
- For a verified removal, an administrator resolves the linked deletion request with the exact decision `ERASE` and the confirmation checkbox. A different resolution closes the case without authorizing removal. Confirm the correct payer and outstanding obligations first. The next purge unlinks access and replaces personal fields with minimal placeholders. Units shared with another payer stay active. A standalone unit becomes inactive. Financial records and audit history remain available.
- **Delete on exit** applies when a workspace is marked churned or deleted. It removes provider credentials, unlinks workspace members, minimizes contact data and clears operational details at the next purge. This is irreversible under normal application operation. Use **Retain** if exit cleanup has not been approved. Demo workspaces older than 24 hours are separately removed with their dedicated synthetic accounts.
- The purge cannot retract third-party messages, previously delivered exports or encrypted historical backups. Set a backup retention schedule and reapply authorized erasures after restoration. See [Backup and recovery drills](BACKUP.md). Consult the responsible data owner for any additional record-specific requirements.

## Acceptance checks

Run `php tests/operations.php`. It initializes an in-memory SQLite database, uses Laravel's array mailer and fakes HTTP. The tests cover isolated exports, shared balances, overdue cases, retry limits, notification suppression, uptime alerts, age-based cleanup, approved deletion, demo expiry and exit behavior. On staging, separately verify cron, the actual mail provider, the HTTPS endpoint and a restore drill before onboarding a customer.
