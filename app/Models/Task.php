<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    public const ISSUE_TYPES = ['epic', 'story', 'bug', 'task', 'subtask'];

    protected $fillable = [
        'project_id',
        'parent_id',
        'epic_id',
        'milestone_id',
        'title',
        'issue_type',
        'issue_key',
        'description',
        'status',
        'priority',
        'story_points',
        'due_date',
        'user_id',
        'jira_issue_id',
        'jira_issue_key',
        'jira_issue_type',
        'jira_synced_at',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function parent()
    {
        return $this->belongsTo(Task::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Task::class, 'parent_id');
    }

    public function epic()
    {
        return $this->belongsTo(Task::class, 'epic_id');
    }

    public function epicIssues()
    {
        return $this->hasMany(Task::class, 'epic_id');
    }

    public function milestone()
    {
        return $this->belongsTo(Milestone::class);
    }

    public function comments()
    {
        return $this->hasMany(TaskComment::class);
    }

    public function timeEntries()
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function assignIssueKey(): void
    {
        $project = $this->project ?: Project::find($this->project_id);
        $prefix = $project?->project_key ?: $project?->jira_project_key ?: 'TASK';
        $this->issue_key = $this->jira_issue_key ?: ($prefix . '-' . $this->id);
        $this->save();
    }
}
