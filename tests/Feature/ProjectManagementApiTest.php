<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectManagementApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_login_and_manage_projects_and_tasks(): void
    {
        $register = $this->postJson('/api/register', [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $register->assertCreated()->assertJsonPath('user.email', 'ada@example.com');

        $login = $this->postJson('/api/login', [
            'email' => 'ada@example.com',
            'password' => 'password123',
        ]);

        $login->assertOk()->assertJsonStructure(['token', 'user']);
        $token = $login->json('token');

        $project = $this->withToken($token)->postJson('/api/projects', [
            'name' => 'Website Redesign',
            'description' => 'Refresh the marketing site',
            'due_date' => now()->addWeek()->toDateString(),
            'status' => 'active',
            'priority' => 'high',
        ]);

        $project->assertCreated()->assertJsonPath('name', 'Website Redesign');
        $projectId = $project->json('id');

        $milestone = $this->withToken($token)->postJson("/api/projects/{$projectId}/milestones", [
            'name' => 'Design freeze',
            'due_date' => now()->addDays(4)->toDateString(),
        ]);

        $milestone->assertCreated()->assertJsonPath('name', 'Design freeze');

        $epic = $this->withToken($token)->postJson('/api/tasks', [
            'project_id' => $projectId,
            'title' => 'Homepage refresh',
            'description' => 'Epic for the redesign',
            'issue_type' => 'epic',
            'milestone_id' => $milestone->json('id'),
            'priority' => 'high',
        ]);

        $epic->assertCreated()
            ->assertJsonPath('issue_type', 'epic')
            ->assertJsonPath('milestone.name', 'Design freeze');

        $task = $this->withToken($token)->postJson('/api/tasks', [
            'project_id' => $projectId,
            'title' => 'Create wireframes',
            'description' => 'Draft homepage layout',
            'due_date' => now()->addDays(3)->toDateString(),
            'priority' => 'high',
            'issue_type' => 'story',
            'epic_id' => $epic->json('id'),
            'milestone_id' => $milestone->json('id'),
            'story_points' => 5,
        ]);

        $task->assertCreated()
            ->assertJsonPath('title', 'Create wireframes')
            ->assertJsonPath('issue_type', 'story')
            ->assertJsonPath('epic.issue_type', 'epic');
        $taskId = $task->json('id');

        $bug = $this->withToken($token)->postJson('/api/tasks', [
            'project_id' => $projectId,
            'title' => 'Broken contact form',
            'description' => 'Form submits an empty payload',
            'issue_type' => 'bug',
            'epic_id' => $epic->json('id'),
            'priority' => 'high',
        ]);

        $bug->assertCreated()->assertJsonPath('issue_type', 'bug');

        $this->withToken($token)
            ->putJson("/api/tasks/{$taskId}", [
                'project_id' => $projectId,
                'title' => 'Create wireframes',
                'description' => 'Draft homepage layout',
                'status' => 'completed',
                'priority' => 'high',
                'due_date' => now()->addDays(3)->toDateString(),
            ])
            ->assertOk()
            ->assertJsonPath('task.status', 'completed');

        $this->withToken($token)
            ->postJson("/api/tasks/{$taskId}/comments", [
                'body' => 'Looks good, ready for review.',
            ])
            ->assertCreated()
            ->assertJsonPath('body', 'Looks good, ready for review.');

        $this->withToken($token)
            ->getJson('/api/dashboard-stats')
            ->assertOk()
            ->assertJsonPath('projects_count', 1)
            ->assertJsonPath('completed_tasks', 1);

        $this->withToken($token)
            ->putJson('/api/profile', [
                'name' => 'Ada Byron',
                'email' => 'ada@example.com',
            ])
            ->assertOk()
            ->assertJsonPath('user.name', 'Ada Byron');
    }

    public function test_users_cannot_access_another_users_project(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $project = Project::create([
            'name' => 'Private Project',
            'description' => 'Secret',
            'due_date' => now()->toDateString(),
            'status' => 'active',
            'priority' => 'medium',
            'user_id' => $owner->id,
        ]);

        Task::create([
            'project_id' => $project->id,
            'title' => 'Hidden task',
            'status' => 'pending',
            'priority' => 'low',
            'user_id' => $owner->id,
        ]);

        $this->actingAs($other, 'sanctum')
            ->getJson("/api/projects/{$project->id}")
            ->assertNotFound();
    }
}
