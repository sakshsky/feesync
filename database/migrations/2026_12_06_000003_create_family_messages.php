<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('feesync_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('fee_invoices', 'invoice_id')->cascadeOnDelete();
            $table->string('event_key', 80);
            $table->string('subject', 140);
            $table->text('body')->nullable();
            $table->string('mail_status', 16);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'event_key']);
            $table->index(['mail_status', 'available_at']);
            $table->index(['user_id', 'invoice_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feesync_messages');
    }
};
