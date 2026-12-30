<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Platform\Legacy;

return new class extends Migration {
    private function scoped(string $name, Closure $fields): void
    {
        Schema::create($name, function (Blueprint $t) use ($fields) {
            $t->id();
            $t->foreignId('org_id')->constrained('organizations');
            $fields($t);
            $t->timestamps();
        });
    }

    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('slug',80)->unique();
            $t->string('type',20)->default('custom');
            foreach (['terminology','payment_details','channels','compliance','settings','billing'] as $k) $t->json($k.'_json')->nullable();
            $t->string('verification_mode',16)->default('ADMIN');
            $t->string('billing_model',20)->default('RETAINER');
            $t->string('status',16)->default('setup'); $t->boolean('is_demo')->default(false);
            $t->unsignedTinyInteger('setup_step')->default(1); $t->timestamp('live_at')->nullable();
            $t->timestamp('deleted_at')->nullable(); $t->timestamps();
        });
        $this->scoped('memberships',function(Blueprint $t) {
            $t->foreignId('user_id')->constrained('users'); $t->string('role',20);
            $t->unique(['org_id','user_id']);
        });
        $this->scoped('payers',function(Blueprint $t) {
            $t->foreignId('user_id')->nullable()->constrained('users'); $t->string('name');
            $t->string('phone',20)->nullable(); $t->string('email')->nullable();
            $t->boolean('whatsapp_opt_in')->default(false);
            $t->timestamp('opt_out_at')->nullable(); $t->timestamp('consent_given_at')->nullable();
            $t->unique(['org_id','phone']); $t->unique(['org_id','user_id']);
        });
        $this->scoped('billable_units',function(Blueprint $t) {
            $t->foreignId('payer_id')->nullable()->constrained('payers'); $t->string('name');
            $t->string('type',40)->default('unit'); $t->string('external_ref',100);
            $t->json('metadata_json')->nullable(); $t->boolean('active')->default(true);
            $t->unique(['org_id','external_ref']);
        });
        $this->scoped('unit_payers',function(Blueprint $t) {
            $t->foreignId('unit_id')->constrained('billable_units'); $t->foreignId('payer_id')->constrained('payers');
            $t->unique(['org_id','unit_id','payer_id']);
        });
        $this->scoped('charges',function(Blueprint $t) {
            $t->foreignId('unit_id')->constrained('billable_units'); $t->string('title');
            $t->decimal('amount',14,2); $t->decimal('paid_amount',14,2)->default(0);
            $t->char('currency',3)->default('INR'); $t->date('due_date');
            $t->string('cycle',16)->default('one_time'); $t->string('status',20)->default('pending');
            $t->foreignId('parent_charge_id')->nullable()->constrained('charges');
            $t->string('kind',20)->default('standard'); $t->string('series_key',100)->nullable();
            $t->unsignedBigInteger('legacy_invoice_id')->nullable()->unique();
            $t->unique(['org_id','series_key','due_date','kind']); $t->index(['org_id','status','due_date']);
        });
        $this->scoped('payment_reports',function(Blueprint $t) {
            $t->foreignId('charge_id')->nullable()->constrained('charges'); $t->foreignId('unit_id')->nullable()->constrained('billable_units');
            $t->foreignId('payer_id')->nullable()->constrained('payers'); $t->string('proof_image_path')->nullable();
            $t->json('ocr_json')->nullable(); $t->decimal('reported_amount',14,2)->nullable(); $t->string('reported_ref',100)->nullable();
            $t->date('reported_date')->nullable(); $t->string('status',20)->default('submitted');
            $t->string('submitted_via',20)->default('portal'); $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->timestamp('reviewed_at')->nullable(); $t->text('rejection_reason')->nullable();
            $t->string('request_key',180)->nullable(); $t->unique(['org_id','request_key']); $t->index(['org_id','reported_ref']);
        });
        $this->scoped('verifications',function(Blueprint $t) {
            $t->foreignId('payment_report_id')->constrained('payment_reports'); $t->string('mode',16);
            $t->unsignedBigInteger('matched_statement_line_id')->nullable();
            $t->decimal('confidence_score',6,5)->nullable(); $t->string('decision',20);
            $t->unsignedBigInteger('decided_by')->nullable(); $t->timestamp('decided_at'); $t->text('notes')->nullable();
        });
        $this->scoped('receipts',function(Blueprint $t) {
            $t->foreignId('charge_id')->constrained('charges'); $t->foreignId('payment_report_id')->unique()->constrained('payment_reports');
            $t->unsignedBigInteger('receipt_number'); $t->decimal('amount',14,2); $t->timestamp('issued_at');
            $t->string('reference',100); $t->string('pdf_path')->nullable(); $t->json('snapshot_json')->nullable();
            $t->unique(['org_id','receipt_number']); $t->unique(['org_id','reference']);
        });
        Schema::create('audit_logs',function(Blueprint $t) {
            $t->id(); $t->foreignId('org_id')->nullable()->constrained('organizations');
            $t->string('actor_type',24); $t->unsignedBigInteger('actor_id')->nullable(); $t->string('action',120);
            $t->string('entity_type',80); $t->string('entity_id',180)->nullable();
            $t->json('before_json')->nullable(); $t->json('after_json')->nullable(); $t->timestamps(); $t->index(['org_id','created_at']);
        });
        $this->scoped('consent_records',function(Blueprint $t) {
            $t->foreignId('payer_id')->constrained('payers'); $t->boolean('opt_in'); $t->string('source',40);
            $t->unsignedInteger('version'); $t->text('consent_text');
        });
        $this->scoped('service_cases',function(Blueprint $t) {
            $t->foreignId('payer_id')->nullable()->constrained('payers'); $t->foreignId('owner_id')->nullable()->constrained('users');
            $t->string('kind',30); $t->text('details'); $t->timestamp('due_at'); $t->timestamp('alerted_at')->nullable();
            $t->string('status',20)->default('open'); $t->text('resolution')->nullable();
        });
        $this->scoped('alerts', function(Blueprint $t) {
            $t->foreignId('payer_id')->nullable()->constrained('payers'); $t->string('event',100); $t->text('message');
            $t->string('mail_state',15)->default('off'); $t->unsignedSmallInteger('attempts')->default(0);
            $t->timestamp('retry_at')->nullable();
        });
        Schema::create('pilot_leads',function(Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('organization'); $t->string('type');
            $t->unsignedInteger('size'); $t->string('phone',25); $t->string('status')->default('new');
            $t->timestamps();
        });
        Schema::create('site_events',function(Blueprint $t) {
            $t->id(); $t->string('event',32); $t->timestamps();
        });
        Schema::create('platform_runs',function(Blueprint $t) {
            $t->id(); $t->string('task'); $t->string('result'); $t->timestamps();
        });
        if (Schema::hasTable('fee_invoices')) app(Legacy::class)->sync();
    }

    public function down(): void
    {
        throw new RuntimeException('Restore a coordinated snapshot to preserve financial and audit records.');
    }
};
