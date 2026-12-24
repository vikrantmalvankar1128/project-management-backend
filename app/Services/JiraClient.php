<?php

namespace App\Services;

use App\Exceptions\JiraException;
use App\Models\JiraConnection;
use App\Support\ExponentialBackoff;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class JiraClient
{
    public function __construct(private JiraConnection $connection)
    {
    }

    public static function for(JiraConnection $connection): self
    {
        return new self($connection);
    }

    public function myself(): array
    {
        return $this->get('/rest/api/3/myself');
    }

    public function projects(): array
    {
        $projects = [];
        $startAt = 0;

        do {
            $page = $this->get('/rest/api/3/project/search', [
                'startAt' => $startAt,
                'maxResults' => 50,
                'orderBy' => 'name',
            ]);

            $values = $page['values'] ?? [];
            $projects = array_merge($projects, $values);
            $startAt += count($values);
            $isLast = ($page['isLast'] ?? true) || count($values) === 0;
        } while (!$isLast && $startAt < 250);

        return $projects;
    }

    public function project(string $key): array
    {
        return $this->get('/rest/api/3/project/' . urlencode($key));
    }

    public function issues(string $projectKey): array
    {
        $issues = [];
        $nextPageToken = null;

        do {
            $payload = [
                'jql' => 'project = "' . str_replace('"', '', $projectKey) . '" ORDER BY updated DESC',
                'maxResults' => 50,
                'fields' => [
                    'summary',
                    'description',
                    'status',
                    'priority',
                    'duedate',
                    'issuetype',
                    'project',
                    'parent',
                    'fixVersions',
                    'customfield_10014',
                    'customfield_10016',
                ],
            ];

            if ($nextPageToken) {
                $payload['nextPageToken'] = $nextPageToken;
            }

            $page = $this->post('/rest/api/3/search/jql', $payload, true);
            $issues = array_merge($issues, $page['issues'] ?? []);
            $nextPageToken = $page['nextPageToken'] ?? null;
            $isLast = ($page['isLast'] ?? true) || empty($page['issues']);
        } while (!$isLast && count($issues) < 250);

        return $issues;
    }

    public function createIssue(array $fields): array
    {
        return $this->post('/rest/api/3/issue', ['fields' => $fields]);
    }

    public function updateIssue(string $issueKey, array $fields): void
    {
        $this->put('/rest/api/3/issue/' . urlencode($issueKey), ['fields' => $fields]);
    }

    public function transitions(string $issueKey): array
    {
        $response = $this->get('/rest/api/3/issue/' . urlencode($issueKey) . '/transitions');

        return $response['transitions'] ?? [];
    }

    public function transition(string $issueKey, string $transitionId): void
    {
        $this->post('/rest/api/3/issue/' . urlencode($issueKey) . '/transitions', [
            'transition' => ['id' => $transitionId],
        ]);
    }

    public function versions(string $projectKey): array
    {
        $response = $this->get('/rest/api/3/project/' . urlencode($projectKey) . '/versions');

        return is_array($response) ? $response : [];
    }

    public function issueTypes(string $projectKey): array
    {
        try {
            $response = $this->get('/rest/api/3/issue/createmeta/' . urlencode($projectKey) . '/issuetypes');
            return $response['issueTypes'] ?? $response['values'] ?? [];
        } catch (JiraException) {
            $project = $this->project($projectKey);
            return $project['issueTypes'] ?? [];
        }
    }

    private function get(string $path, array $query = []): array
    {
        return $this->request(fn () => $this->http()->get($this->url($path), $query), true);
    }

    private function post(string $path, array $payload = [], bool $idempotent = false): array
    {
        return $this->request(fn () => $this->http()->post($this->url($path), $payload), $idempotent);
    }

    private function put(string $path, array $payload = []): array
    {
        return $this->request(fn () => $this->http()->put($this->url($path), $payload), true);
    }

    private function request(callable $callback, bool $idempotent = true): array
    {
        $attempts = ExponentialBackoff::attempts();

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = $callback();
            } catch (\Throwable) {
                if ($attempt === $attempts) {
                    throw new JiraException('Unable to reach the Jira site. Check the URL and try again.', 400);
                }

                ExponentialBackoff::sleep($attempt - 1);
                continue;
            }

            if ($response->successful()) {
                return $response->json() ?? [];
            }

            if ($attempt < $attempts && ExponentialBackoff::isRetryableStatus($response->status(), $idempotent)) {
                ExponentialBackoff::sleep($attempt - 1, ExponentialBackoff::retryAfterMs($response));
                continue;
            }

            return $this->send($response);
        }

        throw new JiraException('Unable to reach the Jira site. Check the URL and try again.', 400);
    }

    private function http(): PendingRequest
    {
        return Http::withBasicAuth($this->connection->email, $this->connection->api_token)
            ->acceptJson()
            ->asJson()
            ->timeout(20);
    }

    private function url(string $path): string
    {
        return rtrim($this->connection->site_url, '/') . $path;
    }

    private function send(Response $response): array
    {
        if ($response->successful()) {
            return $response->json() ?? [];
        }

        $message = $response->json('errorMessages.0')
            ?? $response->json('message')
            ?? 'Jira request failed.';

        if ($response->status() === 401 || $response->status() === 403) {
            $message = 'Jira rejected the email or API token.';
        }

        if ($response->status() === 404) {
            $message = 'Jira site or resource was not found. Check the site URL.';
        }

        throw new JiraException($message, $response->status() ?: 400);
    }
}
