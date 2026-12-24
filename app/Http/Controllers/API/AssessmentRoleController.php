<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\AssessmentRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AssessmentRoleController extends Controller
{
    public function index(Request $request)
    {
        $query = AssessmentRole::withCount(['questionnaires', 'assessments'])
            ->where('user_id', auth()->id());

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return response()->json($query->orderBy('name')->get());
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'string',
                'min:2',
                'max:255',
                Rule::unique('assessment_roles', 'name')->where(fn ($query) => $query->where('user_id', auth()->id())),
            ],
            'department' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
            'status' => 'nullable|in:active,inactive',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        $role = AssessmentRole::create([
            'user_id' => auth()->id(),
            'name' => $request->name,
            'department' => $request->department,
            'description' => $request->description,
            'status' => $request->status ?? 'active',
        ]);

        return response()->json($role->loadCount(['questionnaires', 'assessments']), 201);
    }

    public function show(AssessmentRole $assessmentRole)
    {
        if (!$assessmentRole->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json($assessmentRole->load(['questionnaires', 'assessments'])->loadCount(['questionnaires', 'assessments']));
    }

    public function update(Request $request, AssessmentRole $assessmentRole)
    {
        if (!$assessmentRole->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => [
                'sometimes',
                'required',
                'string',
                'min:2',
                'max:255',
                Rule::unique('assessment_roles', 'name')
                    ->where(fn ($query) => $query->where('user_id', auth()->id()))
                    ->ignore($assessmentRole->id),
            ],
            'department' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
            'status' => 'nullable|in:active,inactive',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        $assessmentRole->update($request->only(['name', 'department', 'description', 'status']));

        if ($request->filled('name')) {
            $assessmentRole->assessments()->update(['role' => $assessmentRole->name]);
        }

        return response()->json($assessmentRole->fresh()->loadCount(['questionnaires', 'assessments']));
    }

    public function destroy(AssessmentRole $assessmentRole)
    {
        if (!$assessmentRole->isOwnedBy(auth()->id())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($assessmentRole->assessments()->exists() || $assessmentRole->questionnaires()->exists()) {
            return response()->json(['message' => 'Remove or reassign questionnaires and assessments before deleting this role.'], 422);
        }

        $assessmentRole->delete();

        return response()->json(['message' => 'Role deleted successfully']);
    }
}
