<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('org_id')->unique();
            $t->decimal('threshold', 5, 4)->default(0.95);
            $t->unsignedTinyInteger('day_window')->default(2);
            $t->decimal('tolerance', 10, 2)->default(0);
            $t->boolean('enabled_auto')->default(true);
            $t->timestamps();
        });
        Schema::create('bank_uploads', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('org_id');
            $t->unsignedBigInteger('uploaded_by')->nullable();
            $t->date('uploaded_on');
            $t->string('digest', 64);
            $t->unsignedInteger('credits');
            $t->unsignedInteger('debits');
            $t->unsignedInteger('skipped')->default(0);
            $t->timestamps();
            $t->unique(['org_id', 'digest']);
            $t->index(['org_id', 'uploaded_on']);
        });
        Schema::create('bank_statement_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('org_id');
            $t->unsignedBigInteger('upload_id');
            $t->date('date');
            $t->decimal('amount', 12, 2);
            $t->string('reference', 100)->nullable();
            $t->string('payer_name', 160)->nullable();
            $t->json('raw_json')->nullable();
            $t->boolean('duplicate')->default(false);
            $t->unsignedBigInteger('matched_report_id')->nullable();
            $t->decimal('match_confidence', 5, 4)->nullable();
            $t->timestamps();
            $t->index(['org_id', 'upload_id']);
            $t->index(['org_id', 'reference']);
            $t->index(['org_id', 'amount', 'date']);
            $t->unique(['org_id', 'matched_report_id']);
        });
        Schema::create('bank_candidates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('org_id');
            $t->unsignedBigInteger('line_id');
            $t->unsignedBigInteger('report_id');
            $t->decimal('score', 5, 4);
            $t->string('status', 24);
            $t->string('notes', 700)->nullable();
            $t->timestamps();
            $t->unique(['org_id', 'line_id', 'report_id']);
            $t->index(['org_id', 'report_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['bank_candidates', 'bank_statement_lines', 'bank_uploads', 'bank_settings'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
