<?php

namespace App\Services;

use App\Exceptions\JiraException;
use App\Models\JiraConnection;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Str;

class JiraSyncService
{
    public function connectionFor(User $user): JiraConnection
    {
        $connection = JiraConnection::where('user_id', $user->id)->first();

        if (!$connection) {
            throw new JiraException('Connect Jira Software before using this action.', 400);
        }

        return $connection;
    }

    public function connect(User $user, string $siteUrl, string $email, string $apiToken): JiraConnection
    {
        $connection = new JiraConnection([
            'user_id' => $user->id,
            'site_url' => $this->normalizeSiteUrl($siteUrl),
            'email' => $email,
            'api_token' => $apiToken,
        ]);

        $myself = JiraClient::for($connection)->myself();

        $connection->fill([
            'account_id' => $myself['accountId'] ?? null,
            'display_name' => $myself['displayName'] ?? $email,
        ]);

        JiraConnection::updateOrCreate(
            ['user_id' => $user->id],
            $connection->only([
                'site_url',
                'email',
                'api_token',
                'account_id',
                'display_name',
            ])
        );

        return JiraConnection::where('user_id', $user->id)->first();
    }

    public function importProject(User $user, string $projectKey): array
    {
        $connection = $this->connectionFor($user);
        $client = JiraClient::for($connection);
        $remoteProject = $client->project($projectKey);
        $issues = $client->issues($remoteProject['key'] ?? $projectKey);

        $project = Project::updateOrCreate(
            [
                'user_id' => $user->id,
                'jira_project_key' => $remoteProject['key'],
            ],
            [
                'name' => $remoteProject['name'] ?? $projectKey,
                'project_key' => $remoteProject['key'],
                'description' => $this->plainText($remoteProject['description'] ?? '') ?: 'Imported from Jira Software.',
                'status' => 'active',
                'priority' => 'medium',
                'jira_project_id' => (string) ($remoteProject['id'] ?? ''),
            ]
        );

        $this->importMilestones($user, $project, $client, $remoteProject['key'] ?? $projectKey);

        $imported = 0;
        $updated = 0;

        foreach ($issues as $issue) {
            if (empty($issue['key'])) {
                continue;
            }

            $result = $this->upsertIssue($user, $project, $issue);
            $result === 'created' ? $imported++ : $updated++;
        }

        $this->linkImportedIssues($user, $project, $issues);

        $connection->last_synced_at = now();
        if (!$connection->default_project_key) {
            $connection->default_project_key = $remoteProject['key'];
        }
        $connection->save();

        return [
            'project' => $project->loadCount('tasks'),
            'imported' => $imported,
            'updated' => $updated,
        ];
    }

    public function sync(User $user): array
    {
        $connection = $this->connectionFor($user);
        $projects = Project::where('user_id', $user->id)
            ->whereNotNull('jira_project_key')
            ->get();

        $imported = 0;
        $updated = 0;

        foreach ($projects as $project) {
            $result = $this->importProject($user, $project->jira_project_key);
            $imported += $result['imported'];
            $updated += $result['updated'];
        }

        $connection->refresh();
        $connection->last_synced_at = now();
        $connection->save();

        return [
            'projects' => $projects->count(),
            'imported' => $imported,
            'updated' => $updated,
            'last_synced_at' => $connection->last_synced_at,
        ];
    }

    public function pushTask(User $user, Task $task): Task
    {
        $connection = $this->connectionFor($user);
        $client = JiraClient::for($connection);
        $task->loadMissing(['project', 'parent', 'epic', 'milestone']);
        $project = $task->project ?: Project::find($task->project_id);
        $projectKey = $project?->jira_project_key ?: $connection->default_project_key;

        if (!$projectKey) {
            throw new JiraException('Link a Jira project or choose a default Jira project before pushing tasks.');
        }

        $fields = $this->issueFields($task, $projectKey, $client);

        if ($task->jira_issue_key) {
            unset($fields['project'], $fields['issuetype']);
            $client->updateIssue($task->jira_issue_key, $fields);
            $this->syncStatus($client, $task->jira_issue_key, $task->status);
        } else {
            $created = $this->createIssue($client, $fields, $projectKey);
            $task->jira_issue_id = (string) ($created['id'] ?? '');
            $task->jira_issue_key = $created['key'] ?? null;
            $this->syncStatus($client, $task->jira_issue_key, $task->status);
        }

        if ($project && !$project->jira_project_key) {
            $project->jira_project_key = $projectKey;
            $project->save();
        }

        $task->jira_synced_at = now();
        $task->save();

        return $task->load('project');
    }

