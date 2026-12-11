
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Remove old ScholarMatch advanced features.
         * Authentication and student academic data stay safe.
         */

        // Gmail and outreach
        Schema::dropIfExists('outreach_messages');
        Schema::dropIfExists('gmail_oauth_states');
        Schema::dropIfExists('gmail_connections');

        // Professor favorites
        Schema::dropIfExists('saved_researchers');

        // Old OpenAlex universities
        Schema::dropIfExists('scholar_universities');

        // Unnecessary student modules
        Schema::dropIfExists('student_publications');
        Schema::dropIfExists('student_certifications');
        Schema::dropIfExists('student_projects');
        Schema::dropIfExists('student_work_experiences');

        // Remove AI consent column only
        if (Schema::hasColumn('users', 'ai_matching_consented_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('ai_matching_consented_at');
            });
        }

        /*
         * PRESERVED:
         *
         * users
         * personal_access_tokens
         * auth_otp_challenges
         * password_reset_tokens
         * student_profiles
         * student_educations
         * student_research_profiles
         * student_research_proposals
         * student_cvs
         *
         * All Laravel system tables.
         */
    }

    public function down(): void
    {
        // Deleted data cannot be restored automatically.
    }
};
