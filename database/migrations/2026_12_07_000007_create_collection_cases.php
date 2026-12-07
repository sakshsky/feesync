<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('fee_collections')) {
            Schema::create('fee_collections', function (Blueprint $t) {
                $t->id(); $t->uuid('draft_key')->unique(); $t->foreignId('staff_id')->constrained('users');
                $t->string('purpose',50); $t->string('cohort',30); $t->date('due_date');
                $t->decimal('amount_inr',10,2); $t->json('roster'); $t->string('state',12)->default('Draft');
                $t->string('account_code',50); $t->timestamps();
            });
        }
        if (!Schema::hasColumn('fee_invoices','collection_id')) {
            Schema::table('fee_invoices',function(Blueprint $t){
                $t->foreignId('collection_id')->nullable()->constrained('fee_collections');
                $t->unique(['collection_id','student_id']);
            });
        }
        if (!Schema::hasTable('fee_cases')) {
            Schema::create('fee_cases',function(Blueprint $t) {
                $t->id(); $t->uuid('report_id')->unique(); $t->foreignId('parent_id')->nullable()->constrained('users');
                $t->foreignId('invoice_id')->nullable()->constrained('fee_invoices','invoice_id');
                $t->string('account_code',50); $t->decimal('amount_inr',10,2)->nullable();
                $t->string('transaction_reference',30)->nullable(); $t->date('printed_date')->nullable();
                $t->time('printed_time')->nullable(); $t->string('payee',120)->nullable();
                $t->json('confidence'); $t->string('state',24)->index(); $t->string('flag',80)->nullable();
                $t->string('question',500)->nullable(); $t->timestamp('follow_up_at')->nullable()->index();
                $t->timestamp('escalated_at')->nullable(); $t->foreignId('linked_case_id')->nullable()->constrained('fee_cases');
                $t->unsignedBigInteger('legacy_claim_id')->nullable()->unique(); $t->timestamps();
                $t->index(['account_code','transaction_reference']);
            });
        }
        if (!Schema::hasTable('fee_account_locks')) {
            Schema::create('fee_account_locks', fn(Blueprint $t) => $t->string('account_code',50)->primary());
        }
        if (!Schema::hasTable('fee_case_events')) {
            Schema::create('fee_case_events',function(Blueprint $t){
                $t->id(); $t->foreignId('case_id')->constrained('fee_cases');
                $t->foreignId('actor_id')->nullable()->constrained('users');
                $t->string('action',32); $t->json('detail'); $t->timestamp('created_at');
            });
        }
        if (!Schema::hasColumn('fee_receipts','case_id')) {
            DB::statement("ALTER TABLE fee_receipts ADD case_id BIGINT UNSIGNED NULL UNIQUE,
                ADD account_code VARCHAR(50) NOT NULL DEFAULT 'school-main', DROP INDEX fee_receipts_utr_unique,
                ADD UNIQUE KEY fee_receipts_bank_reference(account_code,utr),
                ADD CONSTRAINT fee_receipts_case_fk FOREIGN KEY(case_id) REFERENCES fee_cases(id)");
        }
        // Preserve existing pending cases and original attachments in place. No proof bytes are read.
        DB::statement("INSERT INTO fee_cases(report_id,parent_id,invoice_id,account_code,amount_inr,transaction_reference,confidence,state,legacy_claim_id,created_at,updated_at)
            SELECT UUID(),sub.user_id,c.invoice_id,'school-main',c.claimed_amount,c.utr_number,JSON_OBJECT(),'Review',c.claim_id,COALESCE(c.created_at,NOW()),NOW()
            FROM parent_claims c JOIN fee_invoices i ON i.invoice_id=c.invoice_id LEFT JOIN feesync_customer_submissions sub ON sub.claim_id=c.claim_id
            WHERE i.status='Verification_Pending' AND NOT EXISTS (SELECT 1 FROM fee_cases f WHERE f.legacy_claim_id=c.claim_id)");
        // Carry the latest outstanding staff question and preserve historical text in the case timeline.
        DB::statement("INSERT INTO fee_case_events(case_id,actor_id,action,detail,created_at)
            SELECT c.id,q.staff_id,'Legacy office question',JSON_OBJECT('question',q.question,'legacy_question_id',q.id),q.created_at
            FROM fee_review_questions q JOIN fee_cases c ON c.legacy_claim_id=q.claim_id
            WHERE NOT EXISTS(SELECT 1 FROM fee_case_events e WHERE e.case_id=c.id AND e.action='Legacy office question'
                AND JSON_EXTRACT(e.detail,'$.legacy_question_id')=q.id)");
        DB::statement("INSERT INTO fee_case_events(case_id,actor_id,action,detail,created_at)
            SELECT c.id,q.parent_id,'Legacy family reply',JSON_OBJECT('answer',q.answer,'legacy_question_id',q.id),q.answered_at
            FROM fee_review_questions q JOIN fee_cases c ON c.legacy_claim_id=q.claim_id WHERE q.answered_at IS NOT NULL
            AND NOT EXISTS(SELECT 1 FROM fee_case_events e WHERE e.case_id=c.id AND e.action='Legacy family reply'
                AND JSON_EXTRACT(e.detail,'$.legacy_question_id')=q.id)");
        DB::statement("UPDATE fee_cases c JOIN fee_review_questions q ON q.claim_id=c.legacy_claim_id AND q.answered_at IS NULL
            SET c.state='Query',c.question=q.question,c.follow_up_at=DATE_ADD(q.created_at,INTERVAL 24 HOUR) WHERE c.state='Review'");
        DB::unprepared('DROP PROCEDURE IF EXISTS feesync_submit_customer_payment');
    }

    public function down(): void
    {
        throw new RuntimeException('Use a coordinated database and application backup for rollback. Case and settlement records must be preserved.');
    }
};
