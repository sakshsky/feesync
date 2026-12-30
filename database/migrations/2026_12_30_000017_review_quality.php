<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('match_reviews',function(Blueprint $t) {
            $t->id();
            $t->foreignId('org_id')->constrained('organizations');
            $t->foreignId('verification_id')->unique()->constrained('verifications');
            $t->foreignId('reviewer_id')->constrained('users');
            $t->boolean('correct');
            $t->string('reason',500);
            $t->timestamps();
        });
        Schema::table('service_cases',function(Blueprint $t) {
            $t->foreignId('payment_report_id')->nullable()->constrained('payment_reports');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Restore a coordinated backup to preserve review history.');
    }
};
