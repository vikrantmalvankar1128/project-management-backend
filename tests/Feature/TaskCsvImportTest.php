<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TaskCsvImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_download_template_and_import_tasks_from_csv(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->get('/api/tasks/import/template')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $csv = implode("\n", [
            'project,project_key,title,description,issue_type,status,priority,due_date,story_points,epic,parent,milestone',
            'CSV Project,CSV,Launch epic,Epic from CSV,epic,in_progress,high,2026-12-31,,,,Launch',
            'CSV Project,CSV,Write docs,Story from CSV,user story,pending,medium,2026-12-30,3,Launch epic,,Launch',
            'CSV Project,CSV,Fix login bug,Bug from CSV,bug,To Do,High,2026-12-29,2,Launch epic,,Launch',
        ]);

        $file = UploadedFile::fake()->createWithContent('tasks.csv', $csv);

        $this->actingAs($user, 'sanctum')
            ->post('/api/tasks/import', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('imported', 3)
            ->assertJsonPath('updated', 0);

        $project = Project::where('user_id', $user->id)->where('project_key', 'CSV')->first();
        $this->assertNotNull($project);

        $epic = Task::where('title', 'Launch epic')->first();
        $this->assertSame('Launch', $epic->milestone->name);

        $story = Task::where('title', 'Write docs')->first();
        $this->assertSame('story', $story->issue_type);
        $this->assertSame('Launch epic', $story->epic->title);
        $this->assertSame('Launch', $story->milestone->name);
        $this->assertSame(3, $story->story_points);

        $bug = Task::where('title', 'Fix login bug')->first();
        $this->assertSame('bug', $bug->issue_type);
        $this->assertSame('pending', $bug->status);
        $this->assertSame('high', $bug->priority);
    }

    public function test_csv_import_requires_a_file(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/tasks/import')
            ->assertStatus(400);
    }
}
