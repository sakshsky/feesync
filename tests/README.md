# Local test instructions

Use the bundled PHP dependencies and a dedicated MySQL 8 test server. Keep real school accounts and delivery credentials out of the test environment. The web flow uses Node 20+, Playwright and Chromium. Set CHROME_BIN for a system Chrome or install Playwright's Chromium. Set PLAYWRIGHT_MODULE if Playwright is installed outside the project.

1. Run `node tests/browser-privacy.cjs`. It serves the bundled OCR assets on loopback, creates a synthetic payment screenshot in memory, checks the extracted fields and exact allowed request keys, and exercises a failed submission, retry and cancellation.
2. Set FEESYNC_TEST_ALLOW_CREATE=1, QA_MYSQL_PORT, QA_MYSQL_USER and QA_MYSQL_PASSWORD for an isolated local MySQL instance. Set PHP_BIN and MYSQL_BIN if their executables are outside PATH. Remove the configuration cache from the test copy. Run `node tests/release-flow.cjs`. The test prints a newly created disposable schema name, upgrades a copy of the previous release fixture, starts a loopback Laravel server, and signs in with synthetic accounts. This test leaves its temporary database available for inspection.
3. On an isolated copy with .env pointing to a disposable fs_office_ database, import database/FeeSync-Demo.sql. Run `php tests/settlement-race.php` and `php tests/channels.php`. The first creates a local synthetic fee and runs two independent approval processes. The second rolls back all writes and replaces outbound HTTP with a fake. No provider key is needed.

The local checks cover synthetic data on desktop Chrome, including a narrow viewport. The cPanel ingress, physical phone, bank layout and actual-family tests in PILOT.md require separate evidence.
