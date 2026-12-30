# WhatsApp pilot guide

An organization administrator connects one dedicated Meta WhatsApp Business sender at **Workspace → WhatsApp**. Existing installations can keep their original `/webhooks/whatsapp` portal-link flow. The new callback includes the workspace ID and uses the new workspace ledger. A sender should have a single active workflow to avoid duplicate reminders.

## Before connecting

1. Use an HTTPS host. Set `APP_URL` to its public origin, `APP_DEBUG=false`, a stable private `APP_KEY` and a working cache store that supports atomic locks. Back up the application key separately. Rotating it without migration can make encrypted provider settings and queued work unreadable.
2. Run the Laravel scheduler every minute. `php artisan feesync:chat` is the worker for the workspace channel. A manual invocation can send real messages on an active workspace.
3. Provide Tesseract CLI on the PHP scheduler account's PATH, with permission to launch local processes. Check `tesseract --version` as that account. The supplied English trained data is under `public/assets/ocr`. Incoming PNG and JPEG images are limited to 5 MiB and 16 million pixels. Missing CLI access, unreadable fields or failed media retrieval leave evidence incomplete for manual review.
4. Obtain an authorized business account ID, WhatsApp phone number ID, supported Graph version, app secret and a private access token with messaging and template-management access. Create a separate random webhook verify token of at least 16 characters. Keep tokens out of logs and screenshots. Redact webhook query strings in access logs.
5. Use a dedicated test number with synthetic data for acceptance. Demo workspaces cannot send messages or configure provider credentials.

## Connect and prepare templates

1. Save the sender IDs, credentials, version, language, maximum messages per rolling seven days, and daily start and end times in India time. Blank credential fields on subsequent saves retain their previous values. Sender IDs cannot be swapped in place. Pause and reconcile queued items before migrating a sender.
2. Copy the workspace callback shown in the form, `https://your-host/webhooks/whatsapp/{organization}`. Configure it in Meta with the same verification token. Subscribe the intended WhatsApp Business Account to the app and enable `messages` and `message_template_status_update`. Keep the signature header and raw JSON body intact through any proxy. The receiver verifies the signature, business account and phone number.
3. Save the five drafts in the language configured for sending. For reminder and follow-up templates, insert `{{1}}` for the account and item, `{{2}}` for the balance and `{{3}}` for the due date, each once in order. Use plain text in the other three bodies. The receipt needs a DOCUMENT header. For a new submission, obtain a sample handle with Meta's resumable upload API using a fictitious PDF. A handle differs from the media ID used for an actual receipt.
4. Submit each new name for utility approval. If you already configured a matching template in Meta, choose **Refresh from Meta** to retrieve its status. Match the exact language, name and body. Refresh before retrying an uncertain submission. Replacing an approved draft resets the local status, so prepare changes during a pause and choose a new provider name. Meta determines approval.
5. Enable WhatsApp under setup, finish onboarding and choose a pilot or live status. Check the first outbound templates and their delivery events on the real devices before extending the rollout.

## What a payment looks like

- Verify each E.164 number and obtain consent before enrollment. Use **People & privacy** to record evidence or let the signed-in payer consent. Only one payer may use a given number within a workspace. Link every intended account.
- Each day the scheduler chooses the earliest eligible open item due in three days or less. An open report pauses reminders for that item. An unassigned screenshot pauses all reminders for that payer. Follow-ups for the same item have a two-day minimum interval.
- A signed message from an enrolled number can contain an image. Meta handles the media. FeeSync downloads it into memory, sends it to local Tesseract and retains only selected fields. Captions and full OCR text are discarded. A temporary encrypted job contains the media ID until completion. Do not assume the portal's on-device privacy model applies to WhatsApp.
- Exactly one open item goes directly to the office queue. For multiple items, reply with the complete `PAY <case> <item>` code from the prompt. The server checks ownership again and never selects by equal amounts alone. The prompt lists up to twelve options. Office staff can assign a missing selection at **WhatsApp → Awaiting a selection** after checking with the sender.
- Verification through an accountant or bank match creates one receipt. During a recent conversation the worker uploads the PDF to Meta and sends one document with an approval caption. Outside the conservative 23-hour response interval it uses the approved document template. A screenshot by itself cannot settle an item.
- **STOP** records the opt-out immediately, cancels pending work and queues one acknowledgment. The contact appears in the manual list. Re-enrollment requires new consent in a later calendar month, using India time.
- Default delivery runs from 09:00 inclusive to 19:00 exclusive IST. All outbound messages count toward the default cap of three per seven days. Once full, reminders and review acknowledgments are skipped. Receipts, selection prompts and STOP acknowledgments wait for capacity. Expired prompts need office follow-up. Check the portal for a receipt even if chat delivery is delayed.

## Troubleshooting and tests

Use the delivery log and workspace alerts. `sent` means Meta has accepted the message. `delivered` and `read` require provider events. Retryable provider responses use 1, 2 and 4 minute backoff. A lost response after a message POST is flagged for manual review to avoid blindly resending an accepted message. Verify the provider's history before following up. A missing template, invalid media, expired prompt or disabled credential needs an office decision. Correct credentials, template status, account links or consent before retrying via an agreed channel.

Run `php tests/chat.php` against the bundled transient test harness. It fakes Meta and passes synthetic OCR fields to the worker. It also checks the real field parser, PDF rendering, selection, replay, opt-out, delivery order, retries, limits and administration view. Verify Tesseract on the intended host, a real provider webhook, receipt delivery, and both manual and bank confirmation with consenting test accounts. Retain event IDs and dates as pilot evidence, excluding credentials and screenshots.

Meta references include the [Cloud API overview](https://developers.facebook.com/documentation/business-messaging/whatsapp/overview), [template endpoints](https://developers.facebook.com/docs/graph-api/reference/whats-app-business-account/message_templates/), [media URL retrieval](https://www.postman.com/meta/whatsapp-business-platform/request/ptjyi84/retrieve-media-url) and [document delivery by media ID](https://www.postman.com/meta/whatsapp-business-platform/request/zjtbdpz/send-document-message-by-id).
