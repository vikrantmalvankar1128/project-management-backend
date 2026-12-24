<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Project extends Model
{
    protected $fillable = [
        'name',
        'project_key',
        'description',
        'due_date',
        'status',
        'priority',
        'user_id',
        'jira_project_id',
        'jira_project_key',
    ];

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }

    public function milestones()
    {
        return $this->hasMany(Milestone::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function timeEntries()
    {
        return $this->hasManyThrough(TimeEntry::class, Task::class);
    }

    public static function makeKey(string $name, ?int $userId = null, ?string $preferred = null): string
    {
        $source = $preferred ?: $name;
        $letters = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $source) ?: 'PRJ');
        $base = substr($letters, 0, 10) ?: 'PRJ';
        $key = $base;
        $suffix = 1;

        while (static::query()
            ->when($userId, fn ($query) => $query->where('user_id', $userId))
            ->where('project_key', $key)
            ->exists()) {
            $key = substr($base, 0, 8) . $suffix;
            $suffix++;
        }

        return $key;
    }
}
