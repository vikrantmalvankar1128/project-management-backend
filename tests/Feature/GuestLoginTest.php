<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_login_and_receive_a_starter_workspace(): void
    {
        $response = $this->postJson('/api/guest-login');

        $response->assertOk()
            ->assertJsonPath('message', 'Guest login successful')
            ->assertJsonPath('user.is_guest', true)
            ->assertJsonPath('user.name', 'Guest User')
            ->assertJsonStructure(['token', 'user']);

        $user = User::where('email', $response->json('user.email'))->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->is_guest);
        $this->assertFalse($user->email_notifications);

        $this->assertSame(1, Project::where('user_id', $user->id)->count());
        $this->assertSame(3, Task::where('user_id', $user->id)->count());

        $this->withToken($response->json('token'))
            ->getJson('/api/dashboard-stats')
            ->assertOk()
            ->assertJsonPath('projects_count', 1)
            ->assertJsonPath('tasks_count', 3);
    }

    public function test_guest_sessions_are_isolated(): void
    {
        $first = $this->postJson('/api/guest-login');
        $second = $this->postJson('/api/guest-login');

        $first->assertOk();
        $second->assertOk();
        $this->assertNotSame($first->json('user.id'), $second->json('user.id'));

        $this->withToken($first->json('token'))
            ->postJson('/api/projects', [
                'name' => 'Guest only project',
                'description' => 'Created in the first guest session',
                'due_date' => now()->addWeek()->toDateString(),
            ])
            ->assertCreated();

        $this->app['auth']->forgetGuards();

        $this->withToken($second->json('token'))
            ->getJson('/api/projects')
            ->assertOk()
            ->assertJsonMissing(['name' => 'Guest only project']);
    }
}