    public function exportRows(User $user, ?string $projectKey = null): array
    {
        $connection = $this->connectionFor($user);
        $client = JiraClient::for($connection);
        $projectKeys = [];

        if ($projectKey) {
            $projectKeys[] = $projectKey;
        } else {
            $projectKeys = Project::where('user_id', $user->id)
                ->whereNotNull('jira_project_key')
                ->pluck('jira_project_key')
                ->filter()
                ->unique()
                ->values()
                ->all();

            if ($projectKeys === []) {
                $projectKeys = collect($client->projects())->pluck('key')->filter()->values()->all();
            }
        }

        $localTasks = Task::with('project')
            ->where('user_id', $user->id)
            ->whereNotNull('jira_issue_key')
            ->get()
            ->keyBy('jira_issue_key');

        $rows = [];

        foreach ($projectKeys as $key) {
            $remoteProject = $client->project($key);
            $issues = $client->issues($remoteProject['key'] ?? $key);

            foreach ($issues as $issue) {
                $fields = $issue['fields'] ?? [];
                $issueKey = $issue['key'] ?? '';
                $localTask = $localTasks->get($issueKey);

                $rows[] = [
                    $issueKey,
                    $remoteProject['key'] ?? $key,
                    $remoteProject['name'] ?? '',
                    $fields['summary'] ?? '',
                    $this->plainText($fields['description'] ?? ''),
                    $fields['issuetype']['name'] ?? '',
                    $this->mapIssueType($fields['issuetype']['name'] ?? ''),
                    $fields['parent']['key'] ?? ($fields['customfield_10014'] ?? ''),
                    $fields['fixVersions'][0]['name'] ?? '',
                    $fields['status']['name'] ?? '',
                    $fields['priority']['name'] ?? '',
                    $fields['duedate'] ?? '',
                    $localTask?->id ?? '',
                    $localTask?->issue_key ?? '',
                    $localTask?->status ?? '',
                    rtrim($connection->site_url, '/') . '/browse/' . $issueKey,
                ];
            }
        }

        return $rows;
    }

    public function exportHeaders(): array
    {
        return [
            'Issue Key',
            'Project Key',
            'Project Name',
            'Summary',
            'Description',
            'Issue Type',
            'Local Issue Type',
            'Parent / Epic',
            'Milestone',
            'Jira Status',
            'Priority',
            'Due Date',
            'Local Task ID',
            'Local Issue Key',
            'Local Status',
            'Jira URL',
        ];
    }

    public function pushIfLinked(User $user, Task $task): void
    {
        if (!$task->jira_issue_key) {
            return;
        }

        try {
            $this->pushTask($user, $task);
        } catch (JiraException) {
            // Keep the local task saved even if Jira is temporarily unavailable.
        }
    }

