<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TrackerController extends Controller
{
    public function __construct(private NotificationService $notifications)
    {
    }

    public function index(Request $request)
    {
        $userId = auth()->id();

        $entries = TimeEntry::with(['task.project'])
            ->where('user_id', $userId)
            ->latest('started_at')
            ->limit(100)
            ->get();

        $running = TimeEntry::with(['task.project'])
            ->where('user_id', $userId)
            ->where('is_running', true)
            ->first();

        return response()->json([
            'running' => $running,
            'entries' => $entries,
            'summary' => $this->summaryPayload($userId),
        ]);
    }

    public function summary()
    {
        return response()->json($this->summaryPayload(auth()->id()));
    }

    public function start(string $taskId)
    {
        $task = Task::with('project')->where('user_id', auth()->id())->find($taskId);

        if (!$task) {
            return response()->json(['message' => 'Task not Found'], 404);
        }

        $this->stopRunningTimer(auth()->id());

        $entry = TimeEntry::create([
            'task_id' => $task->id,
            'user_id' => auth()->id(),
            'started_at' => now(),
            'duration_seconds' => 0,
            'is_running' => true,
            'note' => 'Timer started',
        ]);

        if ($task->status === 'pending') {
            $task->status = 'in_progress';
            $task->save();
        }

        $this->notifications->notify(auth()->user(), [
            'action' => 'tracker.started',
            'entity_type' => 'task',
            'entity_id' => $task->id,
            'title' => 'Timer started',
            'message' => "Time tracking started for \"{$task->title}\".",
            'description' => "Started timer for {$task->title}.",
            'notify' => true,
        ]);

        return response()->json($entry->load(['task.project']), 201);
    }

    public function stop(string $taskId)
    {
        $task = Task::where('user_id', auth()->id())->find($taskId);

        if (!$task) {
            return response()->json(['message' => 'Task not Found'], 404);
        }

        $entry = TimeEntry::where('user_id', auth()->id())
            ->where('task_id', $task->id)
            ->where('is_running', true)
            ->first();

        if (!$entry) {
            return response()->json(['message' => 'No running timer for this task'], 400);
        }

        $entry = $this->finalizeEntry($entry);

        $this->notifications->notify(auth()->user(), [
            'action' => 'tracker.stopped',
            'entity_type' => 'task',
            'entity_id' => $task->id,
            'title' => 'Timer stopped',
            'message' => "Logged {$this->formatDuration($entry->duration_seconds)} on \"{$task->title}\".",
            'description' => "Stopped timer for {$task->title}.",
            'notify' => true,
        ]);

        return response()->json($entry->load(['task.project']), 200);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'task_id' => 'required|exists:tasks,id',
            'duration_minutes' => 'required|integer|min:1|max:1440',
            'note' => 'nullable|string|max:255',
            'started_at' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        $task = Task::where('user_id', auth()->id())->find($request->task_id);

        if (!$task) {
            return response()->json(['message' => 'Task not Found'], 404);
        }

        $startedAt = $request->started_at ? now()->parse($request->started_at) : now()->subMinutes($request->duration_minutes);
        $durationSeconds = $request->duration_minutes * 60;

        $entry = TimeEntry::create([
            'task_id' => $task->id,
            'user_id' => auth()->id(),
            'started_at' => $startedAt,
            'ended_at' => $startedAt->copy()->addSeconds($durationSeconds),
            'duration_seconds' => $durationSeconds,
            'note' => $request->note ?: 'Manual time entry',
            'is_running' => false,
        ]);

        $this->notifications->notify(auth()->user(), [
            'action' => 'tracker.logged',
            'entity_type' => 'task',
            'entity_id' => $task->id,
            'title' => 'Time logged',
            'message' => "Manually logged {$request->duration_minutes} minutes on \"{$task->title}\".",
            'description' => "Logged time on {$task->title}.",
            'notify' => true,
        ]);

        return response()->json($entry->load(['task.project']), 201);
    }

    public function destroy(string $id)
    {
        $entry = TimeEntry::where('user_id', auth()->id())->find($id);

        if (!$entry) {
            return response()->json(['message' => 'Time entry not found'], 404);
        }

        $entry->delete();

        return response()->json(['message' => 'Time entry deleted'], 200);
    }

    public function projectProgress(string $id)
    {
        $project = Project::with('tasks')->where('user_id', auth()->id())->find($id);

        if (!$project) {
            return response()->json(['message' => 'Project Not Found'], 404);
        }

        $totalTasks = $project->tasks->count();
        $completedTasks = $project->tasks->where('status', 'completed')->count();
        $trackedSeconds = TimeEntry::where('user_id', auth()->id())
            ->whereIn('task_id', $project->tasks->pluck('id'))
            ->where('is_running', false)
            ->sum('duration_seconds');

        return response()->json([
            'project_id' => $project->id,
            'total_tasks' => $totalTasks,
            'completed_tasks' => $completedTasks,
            'progress_percent' => $totalTasks === 0 ? 0 : (int) round(($completedTasks / $totalTasks) * 100),
            'tracked_seconds' => (int) $trackedSeconds,
            'tracked_hours' => round($trackedSeconds / 3600, 2),
        ]);
    }

    private function summaryPayload(int $userId): array
    {
        $todaySeconds = TimeEntry::where('user_id', $userId)
            ->where('is_running', false)
            ->whereDate('started_at', now()->toDateString())
            ->sum('duration_seconds');

        $weekSeconds = TimeEntry::where('user_id', $userId)
            ->where('is_running', false)
            ->where('started_at', '>=', now()->startOfWeek())
            ->sum('duration_seconds');

        $totalSeconds = TimeEntry::where('user_id', $userId)
            ->where('is_running', false)
            ->sum('duration_seconds');

        return [
            'today_seconds' => (int) $todaySeconds,
            'week_seconds' => (int) $weekSeconds,
            'total_seconds' => (int) $totalSeconds,
            'today_hours' => round($todaySeconds / 3600, 2),
            'week_hours' => round($weekSeconds / 3600, 2),
            'total_hours' => round($totalSeconds / 3600, 2),
        ];
    }

    private function stopRunningTimer(int $userId): void
    {
        $running = TimeEntry::where('user_id', $userId)->where('is_running', true)->get();

        foreach ($running as $entry) {
            $this->finalizeEntry($entry);
        }
    }

    private function finalizeEntry(TimeEntry $entry): TimeEntry
    {
        $endedAt = now();
        $entry->ended_at = $endedAt;
        $entry->duration_seconds = max(1, (int) $entry->started_at->diffInSeconds($endedAt));
        $entry->is_running = false;
        $entry->note = $entry->note === 'Timer started' ? 'Timer stopped' : $entry->note;
        $entry->save();

        return $entry;
    }

    private function formatDuration(int $seconds): string
    {
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $remaining = $seconds % 60;

        if ($hours > 0) {
            return "{$hours}h {$minutes}m";
        }

        if ($minutes > 0) {
            return "{$minutes}m {$remaining}s";
        }

        return "{$remaining}s";
    }
}
