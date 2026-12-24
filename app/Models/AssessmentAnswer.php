<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssessmentAnswer extends Model
{
    protected $fillable = [
        'assessment_candidate_id',
        'assessment_question_id',
        'answer',
        'is_correct',
        'awarded_points',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
            'awarded_points' => 'integer',
        ];
    }

    public function candidate()
    {
        return $this->belongsTo(AssessmentCandidate::class, 'assessment_candidate_id');
    }

    public function question()
    {
        return $this->belongsTo(AssessmentQuestion::class, 'assessment_question_id');
    }
}
