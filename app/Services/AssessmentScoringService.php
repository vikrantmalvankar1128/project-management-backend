<?php

namespace App\Services;

use App\Models\AssessmentCandidate;
use App\Models\AssessmentQuestion;

class AssessmentScoringService
{
    public function score(AssessmentCandidate $candidate): AssessmentCandidate
    {
        $candidate->load(['assessment.questions', 'answers']);
        $assessment = $candidate->assessment;
        $answers = $candidate->answers->keyBy('assessment_question_id');

        $awarded = 0;
        $max = 0;

        foreach ($assessment->questions as $question) {
            $max += (int) $question->points;
            $answer = $answers->get($question->id);
            $isCorrect = $this->isCorrect($question, $answer?->answer);
            $points = $isCorrect ? (int) $question->points : 0;
            $awarded += $points;

            if ($answer) {
                $answer->update([
                    'is_correct' => $isCorrect,
                    'awarded_points' => $points,
                ]);
            }
        }

        $percentage = $max === 0 ? 0 : round(($awarded / $max) * 100, 2);

        $candidate->update([
            'score' => $awarded,
            'max_score' => $max,
            'percentage' => $percentage,
            'status' => 'submitted',
            'submitted_at' => now(),
            'recommendation' => $percentage >= (int) $assessment->pass_score ? 'technical_round' : 'not_selected',
        ]);

        return $candidate->fresh(['assessment', 'answers.question']);
    }

    public function isCorrect(AssessmentQuestion $question, ?string $answer): bool
    {
        if ($answer === null || trim($answer) === '') {
            return false;
        }

        if ($question->type === 'short_answer') {
            return mb_strtolower(trim($answer)) === mb_strtolower(trim((string) $question->correct_option));
        }

        return strtoupper(trim($answer)) === strtoupper(trim((string) $question->correct_option));
    }

    public function isExpired(AssessmentCandidate $candidate): bool
    {
        $assessment = $candidate->assessment;
        if (!$candidate->started_at || !$assessment?->duration_minutes) {
            return false;
        }

        return now()->greaterThan(
            $candidate->started_at->copy()->addMinutes((int) $assessment->duration_minutes + 2)
        );
    }
}
