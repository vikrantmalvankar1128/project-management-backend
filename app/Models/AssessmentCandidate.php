<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AssessmentCandidate extends Model
{
    protected $fillable = [
        'assessment_id',
        'name',
        'email',
        'phone',
        'invite_token',
        'status',
        'score',
        'max_score',
        'percentage',
        'recommendation',
        'recruiter_notes',
        'started_at',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'max_score' => 'integer',
            'percentage' => 'float',
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AssessmentCandidate $candidate) {
            if (empty($candidate->invite_token)) {
                $candidate->invite_token = Str::random(40);
            }
        });
    }

    public function assessment()
    {
        return $this->belongsTo(Assessment::class);
    }

    public function answers()
    {
        return $this->hasMany(AssessmentAnswer::class);
    }
}
