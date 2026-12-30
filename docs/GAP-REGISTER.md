# FeeSync 2.0 verification register

Implementation audit · 30 December 2026 IST · [Installation](PLATFORM.md) · [Run the tests](VALIDATION.md)

**22 Done · 7 Partial · 2 Missing.** The audit covered the local FeeSync 2.0 branch feature/feesync-platform at 90538589b261ac1aa2914a4fa9a3e5aafffe5f5d. File references and line numbers refer to that revision. This is a local review of the supplied project and workspace changes. It does not establish what is deployed on a public server or published on GitHub.

Done means the requested capability is wired into the application and supported by source or local evidence. Partial identifies an incomplete path or a reproduced discrepancy. Missing means the requested workflow is absent. A passing related test covers only the behavior listed in the test table. Provider acceptance, production capacity and paid customers require separate evidence.

All 17 runnable scripts passed locally with synthetic records. The other three files are a test harness, instructions and an SQL fixture. The review used PHP 8.5.10, MySQL 8.0.46, SQLite and Chrome on Windows. Meta, Razorpay, Zoho and outbound mail used test transports. The route inventory contained 126 application routes. The scheduler includes minute checks for messages and alerts, a five-minute matching task, charge generation at 00:05 and retention at 02:10 IST. Registering a schedule does not demonstrate that a host runs it.

First address consent renewal and the adoption count. Then check language coverage, terminology and retention for the first customer. Keep independent bank verification in the approval flow. Voice and partner integrations depend on demand. Risk prediction requires a suitable history. None of the local tests establishes traction, profitability or a revised investor score.

## What to address first

### 14. Renewal after a consent change

In a disposable workspace, accept version 1. Edit the text to create version 2 and choose opt-in again without first sending STOP. Inspect the latest consent event and WhatsApp eligibility.

**Observed locally.** The registry still contained only version 1 and the payer remained eligible. Define the renewal policy before sending real reminders. Add a test that records the revised version once and preserves opt-out restrictions.

### 20. Empty workspace counted as adoption

Migrate a blank MySQL database. Before adding a customer, inspect the legacy-school workspace, its memberships and the owner’s monthly adoption total.

**Observed locally.** The non-demo legacy projection had pilot status and zero members. The count was one. Separate empty projections, active pilots and paying customers, then retest a fresh install and an upgrade with real legacy activity.

These were additional manual checks using synthetic records. The existing test scripts passed without identifying either issue.

## Assignment checklist

The owner column suggests roles. Replace each role with an assignee and update the review date, status and evidence after retesting. Record only sanitized evidence. Use the detailed findings below for the next check.

