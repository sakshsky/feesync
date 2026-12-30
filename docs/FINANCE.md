# Collection analytics and billing

## Organization workspace

Open **Analytics & billing** at `/app/finance`. Choose a calendar month in India time. Staff and viewers can read the metrics. Organization admins and accountants can also download the pilot report, a draft case study and any issued invoice. The case study needs the customer's approved quote before publication.

- Recovery groups INR entries by due month. It divides current verified payments on that group by the assessed amount. Late payments update the earlier group's recovery. Waivers and carry-forward display lines are excluded. The three-month comparison uses the same calculation.
- Verified receipts use the date FeeSync issued each receipt in India time. They include partial and late payments, each counted once. This is the basis for success pricing.
- Time to full payment averages elapsed days from the start of the due month to the last receipt for fully paid entries. Early settlements count as zero days.
- Contacted counts distinct WhatsApp recipients with a sent, delivered or read message in the month. Time saved estimates one manual contact avoided per successful reminder or follow-up, multiplied by the configured minutes. These are estimates.
- Signed-in payers can select **Statement PDF** at `/app/finance/statement`. Their statement covers linked units and shows each original balance once.

## Recurring entries

Choose a monthly or quarterly cycle on import. The scheduler runs `php artisan feesync:cycles` daily at 00:05 India time for active pilots and live organizations. Each run generates the current month's occurrences for active units. Repeating a run is safe. The due day follows the original schedule, clipping to the end of shorter months and returning to the original day afterward.

An unpaid amount from a prior month gets an opening arrears line linked to the original record. This is a snapshot at generation. Always settle the original entry. A full payment clears the collectible balance while preserving the snapshot. Organization admins can trigger generation for the current month or stop future entries from a series. Stopping leaves previous balances intact.

## Platform owner

Open **Revenue** at `/owner/finance` and select the organization. Choose the pricing model and save the terms. All rates are in INR.

| Model | Recurring charge |
| --- | --- |
| Per active unit | Unit rate × active roster at issue |
| Retainer | Retainer × contracted section count. Use 1 for a fixed total |
| Success percentage | Percentage × verified receipts in that month |
| Hybrid | Retainer component plus success component |

The first issued invoice includes the configured setup amount. Select closed months in chronological order so setup lands in the desired cycle. Review the PDF estimate, then issue. FeeSync stores one immutable pricing snapshot per organization and month. Later edits do not reprice existing invoices. The owner can mark a full invoice paid after confirming the settlement independently. Issuing and marking paid produce audited office notifications. These service invoices have no automatic tax calculation or payment collection.

Enter an optional pre-pilot recovery percentage for comparison, manual minutes saved per follow-up, estimated cost per outbound message, monthly hosting cost and acquisition cost. Gross profit is billed revenue or the current forecast less message and hosting cost. Payback divides acquisition cost by monthly gross profit excluding setup. No payback is shown for a nonpositive contribution. The investor update PDF aggregates the selected month and leaves space for commentary. The recurring base includes invoiced unit and retainer components only. Demo accounts are excluded.

Run `php tests/finance.php` to exercise billing models, month boundaries, partial and late payments, role and tenant checks, recurring entries, carry-forward snapshots, dashboard rendering and PDF exports against an isolated SQLite database.
