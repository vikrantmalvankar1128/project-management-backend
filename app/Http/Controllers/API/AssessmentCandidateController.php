<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\AssessmentCandidate;
use App\Services\EmailNotificationService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AssessmentCandidateController extends Controller
{
    public function __construct(
        private NotificationService $notifications,
        private EmailNotificationService $emails,
    ) {
    }

    public function store(Request $request, Assessment $assessment)
    {
        if (!$assessment->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|min:2|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:30|regex:/^[+0-9()\\-\\s]{7,30}$/',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        if ($assessment->candidates()->where('email', $request->email)->exists()) {
            return response()->json(['message' => 'This candidate is already invited to the assessment.'], 422);
        }

        $candidate = $assessment->candidates()->create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'status' => 'invited',
            'recommendation' => 'pending',
        ]);

        $this->notifications->notify(auth()->user(), [
            'action' => 'assessment.candidate_invited',
            'entity_type' => 'assessment_candidate',
            'entity_id' => $candidate->id,
            'title' => 'Candidate invited',
            'message' => "{$candidate->name} was invited to {$assessment->title}.",
            'description' => "Invited {$candidate->name} to {$assessment->title}.",
            'notify' => true,
        ]);

        $this->emails->sendAssessmentInvite($candidate->load('assessment'));

        return response()->json($candidate, 201);
    }

    public function show(AssessmentCandidate $candidate)
    {
        $assessment = $candidate->assessment;
        if (!$assessment?->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $candidate->load(['assessment.questions', 'answers.question']);

        return response()->json($candidate);
    }

    public function update(Request $request, AssessmentCandidate $candidate)
    {
        $assessment = $candidate->assessment;
        if (!$assessment?->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|email|max:255',
            'phone' => 'nullable|string|max:30',
            'recruiter_notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        $candidate->update($request->only(['name', 'email', 'phone', 'recruiter_notes']));

        return response()->json($candidate->fresh());
    }

    public function destroy(AssessmentCandidate $candidate)
    {
        $assessment = $candidate->assessment;
        if (!$assessment?->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $candidate->delete();

        return response()->json(['message' => 'Candidate removed successfully']);
    }

    public function decision(Request $request, AssessmentCandidate $candidate)
    {
        $assessment = $candidate->assessment;
        if (!$assessment?->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'recommendation' => 'required|in:technical_round,not_selected,pending',
            'recruiter_notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        if ($candidate->status !== 'submitted' && $request->recommendation !== 'pending') {
            return response()->json(['message' => 'Wait until the candidate submits the assessment.'], 422);
        }

        $previousRecommendation = $candidate->recommendation;

        $candidate->update([
            'recommendation' => $request->recommendation,
            'recruiter_notes' => $request->input('recruiter_notes', $candidate->recruiter_notes),
        ]);

        if ($request->recommendation === 'not_selected' && $previousRecommendation !== 'not_selected') {
            $this->emails->sendAssessmentNotCleared($candidate->fresh(['assessment']));
        }

        $label = $request->recommendation === 'technical_round'
            ? 'moved to the technical round'
            : ($request->recommendation === 'not_selected' ? 'not selected' : 'set back to pending');

        $this->notifications->notify(auth()->user(), [
            'action' => 'assessment.decision',
            'entity_type' => 'assessment_candidate',
            'entity_id' => $candidate->id,
            'title' => 'Screening decision updated',
            'message' => "{$candidate->name} was {$label}.",
            'description' => "Updated screening decision for {$candidate->name}.",
            'notify' => true,
        ]);

        return response()->json($candidate->fresh());
    }
}
