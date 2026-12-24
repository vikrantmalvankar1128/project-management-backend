<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\Questionnaire;

class QuestionnaireAttachService
{
    public function attach(Assessment $assessment, Questionnaire $questionnaire): Assessment
    {
        $questionnaire->load(['questions', 'role']);

        $assessment->questions()->delete();

        foreach ($questionnaire->questions as $question) {
            $assessment->questions()->create([
                'prompt' => $question->prompt,
                'type' => $question->type,
                'options' => $question->options,
                'correct_option' => $question->correct_option,
                'points' => $question->points,
                'sort_order' => $question->sort_order,
            ]);
        }

        $assessment->update([
            'questionnaire_id' => $questionnaire->id,
            'assessment_role_id' => $questionnaire->assessment_role_id ?: $assessment->assessment_role_id,
            'role' => $questionnaire->role?->name ?: $assessment->role,
        ]);

        return $assessment->fresh(['questions', 'roleRecord', 'questionnaire']);
    }
}
