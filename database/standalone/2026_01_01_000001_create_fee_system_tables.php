<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->string('student_id', 30)->primary();
            $table->string('full_name', 100);
            $table->string('class_section', 20);
            $table->string('parent_name', 100)->nullable();
            $table->string('parent_phone', 15)->index(); // e.g. 919876543210
            $table->timestamps();
        });

        Schema::create('fee_invoices', function (Blueprint $table) {
            $table->id('invoice_id');
            $table->string('student_id', 30);
            $table->string('fee_period', 50); // e.g. Q3 Oct-Dec 2026
            $table->decimal('amount_due', 10, 2);
            $table->date('due_date');
            $table->enum('status', ['Pending', 'Verification_Pending', 'Paid', 'Disputed'])->default('Pending');
            $table->string('receipt_url')->nullable();
            $table->timestamps();

            $table->foreign('student_id')->references('student_id')->on('students')->cascadeOnDelete();
        });

        Schema::create('parent_claims', function (Blueprint $table) {
            $table->id('claim_id');
            $table->unsignedBigInteger('invoice_id');
            $table->string('utr_number', 30)->index();
            $table->decimal('claimed_amount', 10, 2);
            $table->string('screenshot_url')->nullable();
            $table->timestamps();

            $table->foreign('invoice_id')->references('invoice_id')->on('fee_invoices')->cascadeOnDelete();
        });

        Schema::create('bank_statements', function (Blueprint $table) {
            $table->id('bank_txn_id');
            $table->date('txn_date');
            $table->string('utr_number', 30)->unique();
            $table->decimal('credit_amount', 10, 2);
            $table->text('narration')->nullable();
            $table->unsignedBigInteger('matched_invoice_id')->nullable();
            $table->timestamps();

            $table->foreign('matched_invoice_id')->references('invoice_id')->on('fee_invoices')->nullOnDelete();
        });

        Schema::create('school_settings', function (Blueprint $table) {
            $table->id();
            $table->string('school_name')->default('Sunrise Public School');
            $table->string('qr_image_url')->nullable();
            $table->string('upi_id')->nullable();
            $table->text('bank_details')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_settings');
        Schema::dropIfExists('bank_statements');
        Schema::dropIfExists('parent_claims');
        Schema::dropIfExists('fee_invoices');
        Schema::dropIfExists('students');
    }
};
