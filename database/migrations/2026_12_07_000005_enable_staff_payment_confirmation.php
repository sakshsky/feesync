<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE fee_receipts
            MODIFY bank_txn_id BIGINT UNSIGNED NULL,
            ADD claim_id BIGINT UNSIGNED NULL UNIQUE,
            ADD confirmed_by BIGINT UNSIGNED NULL,
            ADD UNIQUE KEY fee_receipts_utr_unique (utr),
            ADD CONSTRAINT fee_receipts_claim_fk FOREIGN KEY (claim_id) REFERENCES parent_claims (claim_id),
            ADD CONSTRAINT fee_receipts_staff_fk FOREIGN KEY (confirmed_by) REFERENCES users (id)');
    }

    public function down(): void
    {
        if (DB::table('fee_receipts')->whereNotNull('confirmed_by')->exists()) {
            throw new RuntimeException('Staff-confirmed receipts exist. Restore a coordinated application and database backup to roll back.');
        }
        DB::statement('ALTER TABLE fee_receipts DROP FOREIGN KEY fee_receipts_claim_fk,
            DROP FOREIGN KEY fee_receipts_staff_fk, DROP INDEX fee_receipts_utr_unique,
            DROP COLUMN claim_id, DROP COLUMN confirmed_by, MODIFY bank_txn_id BIGINT UNSIGNED NOT NULL');
    }
};
