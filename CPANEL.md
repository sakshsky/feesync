# cPanel installation and upgrade

## Existing school

1. Export the current database and copy the application privately. Keep a coordinated restore point. Stage the release on a **separate subdomain, database and application directory** first. Existing storage and backups can contain screenshots collected by earlier versions. Inventory them with the school before making a historical deletion or retention claim.
2. Extract the ZIP into a new sibling release directory. It opens at the level containing artisan. Copy the current .env, OAuth key pair and the school's QR assets privately. Set APP_URL, DB_DATABASE, APP_KEY and mail/WhatsApp settings for the target. Keep existing production app and OAuth keys when upgrading the same installation. Use isolated sessions and credentials on staging. Set APP_DEBUG=false, APP_ENV=production, SESSION_SECURE_COOKIE=true and HTTPS.
3. In cPanel Domains, point the testing subdomain's document root to the new directory's **public** folder. Use the new application's actual path for terminal and cron. Grant the PHP service write access to storage and bootstrap/cache. Staff CSV/QR management and Laravel sessions need normal application storage.
4. The tested vendor directory and Composer lock are in install/fresh-runtime.zip. Extract that inner ZIP into the new root so vendor/autoload.php and composer.lock sit beside artisan. It requires PHP 8.4.1+ with compatible extensions. Run the following in the **new application root** after confirming that its database is the staging copy. Composer runs on the PHP CLI selected for the domain.

```bash
composer install --no-dev --optimize-autoloader
composer check-platform-reqs --no-dev
php artisan optimize:clear
php artisan migrate --force
php artisan route:list --path=family/cases
php artisan schedule:list
```

   The standalone schema and Passport migration commands below are for fresh databases only. With the bundled vendor and no Composer command available, the server still needs the same PHP extensions and must pass php artisan about.
5. Set FEESYNC_RECEIVING_ACCOUNT to a stable internal ID for the actual school receiving account. The upgraded school's historical receipts default to school-main. Keep this ID stable across releases. Configure FEESYNC_EXPECTED_PAYEE for an optional exact printed-name review flag. Set bank details, school QR and UPI ID at /school. Verify the UPI destination on a phone before opening a collection.
6. Install one cPanel cron per minute invoking your site's PHP CLI and the new directory's artisan schedule:run. It issues reminders at 09:00 India time, delivers configured notifications and escalates outstanding questions once. FEESYNC_SCHOOL_HOLIDAYS accepts comma-separated YYYY-MM-DD dates. The default office calendar is Monday–Saturday in India. Set closure dates for Saturdays when your office is shut.
7. Staff can create a verified staff login with php artisan feesync:create-school-admin office@your-school.example (enter a private password). From /school/register link the same guardian email to each child's permanent ID. Create and privately deliver the one-use parent setup link. Existing accounts continue to work.
8. Verify cPanel serves .wasm as application/wasm and .traineddata as a static binary. Apache/LiteSpeed must honor public/.htaccess. Check multipart requests are rejected before reaching PHP outside the explicitly permitted staff roster/QR forms. On a reverse proxy configure equivalent ingress restrictions and audit request buffering and logging. The supported screenshot flow sends application/json only. Remove old aliases, workers, routes, cached configurations and reachable copies of prior releases before cutover.
9. Complete the staging and phone gates in PILOT.md. Retain a clean rollback path to the coordinated backup. Rolling back only application code would restore previous proof handling. Plan rollback of new financial activity with the accountant. Cut over the live document root and cron only after school approval.

## New database or demo

Use MySQL 8, InnoDB, utf8mb4, PHP with PDO MySQL, fileinfo, curl, sodium, mbstring and DOM. On an empty database, either import database/FeeSync-Demo.sql via phpMyAdmin then run php artisan migrate --force, or create a blank school using the commands below. Historical bootstrap migrations use CREATE ROUTINE privileges; the final release migration removes the previous payment-submission procedure.

```bash
php artisan migrate --path=database/standalone --force
php artisan migrate --path=vendor/laravel/passport/database/migrations --force
php artisan migrate --force
```

For a fresh installation also copy .env.example to .env, supply the new DB credentials and HTTPS URL, run php artisan key:generate before starting the app, then php artisan passport:keys after installing dependencies. Do not regenerate an existing site's keys. The demo guardian is family.rao@example.invalid with three linked children. Set a password through the staff invitation flow. The fixture has no reusable password. Do not import a demo over school records.

## Optional channels

Parent MCP in ChatGPT uses OAuth at https://your-school.example/mcp/customer. Refresh discovery after upgrading to remove the old attachment tool. The parent can ask which fees or messages are pending. The server returns the child's portal link; upload selection happens in the authenticated portal.

The portal and its inbox work with WhatsApp disabled. To activate later, configure the approved business number, Graph version, access token, webhook verification token, app secret and templates in .env. The webhook URL is /webhooks/whatsapp. Parents link their registered phone in the portal. WHATSAPP_FEE_LINK_TEMPLATE is an approved utility template with five positional body parameters (child, fee purpose, amount, deadline, HTTPS fee link). WHATSAPP_NOTICE_TEMPLATE takes one HTTPS portal URL and is the fallback. Screenshot replies receive a portal link; FeeSync ignores message media identifiers and captions. The messaging platform itself controls content sent to it. Enable optional email via FEESYNC_EMAIL_ENABLED and a verified SMTP sender. Check actual delivery with school-owned test accounts on staging.