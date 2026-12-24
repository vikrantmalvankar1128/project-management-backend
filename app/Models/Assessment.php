<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Assessment extends Model
{
    protected $fillable = [
        'user_id',
        'assessment_role_id',
        'questionnaire_id',
        'title',
        'role',
        'description',
        'duration_minutes',
        'pass_score',
        'status',
        'public_token',
    ];

    protected static function booted(): void
    {
        static::creating(function (Assessment $assessment) {
            if (empty($assessment->public_token)) {
                $assessment->public_token = Str::random(40);
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function roleRecord()
    {
        return $this->belongsTo(AssessmentRole::class, 'assessment_role_id');
    }

    public function questionnaire()
    {
        return $this->belongsTo(Questionnaire::class);
    }

    public function questions()
    {
        return $this->hasMany(AssessmentQuestion::class)->orderBy('sort_order')->orderBy('id');
    }

    public function candidates()
    {
        return $this->hasMany(AssessmentCandidate::class);
    }

    public function isOwnedBy(?int $userId): bool
    {
        return $userId !== null && (int) $this->user_id === (int) $userId;
    }
}
