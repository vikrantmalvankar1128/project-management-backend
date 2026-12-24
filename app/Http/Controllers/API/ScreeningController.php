<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentCandidate;
use App\Services\AssessmentScoringService;
use App\Services\EmailNotificationService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ScreeningController extends Controller
{
    public function __construct(
        private AssessmentScoringService $scoring,
        private NotificationService $notifications,
        private EmailNotificationService $emails,
    ) {
    }

    public function show(string $token)
    {
        $candidate = $this->findCandidate($token);
        if (!$candidate) {
            return response()->json(['message' => 'Screening link is invalid.'], 404);
        }

        $assessment = $candidate->assessment;
        if ($assessment->status !== 'published' && $candidate->status !== 'submitted') {
            return response()->json(['message' => 'This screening assessment is not open.'], 403);
        }

        return response()->json($this->payload($candidate));
    }

    public function start(string $token)
    {
        $candidate = $this->findCandidate($token);
        if (!$candidate) {
            return response()->json(['message' => 'Screening link is invalid.'], 404);
        }

        $assessment = $candidate->assessment;
        if ($assessment->status !== 'published') {
            return response()->json(['message' => 'This screening assessment is not open.'], 403);
        }

        if ($candidate->status === 'submitted') {
            return response()->json(['message' => 'This assessment has already been submitted.'], 409);
        }

        if ($candidate->status === 'invited') {
            $candidate->update([
                'status' => 'in_progress',
                'started_at' => now(),
            ]);
        }

        return response()->json($this->payload($candidate->fresh(['assessment.questions'])));
    }

    public function submit(Request $request, string $token)
    {
        $candidate = $this->findCandidate($token);
        if (!$candidate) {
            return response()->json(['message' => 'Screening link is invalid.'], 404);
        }

        $assessment = $candidate->assessment()->with('questions')->first();
        $candidate->setRelation('assessment', $assessment);

        if ($assessment->status !== 'published') {
            return response()->json(['message' => 'This screening assessment is not open.'], 403);
        }

        if ($candidate->status === 'submitted') {
            return response()->json(['message' => 'This assessment has already been submitted.'], 409);
        }

        if ($this->scoring->isExpired($candidate)) {
            return response()->json(['message' => 'The assessment time limit has expired.'], 422);
        }

        $validator = Validator::make($request->all(), [
            'answers' => 'required|array|min:1',
            'answers.*.question_id' => 'required|integer',
            'answers.*.answer' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        $questionIds = $assessment->questions->pluck('id')->all();

        foreach ($request->answers as $item) {
            if (!in_array((int) $item['question_id'], $questionIds, true)) {
                return response()->json(['message' => 'One or more answers do not belong to this assessment.'], 422);
            }

            AssessmentAnswer::updateOrCreate(
                [
                    'assessment_candidate_id' => $candidate->id,
                    'assessment_question_id' => $item['question_id'],
                ],
                [
                    'answer' => $item['answer'] ?? null,
                ]
            );
        }

        if (!$candidate->started_at) {
            $candidate->update([
                'status' => 'in_progress',
                'started_at' => now(),
            ]);
        }

        $scored = $this->scoring->score($candidate->fresh(['assessment.questions', 'answers']));

        $owner = $assessment->user;
        if ($owner) {
            $this->notifications->notify($owner, [
                'action' => 'assessment.submitted',
                'entity_type' => 'assessment_candidate',
                'entity_id' => $scored->id,
                'title' => 'Screening submitted',
                'message' => "{$scored->name} submitted {$assessment->title} with {$scored->percentage}%.",
                'description' => "{$scored->name} submitted {$assessment->title}.",
                'notify' => true,
            ]);
        }

        if ($scored->recommendation === 'not_selected') {
            $this->emails->sendAssessmentNotCleared($scored->load('assessment'));
        }

        return response()->json([
            'message' => 'Assessment submitted successfully',
            'status' => $scored->status,
            'submitted_at' => $scored->submitted_at,
        ]);
    }

    private function findCandidate(string $token): ?AssessmentCandidate
    {
        return AssessmentCandidate::with(['assessment.questions'])
            ->where('invite_token', $token)
            ->first();
    }

    private function payload(AssessmentCandidate $candidate): array
    {
        $assessment = $candidate->assessment;
        $remainingSeconds = null;

        if ($candidate->started_at && $assessment->duration_minutes) {
            $deadline = $candidate->started_at->copy()->addMinutes((int) $assessment->duration_minutes);
            $remainingSeconds = max(0, $deadline->getTimestamp() - now()->getTimestamp());
        }

        return [
            'candidate' => [
                'name' => $candidate->name,
                'email' => $candidate->email,
                'status' => $candidate->status,
                'started_at' => $candidate->started_at,
                'submitted_at' => $candidate->submitted_at,
            ],
            'assessment' => [
                'title' => $assessment->title,
                'role' => $assessment->role,
                'description' => $assessment->description,
                'duration_minutes' => $assessment->duration_minutes,
                'status' => $assessment->status,
                'questions' => $candidate->status === 'submitted'
                    ? []
                    : $assessment->questions->map->toPublicArray()->values(),
            ],
            'remaining_seconds' => $remainingSeconds,
        ];
    }
}