| ID | Requirement | Status | Suggested owner | Reviewed (IST) |
|---|---|---|---|---|
| 1 | [Template approval status](#check-1) | Done | Messaging lead | 2026-12-30 |
| 2 | [STOP and the manual follow-up list](#check-2) | Done | Messaging lead | 2026-12-30 |
| 3 | [Weekly cap and sending hours](#check-3) | Done | Messaging lead | 2026-12-30 |
| 4 | [Organization-specific bank threshold](#check-4) | Done | Payments lead | 2026-12-30 |
| 5 | [Duplicate references and conflicts](#check-5) | Done | Accountant | 2026-12-30 |
| 6 | [Before and after pilot report](#check-6) | Done | Finance lead | 2026-12-30 |
| 7 | [Terminology across screens and documents](#check-7) | Partial | Product lead | 2026-12-30 |
| 8 | [Housing society preset](#check-8) | Done | Onboarding lead | 2026-12-30 |
| 9 | [Recurring charges and arrears](#check-9) | Done | Finance lead | 2026-12-30 |
| 10 | [Partial payments and receipts](#check-10) | Done | Accountant | 2026-12-30 |
| 11 | [Combined statement across linked units](#check-11) | Done | Accountant | 2026-12-30 |
| 12 | [Escalation ownership and SLA](#check-12) | Done | Support lead | 2026-12-30 |
| 13 | [Payer complaints and disputes](#check-13) | Done | Support lead | 2026-12-30 |
| 14 | [Versioned consent and renewal](#check-14) | Partial | Privacy lead | 2026-12-30 |
| 15 | [Compliance settings by vertical](#check-15) | Partial | Privacy lead | 2026-12-30 |
| 16 | [Roles and tenant-scoped queries](#check-16) | Done | Engineering lead | 2026-12-30 |
| 17 | [Demo login and reset](#check-17) | Done | Product lead | 2026-12-30 |
| 18 | [Case-study PDF](#check-18) | Done | Sales lead | 2026-12-30 |
| 19 | [Unit economics](#check-19) | Done | Finance lead | 2026-12-30 |
| 20 | [Monthly investor update](#check-20) | Partial | Finance lead | 2026-12-30 |
| 21 | [Direct bank or UPI feed](#check-21) | Done | Payments lead | 2026-12-30 |
| 22 | [OCR pre-check and approval](#check-22) | Partial | Product lead | 2026-12-30 |
| 23 | [Multi-tenant architecture](#check-23) | Done | Engineering lead | 2026-12-30 |
| 24 | [Voice-call escalation](#check-24) | Missing | Product lead | 2026-12-30 |
| 25 | [English and a local template language](#check-25) | Partial | Messaging lead | 2026-12-30 |
| 26 | [WhatsApp template management](#check-26) | Done | Messaging lead | 2026-12-30 |
| 27 | [Public partner API and webhooks](#check-27) | Missing | Integrations lead | 2026-12-30 |
| 28 | [Partner payout tracking](#check-28) | Done | Finance lead | 2026-12-30 |
| 29 | [Cohort comparison and prediction](#check-29) | Partial | Analytics lead | 2026-12-30 |
| 30 | [Self-service onboarding](#check-30) | Done | Onboarding lead | 2026-12-30 |
| 31 | [Landing page content](#check-31) | Done | Marketing lead | 2026-12-30 |

## Phase 1 · Messaging and verification

<a id="check-1"></a>

### 1. Template approval status · Done

The workspace stores each template’s Meta ID and status. Admins can refresh the provider status. Signed callbacks update the matching organization and create an audit event. A signed test callback changed PENDING to APPROVED and wrote one audit event.

- **Source** · [app/Platform/ChatController.php:108–132](../app/Platform/ChatController.php) · [app/Platform/ChatWebhook.php:157–169](../app/Platform/ChatWebhook.php) · [resources/views/platform/chat.blade.php:85–101](../resources/views/platform/chat.blade.php)
- **Related tests** · [tests/chat.php](../tests/chat.php)
- **Next check** · Capture a real status change from pending to approved or rejected. Check the sender, language and audit event.

<a id="check-2"></a>

### 2. STOP and the manual follow-up list · Done

STOP records the opt-out, cancels pending work, queues one acknowledgment and lists the contact for manual follow-up. Re-enrollment is locked until the next India calendar month.

- **Source** · [app/Platform/ChatWebhook.php:66–113](../app/Platform/ChatWebhook.php) · [app/Platform/Org.php:87–101](../app/Platform/Org.php) · [resources/views/platform/chat.blade.php:123–130](../resources/views/platform/chat.blade.php)
- **Related tests** · [tests/chat.php](../tests/chat.php) · [tests/platform.php](../tests/platform.php)
- **Next check** · Send STOP twice from a pilot phone. Confirm one acknowledgment, no new reminders and a manual-list entry. A full weekly quota can delay the acknowledgment.

<a id="check-3"></a>

### 3. Weekly cap and sending hours · Done

The default is three outbound messages per payer in seven rolling days, from 09:00 inclusive to 19:00 exclusive IST. The channel stores both limits. Tests cover the cap and opening time.

- **Source** · [database/migrations/2026_12_30_000012_chat.php:18–20](../database/migrations/2026_12_30_000012_chat.php) · [app/Platform/ChatEngine.php:27–30, 131–144, 210–217](../app/Platform/ChatEngine.php)
- **Related tests** · [tests/chat.php](../tests/chat.php)
- **Next check** · Check 18:59 and 19:00 IST and a capped receipt. Verify actual delivery timestamps and follow-up handling.

<a id="check-4"></a>

### 4. Organization-specific bank threshold · Done

The admin can set 0.50 through 1.00, with 0.95 as the default. The matcher also holds uncertain or competing claims even at a high score. Two workspaces kept different thresholds of 0.98 and 0.95 in a local check.

- **Source** · [app/Platform/BankController.php:80–96](../app/Platform/BankController.php) · [app/Platform/BankReconciler.php:15–18, 198–206](../app/Platform/BankReconciler.php) · [resources/views/platform/bank.blade.php:75–83](../resources/views/platform/bank.blade.php)
- **Related tests** · [tests/bank.php](../tests/bank.php) · [tests/bank-routes.php](../tests/bank-routes.php)
- **Next check** · Confirm a 0.96 candidate stays under review at 0.98. Check the default workspace remains at 0.95.

<a id="check-5"></a>

### 5. Duplicate references and conflicts · Done

A normalized reference reused on a different charge holds both open claims. A verified receipt survives a later conflict. A manual override requires a reason.

- **Source** · [app/Platform/Ledger.php:54–66, 90–100](../app/Platform/Ledger.php) · [app/Platform/Portal.php:52–63](../app/Platform/Portal.php)
- **Related tests** · [tests/platform.php](../tests/platform.php) · [tests/bank.php](../tests/bank.php)
- **Next check** · Try the same reference on two units and retry approval. Confirm one credit, one receipt and an audit trail for the decision.

<a id="check-6"></a>

### 6. Before and after pilot report · Done

The owner enters a baseline recovery percentage. The pilot PDF compares it with the current recovery of entries due in the selected month and shows the percentage-point change. The baseline is organization-wide. In a synthetic example, ₹50 verified against ₹200 due produced 25% recovery and a rise of 15 points from 10%.

- **Source** · [app/Platform/FinanceOwner.php:71–95](../app/Platform/FinanceOwner.php) · [resources/views/platform/finance-owner.blade.php:55–64](../resources/views/platform/finance-owner.blade.php) · [resources/views/platform/finance-pdf.blade.php:99–109](../resources/views/platform/finance-pdf.blade.php)
- **Related tests** · [tests/finance.php](../tests/finance.php)
- **Next check** · Record the baseline period and source separately. Use a comparable group and verify the report before sharing.

## Phase 2 · Billing, operations and reporting

<a id="check-7"></a>

### 7. Terminology across screens and documents · Partial

Organization labels drive the ledger, statement and reminder drafts. Some screens retain fixed terms such as Payer in Support. Changing labels does not rewrite saved templates.

- **Source** · [app/Platform/Org.php:11–49](../app/Platform/Org.php) · [app/Platform/Setup.php:23–55](../app/Platform/Setup.php) · [resources/views/platform/cases.blade.php:10](../resources/views/platform/cases.blade.php) · [resources/views/platform/finance-pdf.blade.php:56–75](../resources/views/platform/finance-pdf.blade.php)
- **Related tests** · [tests/platform-browser.cjs](../tests/platform-browser.cjs) · [tests/finance.php](../tests/finance.php)
- **Next check** · Set Flat, Resident and Maintenance and review every role, PDF and template. Replace leftover fixed business labels while preserving existing approvals.

<a id="check-8"></a>

### 8. Housing society preset · Done

The society preset sets Flat, Resident, Maintenance and monthly billing. The sample workspace seeds four flats. The browser test checks the Flat label after signup.

- **Source** · [app/Platform/Org.php:11–33](../app/Platform/Org.php) · [app/Platform/Access.php:94–115](../app/Platform/Access.php) · [resources/views/platform/setup.blade.php:10–18](../resources/views/platform/setup.blade.php)
- **Related tests** · [tests/platform-browser.cjs](../tests/platform-browser.cjs)
- **Next check** · Onboard a second society from a blank workspace and verify imported rows, statements and terminology with its manager.

<a id="check-9"></a>

### 9. Recurring charges and arrears · Done

A 00:05 IST job generates monthly and quarterly entries. The original due day anchors shorter months. Arrears link to the original open charge and do not become another receivable. The UI reruns the current month only.

- **Source** · [app/Platform/Finance.php:33–81](../app/Platform/Finance.php) · [routes/platform-console.php:15–25](../routes/platform-console.php) · [app/Platform/FinanceController.php:41–63](../app/Platform/FinanceController.php) · [resources/views/platform/finance.blade.php:59–86](../resources/views/platform/finance.blade.php)
- **Related tests** · [tests/finance.php](../tests/finance.php)
- **Next check** · Repeat the January 31 cycle with a partial payment. Confirm February and March dates, a single carry-forward and no duplicate amount. Document how to recover a missed month.

<a id="check-10"></a>

### 10. Partial payments and receipts · Done

A verified credit reduces the balance in paise. The ledger changes from partial to paid on settlement. Each distinct credit has its own receipt with the remaining balance at issue.

- **Source** · [app/Platform/Ledger.php:77–118](../app/Platform/Ledger.php) · [resources/views/platform/home.blade.php:7–10](../resources/views/platform/home.blade.php) · [resources/views/platform/receipt.blade.php:2–6](../resources/views/platform/receipt.blade.php)
- **Related tests** · [tests/platform.php](../tests/platform.php) · [tests/platform-browser.cjs](../tests/platform-browser.cjs) · [tests/finance.php](../tests/finance.php)
- **Next check** · Verify two installments of ₹75.50 and ₹24.50 against a ₹100 balance. Reject an excess credit and confirm replay returns the same receipt.

<a id="check-11"></a>

### 11. Combined statement across linked units · Done

The signed-in payer receives a single PDF for all linked units. It totals balances by currency and shows opening arrears without adding them twice. The test PDF showed ₹150 still due across two ₹100 charges after one ₹50 payment.

- **Source** · [app/Platform/FinanceController.php:66–85](../app/Platform/FinanceController.php) · [resources/views/platform/finance-pdf.blade.php:56–75](../resources/views/platform/finance-pdf.blade.php) · [routes/finance.php:7–10](../routes/finance.php)
- **Related tests** · [tests/finance.php](../tests/finance.php) · [tests/platform-browser.cjs](../tests/platform-browser.cjs)
- **Next check** · Check both linked names, the balance total and absence of an unrelated unit. Revoke one link and export again.

<a id="check-12"></a>

### 12. Escalation ownership and SLA · Done

Escalations carry an owner and 24-hour deadline. The minute job alerts the office once when overdue. The dashboard shows overdue counts. Email depends on the configured channel and goes to office recipients.

- **Source** · [app/Platform/Office.php:51–67](../app/Platform/Office.php) · [app/Platform/Team.php:61–89](../app/Platform/Team.php) · [app/Platform/Operations.php:131–143, 170–174](../app/Platform/Operations.php) · [resources/views/platform/cases.blade.php:5–15](../resources/views/platform/cases.blade.php)
- **Related tests** · [tests/office.php](../tests/office.php) · [tests/operations.php](../tests/operations.php)
- **Next check** · Assign a case to staff and let it pass its deadline. Confirm the office inbox and configured mailbox receive the alert once.

<a id="check-13"></a>

### 13. Payer complaints and disputes · Done

Payers can open a complaint or dispute and see their own cases. Staff can assign the owner, record a resolution and trigger an update. Both transitions are audited. A controller-level check recorded three audit events and two payer alerts from opening through resolution.

- **Source** · [app/Platform/Team.php:54–90](../app/Platform/Team.php) · [resources/views/platform/cases.blade.php:5–15](../resources/views/platform/cases.blade.php) · [routes/platform.php:35–40](../routes/platform.php)
- **Related tests** · [tests/platform.php](../tests/platform.php) · [tests/operations.php](../tests/operations.php)
- **Next check** · Retest through both user interfaces. Confirm that staff see the assigned complaint, the payer can see its resolution and other payers cannot view it.

<a id="check-14"></a>

### 14. Versioned consent and renewal · Partial

Consent events save the text and version. Changing the text increments the organization’s version. A payer already opted in cannot record acceptance of the revised text by choosing opt-in again. Eligibility checks only the opt-in state. In a local check the current policy was v2, the latest acceptance remained v1 and WhatsApp eligibility stayed true.

- **Source** · [app/Platform/Team.php:93–111](../app/Platform/Team.php) · [app/Platform/Org.php:87–101](../app/Platform/Org.php) · [app/Platform/ChatService.php:16–22](../app/Platform/ChatService.php)
- **Related tests** · [tests/platform.php](../tests/platform.php) · [tests/chat.php](../tests/chat.php)
- **Next check** · Define when renewal is required. Record a fresh acceptance of the revised version without forcing STOP. Test stale consent, renewal and the existing opt-out lock.

<a id="check-15"></a>

### 15. Compliance settings by vertical · Partial

Retention, exit behavior, data export and scheduled minimization are configurable per organization. All six presets start with the same 365-day retention and retain policy. Changes to retention alone do not increment a separate policy version.

- **Source** · [app/Platform/Org.php:26–33](../app/Platform/Org.php) · [app/Platform/Team.php:93–103](../app/Platform/Team.php) · [app/Platform/OperationsRetention.php:20–71](../app/Platform/OperationsRetention.php) · [app/Platform/Operations.php:14–45](../app/Platform/Operations.php)
- **Related tests** · [tests/operations.php](../tests/operations.php)
- **Next check** · Approve a policy per vertical and document effective dates and version changes. Retest deletion and retention with shared units and financial records.

<a id="check-16"></a>

### 16. Roles and tenant-scoped queries · Done

Admin, staff, accountant, viewer and payer access are checked against membership. Owner access requires two factors. Viewer writes and selected cross-organization receipt, case and finance requests are blocked.

- **Source** · [app/Platform/Workspace.php:14–44](../app/Platform/Workspace.php) · [app/Platform/Org.php:57–65](../app/Platform/Org.php) · [app/Platform/OwnerGate.php:11–24](../app/Platform/OwnerGate.php) · [app/Platform/Team.php:25–50](../app/Platform/Team.php)
- **Related tests** · [tests/platform.php](../tests/platform.php) · [tests/finance.php](../tests/finance.php) · [tests/bank-routes.php](../tests/bank-routes.php) · [tests/legacy.php](../tests/legacy.php)
- **Next check** · Exercise each role against another organization’s IDs and downloads. Repeat after revocation and impersonation expiry.

<a id="check-17"></a>

### 17. Demo login and reset · Done

The demo switch creates a fresh sample society in one click. Reset creates another isolated workspace. The scheduled cleanup removes eligible demos older than a day. Provider access is blocked.

- **Source** · [app/Platform/Access.php:94–115](../app/Platform/Access.php) · [resources/views/platform/layout.blade.php:14–16](../resources/views/platform/layout.blade.php) · [app/Platform/OperationsRetention.php:22–25, 139–159](../app/Platform/OperationsRetention.php)
- **Related tests** · [tests/platform-browser.cjs](../tests/platform-browser.cjs) · [tests/operations.php](../tests/operations.php)
- **Next check** · Change an example record, reset and confirm the new workspace has the original sample balances. Confirm expiry and external-send suppression.

<a id="check-18"></a>

### 18. Case-study PDF · Done

The finance screen links a case-study PDF with problem, workflow, results and a clearly marked quote placeholder. It uses the report template shared with pilot analytics.

- **Source** · [resources/views/platform/finance.blade.php:49–54](../resources/views/platform/finance.blade.php) · [resources/views/platform/finance-pdf.blade.php:90–118](../resources/views/platform/finance-pdf.blade.php) · [app/Platform/FinanceController.php:87–98](../app/Platform/FinanceController.php)
- **Related tests** · [tests/finance.php](../tests/finance.php)
- **Next check** · Reconcile the results and replace the placeholder only after customer approval. Obtain publication permission.

<a id="check-19"></a>

### 19. Unit economics · Done

The owner portfolio calculates estimated API and hosting costs, fees, gross margin and acquisition-cost payback. Setup fees are excluded from recurring contribution. Inputs are estimates until reconciled.

- **Source** · [app/Platform/Finance.php:121–145](../app/Platform/Finance.php) · [resources/views/platform/finance-portfolio.blade.php:14–27](../resources/views/platform/finance-portfolio.blade.php) · [app/Platform/FinanceOwner.php:18–42](../app/Platform/FinanceOwner.php)
- **Related tests** · [tests/finance.php](../tests/finance.php)
- **Next check** · Compare one month against messaging bills, hosting costs and collected invoice revenue. Check the treatment of zero or negative contribution.

<a id="check-20"></a>

### 20. Monthly investor update · Partial

The owner can download a monthly PDF. It uses current adoption counts with selected-month financial data. A fresh installation can include the empty legacy projection as an active pilot, so the count can overstate customer traction. A fresh MySQL installation with no members reported one pilot or live organization.

- **Source** · [app/Platform/FinanceOwner.php:18–56](../app/Platform/FinanceOwner.php) · [app/Platform/Legacy.php:39–47](../app/Platform/Legacy.php) · [database/migrations/2026_12_30_000010_platform.php:114](../database/migrations/2026_12_30_000010_platform.php) · [resources/views/platform/finance-pdf.blade.php:76–89](../resources/views/platform/finance-pdf.blade.php)
- **Related tests** · [tests/finance.php](../tests/finance.php) · [tests/legacy.php](../tests/legacy.php)
- **Next check** · Exclude or separately classify empty legacy workspaces and distinguish paying customers from pilots. Reconcile the count to customer records before sharing.

## Phase 3 · Integrations and scale

<a id="check-21"></a>

### 21. Direct bank or UPI feed · Done

An authorized admin can request one day of INR UPI payments from Razorpay over HTTPS. It is a read-only, manual PSP pull with pagination, reference deduplication and refund holds. A captured payment alone does not prove final bank settlement.

- **Source** · [app/Platform/BankFeed.php:15–51, 61–104, 127–151](../app/Platform/BankFeed.php) · [routes/bank.php:7](../routes/bank.php) · [resources/views/platform/bank.blade.php:58–67](../resources/views/platform/bank.blade.php)
- **Related tests** · [tests/bank-feed.php](../tests/bank-feed.php)
- **Next check** · With authorization, compare provider IDs, UPI references and refunds to one customer’s settlement records. The automated tests used simulated responses.

<a id="check-22"></a>

### 22. OCR pre-check and approval · Partial

The review screen shows extracted date and confidence, highlights uncertainty and pre-fills amount and reference. The accountant must attest to checking the actual bank credit and then confirm. A conflicting claim requires notes.

- **Source** · [resources/views/platform/home.blade.php:14–25](../resources/views/platform/home.blade.php) · [app/Platform/Portal.php:52–63](../app/Platform/Portal.php) · [app/Platform/ChatOcr.php](../app/Platform/ChatOcr.php)
- **Related tests** · [tests/chat.php](../tests/chat.php) · [tests/platform-browser.cjs](../tests/platform-browser.cjs) · [tests/browser-privacy.cjs](../tests/browser-privacy.cjs)
- **Next check** · Keep the independent bank check. Agree on the approval interaction, then exercise high- and low-confidence evidence on a phone and the office screen.

<a id="check-23"></a>

### 23. Multi-tenant architecture · Done

Organizations share a schema. Membership is resolved for each workspace request and application queries filter by organization. There is no independent database row policy. Tenant tests cover multiple actions but cannot establish universal isolation.

- **Source** · [app/Platform/Workspace.php:14–44](../app/Platform/Workspace.php) · [app/Platform/Org.php:57–65](../app/Platform/Org.php) · [database/migrations/2026_12_30_000010_platform.php:13–65](../database/migrations/2026_12_30_000010_platform.php)
- **Related tests** · [tests/platform.php](../tests/platform.php) · [tests/legacy.php](../tests/legacy.php) · [tests/finance.php](../tests/finance.php) · [tests/bank.php](../tests/bank.php) · [tests/chat.php](../tests/chat.php)
- **Next check** · Test 50 concurrent organizations with distinct synthetic records. Include background jobs, attachments, credential boundaries, exports and suspended access. Record throughput and any foreign rows.

<a id="check-24"></a>

### 24. Voice-call escalation · Missing

The owner settings reserve a voice flag. No call provider, call worker, recording references or voice opt-out workflow are wired. The original brief makes this customer-dependent.

- **Source** · [app/Platform/Owner.php:69–82](../app/Platform/Owner.php) · [resources/views/platform/organization.blade.php](../resources/views/platform/organization.blade.php) · [docs/VALIDATION.md](../docs/VALIDATION.md)
- **Related tests** · No dedicated test
- **Next check** · Defer until a customer requests voice and the chat loop has passed a real pilot. Define consent, escalation and recording handling first.

<a id="check-25"></a>

### 25. English and a local template language · Partial

Templates are keyed by organization, kind and language. Each sender has one selected language. The supplied defaults and several selection and help prompts are English. The package does not supply a complete second language.

- **Source** · [app/Platform/ChatController.php:43–50, 77–101](../app/Platform/ChatController.php) · [app/Platform/ChatEngine.php:147–151, 191–208](../app/Platform/ChatEngine.php) · [app/Platform/ChatService.php:23–31, 138–160](../app/Platform/ChatService.php) · [app/Platform/Setup.php:52–60](../app/Platform/Setup.php)
- **Related tests** · [tests/chat.php](../tests/chat.php)
- **Next check** · Choose the pilot language with the customer. Translate all five template types and free-text prompts, obtain approval and test both supported language paths.

<a id="check-26"></a>

### 26. WhatsApp template management · Done

The workspace WhatsApp page supports creating drafts, editing, submitting for review and refreshing approval state. Meta makes the final decision. Demo and local preview sessions restrict configuration.

- **Source** · [routes/chat.php:6–10](../routes/chat.php) · [app/Platform/ChatController.php:77–132](../app/Platform/ChatController.php) · [app/Platform/ChatCloud.php:109–150](../app/Platform/ChatCloud.php) · [resources/views/platform/chat.blade.php:62–103](../resources/views/platform/chat.blade.php)
- **Related tests** · [tests/chat.php](../tests/chat.php)
- **Next check** · Use a real test sender to check approved, rejected and revised templates. Verify the receipt document header and status refresh.

<a id="check-27"></a>

### 27. Public partner API and webhooks · Missing

The existing OAuth MCP tools serve the original family portal. The signed Meta callback is inbound. Neither exposes a public ERP API or an outbound partner event service.

- **Source** · [routes/ai.php:6–8](../routes/ai.php) · [routes/chat-public.php:7–10](../routes/chat-public.php) · [routes/platform.php](../routes/platform.php) · [docs/VALIDATION.md](../docs/VALIDATION.md)
- **Related tests** · [tests/channels.php](../tests/channels.php) · [tests/chat.php](../tests/chat.php)
- **Next check** · Defer until a partner requests a defined integration. Agree on event schema, access scopes, signing, idempotency, rate limits and replay tests.

<a id="check-28"></a>

### 28. Partner payout tracking · Done

The owner can approve or decline referral awards and record a payout reference after an external transfer. The separate partner portal shows the award status. FeeSync does not move the money.

- **Source** · [app/Platform/Referral.php:193–224](../app/Platform/Referral.php) · [resources/views/platform/referral-owner.blade.php:80–97](../resources/views/platform/referral-owner.blade.php) · [routes/referral.php](../routes/referral.php)
- **Related tests** · [tests/referral.php](../tests/referral.php) · [tests/bank-routes.php](../tests/bank-routes.php)
- **Next check** · Reconcile a real externally authorized transfer to an approved award and check the duplicate-reference guard. No transfer was made during this audit.

<a id="check-29"></a>

### 29. Cohort comparison and prediction · Partial

The finance dashboard compares three due-month cohorts using current verified balances. Match reviews track sampled accuracy. Risk prediction is deferred until there are at least six months of suitable records.

- **Source** · [app/Platform/Finance.php:83–146](../app/Platform/Finance.php) · [app/Platform/FinanceController.php:23–31](../app/Platform/FinanceController.php) · [resources/views/platform/finance.blade.php:36–48](../resources/views/platform/finance.blade.php) · [app/Platform/Quality.php:10–36](../app/Platform/Quality.php)
- **Related tests** · [tests/finance.php](../tests/finance.php) · [tests/office.php](../tests/office.php)
- **Next check** · Label current-balance cohorts clearly. After six months, check the historical data and agree on outcome definitions and a validation plan before considering predictions.

<a id="check-30"></a>

### 30. Self-service onboarding · Done

Public signup creates an administrator. The seven-step wizard supports previews, transactional CSV import, drafts and activation. Chrome reached a society pilot through the public UI. Live Meta onboarding still depends on provider approvals.

- **Source** · [app/Platform/Access.php:47–54](../app/Platform/Access.php) · [app/Platform/Setup.php:20–146](../app/Platform/Setup.php) · [resources/views/platform/setup.blade.php:10–34](../resources/views/platform/setup.blade.php) · [routes/platform.php:8–32](../routes/platform.php)
- **Related tests** · [tests/platform-browser.cjs](../tests/platform-browser.cjs) · [tests/platform.php](../tests/platform.php)
- **Next check** · Time a new customer completing the setup without a developer. Record whether it takes under 30 minutes and account separately for external approvals.

## Landing page

<a id="check-31"></a>

### 31. Landing page content · Done

All 12 requested topics are present. The problem and five-step workflow share a section. Trust uses a pilot placeholder and a status link. The form stores an owner lead, with email conditional on configuration.

- **Source** · [resources/views/platform/site.blade.php:13–77](../resources/views/platform/site.blade.php) · [app/Platform/Site.php:12–47](../app/Platform/Site.php) · [resources/views/platform/info.blade.php](../resources/views/platform/info.blade.php)
- **Related tests** · [tests/platform-browser.cjs](../tests/platform-browser.cjs) · [tests/platform.php](../tests/platform.php)
- **Next check** · Review the twelve topics in the page review with the customer. Confirm actual lead email delivery, legal wording, mobile devices and a Lighthouse score above 90. Publish only approved results.

## Landing page content

[resources/views/platform/site.blade.php](../resources/views/platform/site.blade.php) contains all 12 requested topics. Some share a section. Pricing is discussed with the customer. The site does not provide a public price list or a verified testimonial. [app/Platform/Site.php:33–45](../app/Platform/Site.php) handles pilot leads.

| Topic | Lines | What visitors see |
|---|---|---|
| Hero | 13–26 | Service promise and entry points for a pilot and demo. |
| Problem | 28–29 | Manual follow-up and the difficulty of matching payment proof. |
| How it works | 30–31 | Five steps explain the collection workflow. |
| Features | 33–45 | Specific tools for reminders, verification and reporting. |
| Who it serves | 46–48 | Use cases for different organizations. |
| Verification modes | 49–51 | Office review and assisted bank matching. |
| Privacy | 52 | Handling of payment information and proofs. |
| Trust | 53 | Pilot placeholder and service status link. Customer evidence is still needed. |
| Pricing | 54–55 | Pricing information for the pilot conversation. |
| Pilot request | 56–64 | Lead captured for the owner. Verify delivery to the configured mailbox. |
| FAQ | 66–74 | Answers to practical questions before onboarding. |
| Footer | 77 | Access and further information links. |

## Test coverage by file

References connect each file to a relevant item or supporting control. The two portals have distinct workflows. The original school tests alone cannot validate the multi-organization workspace.

| File | Result | Item or control | Scope |
|---|---|---|---|
| [tests/platform.php](../tests/platform.php) | Passed | 2, 5, 10, 13–14, 16, 23, 30–31 | Owner login with test email, support, permissions, consent, imports, payment conflicts and balances across workspaces. |
| [tests/office.php](../tests/office.php) | Passed | 12, 29 | Office register, escalation, offline reports and sampled match errors. |
| [tests/legacy.php](../tests/legacy.php) | Passed | 16, 20, 23 | Projection, identity links and revocation. The empty-workspace adoption count required a separate check. |
| [tests/bank.php](../tests/bank.php) | Passed | 4–5, 23 | Ten strong sample credits matched ten reports. Reviews include conflicts and uncertain candidates. The result does not estimate real match rates. |
| [tests/bank-routes.php](../tests/bank-routes.php) | Passed | 4, 16, 28 | Web middleware, role restrictions, mode changes, mapped CSV, debit and credit columns and referral signup. |
| [tests/bank-feed.php](../tests/bank-feed.php) | Passed | 21 | Simulated Razorpay payments, pagination, retries, duplicate references and refunds. |
| [tests/chat.php](../tests/chat.php) | Passed | 1–3, 14, 22–23, 25–27 | Signed callbacks, screenshot fields, ambiguous matches, receipt PDF, STOP, cap, opening hour, retry and simulated Meta transport. |
| [tests/finance.php](../tests/finance.php) | Passed | 6–7, 9–11, 16, 18–20, 23, 29 | Four billing models, invoice retries, calendar anchoring, arrears and five PDFs. A ₹40.25 installment on ₹100 left ₹59.75. |
| [tests/operations.php](../tests/operations.php) | Passed | 12–15, 17 | Overdue alerts, simulated service checks, mail retries, exports, retention, shared payers and demo expiry. |
| [tests/backup.php](../tests/backup.php) | Passed | Recovery control | SQLite and private-file restore, tamper checks and rejection of a wrong archive key. |
| [tests/referral.php](../tests/referral.php) | Passed | 28 | Partner access, award state and payout recording. No funds moved. |
| [tests/accounting.php](../tests/accounting.php) | Passed | Handoff control | Tally XML and QuickBooks CSV, simulated Zoho drafts and retry protection. |
| [tests/browser-privacy.cjs](../tests/browser-privacy.cjs) | Passed | 22 · school portal | Chrome OCR, transport fields, cancellation, timeouts, retry and intentional error responses. |
| [tests/release-flow.cjs](../tests/release-flow.cjs) | Passed | 5, 10–12, 22 · school portal | MySQL upgrade and Chrome workflow from a generated image through sibling selection, conflicts, escalation, receipt and exports. |
| [tests/platform-browser.cjs](../tests/platform-browser.cjs) | Passed | 7–8, 10–11, 17, 22, 30–31 | Chrome signup, housing wizard, demo, narrow layout, leads, help request, partial payment, statement and receipt downloads. |
| [tests/settlement-race.php](../tests/settlement-race.php) | Passed | 5 · school portal | Concurrent approval by two processes issued one receipt and one notice. |
| [tests/channels.php](../tests/channels.php) | Passed | 27 · school portal | Family MCP tools and a WhatsApp image reply linking to the portal with a fake provider. |
| [tests/platform-bootstrap.php](../tests/platform-bootstrap.php) | Supporting file | Test setup | In-memory SQLite harness used by the isolated PHP scripts. |
| [tests/README.md](../tests/README.md) | Supporting file | Instructions | Local release, browser, channel and concurrency test prerequisites. |
| [tests/fixtures/previous-office.sql](../tests/fixtures/previous-office.sql) | Supporting file | Upgrade fixture | Earlier school schema and sample records used to exercise the upgrade. |

## Pilot checks awaiting evidence

Record the responsible person, date, environment, result, redacted evidence and any open discrepancy for each check. These checks remain open.

- [ ] **Privacy lead** · Set the consent renewal rule and approve policy versions for the first vertical. Repeat the revised-text test and verify STOP before sending real reminders.

- [ ] **Engineering lead** · On the target host, rehearse upgrade and restore in a separate database. Check HTTPS, the public web root, scheduler, OCR, backups and rollback. Reconcile restored receipt counts and totals.

- [ ] **Messaging lead** · With permission, use a real test phone and sender. Verify template decisions, delivery, screenshot intake, ambiguous units, reply, PDF, STOP, quota and both time boundaries. Check email codes and overdue alerts in real inboxes.

- [ ] **Onboarding lead** · Time a first-time administrator from signup through CSV and activation. Record any developer intervention. Compare elapsed time with the 30-minute goal and report provider wait separately.

- [ ] **Accountant** · Reconcile a representative cycle to original credits. Count correctly matched valid proofs divided by all valid proofs against the 90% goal. Record unmatched items, duplicate receipts and false confirmations separately. Sign off on installments, arrears, invoice and exports.

- [ ] **Integrations lead** · Using a customer-authorized test account, reconcile a provider pull to settlement records or review an accounting draft. Check refunds and retries before any production use.

- [ ] **Engineering lead** · Check tenant separation and performance under a 50-organization workload. Test real mobile screens, accessibility, public status monitoring and Lighthouse. Document device names, response times and any data leakage.

- [ ] **Finance lead** · Verify adoption counts against actual customers, separate pilots from paying accounts, reconcile margins to costs and check the selected reporting period. Obtain approval for claims, quotes, pricing and public legal copy.
