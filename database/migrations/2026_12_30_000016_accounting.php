<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('accounting_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('org_id')->constrained('organizations');
            $t->string('cycle',7);
            $t->string('destination',50);
            $t->string('reference',64);
            $t->string('state',20);
            $t->string('remote_id',50)->nullable();
            $t->json('summary_json');
            $t->timestamps();
            $t->unique(['org_id','cycle']);
        });
    }

    public function down(): void
    {
        if (DB::table('accounting_batches')->exists()) throw new RuntimeException('Keep accounting sync history.');
        Schema::dropIfExists('accounting_batches');
    }
};
