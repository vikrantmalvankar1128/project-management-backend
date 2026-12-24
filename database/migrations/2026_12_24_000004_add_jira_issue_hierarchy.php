<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('project_key', 20)->nullable()->after('name');
        });

        Schema::create('milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('name');
            $table->text('description')->nullable();
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->string('status')->default('unreleased');
            $table->string('jira_version_id')->nullable();
            $table->timestamps();
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->string('issue_type', 20)->default('task')->after('title');
            $table->string('issue_key', 40)->nullable()->after('issue_type');
            $table->foreignId('parent_id')->nullable()->after('project_id')->constrained('tasks')->nullOnDelete();
            $table->foreignId('epic_id')->nullable()->after('parent_id')->constrained('tasks')->nullOnDelete();
            $table->foreignId('milestone_id')->nullable()->after('epic_id')->constrained('milestones')->nullOnDelete();
            $table->unsignedTinyInteger('story_points')->nullable()->after('priority');
            $table->string('jira_issue_type')->nullable()->after('jira_issue_key');
        });

        foreach (DB::table('projects')->orderBy('id')->get() as $project) {
            $key = $project->jira_project_key ?: $this->makeProjectKey($project->name);
            DB::table('projects')->where('id', $project->id)->update(['project_key' => $key]);
        }

        foreach (DB::table('tasks')->orderBy('id')->get() as $task) {
            $project = DB::table('projects')->where('id', $task->project_id)->first();
            $prefix = $project->project_key ?? 'TASK';
            $issueType = str_starts_with(strtolower((string) $task->title), 'subtask') ? 'subtask' : 'task';

            DB::table('tasks')->where('id', $task->id)->update([
                'issue_type' => $issueType,
                'issue_key' => $task->jira_issue_key ?: ($prefix . '-' . $task->id),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropConstrainedForeignId('epic_id');
            $table->dropConstrainedForeignId('milestone_id');
            $table->dropColumn(['issue_type', 'issue_key', 'story_points', 'jira_issue_type']);
        });

        Schema::dropIfExists('milestones');

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('project_key');
        });
    }

    private function makeProjectKey(string $name): string
    {
        $letters = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $name) ?: 'PRJ');

        return substr($letters, 0, 10) ?: 'PRJ';
    }
};
