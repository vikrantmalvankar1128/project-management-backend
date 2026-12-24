<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_requires_confirmed_password_and_valid_email(): void
    {
        $this->postJson('/api/register', [
            'name' => 'A',
            'email' => 'not-an-email',
            'password' => 'short',
            'password_confirmation' => 'mismatch',
        ])->assertStatus(400)
            ->assertJsonValidationErrors(['name', 'email', 'password'], 'message');
    }

    public function test_login_requires_email_and_password(): void
    {
        $this->postJson('/api/login', [])
            ->assertStatus(400)
            ->assertJsonValidationErrors(['email', 'password'], 'message');
    }

    public function test_project_and_task_forms_reject_invalid_payloads(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/projects', [
                'name' => 'A',
                'project_key' => '1BAD',
                'description' => 'Hi',
            ])
            ->assertStatus(400)
            ->assertJsonValidationErrors(['name', 'project_key', 'description', 'due_date'], 'message');

        $project = $this->actingAs($user, 'sanctum')->postJson('/api/projects', [
            'name' => 'Valid Project',
            'description' => 'A complete project description',
            'due_date' => now()->addWeek()->toDateString(),
        ])->assertCreated();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/tasks', [
                'project_id' => $project->json('id'),
                'title' => 'A',
                'story_points' => 140,
            ])
            ->assertStatus(400)
            ->assertJsonValidationErrors(['title', 'story_points'], 'message');
    }

    public function test_jira_connect_rejects_invalid_site_urls(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/jira/connect', [
                'site_url' => 'https://example.com',
                'email' => 'not-an-email',
                'api_token' => 'short',
            ])
            ->assertStatus(400)
            ->assertJsonValidationErrors(['site_url', 'email', 'api_token'], 'message');
    }
}
