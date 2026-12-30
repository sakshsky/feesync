# Referral partners and payouts

## Owner setup

Apply the platform and referral migrations. Sign in through `/access` using the platform owner password and second factor. Open **Partners** at `/owner/referrals`.

1. Enter the partner's name, email and fixed INR amount per approved signup.
2. Choose **Create partner and setup code**. Copy the code immediately. It appears once and expires in 24 hours.
3. Send the partner the `/partners` address using your production HTTPS domain. Send the setup code privately to the intended recipient. FeeSync does not send an invitation automatically.
4. If the code was lost or expired, use **Reset password**. The previous password, setup code and sessions stop working. **Disable** blocks access and new referrals. Re-enabling restores an existing password. Issue a new setup code if the partner had never set a password.

## Partner sign-in and attribution

On `/partners` use **Set a password** with the invited email, setup code and a new 14–72 character password. Later visits use **Sign in**. Sessions expire after one hour or earlier if the browser session ends. Use **Sign out** on shared devices. Partner sign-in clears any organization or owner session in the same browser.

Share only the referral link displayed after sign-in. It points to `/partners/refer/{code}` and grants no account access. The most recent valid link attributes a new organization created through `/signup` within the same browser session for up to 30 days. Switching devices, clearing cookies or letting the session expire can prevent attribution. A direct signup without a referral link creates no award.

A successful signup records one pending award per organization using the partner's rate at signup. Demo organizations, disabled partners and signups with the referring partner's own email are excluded. Partners see only their own referral numbers, statuses, dates and amounts. Organization names, payment details, owner decision notes and transfer references stay private.

## Review and reconciliation

Use the partner's name in **Partner access** to filter the ledger. Totals show pending, approved and paid awards for the selected partner, or all partners if no filter is applied.

- **Pending** means a signup has been attributed. Independently verify the organization, eligibility and partner agreement. Record a reason to approve or decline it.
- **Approved** means the award is ready for payment. Arrange the transfer separately using your normal payment process.
- **Paid** records a completed external transfer. Enter its unique reference after validating the payment. The ledger does not initiate transfers. Use one distinct reference per award. The same payment retry leaves the existing record unchanged.
- **Declined** closes the award without payment. A completed decision cannot be silently reversed through the portal.

Owner actions, partner sign-ins, attribution and payout decisions appear in the owner audit log. Filter by the exact action, such as `referral.attributed`, `referral.approved`, `referral.declined` or `referral.paid`. A payout entry is evidence of the owner's recording action. Reconcile it with the actual transfer record separately.

## Local checks

Run `php tests/referral.php` and `php tests/bank-routes.php`. Both use synthetic records and an in-memory SQLite database. The route test follows a partner link into self-serve signup and verifies separate organization, owner and partner access. No live transfers or invitation messages occur.
