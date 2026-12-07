<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/review-questions.sql')));
    }

    public function down(): void
    {
        DB::table('feesync_messages')->where('event_key','like','question-%')->delete();
        Schema::dropIfExists('fee_review_questions');
    }
};
