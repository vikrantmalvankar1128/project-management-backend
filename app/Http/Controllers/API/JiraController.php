<?php

namespace App\Http\Controllers\API;

use App\Exceptions\JiraException;
use App\Http\Controllers\Controller;
use App\Models\JiraConnection;
use App\Models\Project;
use App\Models\Task;
use App\Services\ExcelExportService;
use App\Services\JiraClient;
use App\Services\JiraSyncService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class JiraController extends Controller
{
    public function __construct(
        private JiraSyncService $jira,
        private NotificationService $notifications,
        private ExcelExportService $excel,
    ) {
    }

    public function status(Request $request)
    {
        $connection = JiraConnection::where('user_id', $request->user()->id)->first();

        return response()->json([
            'connected' => (bool) $connection,
            'connection' => $connection,
            'linked_projects' => Project::where('user_id', $request->user()->id)
                ->whereNotNull('jira_project_key')
                ->get(['id', 'name', 'jira_project_key']),
            'linked_tasks' => Task::where('user_id', $request->user()->id)
                ->whereNotNull('jira_issue_key')
                ->count(),
        ]);
    }

    public function connect(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'site_url' => 'required|string|max:255|regex:/^(https:\\/\\/)?[a-z0-9.-]+\\.atlassian\\.net\\/?$/i',
            'email' => 'required|email|max:255',
            'api_token' => 'required|string|min:8',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        try {
            $connection = $this->jira->connect(
                $request->user(),
                $request->site_url,
                $request->email,
                $request->api_token,
            );
        } catch (JiraException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->status());
        } catch (\Throwable) {
            return response()->json(['message' => 'Unable to connect to Jira Software.'], 400);
        }

        $this->notifications->notify($request->user(), [
            'action' => 'jira.connected',
            'entity_type' => 'jira',
            'entity_id' => $connection->id,
            'title' => 'Jira connected',
            'message' => 'Jira Software is connected to this workspace.',
            'description' => 'Connected Jira Software.',
            'notify' => true,
        ]);

        return response()->json([
            'message' => 'Jira Software connected successfully',
            'connection' => $connection,
        ]);
    }

    public function disconnect(Request $request)
    {
        JiraConnection::where('user_id', $request->user()->id)->delete();

        return response()->json([
            'message' => 'Jira Software disconnected',
        ]);
    }

    public function update(Request $request)
    {
        $connection = JiraConnection::where('user_id', $request->user()->id)->first();

        if (!$connection) {
            return response()->json(['message' => 'Connect Jira Software first.'], 400);
        }

        $validator = Validator::make($request->all(), [
            'default_project_key' => 'nullable|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        $connection->default_project_key = $request->default_project_key;
        $connection->save();

        return response()->json([
            'message' => 'Jira settings saved',
            'connection' => $connection,
        ]);
    }

    public function projects(Request $request)
    {
        try {
            $connection = $this->jira->connectionFor($request->user());
            $projects = collect(JiraClient::for($connection)->projects())->map(fn ($project) => [
                'id' => $project['id'] ?? null,
                'key' => $project['key'] ?? null,
                'name' => $project['name'] ?? null,
                'projectTypeKey' => $project['projectTypeKey'] ?? null,
            ]);
        } catch (JiraException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->status());
        }

        return response()->json($projects);
    }

    public function issues(Request $request, string $projectKey)
    {
        try {
            $connection = $this->jira->connectionFor($request->user());
            $issues = collect(JiraClient::for($connection)->issues($projectKey))->map(function ($issue) {
                $fields = $issue['fields'] ?? [];

                return [
                    'id' => $issue['id'] ?? null,
                    'key' => $issue['key'] ?? null,
                    'summary' => $fields['summary'] ?? null,
                    'status' => $fields['status']['name'] ?? null,
                    'priority' => $fields['priority']['name'] ?? null,
                    'due_date' => $fields['duedate'] ?? null,
                    'issue_type' => $fields['issuetype']['name'] ?? null,
                ];
            });
        } catch (JiraException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->status());
        }

        return response()->json($issues);
    }

    public function import(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'project_key' => 'required|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        try {
            $result = $this->jira->importProject($request->user(), $request->project_key);
        } catch (JiraException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->status());
        }

        $this->notifications->notify($request->user(), [
            'action' => 'jira.imported',
            'entity_type' => 'project',
            'entity_id' => $result['project']->id,
            'title' => 'Jira project imported',
            'message' => "Imported {$result['imported']} Jira issues into {$result['project']->name}.",
            'description' => "Imported Jira project {$request->project_key}.",
            'notify' => true,
        ]);

        return response()->json([
            'message' => 'Jira project imported',
            ...$result,
        ]);
    }

    public function sync(Request $request)
    {
        try {
            $result = $this->jira->sync($request->user());
        } catch (JiraException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->status());
        }

        return response()->json([
            'message' => 'Jira sync completed',
            ...$result,
        ]);
    }

    public function export(Request $request)
    {
        try {
            $rows = $this->jira->exportRows($request->user(), $request->query('project_key'));
        } catch (JiraException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->status());
        }

        $projectKey = $request->query('project_key');
        $filename = 'jira-tasks' . ($projectKey ? '-' . $projectKey : '') . '-' . now()->format('Y-m-d') . '.xlsx';

        return $this->excel->download($filename, $this->jira->exportHeaders(), $rows);
    }

    public function pushTask(Request $request, string $taskId)
    {
        $task = Task::with('project')->where('user_id', $request->user()->id)->find($taskId);

        if (!$task) {
            return response()->json(['message' => 'Task not Found'], 404);
        }

        try {
            $task = $this->jira->pushTask($request->user(), $task);
        } catch (JiraException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->status());
        }

        return response()->json([
            'message' => 'Task pushed to Jira',
            'task' => $task,
        ]);
    }
}
