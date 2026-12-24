<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssessmentQuestion extends Model
{
    protected $fillable = [
        'assessment_id',
        'prompt',
        'type',
        'options',
        'correct_option',
        'points',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'points' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function assessment()
    {
        return $this->belongsTo(Assessment::class);
    }

    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'prompt' => $this->prompt,
            'type' => $this->type,
            'options' => $this->options,
            'points' => $this->points,
            'sort_order' => $this->sort_order,
        ];
    }
}
