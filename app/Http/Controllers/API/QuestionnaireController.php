<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\AssessmentRole;
use App\Models\Questionnaire;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class QuestionnaireController extends Controller
{
    public function index(Request $request)
    {
        $query = Questionnaire::with('role')
            ->withCount(['questions', 'assessments'])
            ->where('user_id', auth()->id());

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($builder) use ($search) {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('assessment_role_id')) {
            $query->where('assessment_role_id', $request->assessment_role_id);
        }

        return response()->json($query->latest()->get());
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|min:2|max:255',
            'description' => 'nullable|string|max:2000',
            'assessment_role_id' => 'nullable|integer',
            'status' => 'nullable|in:draft,active,archived',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        $roleId = $this->ownedRoleId($request->assessment_role_id);
        if ($request->filled('assessment_role_id') && !$roleId) {
            return response()->json(['message' => 'Selected role was not found.'], 422);
        }

        $questionnaire = Questionnaire::create([
            'user_id' => auth()->id(),
            'assessment_role_id' => $roleId,
            'title' => $request->title,
            'description' => $request->description,
            'status' => $request->status ?? 'draft',
        ]);

        return response()->json($questionnaire->load('role')->loadCount(['questions', 'assessments']), 201);
    }

    public function show(Questionnaire $questionnaire)
    {
        if (!$questionnaire->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json($questionnaire->load(['role', 'questions'])->loadCount(['questions', 'assessments']));
    }

    public function update(Request $request, Questionnaire $questionnaire)
    {
        if (!$questionnaire->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'title' => 'sometimes|required|string|min:2|max:255',
            'description' => 'nullable|string|max:2000',
            'assessment_role_id' => 'nullable|integer',
            'status' => 'nullable|in:draft,active,archived',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        if ($request->status === 'active' && $questionnaire->questions()->count() === 0) {
            return response()->json(['message' => 'Add at least one question before activating this questionnaire.'], 422);
        }

        $payload = $request->only(['title', 'description', 'status']);

        if ($request->exists('assessment_role_id')) {
            $roleId = $this->ownedRoleId($request->assessment_role_id);
            if ($request->filled('assessment_role_id') && !$roleId) {
                return response()->json(['message' => 'Selected role was not found.'], 422);
            }
            $payload['assessment_role_id'] = $roleId;
        }

        $questionnaire->update($payload);

        return response()->json($questionnaire->fresh()->load('role')->loadCount(['questions', 'assessments']));
    }

    public function destroy(Questionnaire $questionnaire)
    {
        if (!$questionnaire->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($questionnaire->assessments()->exists()) {
            return response()->json(['message' => 'This questionnaire is attached to an assessment and cannot be deleted.'], 422);
        }

        $questionnaire->delete();

        return response()->json(['message' => 'Questionnaire deleted successfully']);
    }

    private function ownedRoleId($roleId): ?int
    {
        if (!$roleId) {
            return null;
        }

        $role = AssessmentRole::where('id', $roleId)->where('user_id', auth()->id())->first();

        return $role?->id;
    }
}
