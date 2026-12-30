<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_statement_lines', function (Blueprint $t) {
            $t->string('provider_payment_id', 80)->nullable();
            $t->string('provider_state', 16)->nullable();
            $t->unique(['org_id','provider_payment_id'], 'bank_provider_identity');
        });
    }

    public function down(): void
    {
        Schema::table('bank_statement_lines', function (Blueprint $t) {
            $t->dropUnique('bank_provider_identity');
            $t->dropColumn(['provider_payment_id','provider_state']);
        });
    }
};
