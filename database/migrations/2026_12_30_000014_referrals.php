<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_partners', function (Blueprint $t) {
            $t->id();
            $t->string('name', 130);
            $t->string('email', 190)->unique();
            $t->string('code', 24)->unique();
            $t->decimal('award', 12, 2);
            $t->boolean('active')->default(true);
            $t->string('password')->nullable();
            $t->string('setup_hash')->nullable();
            $t->timestamp('setup_expires')->nullable();
            $t->unsignedInteger('session_version')->default(1);
            $t->timestamps();
        });
        Schema::create('referrals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('org_id')->unique()->constrained('organizations');
            $t->foreignId('partner_id')->constrained('referral_partners');
            $t->decimal('amount', 12, 2);
            $t->string('status', 16)->default('pending');
            $t->text('decision_note')->nullable();
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->string('payout_reference', 100)->nullable()->unique();
            $t->unsignedBigInteger('paid_by')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->index(['partner_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('referral_partners');
    }
};