    public function normalizeSiteUrl(string $siteUrl): string
    {
        $siteUrl = trim($siteUrl);

        if (!Str::startsWith($siteUrl, ['http://', 'https://'])) {
            $siteUrl = 'https://' . $siteUrl;
        }

        $parts = parse_url($siteUrl);
        $scheme = $parts['scheme'] ?? '';
        $host = $parts['host'] ?? '';

        if (!$host || !in_array($scheme, ['http', 'https'], true) || !preg_match('/^[A-Za-z0-9.-]+$/', $host)) {
            throw new JiraException('Enter a valid Jira site URL, such as https://your-domain.atlassian.net.');
        }

        $isLocal = in_array($host, ['localhost', '127.0.0.1'], true);
        if ($scheme !== 'https' && !$isLocal) {
            throw new JiraException('Jira site URL must use HTTPS.');
        }

        if (!$isLocal) {
            $ip = gethostbyname($host);
            if ($ip !== $host && $this->isPrivateIp($ip)) {
                throw new JiraException('Jira site URL cannot point to a private network address.');
            }
        }

        return $scheme . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    private function upsertIssue(User $user, Project $project, array $issue): string
    {
        $fields = $issue['fields'] ?? [];
        $payload = [
            'project_id' => $project->id,
            'title' => $fields['summary'] ?? ($issue['key'] ?? 'Jira issue'),
            'description' => $this->plainText($fields['description'] ?? '') ?: ($fields['summary'] ?? 'Imported from Jira.'),
            'status' => $this->mapStatus($fields['status'] ?? []),
            'priority' => $this->mapPriority($fields['priority']['name'] ?? 'Medium'),
            'due_date' => $fields['duedate'] ?? null,
            'user_id' => $user->id,
            'issue_type' => $this->mapIssueType($fields['issuetype']['name'] ?? 'Task'),
            'issue_key' => $issue['key'] ?? null,
            'jira_issue_type' => $fields['issuetype']['name'] ?? null,
            'story_points' => is_numeric($fields['customfield_10016'] ?? null) ? (int) $fields['customfield_10016'] : null,
            'jira_issue_id' => (string) ($issue['id'] ?? ''),
            'jira_issue_key' => $issue['key'] ?? null,
            'jira_synced_at' => now(),
        ];

        $task = Task::where('user_id', $user->id)
            ->where('jira_issue_key', $issue['key'] ?? '')
            ->first();

        if ($task) {
            $task->update($payload);
            return 'updated';
        }

        Task::create($payload);
        return 'created';
    }

    private function issueFields(Task $task, string $projectKey, JiraClient $client): array
    {
        $fields = [
            'project' => ['key' => $projectKey],
            'summary' => $task->title,
            'description' => $this->textToAdf($task->description ?: $task->title),
            'issuetype' => ['name' => $this->jiraIssueTypeName($client, $projectKey, $task->issue_type)],
            'priority' => ['name' => $this->jiraPriority($task->priority)],
            'duedate' => $task->due_date ? substr((string) $task->due_date, 0, 10) : null,
        ];

        $parentKey = $task->parent?->jira_issue_key ?: $task->epic?->jira_issue_key;
        if ($parentKey) {
            $fields['parent'] = ['key' => $parentKey];
        }

        if ($task->milestone?->name) {
            $fields['fixVersions'] = [['name' => $task->milestone->name]];
        }

        return $fields;
    }

    private function createIssue(JiraClient $client, array $fields, string $projectKey): array
    {
        try {
            return $client->createIssue($fields);
        } catch (JiraException $exception) {
            unset($fields['priority']);
            $fields['issuetype'] = ['name' => $this->defaultIssueType($client, $projectKey)];
            unset($fields['parent'], $fields['fixVersions']);
            try {
                return $client->createIssue($fields);
            } catch (JiraException) {
                throw $exception;
            }
        }
    }

    private function importMilestones(User $user, Project $project, JiraClient $client, string $projectKey): void
    {
        try {
            $versions = $client->versions($projectKey);
        } catch (JiraException) {
            return;
        }

        if (!is_array($versions) || $versions === [] || isset($versions['key'])) {
            return;
        }

        foreach ($versions as $version) {
            if (!is_array($version) || empty($version['name'])) {
                continue;
            }

            Milestone::updateOrCreate(
                [
                    'project_id' => $project->id,
                    'jira_version_id' => (string) ($version['id'] ?? $version['name']),
                ],
                [
                    'user_id' => $user->id,
                    'name' => $version['name'],
                    'description' => $version['description'] ?? null,
                    'start_date' => $version['startDate'] ?? null,
                    'due_date' => $version['releaseDate'] ?? null,
                    'status' => !empty($version['archived']) ? 'archived' : (!empty($version['released']) ? 'released' : 'unreleased'),
                ]
            );
        }
    }

    private function linkImportedIssues(User $user, Project $project, array $issues): void
    {
        $localTasks = Task::where('user_id', $user->id)
            ->where('project_id', $project->id)
            ->whereNotNull('jira_issue_key')
            ->get()
            ->keyBy('jira_issue_key');

        $milestones = Milestone::where('project_id', $project->id)->get();

        foreach ($issues as $issue) {
            $task = $localTasks->get($issue['key'] ?? '');
            if (!$task) {
                continue;
            }

            $fields = $issue['fields'] ?? [];
            $parentKey = $fields['parent']['key'] ?? null;
            $epicKey = is_string($fields['customfield_10014'] ?? null) ? $fields['customfield_10014'] : null;
            $parent = $parentKey ? $localTasks->get($parentKey) : null;
            $epic = $epicKey ? $localTasks->get($epicKey) : null;

            if ($parent?->issue_type === 'epic') {
                $epic = $parent;
                $parent = $task->issue_type === 'subtask' ? $parent : null;
            }

            $version = $fields['fixVersions'][0] ?? null;
            $milestone = null;
            if ($version) {
                $milestone = $milestones->first(function ($item) use ($version) {
                    return ((string) $item->jira_version_id === (string) ($version['id'] ?? ''))
                        || $item->name === ($version['name'] ?? '');
                });
            }

            $task->parent_id = $parent?->id;
            $task->epic_id = $task->issue_type === 'epic' ? null : ($epic?->id);
            $task->milestone_id = $milestone?->id;
            $task->save();
        }
    }

    private function mapIssueType(?string $name): string
    {
        $name = strtolower((string) $name);

        return match (true) {
            str_contains($name, 'epic') => 'epic',
            str_contains($name, 'story') => 'story',
            str_contains($name, 'bug') => 'bug',
            str_contains($name, 'sub') => 'subtask',
            default => 'task',
        };
    }

    private function jiraIssueTypeName(JiraClient $client, string $projectKey, ?string $issueType): string
    {
        $preferred = match ($issueType) {
            'epic' => ['Epic'],
            'story' => ['Story', 'User Story'],
            'bug' => ['Bug'],
            'subtask' => ['Sub-task', 'Subtask'],
            default => ['Task', 'Story', 'Bug'],
        };

        $names = collect($client->issueTypes($projectKey))->pluck('name')->filter()->values();

        foreach ($preferred as $name) {
            if ($names->contains($name)) {
                return $name;
            }
        }

        return $this->defaultIssueType($client, $projectKey);
    }

    private function defaultIssueType(JiraClient $client, string $projectKey): string
    {
        $types = $client->issueTypes($projectKey);
        $names = collect($types)->pluck('name')->filter()->values();

        foreach (['Task', 'Story', 'Bug'] as $preferred) {
            if ($names->contains($preferred)) {
                return $preferred;
            }
        }

        return $names->first() ?: 'Task';
    }

    private function syncStatus(JiraClient $client, ?string $issueKey, string $status): void
    {
        if (!$issueKey) {
            return;
        }

        $target = match ($status) {
            'completed' => 'done',
            'in_progress' => 'indeterminate',
            default => 'new',
        };

        foreach ($client->transitions($issueKey) as $transition) {
            $category = $transition['to']['statusCategory']['key'] ?? '';
            if ($category === $target) {
                $client->transition($issueKey, (string) $transition['id']);
                return;
            }
        }
    }

    private function mapStatus(array $status): string
    {
        $category = $status['statusCategory']['key'] ?? '';

        return match ($category) {
            'done' => 'completed',
            'indeterminate' => 'in_progress',
            default => 'pending',
        };
    }

    private function mapPriority(?string $priority): string
    {
        $priority = strtolower((string) $priority);

        return match (true) {
            str_contains($priority, 'highest'), str_contains($priority, 'high') => 'high',
            str_contains($priority, 'lowest'), str_contains($priority, 'low') => 'low',
            default => 'medium',
        };
    }

    private function jiraPriority(?string $priority): string
    {
        return match ($priority) {
            'high' => 'High',
            'low' => 'Low',
            default => 'Medium',
        };
    }

    private function plainText(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }

        if (!is_array($value)) {
            return '';
        }

        $text = '';
        if (($value['type'] ?? '') === 'text') {
            $text .= $value['text'] ?? '';
        }

        foreach ($value['content'] ?? [] as $child) {
            $text .= $this->plainText($child);
            if (in_array($child['type'] ?? '', ['paragraph', 'heading', 'listItem'], true)) {
                $text .= "\n";
            }
        }

        return trim($text);
    }

    private function textToAdf(string $text): array
    {
        return [
            'type' => 'doc',
            'version' => 1,
            'content' => [[
                'type' => 'paragraph',
                'content' => [[
                    'type' => 'text',
                    'text' => $text !== '' ? $text : ' ',
                ]],
            ]],
        ];
    }

    private function isPrivateIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}
