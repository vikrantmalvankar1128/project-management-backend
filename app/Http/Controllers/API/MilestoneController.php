<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Milestone;
use App\Models\Project;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class MilestoneController extends Controller
{
    public function __construct(private NotificationService $notifications)
    {
    }

    public function index(string $projectId)
    {
        $project = Project::where('user_id', auth()->id())->find($projectId);

        if (!$project) {
            return response()->json(['message' => 'Project Not Found'], 404);
        }

        return response()->json(
            $project->milestones()->withCount('tasks')->latest()->get()
        );
    }

    public function store(Request $request, string $projectId)
    {
        $project = Project::where('user_id', auth()->id())->find($projectId);

        if (!$project) {
            return response()->json(['message' => 'Project Not Found'], 404);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|min:2|max:255',
            'description' => 'nullable|string|max:2000',
            'start_date' => 'nullable|date',
            'due_date' => 'nullable|date',
            'status' => 'nullable|in:unreleased,released,archived',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        $milestone = Milestone::create([
            'project_id' => $project->id,
            'user_id' => auth()->id(),
            'name' => $request->name,
            'description' => $request->description,
            'start_date' => $request->start_date,
            'due_date' => $request->due_date,
            'status' => $request->status ?? 'unreleased',
        ]);

        $this->notifications->notify(auth()->user(), [
            'action' => 'milestone.created',
            'entity_type' => 'milestone',
            'entity_id' => $milestone->id,
            'title' => 'Milestone created',
            'message' => "Milestone \"{$milestone->name}\" was added to {$project->name}.",
            'description' => "Created milestone {$milestone->name}.",
            'notify' => true,
        ]);

        return response()->json($milestone, 201);
    }

    public function update(Request $request, string $id)
    {
        $milestone = Milestone::where('user_id', auth()->id())->find($id);

        if (!$milestone) {
            return response()->json(['message' => 'Milestone not Found'], 404);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|min:2|max:255',
            'description' => 'nullable|string|max:2000',
            'start_date' => 'nullable|date',
            'due_date' => 'nullable|date',
            'status' => 'nullable|in:unreleased,released,archived',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()], 400);
        }

        $milestone->fill([
            'name' => $request->name,
            'description' => $request->description,
            'start_date' => $request->start_date,
            'due_date' => $request->due_date,
            'status' => $request->status ?? $milestone->status,
        ])->save();

        return response()->json($milestone, 200);
    }

    public function destroy(string $id)
    {
        $milestone = Milestone::where('user_id', auth()->id())->find($id);

        if (!$milestone) {
            return response()->json(['message' => 'Milestone not Found'], 404);
        }

        $milestone->delete();

        return response()->json(['message' => 'Milestone Deleted'], 200);
    }
}
