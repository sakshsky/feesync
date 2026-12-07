<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Separate DDL statements also allow retry after a missing CREATE ROUTINE privilege.
        $parentKey = DB::selectOne("SELECT CHARACTER_SET_NAME AS cs, COLLATION_NAME AS co
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'students' AND COLUMN_NAME = 'student_id'");
        if (!$parentKey || !preg_match('/^[a-z0-9_]+$/i', $parentKey->cs) || !preg_match('/^[a-z0-9_]+$/i', $parentKey->co)) {
            throw new RuntimeException('Install the FeeSync student and invoice tables first.');
        }
        DB::unprepared(trim(file_get_contents(database_path('sql/guardians.sql')))
            ." DEFAULT CHARSET={$parentKey->cs} COLLATE={$parentKey->co}");
        DB::unprepared(file_get_contents(database_path('sql/submissions.sql')));
        DB::unprepared('DROP PROCEDURE IF EXISTS feesync_submit_customer_payment');
        DB::unprepared(file_get_contents(database_path('sql/submit.sql')));
    }
    public function down(): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS feesync_submit_customer_payment');
        DB::unprepared('DROP TABLE IF EXISTS feesync_customer_submissions');
        DB::unprepared('DROP TABLE IF EXISTS feesync_guardians');
    }
};
