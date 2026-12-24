<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Services\JiraSyncService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TaskController extends Controller
{
    public function __construct(
        private NotificationService $notifications,
        private JiraSyncService $jira,
    ) {
    }

    public function index(Request $request)
    {
        $query = Task::with(['project', 'epic', 'parent', 'milestone'])->where('user_id', auth()->id());

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($builder) use ($search) {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('issue_key', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }

        if ($request->filled('issue_type')) {
            $query->where('issue_type', $request->issue_type);
        }

        if ($request->filled('epic_id')) {
            $query->where('epic_id', $request->epic_id);
        }

        if ($request->filled('milestone_id')) {
            $query->where('milestone_id', $request->milestone_id);
        }

        if ($request->filled('due_date')) {
            $query->whereDate('due_date', $request->due_date);
        }

        if ($request->filled('from')) {
            $query->whereDate('due_date', '>=', $request->from);
        }

        if ($request->filled('to')) {
            $query->whereDate('due_date', '<=', $request->to);
        }

        $tasks = $query->latest()->get();

        return response()->json($tasks, 200);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), $this->rules());

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors(),
            ], 400);
        }

        $project = Project::where('user_id', auth()->id())->find($request->project_id);

        if (!$project) {
            return response()->json([
                'message' => 'Project Not Found',
            ], 404);
        }

        $relations = $this->validatedRelations($request, $project);
        if (isset($relations['error'])) {
            return response()->json(['message' => $relations['error']], 400);
        }

        $task = Task::create([
            'project_id' => $request->project_id,
            'parent_id' => $relations['parent_id'],
            'epic_id' => $relations['epic_id'],
            'milestone_id' => $relations['milestone_id'],
            'title' => $request->title,
            'issue_type' => $request->issue_type ?? 'task',
            'description' => $request->description,
            'status' => $request->status ?? 'pending',
            'priority' => $request->priority ?? 'medium',
            'story_points' => $request->story_points,
            'due_date' => $request->due_date,
            'user_id' => auth()->id(),
        ]);

        $task->assignIssueKey();

        $this->notifications->notify(auth()->user(), [
            'action' => 'task.created',
            'entity_type' => 'task',
            'entity_id' => $task->id,
            'title' => 'Task created',
            'message' => ucfirst($task->issue_type) . " \"{$task->title}\" was added to {$project->name}.",
            'description' => "Created {$task->issue_type} {$task->title}.",
            'notify' => true,
        ]);

        if ($project->jira_project_key) {
            try {
                $task = $this->jira->pushTask(auth()->user(), $task->load('project'));
            } catch (\App\Exceptions\JiraException) {
                // Local task creation should still succeed if Jira is unavailable.
            }
        }

        return response()->json($task->load(['project', 'epic', 'parent', 'milestone']), 201);
    }

    public function show(string $id)
    {
        $task = Task::with(['project', 'epic', 'parent', 'milestone', 'children', 'comments.user'])
            ->where('user_id', auth()->id())
            ->find($id);

        if (!$task) {
            return response()->json([
                'message' => 'Task not Found',
            ], 404);
        }

        return response()->json($task, 200);
    }

    public function update(Request $request, string $id)
    {
        $task = Task::with('project')->where('user_id', auth()->id())->find($id);

        if (!$task) {
            return response()->json([
                'message' => 'Task not Found',
            ], 404);
        }

        $validator = Validator::make($request->all(), $this->rules(true));

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors(),
            ], 400);
        }

        $project = Project::where('user_id', auth()->id())->find($request->project_id);

        if (!$project) {
            return response()->json([
                'message' => 'Project Not Found',
            ], 404);
        }

        $relations = $this->validatedRelations($request, $project, $task);
        if (isset($relations['error'])) {
            return response()->json(['message' => $relations['error']], 400);
        }

        $previousStatus = $task->status;

        $task->project_id = $request->project_id;
        $task->parent_id = $relations['parent_id'];
        $task->epic_id = $relations['epic_id'];
        $task->milestone_id = $relations['milestone_id'];
        $task->title = $request->title;
        $task->issue_type = $request->issue_type ?? $task->issue_type ?? 'task';
        $task->description = $request->description;
        $task->status = $request->status;
        $task->priority = $request->priority ?? $task->priority;
        $task->story_points = $request->story_points;
        $task->due_date = $request->due_date;
        $task->save();

        if (!$task->issue_key) {
            $task->assignIssueKey();
        }

        $action = $previousStatus !== $task->status ? 'task.status_changed' : 'task.updated';
        $message = $previousStatus !== $task->status
            ? "Task \"{$task->title}\" moved from {$previousStatus} to {$task->status}."
            : "Task \"{$task->title}\" was updated.";

        $this->notifications->notify(auth()->user(), [
            'action' => $action,
            'entity_type' => 'task',
            'entity_id' => $task->id,
            'title' => 'Task updated',
            'message' => $message,
            'description' => $message,
            'notify' => true,
        ]);

        $this->jira->pushIfLinked(auth()->user(), $task->load('project'));

        return response()->json([
            'message' => 'Task Updated',
            'task' => $task->load(['project', 'epic', 'parent', 'milestone']),
        ], 200);
    }

    public function destroy(string $id)
    {
        $task = Task::where('user_id', auth()->id())->find($id);

        if (!$task) {
            return response()->json([
                'message' => 'Task not Found',
            ], 404);
        }

        $taskTitle = $task->title;
        $taskId = $task->id;
        $task->delete();

        $this->notifications->notify(auth()->user(), [
            'action' => 'task.deleted',
            'entity_type' => 'task',
            'entity_id' => $taskId,
            'title' => 'Task deleted',
            'message' => "Task \"{$taskTitle}\" was deleted.",
            'description' => "Deleted task {$taskTitle}.",
            'notify' => true,
        ]);

        return response()->json([
            'message' => 'Task Deleted',
        ], 200);
    }

    private function rules(bool $updating = false): array
    {
        return [
            'project_id' => 'required|exists:projects,id',
            'title' => 'required|string|min:2|max:255',
            'description' => 'nullable|string|max:2000',
            'status' => ($updating ? 'required' : 'nullable') . '|in:pending,in_progress,completed',
            'priority' => 'nullable|in:low,medium,high',
            'due_date' => 'nullable|date',
            'issue_type' => 'nullable|in:epic,story,bug,task,subtask',
            'parent_id' => 'nullable|exists:tasks,id',
            'epic_id' => 'nullable|exists:tasks,id',
            'milestone_id' => 'nullable|exists:milestones,id',
            'story_points' => 'nullable|integer|min:0|max:100',
        ];
    }

    private function validatedRelations(Request $request, Project $project, ?Task $current = null): array
    {
        $issueType = $request->issue_type ?? $current?->issue_type ?? 'task';
        $parentId = $request->parent_id ?: null;
        $epicId = $request->epic_id ?: null;
        $milestoneId = $request->milestone_id ?: null;

        if ($issueType === 'epic') {
            $parentId = null;
            $epicId = null;
        }

        if ($issueType === 'subtask' && !$parentId) {
            return ['error' => 'A subtask needs a parent story, task, or bug.'];
        }

        if ($parentId) {
            $parent = Task::where('user_id', auth()->id())
                ->where('project_id', $project->id)
                ->find($parentId);

            if (!$parent || ($current && $parent->id === $current->id)) {
                return ['error' => 'Parent issue must belong to the same project.'];
            }

            if ($parent->issue_type === 'epic') {
                $epicId = $parent->id;
                $parentId = $issueType === 'subtask' ? $parentId : null;
            }

            if ($issueType === 'subtask' && $parent->issue_type === 'subtask') {
                return ['error' => 'A subtask cannot be nested under another subtask.'];
            }
        }

        if ($epicId) {
            $epic = Task::where('user_id', auth()->id())
                ->where('project_id', $project->id)
                ->where('issue_type', 'epic')
                ->find($epicId);

            if (!$epic || ($current && $epic->id === $current->id)) {
                return ['error' => 'Epic must belong to the same project.'];
            }
        }

        if ($milestoneId) {
            $milestone = Milestone::where('user_id', auth()->id())
                ->where('project_id', $project->id)
                ->find($milestoneId);

            if (!$milestone) {
                return ['error' => 'Milestone must belong to the same project.'];
            }
        }

        return [
            'parent_id' => $parentId,
            'epic_id' => $epicId,
            'milestone_id' => $milestoneId,
        ];
    }
}
