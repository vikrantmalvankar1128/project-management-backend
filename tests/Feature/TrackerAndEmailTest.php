<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TrackerAndEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_track_time_and_receive_email_notifications(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email_notifications' => true,
        ]);

        $project = Project::create([
            'name' => 'Tracker Project',
            'description' => 'Time tracking',
            'due_date' => now()->addWeek()->toDateString(),
            'status' => 'active',
            'priority' => 'medium',
            'user_id' => $user->id,
        ]);

        $task = Task::create([
            'project_id' => $project->id,
            'title' => 'Track this task',
            'status' => 'pending',
            'priority' => 'high',
            'due_date' => now()->toDateString(),
            'user_id' => $user->id,
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/tasks/{$task->id}/timer/start")
            ->assertCreated()
            ->assertJsonPath('is_running', true);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/tasks/{$task->id}/timer/stop")
            ->assertOk()
            ->assertJsonPath('is_running', false);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/tracker/entries', [
                'task_id' => $task->id,
                'duration_minutes' => 25,
                'note' => 'Focused work',
            ])
            ->assertCreated()
            ->assertJsonPath('duration_seconds', 1500);

        $tracker = $this->actingAs($user, 'sanctum')->getJson('/api/tracker');
        $tracker->assertOk();
        $this->assertGreaterThanOrEqual(1501, $tracker->json('summary.total_seconds'));

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/email-logs/test')
            ->assertOk();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/email-logs')
            ->assertOk()
            ->assertJsonFragment(['type' => 'email.test']);

        Mail::assertSent(\App\Mail\ProjectNotificationMail::class);
    }

    public function test_due_reminders_require_internal_secret(): void
    {
        $this->postJson('/api/internal/due-reminders')
            ->assertUnauthorized();
    }
}
