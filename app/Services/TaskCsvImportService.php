<?php

namespace App\Services;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

class TaskCsvImportService
{
    public const HEADERS = [
        'project',
        'project_key',
        'title',
        'description',
        'issue_type',
        'status',
        'priority',
        'due_date',
        'story_points',
        'epic',
        'parent',
        'milestone',
        'issue_key',
    ];

    public function template(): string
    {
        $rows = [
            self::HEADERS,
            ['Website Redesign', 'WEB', 'Homepage refresh', 'Epic for homepage work', 'epic', 'in_progress', 'high', '2027-01-01', '', '', '', 'Site launch', ''],
            ['Website Redesign', 'WEB', 'Pricing page', 'Compare plans on a dedicated page', 'story', 'pending', 'medium', '2026-12-31', '3', 'Homepage refresh', '', 'Site launch', ''],
            ['Website Redesign', 'WEB', 'Broken contact form', 'Form submits an empty payload', 'bug', 'pending', 'high', '2026-12-30', '2', 'Homepage refresh', '', 'Site launch', ''],
        ];

        $handle = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($handle, $row, ',', '"', '\\');
        }
        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $csv;
    }

    public function import(User $user, UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'r');

        if ($handle === false) {
            return [
                'imported' => 0,
                'updated' => 0,
                'skipped' => 0,
                'errors' => [['row' => 0, 'message' => 'Unable to read the CSV file.']],
            ];
        }

        $header = fgetcsv($handle, 0, ',', '"', '\\');
        if ($header === false) {
            fclose($handle);

            return [
                'imported' => 0,
                'updated' => 0,
                'skipped' => 0,
                'errors' => [['row' => 1, 'message' => 'The CSV file is empty.']],
            ];
        }

        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $map = $this->headerMap($header);

        if (!isset($map['title']) || (!isset($map['project']) && !isset($map['project_key']) && !isset($map['project_id']))) {
            fclose($handle);

            return [
                'imported' => 0,
                'updated' => 0,
                'skipped' => 0,
                'errors' => [['row' => 1, 'message' => 'CSV must include title and a project, project_key, or project_id column.']],
            ];
        }

        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];
        $pendingLinks = [];
        $rowNumber = 1;

        while (($values = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $rowNumber++;

            if ($this->isEmptyRow($values)) {
                continue;
            }

            if ($rowNumber > 501) {
                $errors[] = ['row' => $rowNumber, 'message' => 'Import stopped after 500 rows.'];
                break;
            }

            $row = $this->associate($map, $values);
            $title = trim((string) ($row['title'] ?? ''));

            if ($title === '') {
                $skipped++;
                $errors[] = ['row' => $rowNumber, 'message' => 'Title is required.'];
                continue;
            }

            try {
                $project = $this->resolveProject($user, $row);
                $payload = [
                    'project_id' => $project->id,
                    'title' => $title,
                    'description' => $row['description'] ?? null,
                    'issue_type' => $this->mapIssueType($row['issue_type'] ?? 'task'),
                    'status' => $this->mapStatus($row['status'] ?? 'pending'),
                    'priority' => $this->mapPriority($row['priority'] ?? 'medium'),
                    'due_date' => $this->mapDate($row['due_date'] ?? null),
                    'story_points' => $this->mapStoryPoints($row['story_points'] ?? null),
                    'user_id' => $user->id,
                ];

                $task = $this->findExistingTask($user, $project, $row, $title);

                if ($task) {
                    $task->update($payload);
                    $updated++;
                } else {
                    $task = Task::create($payload);
                    $imported++;
                }

                if (!empty($row['issue_key'])) {
                    $task->issue_key = trim((string) $row['issue_key']);
                    $task->save();
                } elseif (!$task->issue_key) {
                    $task->assignIssueKey();
                }

                $pendingLinks[] = [
                    'task' => $task->fresh(),
                    'project' => $project,
                    'epic' => trim((string) ($row['epic'] ?? '')),
                    'parent' => trim((string) ($row['parent'] ?? '')),
                    'milestone' => trim((string) ($row['milestone'] ?? '')),
                    'row' => $rowNumber,
                ];
            } catch (\Throwable $exception) {
                $skipped++;
                $errors[] = ['row' => $rowNumber, 'message' => $exception->getMessage()];
            }
        }

        fclose($handle);

        foreach ($pendingLinks as $link) {
            try {
                $this->applyLinks($user, $link['task'], $link['project'], $link['epic'], $link['parent'], $link['milestone']);
            } catch (\Throwable $exception) {
                $errors[] = ['row' => $link['row'], 'message' => $exception->getMessage()];
            }
        }

        return [
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    private function headerMap(array $header): array
    {
        $aliases = [
            'project' => 'project',
            'project_name' => 'project',
            'project_key' => 'project_key',
            'project_id' => 'project_id',
            'title' => 'title',
            'summary' => 'title',
            'task' => 'title',
            'task_name' => 'title',
            'description' => 'description',
            'issue_type' => 'issue_type',
            'type' => 'issue_type',
            'status' => 'status',
            'priority' => 'priority',
            'due_date' => 'due_date',
            'due' => 'due_date',
            'story_points' => 'story_points',
            'points' => 'story_points',
            'epic' => 'epic',
            'epic_key' => 'epic',
            'epic_title' => 'epic',
            'parent' => 'parent',
            'parent_key' => 'parent',
            'milestone' => 'milestone',
            'milestone_name' => 'milestone',
            'issue_key' => 'issue_key',
            'key' => 'issue_key',
        ];

        $map = [];
        foreach ($header as $index => $column) {
            $normalized = strtolower(trim(str_replace([' ', '-'], '_', (string) $column)));
            if (isset($aliases[$normalized])) {
                $map[$aliases[$normalized]] = $index;
            }
        }

        return $map;
    }

    private function associate(array $map, array $values): array
    {
        $row = [];
        foreach ($map as $field => $index) {
            $row[$field] = array_key_exists($index, $values) ? trim((string) $values[$index]) : '';
        }

        return $row;
    }

    private function isEmptyRow(array $values): bool
    {
        return collect($values)->every(fn ($value) => trim((string) $value) === '');
    }

    private function resolveProject(User $user, array $row): Project
    {
        $query = Project::where('user_id', $user->id);

        if (!empty($row['project_id'])) {
            $project = (clone $query)->find($row['project_id']);
            if ($project) {
                return $project;
            }
        }

        if (!empty($row['project_key'])) {
            $project = (clone $query)->where('project_key', strtoupper($row['project_key']))->first();
            if ($project) {
                return $project;
            }
        }

        $name = trim((string) ($row['project'] ?? ''));
        if ($name !== '') {
            $project = (clone $query)->where('name', $name)->first();
            if ($project) {
                return $project;
            }
        }

        if ($name === '' && empty($row['project_key'])) {
            throw new \RuntimeException('Project was not found.');
        }

        return Project::create([
            'name' => $name !== '' ? $name : strtoupper((string) $row['project_key']),
            'project_key' => Project::makeKey($name !== '' ? $name : (string) $row['project_key'], $user->id, $row['project_key'] ?? null),
            'description' => 'Created from CSV import.',
            'status' => 'active',
            'priority' => 'medium',
            'user_id' => $user->id,
        ]);
    }

    private function findExistingTask(User $user, Project $project, array $row, string $title): ?Task
    {
        if (!empty($row['issue_key'])) {
            $task = Task::where('user_id', $user->id)
                ->where('issue_key', $row['issue_key'])
                ->first();
            if ($task) {
                return $task;
            }
        }

        return Task::where('user_id', $user->id)
            ->where('project_id', $project->id)
            ->where('title', $title)
            ->first();
    }

    private function applyLinks(User $user, Task $task, Project $project, string $epic, string $parent, string $milestone): void
    {
        if ($task->issue_type === 'epic') {
            $task->epic_id = null;
            $task->parent_id = null;
        } else {
            if ($epic !== '') {
                $epicTask = $this->findIssue($user, $project, $epic, 'epic');
                if (!$epicTask) {
                    throw new \RuntimeException("Epic \"{$epic}\" was not found.");
                }
                $task->epic_id = $epicTask->id;
            }

            if ($parent !== '') {
                $parentTask = $this->findIssue($user, $project, $parent);
                if (!$parentTask) {
                    throw new \RuntimeException("Parent \"{$parent}\" was not found.");
                }
                if ($task->issue_type === 'subtask' && $parentTask->issue_type === 'subtask') {
                    throw new \RuntimeException('A subtask cannot be nested under another subtask.');
                }
                $task->parent_id = $parentTask->id;
                if ($parentTask->issue_type === 'epic') {
                    $task->epic_id = $parentTask->id;
                }
            }

            if ($task->issue_type === 'subtask' && !$task->parent_id) {
                throw new \RuntimeException('A subtask needs a parent story, task, or bug.');
            }
        }

        if ($milestone !== '') {
            $milestoneModel = Milestone::firstOrCreate(
                [
                    'project_id' => $project->id,
                    'name' => $milestone,
                ],
                [
                    'user_id' => $user->id,
                    'status' => 'unreleased',
                ]
            );
            $task->milestone_id = $milestoneModel->id;
        }

        $task->save();
    }

    private function findIssue(User $user, Project $project, string $value, ?string $issueType = null): ?Task
    {
        $query = Task::where('user_id', $user->id)->where('project_id', $project->id);

        if ($issueType) {
            $query->where('issue_type', $issueType);
        }

        return (clone $query)->where('issue_key', $value)->first()
            ?: $query->where('title', $value)->first();
    }

    private function mapIssueType(string $value): string
    {
        $value = strtolower(trim($value));

        return match (true) {
            $value === '' => 'task',
            str_contains($value, 'epic') => 'epic',
            str_contains($value, 'story') => 'story',
            str_contains($value, 'bug') => 'bug',
            str_contains($value, 'sub') => 'subtask',
            default => 'task',
        };
    }

    private function mapStatus(string $value): string
    {
        $value = strtolower(trim(str_replace(['-', ' '], '_', $value)));

        return match ($value) {
            'in_progress', 'inprogress', 'doing' => 'in_progress',
            'completed', 'complete', 'done' => 'completed',
            default => 'pending',
        };
    }

    private function mapPriority(string $value): string
    {
        $value = strtolower(trim($value));

        return match (true) {
            str_contains($value, 'high') => 'high',
            str_contains($value, 'low') => 'low',
            default => 'medium',
        };
    }

    private function mapDate(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return Carbon::parse($value)->toDateString();
    }

    private function mapStoryPoints(?string $value): ?int
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return max(0, min(100, (int) $value));
    }
}
