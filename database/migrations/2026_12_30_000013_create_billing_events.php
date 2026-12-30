<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('billing_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('org_id')->constrained('organizations');
            $table->string('cycle', 7);
            $table->decimal('recovered_amount', 18, 2);
            $table->decimal('fee_amount', 18, 2);
            $table->string('model', 20);
            $table->string('invoice_id', 50)->unique();
            $table->string('status', 16)->default('issued');
            $table->json('snapshot_json');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['org_id', 'cycle']);
            $table->index(['cycle', 'status']);
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('billing_events')->exists()) {
            throw new RuntimeException('Keep issued invoices. Restore a coordinated backup for rollback.');
        }
        Schema::dropIfExists('billing_events');
    }
};
