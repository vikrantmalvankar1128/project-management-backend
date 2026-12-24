<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;

class DashboardController extends Controller
{
    public function stats()
    {
        $userId = auth()->id();
        $today = now()->toDateString();

        return response()->json([
            'projects_count' => Project::where('user_id', $userId)->count(),
            'tasks_count' => Task::where('user_id', $userId)->count(),
            'pending_tasks' => Task::where('user_id', $userId)->where('status', 'pending')->count(),
            'in_progress_tasks' => Task::where('user_id', $userId)->where('status', 'in_progress')->count(),
            'completed_tasks' => Task::where('user_id', $userId)->where('status', 'completed')->count(),
            'overdue_tasks' => Task::where('user_id', $userId)
                ->where('status', '!=', 'completed')
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<', $today)
                ->count(),
            'active_projects' => Project::where('user_id', $userId)->where('status', 'active')->count(),
            'completed_projects' => Project::where('user_id', $userId)->where('status', 'completed')->count(),
            'tracked_seconds_today' => (int) TimeEntry::where('user_id', $userId)
                ->where('is_running', false)
                ->whereDate('started_at', $today)
                ->sum('duration_seconds'),
            'due_soon_tasks' => Task::where('user_id', $userId)
                ->where('status', '!=', 'completed')
                ->whereNotNull('due_date')
                ->whereDate('due_date', '>=', $today)
                ->whereDate('due_date', '<=', now()->addDay()->toDateString())
                ->count(),
            'epics_count' => Task::where('user_id', $userId)->where('issue_type', 'epic')->count(),
            'stories_count' => Task::where('user_id', $userId)->where('issue_type', 'story')->count(),
            'bugs_count' => Task::where('user_id', $userId)->where('issue_type', 'bug')->count(),
            'milestones_count' => Milestone::where('user_id', $userId)->count(),
        ]);
    }
}
