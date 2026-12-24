<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jira_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->onDelete('cascade');
            $table->string('site_url');
            $table->string('email');
            $table->text('api_token');
            $table->string('account_id')->nullable();
            $table->string('display_name')->nullable();
            $table->string('default_project_key')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->string('jira_project_id')->nullable()->after('user_id');
            $table->string('jira_project_key')->nullable()->after('jira_project_id');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->string('jira_issue_id')->nullable()->after('user_id');
            $table->string('jira_issue_key')->nullable()->after('jira_issue_id');
            $table->timestamp('jira_synced_at')->nullable()->after('jira_issue_key');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn(['jira_issue_id', 'jira_issue_key', 'jira_synced_at']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['jira_project_id', 'jira_project_key']);
        });

        Schema::dropIfExists('jira_connections');
    }
};
