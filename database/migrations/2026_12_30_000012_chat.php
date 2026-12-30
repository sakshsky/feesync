<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('chat_channels', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('org_id')->unique();
            $t->string('number_id', 32)->unique();
            $t->string('waba_id', 32);
            $t->string('version', 12);
            $t->text('credentials');
            $t->string('language', 12)->default('en');
            $t->unsignedSmallInteger('weekly_limit')->default(3);
            $t->string('send_from', 5)->default('09:00');
            $t->string('send_until', 5)->default('19:00');
            $t->date('prepared_on')->nullable();
            $t->timestamps();
        });
        Schema::create('chat_templates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('org_id');
            $t->string('kind', 24);
            $t->string('language', 12);
            $t->string('name', 100);
            $t->text('body');
            $t->string('status', 32)->default('DRAFT');
            $t->string('meta_id', 40)->nullable();
            $t->timestamps();
            $t->unique(['org_id','kind','language']);
            $t->unique(['org_id','name','language']);
        });
        Schema::create('chat_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('org_id');
            $t->unsignedBigInteger('payer_id');
            $t->unsignedBigInteger('charge_id')->nullable();
            $t->string('direction', 3);
            $t->string('kind', 24);
            $t->string('event_key', 100);
            $t->string('provider_id', 191)->nullable();
            $t->text('payload')->nullable(); // Encrypted, erased on completion.
            $t->string('status', 24)->default('pending');
            $t->string('error_code', 80)->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('available_at')->nullable();
            $t->timestamp('received_at')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->unique(['org_id', 'event_key']);
            $t->index(['org_id', 'provider_id']);
            $t->index(['org_id', 'payer_id', 'sent_at']);
            $t->index(['org_id', 'status', 'available_at']);
        });
        Schema::create('chat_drafts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('org_id');
            $t->unsignedBigInteger('payer_id');
            $t->unsignedBigInteger('event_id');
            $t->text('extraction');
            $t->timestamps();
            $t->unique(['org_id','event_id']);
        });
    }

    public function down(): void
    {
        foreach (['chat_drafts','chat_events','chat_templates','chat_channels'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
