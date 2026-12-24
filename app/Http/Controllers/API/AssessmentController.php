<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\AssessmentRole;
use App\Models\Questionnaire;
use App\Services\NotificationService;
use App\Services\QuestionnaireAttachService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AssessmentController extends Controller
{
    public function __construct(
        private NotificationService $notifications,
        private QuestionnaireAttachService $questionnaires,
    ) {
    }

    public function index(Request $request)
    {
        $query = Assessment::with(['roleRecord', 'questionnaire'])
            ->withCount(['questions', 'candidates'])
            ->where('user_id', auth()->id());

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($builder) use ($search) {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('role', 'like', "%{$search}%");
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
            'role' => 'nullable|string|min:2|max:255|required_without:assessment_role_id',
            'assessment_role_id' => 'nullable|integer|required_without:role',
            'questionnaire_id' => 'nullable|integer',
            'description' => 'nullable|string|max:2000',
            'duration_minutes' => 'nullable|integer|min:5|max:180',
            'pass_score' => 'nullable|integer|min:1|max:100',
            'status' => 'nullable|in:draft,published,closed',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        $role = $this->resolveRole($request);
        if (!$role) {
            return response()->json(['message' => 'Select a role or enter a role name.'], 400);
        }

        $assessment = Assessment::create([
            'user_id' => auth()->id(),
            'assessment_role_id' => $role->id,
            'title' => $request->title,
            'role' => $role->name,
            'description' => $request->description,
            'duration_minutes' => $request->duration_minutes ?? 30,
            'pass_score' => $request->pass_score ?? 70,
            'status' => 'draft',
        ]);

        if ($request->filled('questionnaire_id')) {
            $questionnaire = $this->ownedQuestionnaire($request->questionnaire_id);
            if (!$questionnaire) {
                $assessment->delete();
                return response()->json(['message' => 'Selected questionnaire was not found.'], 422);
            }
            $this->questionnaires->attach($assessment, $questionnaire);
            $assessment = $assessment->fresh();
        }

        if ($request->status === 'published') {
            if ($assessment->questions()->count() === 0) {
                return response()->json(['message' => 'Add questions or attach a questionnaire before publishing.'], 422);
            }
            $assessment->update(['status' => 'published']);
        }

        $this->notifications->notify(auth()->user(), [
            'action' => 'assessment.created',
            'entity_type' => 'assessment',
            'entity_id' => $assessment->id,
            'title' => 'Assessment created',
            'message' => "Screening module \"{$assessment->title}\" was created.",
            'description' => "Created assessment {$assessment->title}.",
            'notify' => true,
        ]);

        return response()->json(
            $assessment->fresh()->load(['roleRecord', 'questionnaire'])->loadCount(['questions', 'candidates']),
            201
        );
    }

    public function show(Assessment $assessment)
    {
        if (!$assessment->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $assessment->load([
            'roleRecord',
            'questionnaire',
            'questions',
            'candidates' => fn ($query) => $query->latest(),
        ]);

        return response()->json($assessment);
    }

    public function update(Request $request, Assessment $assessment)
    {
        if (!$assessment->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'title' => 'sometimes|required|string|min:2|max:255',
            'role' => 'nullable|string|min:2|max:255',
            'assessment_role_id' => 'nullable|integer',
            'questionnaire_id' => 'nullable|integer',
            'description' => 'nullable|string|max:2000',
            'duration_minutes' => 'nullable|integer|min:5|max:180',
            'pass_score' => 'nullable|integer|min:1|max:100',
            'status' => 'nullable|in:draft,published,closed',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        if ($request->filled('assessment_role_id') || $request->filled('role')) {
            $role = $this->resolveRole($request);
            if (!$role) {
                return response()->json(['message' => 'Selected role was not found.'], 422);
            }
            $assessment->assessment_role_id = $role->id;
            $assessment->role = $role->name;
        }

        $assessment->fill($request->only([
            'title',
            'description',
            'duration_minutes',
            'pass_score',
        ]));
        $assessment->save();

        if ($request->filled('questionnaire_id') && (int) $request->questionnaire_id !== (int) $assessment->questionnaire_id) {
            if ($assessment->candidates()->where('status', 'submitted')->exists()) {
                return response()->json([
                    'message' => 'This assessment already has submitted results, so its questionnaire cannot be replaced.',
                ], 422);
            }

            $questionnaire = $this->ownedQuestionnaire($request->questionnaire_id);
            if (!$questionnaire) {
                return response()->json(['message' => 'Selected questionnaire was not found.'], 422);
            }

            $this->questionnaires->attach($assessment, $questionnaire);
            $assessment = $assessment->fresh();
        }

        if ($request->status === 'published' && $assessment->questions()->count() === 0) {
            return response()->json(['message' => 'Add at least one question before publishing.'], 422);
        }

        if ($request->filled('status')) {
            $assessment->update(['status' => $request->status]);
        }

        return response()->json(
            $assessment->fresh()->load(['roleRecord', 'questionnaire'])->loadCount(['questions', 'candidates'])
        );
    }

    public function destroy(Assessment $assessment)
    {
        if (!$assessment->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $assessment->delete();

        return response()->json(['message' => 'Assessment deleted successfully']);
    }

    private function resolveRole(Request $request): ?AssessmentRole
    {
        if ($request->filled('assessment_role_id')) {
            return AssessmentRole::where('id', $request->assessment_role_id)
                ->where('user_id', auth()->id())
                ->first();
        }

        if ($request->filled('role')) {
            return AssessmentRole::firstOrCreate(
                [
                    'user_id' => auth()->id(),
                    'name' => $request->role,
                ],
                [
                    'department' => 'Engineering',
                    'status' => 'active',
                ]
            );
        }

        return null;
    }

    private function ownedQuestionnaire($questionnaireId): ?Questionnaire
    {
        return Questionnaire::with(['questions', 'role'])
            ->where('id', $questionnaireId)
            ->where('user_id', auth()->id())
            ->first();
    }
}
