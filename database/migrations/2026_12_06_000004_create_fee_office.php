<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('fee_parent_invitations')) {
            Schema::create('fee_parent_invitations', function (Blueprint $t) {
                $t->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
                $t->char('digest',64)->unique();
                $t->timestamp('expires_at');
            });
        }
        if (!Schema::hasTable('fee_receipts')) {
            Schema::create('fee_receipts', function (Blueprint $t) {
                $t->foreignId('invoice_id')->primary()->constrained('fee_invoices','invoice_id');
                $t->foreignId('bank_txn_id')->unique()->constrained('bank_statements','bank_txn_id');
                $t->decimal('amount',10,2);
                $t->string('student_name',100);
                $t->string('student_code',30);
                $t->string('school_name');
                $t->string('fee_period',50);
                $t->string('utr',30);
                $t->date('paid_on');
                $t->timestamp('created_at');
            });
        }
        if (!Schema::hasTable('fee_wa_accounts')) {
            Schema::create('fee_wa_accounts', function (Blueprint $t) {
                $t->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
                $t->string('phone',15)->unique();
                $t->char('challenge',64)->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->timestamp('verified_at')->nullable();
                $t->string('media_id',100)->nullable();
                $t->timestamp('media_at')->nullable();
                $t->string('draft_utr',12)->nullable();
                $t->decimal('draft_amount',10,2)->nullable();
            });
        }
        if (!Schema::hasTable('fee_wa_events')) {
            Schema::create('fee_wa_events', function (Blueprint $t) {
                $t->id();
                $t->char('event_key',64)->unique();
                $t->string('phone',15);
                $t->text('payload')->nullable();
                $t->string('state',12)->default('queued')->index();
                $t->timestamp('created_at');
                $t->timestamp('updated_at');
            });
        }
        if (!Schema::hasColumn('feesync_messages','wa_state')) {
            Schema::table('feesync_messages', fn (Blueprint $t) => $t->string('wa_state',12)->default('pending')->index());
        }
    }

    public function down(): void
    {
        Schema::table('feesync_messages', fn (Blueprint $t) => $t->dropColumn('wa_state'));
        foreach (['fee_wa_events','fee_wa_accounts','fee_receipts','fee_parent_invitations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
