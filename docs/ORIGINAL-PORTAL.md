# Original school portal · FeeSync AI Agent

This guide describes the original school installation. For organization workspaces and the current verification results, see the [FeeSync 2.0 overview](../README.md).

**School fee collection with accountant approval.** We built FeeSync AI Agent to remind families when a fee is due, read payment details from a screenshot, ask which child a payment belongs to, and flag cases that need a person. The school receives payment directly. Its accountant checks the bank deposit and authorizes the receipt.

**Release status — pilot release candidate.** Parents use the signed-in family portal to submit payment details and download PDFs. ChatGPT can answer family fee questions. Optional WhatsApp messages can carry reminders and links to the portal.

## Follow one payment

**Reminder → direct payment to school → screenshot read on the parent's device → report received → bank credit verified → PDF receipt in the fee book.**

| Step | Actor | Action and outcome |
| --- | --- | --- |
| 1 | School admin | Enters “Collect ₹1,500 from Class 4 for the science trip by 15 January 2027.” Reviews the amount, deadline and roster before starting the collection. |
| 2 | Agent | Creates an individual fee for each selected child and prepares notices for linked parents. With the scheduler running, it checks for overdue fees and fees due within three days at 09:00 India time. |
| 3 | Parent | Opens the fee book, chooses the child and pays the school using its UPI ID, QR code or bank details. A parent who has paid can go straight to reporting it. |
| 4 | Parent and agent | The parent selects the screenshot in the portal. The browser reads the amount, reference, date, time and payee where legible. The parent reviews the fields and presses **Send report to school**. FeeSync acknowledges the saved report. |
| 5 | Agent | Routes the report to the school office and pauses routine reminders for the attributed fee while it is under review. See the decision branches below. |
| 6 | Accountant | Checks the credit in the school's bank records. The accountant can ask the family a question or confirm the verified reference, amount and bank date. |
| 7 | Agent and parent | On approval, FeeSync records the payment, issues one numbered receipt and adds a family inbox notice. The parent downloads the PDF. Closing the class collection preserves the ledger and family statements. |

### How the agent handles exceptions

```mermaid
flowchart TD
    A["Report saved"] --> B{"Child and fee selected?"}
    B -->|No| C["Ask the parent which fee"]
    C -->|Parent chooses| D{"Reference readable and consistent?"}
    B -->|Yes| D
    D -->|No| E["Office investigates the report"]
    D -->|Yes| F["Accountant checks the bank credit"]
    E -->|Resolved| F
    F -->|Confirmed| G["Mark paid and issue the PDF"]
    F -->|Credit unconfirmed| H["Keep the case open"]
```

- **Arun and Anya both owe ₹1,500 →** If the report has no selected fee, show the guardian the linked children and their fees. Record the choice. An unanswered case stays visible to the office.
- **Reference unreadable →** Keep the report in the missing-reference queue. The family can provide a clearer screenshot on the same case. The office can identify the transfer from its bank records.
- **Same report retried →** Return the existing case. **Same reference claimed for a different child →** Flag a conflict for the accountant.
- **Family question unanswered for 24 hours →** Flag the case for office follow-up. The office can see the case history, its owner and the next action.
- **Approval repeated →** Keep the existing receipt. The bank credit and invoice can each be settled once.

The AI component is the bundled English Tesseract OCR model. Class instructions use a supported English pattern and a staff preview. Scheduled jobs, field-confidence thresholds and database rules handle reminders, routing and settlement. The accountant owns the decision to mark a fee **Paid**.

## What each person can do

| Person | Access and features |
| --- | --- |
| Parent | One login for linked children. See fees and notices, report a payment, reply to the office, download a receipt or get a date-filtered statement for one child or the family. |
| School staff | Manage student records and guardian links, issue account invitations, import or export CSV registers, configure payment details, start class collections and send announcements. |
| Accountant | Review outstanding reports, resolve conflicts, confirm bank credits and download the deposit register or a fee ledger filtered by collection, due date and status. |

### Ask FeeSync in ChatGPT

Connect the parent's account using OAuth at `/mcp/customer`. The current release exposes four tools.

| Example request | Tool |
| --- | --- |
| “Which fees are pending for my children?” | `list_my_fees` |
| “Do I have unread reminders or questions from the school?” | `list_my_messages` |
| “I paid Arun's fee. Find it and give me the reporting link.” | `prepare_my_payment` |
| “Mark message 12 as read.” | `mark_my_message_read` |

### Planned chat workflow

**Reminder in chat → parent pays the school → parent attaches a screenshot in chat → FeeSync acknowledges the report → accountant verifies the deposit → parent receives the PDF in chat.**

This flow requires new channel integrations. Today a WhatsApp image reply leads to the portal, and the ChatGPT tools return fee information and portal links. Chat screenshot intake, PDF delivery within the conversation and automatic ChatGPT approval notices are planned. An image attached in chat reaches the messaging provider. The on-device privacy description applies to the portal workflow.

## Try the portal release

1. Use **MySQL 8** and a PHP runtime compatible with the bundled dependencies (**PHP 8.4.1+**). The app uses Laravel 12, Vue 3, Laravel MCP with Passport OAuth, and DomPDF.
2. Follow the [installation guide](../CPANEL.md) to install the bundled dependencies, configure `.env` and initialize the keys. For a demo, import [the three-child fixture](../database/FeeSync-Demo.sql) into an **empty** database. Use a separate staging installation for a school pilot.
3. Create the first staff account with `php artisan feesync:create-school-admin office@example.test`. Sign in at `/school/login`. At `/school/register`, create a one-time setup link for the demo guardian, `family.rao@example.invalid`. The family signs in at `/login`.
4. Configure the scheduler for reminders. The portal and its inbox work with optional messaging channels disabled. The installation guide covers WhatsApp enrollment, templates and email settings.

## Verification and pilot

[Recorded release checks](../RELEASE-CHECK.md) cover browser OCR on synthetic screenshots, family access, sibling selection, duplicate handling, concurrent approval, CSV exports and PDF downloads. WhatsApp delivery used a simulated provider. See [test instructions](../tests/README.md) to reproduce the checks.

Before a school rollout, complete the [pilot checklist](../PILOT.md) on the intended cPanel host, on supported physical phones and with the school's accountant. Test actual delivery for every channel the school enables.
