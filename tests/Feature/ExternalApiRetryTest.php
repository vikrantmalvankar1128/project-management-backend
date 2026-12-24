<?php

namespace Tests\Feature;

use App\Models\JiraConnection;
use App\Models\User;
use App\Services\NodeEventPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExternalApiRetryTest extends TestCase
{
    use RefreshDatabase;

    public function test_jira_connect_retries_transient_failures_with_backoff(): void
    {
        $attempts = 0;

        Http::fake(function ($request) use (&$attempts) {
            if (!str_contains($request->url(), 'atlassian.net')) {
                return Http::response(['message' => 'Event recorded'], 201);
            }

            $attempts++;

            if ($attempts < 3) {
                return Http::response(['errorMessages' => ['Jira is unavailable']], 503);
            }

            return Http::response([
                'accountId' => 'account-1',
                'displayName' => 'Demo User',
            ]);
        });

        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/jira/connect', [
                'site_url' => 'example.atlassian.net',
                'email' => 'demo@example.com',
                'api_token' => 'jira-token',
            ])
            ->assertOk()
            ->assertJsonPath('connection.display_name', 'Demo User');

        $this->assertSame(3, $attempts);
        $this->assertNotNull(JiraConnection::where('user_id', $user->id)->first());
    }

    public function test_jira_connect_does_not_retry_rejected_credentials(): void
    {
        Http::fake([
            'https://example.atlassian.net/rest/api/3/myself' => Http::response([
                'errorMessages' => ['Unauthorized'],
            ], 401),
        ]);

        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/jira/connect', [
                'site_url' => 'example.atlassian.net',
                'email' => 'demo@example.com',
                'api_token' => 'jira-token',
            ])
            ->assertStatus(401);

        Http::assertSentCount(1);
    }

    public function test_node_event_publish_retries_unavailable_responses(): void
    {
        config([
            'services.node.url' => 'http://node.test',
            'services.node.secret' => 'test-secret',
        ]);

        $attempts = 0;

        Http::fake(function () use (&$attempts) {
            $attempts++;

            if ($attempts < 2) {
                return Http::response(['message' => 'unavailable'], 503);
            }

            return Http::response(['message' => 'Event recorded'], 201);
        });

        app(NodeEventPublisher::class)->publish([
            'user_id' => 1,
            'action' => 'task.created',
            'entity_type' => 'task',
            'description' => 'Created task',
        ]);

        $this->assertSame(2, $attempts);
    }
}
