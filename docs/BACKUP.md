# Backup and recovery drills

FeeSync can export the application database and the files on Laravel's private local disk. Enable this only on a host with a private backup location and a separately stored recovery key. An encrypted archive on the same disk cannot protect against loss of that disk. Replicate completed `.fsb` files to restricted storage off the server, set a retention schedule, and keep signed drill records.

## Configure the server

1. Enable PHP CLI extensions `sodium` and `zip`. For MySQL 8, make the matching `mysqldump` and `mysql` clients available. The host must permit PHP subprocesses. Use an application database dedicated to FeeSync with InnoDB tables. For a shared database or nontransactional tables, use the host's coordinated snapshot facility.
2. Create a dedicated empty directory outside the application, every public document root and the private storage tree. Set mode 0700 on Unix or restrict Windows ACLs to the service account. Budget space for plaintext staging, the ZIP and encrypted output. A failed or interrupted machine can leave a private `stage-*` directory. Check for active jobs before cleaning up residual staging data.
3. Generate a separate 32-byte random secret in a trusted terminal with `php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"`. Keep a recovery copy in a separate secrets vault. Preserve historical keys for retained backups. Never commit the secret.
4. Set the server environment and refresh Laravel configuration if it is cached.

```dotenv
FEESYNC_BACKUP_DIR=/home/account/feesync-vault
FEESYNC_BACKUP_KEY=replace_with_the_base64_value
FEESYNC_MYSQLDUMP=/usr/bin/mysqldump
FEESYNC_MYSQL=/usr/bin/mysql
```

5. Run `php artisan feesync:backup` manually on staging. Confirm the new `.fsb` file, owner job status, and a successful isolated drill below. With the Laravel scheduler running each minute and a backup directory configured, FeeSync starts the daily job at 03:45 India time. Failed scheduled jobs enter the operations alert path. Check that the owner email and outbound mail configuration work.

Each backup stages a MySQL single-transaction dump or SQLite snapshot and the local disk's files in a new directory. It seals the ZIP with libsodium authenticated streaming encryption, then publishes one file. Symlinks in the file tree are rejected. File and database capture occur in sequence. Use a quiet period or pause writes if they must correspond exactly. The application release, environment, encryption key, Passport signing keys, external storage, custom database routines, scheduled events and server grants need their own recovery procedure.

## Restore on an isolated machine

Use a fresh machine or sandbox for recovery. Disable any scheduler, email, WhatsApp delivery and other outbound integrations before loading recovered data. Match the application release. Configure the backup directory and key locally. Copy one completed archive there.

For MySQL, provision a **fresh empty** schema such as `fs_restore_trial`. Use a new database account with privileges restricted to that one schema and no access to live data. Place its connection settings in a separate client file outside the app, with mode 0600 on Unix or equivalent Windows ACLs. Include only the connection settings for the isolated server.

```ini
[client]
host=127.0.0.1
port=3306
user=dedicated_drill_user
password="local_drill_secret"
```

```sh
php artisan feesync:restore-drill feesync-YYYYMMDD-HHMMSS-0123456789abcdef.fsb --database=fs_restore_trial --defaults-file=/private/drill.cnf
```

Use the real archive basename. For SQLite, omit both options. The command authenticates the full archive before extracting it into a new private `drill-*` directory. MySQL requires an empty destination with the `fs_restore_` prefix that differs from the active schema. The command checks the restored organization table. SQLite restores a file and runs its integrity check. A failed MySQL import may leave a partially populated schema. Keep that schema isolated and use another clean destination for a retry.

Compare the restored organization count, a sampled cycle's verified receipts and invoice total, a private file and a downloadable statement against your pre-backup checklist. On the drill host, supply the original application key to read encrypted fields. Reconcile all transactions and message attempts since the snapshot before enabling any recovered system. The drill never switches the active application to the recovered database. Record the archive ID, checks, recovery point, time taken and reviewer. Remove plaintext drill files and the disposable database under your retention procedure.

## Automated check

Run `php tests/backup.php` with PHP Sodium and Zip enabled. If the CLI has the extension installed but disabled, use `php -d extension=sodium tests/backup.php`. This uses a temporary directory, in-memory SQLite database and synthetic bytes. It checks restoration, private file content, source isolation, tampering, truncation, wrong keys and unsafe paths. Test the MySQL client and restore path on the actual staging environment before relying on them.
