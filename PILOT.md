# Implementation contract and pilot

## Build order and sign-off

1. Run the local English OCR on a synthetic payment screen using the oldest supported Android phone and iPhone/Safari. Check the OCR worker, WebAssembly and language model are served by this school origin. Selecting an image performs local extraction. Only the parent pressing Send submits a structured report.
2. Staff type a collection instruction, correct suggested fields and see the roster, unlinked families, exact inclusive date, per-child amount and expected total. Unsupported expressions require staff input. Preview every draft. Repeat activation and an overlapping collection must never bill the same child twice for the same fee and date.
3. Exercise the family chooser, network retry, low-confidence extraction and the office queue against a disposable database.
4. Verify one real bank deposit manually on staging with the school's accountant. Approve a synthetic case simultaneously in two sessions and retry a lost response. Only one receipt and one notification event may exist.
5. Compare the school's ledger CSV with manually verified credits and the family's statement and receipts. Test downloads after closing the collection. Expand optional channels after the privacy checks pass.

## Structured input contract

POST /family/cases takes JSON only, an authenticated parent session and CSRF protection. Allowed top-level keys are report_id (random UUID), fee_id (nullable integer), child_id (nullable student ID), amount_inr (nullable decimal string), transaction_reference (nullable 12-digit string preserving leading zeros), printed_date (nullable YYYY-MM-DD), printed_time (nullable 24-hour HH:MM), payee_if_visible (nullable short text) and field_confidences (map from the five extracted field names to numbers between 0 and 1). Laravel supplies parent identity, account identity and submitted_at from the request's accepted database record. A child selection is checked against the current guardian links. The response contains the private portal case URL.

Device extraction includes only fields with one unambiguous candidate. Missing/low scores leave a field unknown. A medium score flags the case and field in the office queue. The initial 0.60/0.90 thresholds are configurable routing heuristics; measure them against real labeled examples before school sign-off. Staff-entered, bank-verified reference, amount and date are separate from the printed values. Clock time is never filled from upload time.

## Failure routing

| Condition | What the family or staff sees | State and owner |
|---|---|---|
| Ambiguous collection or deadline in the past | Correct the highlighted detail and preview the roster | Draft, school administrator |
| Two siblings owe the same amount | “Which child and fee was this payment for?” Each option has name, class, purpose, amount and invoice ID | Unattributed, parent. Closing the app keeps the case in the office queue. Selection writes fee ID, child ID, actor and time to case history. |
| Printed reference unreadable | Choose a clearer screenshot for this case or let the office identify the transfer | Missing reference, office; follow-up flagged at 24 hours. A fresh unreadable image cannot reliably be deduplicated by its fields. No silent merge. |
| Network failure or timeout | Receipt unconfirmed; retry the same report ID | No success message until saved. A retry returns the existing case. |
| Same bank reference reported for another child or payee differs | Office checks the transfer | Conflict or review flag, office. No other family's details are exposed. |
| Staff need information | A single question in the fee book and connected MCP inbox | Query, parent. Escalate once after 24 hours. Office follow-up by the end of the next staffed day. |
| Office or notification provider unavailable | The case persists in the office queue | Office retains responsibility. A receipt remains available after delivery failure. |

## Privacy and operational evidence

A clean folder after the request is insufficient evidence. Use a distinctive synthetic screenshot on cPanel staging. Observe requests and temporary storage while selecting, reading, cancelling, retrying, losing connectivity and replacing the screenshot. Inspect temporary directories, database blobs, logs, telemetry, backup inputs and browser caches. No screenshot bytes, media URL, raw OCR text or screenshot fingerprint should appear. An attempt ID may persist in session storage. The static OCR assets may be cached by the browser. Verify legacy proof routes, file-capable MCP tools and WhatsApp media processing are disabled. Inventory historical files, blobs and backups separately. Confirm all diagnostics and CDN/proxy settings before enabling real families.

Business sign-off: 9 of 10 first-time parents finish unaided; a guardian with same-amount siblings gets the correct fee; no cross-family visibility; zero duplicate settlements in the concurrency and retry suite; the class CSV includes every assessed student; paid totals agree with the checked bank credits. Record actual error and unknown rates for UTR, amount, date, time and payee by banking app and phone. School staff decide acceptable error and follow-up rates before launch. Live delivery, hardware and real-family sign-off require the school's staging accounts and participants.
