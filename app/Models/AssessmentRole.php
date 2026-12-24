<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssessmentRole extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'department',
        'description',
        'status',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function questionnaires()
    {
        return $this->hasMany(Questionnaire::class);
    }

    public function assessments()
    {
        return $this->hasMany(Assessment::class);
    }

    public function isOwnedBy(?int $userId): bool
    {
        return $userId !== null && (int) $this->user_id === (int) $userId;
    }
}
