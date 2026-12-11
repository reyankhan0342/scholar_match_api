<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('student_research_proposals') &&
            !Schema::hasColumn('student_research_proposals', 'ai_prompt')) {
            Schema::table('student_research_proposals', function (Blueprint $table) {
                $table->text('ai_prompt')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('student_research_proposals') &&
            Schema::hasColumn('student_research_proposals', 'ai_prompt')) {
            Schema::table('student_research_proposals', function (Blueprint $table) {
                $table->dropColumn('ai_prompt');
            });
        }
    }
};
