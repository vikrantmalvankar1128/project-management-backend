<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Questionnaire extends Model
{
    protected $fillable = [
        'user_id',
        'assessment_role_id',
        'title',
        'description',
        'status',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function role()
    {
        return $this->belongsTo(AssessmentRole::class, 'assessment_role_id');
    }

    public function questions()
    {
        return $this->hasMany(QuestionnaireQuestion::class)->orderBy('sort_order')->orderBy('id');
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
