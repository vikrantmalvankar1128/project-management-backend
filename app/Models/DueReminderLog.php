<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DueReminderLog extends Model
{
    protected $fillable = [
        'task_id',
        'user_id',
        'reminder_type',
        'reminded_on',
    ];

    protected function casts(): array
    {
        return [
            'reminded_on' => 'date',
        ];
    }
}
