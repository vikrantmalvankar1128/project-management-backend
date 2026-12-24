<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuestionnaireQuestion extends Model
{
    protected $fillable = [
        'questionnaire_id',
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

    public function questionnaire()
    {
        return $this->belongsTo(Questionnaire::class);
    }
}
