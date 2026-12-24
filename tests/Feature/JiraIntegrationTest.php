<?php

namespace Tests\Feature;

use App\Models\JiraConnection;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class JiraIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_connect_import_and_push_jira_work(): void
    {
        Mail::fake();
        $this->fakeJira();

        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/jira/connect', [
                'site_url' => 'example.atlassian.net',
                'email' => 'demo@example.com',
                'api_token' => 'jira-token',
            ])
            ->assertOk()
            ->assertJsonPath('connection.site_url', 'https://example.atlassian.net')
            ->assertJsonPath('connection.display_name', 'Demo User')
            ->assertJsonMissingPath('connection.api_token');

        $this->assertNotSame('jira-token', JiraConnection::first()->getRawOriginal('api_token'));

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/jira/projects')
            ->assertOk()
            ->assertJsonFragment(['key' => 'PM', 'name' => 'Product']);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/jira/import', ['project_key' => 'PM'])
            ->assertOk()
            ->assertJsonPath('imported', 2);

        $task = Task::where('jira_issue_key', 'PM-1')->first();
        $this->assertNotNull($task);
        $this->assertSame('in_progress', $task->status);
        $this->assertSame('high', $task->priority);
        $this->assertSame('story', $task->issue_type);
        $this->assertSame('From Jira', $task->description);
        $this->assertSame('Design freeze', $task->milestone?->name);
        $this->assertSame('epic', $task->epic?->issue_type);

        $localProject = Project::create([
            'name' => 'Local project',
            'description' => 'Local',
            'status' => 'active',
            'priority' => 'medium',
            'user_id' => $user->id,
        ]);

        $localTask = Task::create([
            'project_id' => $localProject->id,
            'title' => 'Push me',
            'description' => 'Created locally',
            'status' => 'pending',
            'priority' => 'medium',
            'due_date' => '2026-12-31',
            'user_id' => $user->id,
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/tasks/{$localTask->id}/jira/push")
            ->assertOk()
            ->assertJsonPath('task.jira_issue_key', 'PM-2');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/jira/sync')
            ->assertOk()
            ->assertJsonPath('projects', 2);

        $export = $this->actingAs($user, 'sanctum')->get('/api/jira/export?project_key=PM');
        $export->assertOk();
        $export->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('.xlsx', $export->headers->get('content-disposition'));

        $xlsxPath = $export->getFile()->getPathname();
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($xlsxPath) === true);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertNotFalse($sheet);
        $this->assertStringContainsString('PM-1', $sheet);
        $this->assertStringContainsString('Imported issue', $sheet);

        $this->actingAs($user, 'sanctum')
            ->deleteJson('/api/jira/disconnect')
            ->assertOk();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/jira/status')
            ->assertOk()
            ->assertJsonPath('connected', false);
    }

    public function test_jira_connection_rejects_private_or_invalid_sites(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/jira/connect', [
                'site_url' => 'not a url',
                'email' => 'demo@example.com',
                'api_token' => 'token',
            ])
            ->assertStatus(400);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/jira/projects')
            ->assertStatus(400);
    }

    private function fakeJira(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, '/rest/api/3/myself')) {
                return Http::response([
                    'accountId' => 'account-1',
                    'displayName' => 'Demo User',
                ]);
            }

            if (str_contains($url, '/rest/api/3/project/search')) {
                return Http::response([
                    'values' => [[
                        'id' => '100',
                        'key' => 'PM',
                        'name' => 'Product',
                        'projectTypeKey' => 'software',
                    ]],
                    'isLast' => true,
                ]);
            }

            if (str_contains($url, '/rest/api/3/project/PM/versions')) {
                return Http::response([[
                    'id' => '300',
                    'name' => 'Design freeze',
                    'releaseDate' => '2026-12-30',
                    'released' => false,
                ]]);
            }

            if (str_contains($url, '/rest/api/3/project/PM')) {
                return Http::response([
                    'id' => '100',
                    'key' => 'PM',
                    'name' => 'Product',
                    'description' => 'Jira project',
                ]);
            }

            if (str_contains($url, '/rest/api/3/search/jql')) {
                return Http::response([
                    'issues' => [[
                        'id' => '199',
                        'key' => 'PM-10',
                        'fields' => [
                            'summary' => 'Homepage epic',
                            'description' => 'Epic',
                            'issuetype' => ['name' => 'Epic'],
                            'status' => [
                                'name' => 'To Do',
                                'statusCategory' => ['key' => 'new'],
                            ],
                            'priority' => ['name' => 'Medium'],
                            'fixVersions' => [['id' => '300', 'name' => 'Design freeze']],
                        ],
                    ], [
                        'id' => '200',
                        'key' => 'PM-1',
                        'fields' => [
                            'summary' => 'Imported issue',
                            'issuetype' => ['name' => 'Story'],
                            'parent' => ['key' => 'PM-10'],
                            'fixVersions' => [['id' => '300', 'name' => 'Design freeze']],
                            'description' => [
                                'type' => 'doc',
                                'content' => [[
                                    'type' => 'paragraph',
                                    'content' => [[
                                        'type' => 'text',
                                        'text' => 'From Jira',
                                    ]],
                                ]],
                            ],
                            'status' => [
                                'name' => 'In Progress',
                                'statusCategory' => ['key' => 'indeterminate'],
                            ],
                            'priority' => ['name' => 'High'],
                            'duedate' => '2026-12-30',
                        ],
                    ]],
                    'isLast' => true,
                ]);
            }

            if (str_contains($url, '/issuetypes')) {
                return Http::response([
                    'issueTypes' => [['name' => 'Task']],
                ]);
            }

            if ($request->method() === 'POST' && str_ends_with(parse_url($url, PHP_URL_PATH), '/rest/api/3/issue')) {
                return Http::response([
                    'id' => '201',
                    'key' => 'PM-2',
                ], 201);
            }

            if (str_contains($url, '/transitions') && $request->method() === 'GET') {
                return Http::response([
                    'transitions' => [
                        ['id' => '11', 'to' => ['statusCategory' => ['key' => 'new']]],
                        ['id' => '21', 'to' => ['statusCategory' => ['key' => 'indeterminate']]],
                        ['id' => '31', 'to' => ['statusCategory' => ['key' => 'done']]],
                    ],
                ]);
            }

            return Http::response([], 200);
        });
    }
}
