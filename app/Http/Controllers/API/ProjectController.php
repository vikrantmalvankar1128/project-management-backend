<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ProjectController extends Controller
{
    public function __construct(private NotificationService $notifications)
    {
    }

    public function index(Request $request)
    {
        $query = Project::withCount('tasks')
            ->where('user_id', auth()->id());

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }

        $projects = $query->latest()->get();

        return response()->json($projects, 200);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|min:2|max:255',
            'project_key' => 'nullable|string|min:2|max:10|regex:/^[A-Za-z][A-Za-z0-9]+$/',
            'description' => 'required|string|min:5|max:2000',
            'due_date' => 'required|date',
            'status' => 'nullable|in:planning,active,on_hold,completed',
            'priority' => 'nullable|in:low,medium,high',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors(),
            ], 400);
        }

        $project = Project::create([
            'name' => $request->name,
            'project_key' => Project::makeKey($request->name, auth()->id(), $request->project_key),
            'description' => $request->description,
            'due_date' => $request->due_date,
            'status' => $request->status ?? 'active',
            'priority' => $request->priority ?? 'medium',
            'user_id' => auth()->id(),
        ]);

        $this->notifications->notify(auth()->user(), [
            'action' => 'project.created',
            'entity_type' => 'project',
            'entity_id' => $project->id,
            'title' => 'Project created',
            'message' => "Project \"{$project->name}\" was created.",
            'description' => "Created project {$project->name}.",
            'notify' => true,
        ]);

        return response()->json($project, 201);
    }

    public function show(string $id)
    {
        $project = Project::with(['tasks.comments.user', 'tasks.epic', 'tasks.parent', 'tasks.milestone', 'milestones'])
            ->where('user_id', auth()->id())
            ->find($id);

        if (!$project) {
            return response()->json([
                'message' => 'Project Not Found',
            ], 404);
        }

        return response()->json($project, 200);
    }

    public function update(Request $request, string $id)
    {
        $project = Project::where('user_id', auth()->id())->find($id);

        if (!$project) {
            return response()->json([
                'message' => 'Project Not Found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|min:2|max:255',
            'project_key' => 'nullable|string|min:2|max:10|regex:/^[A-Za-z][A-Za-z0-9]+$/',
            'description' => 'required|string|min:5|max:2000',
            'due_date' => 'required|date',
            'status' => 'nullable|in:planning,active,on_hold,completed',
            'priority' => 'nullable|in:low,medium,high',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors(),
            ], 400);
        }

        $project->name = $request->name;
        if ($request->filled('project_key')) {
            $project->project_key = strtoupper($request->project_key);
        }
        $project->description = $request->description;
        $project->due_date = $request->due_date;
        $project->status = $request->status ?? $project->status;
        $project->priority = $request->priority ?? $project->priority;
        $project->save();

        $this->notifications->notify(auth()->user(), [
            'action' => 'project.updated',
            'entity_type' => 'project',
            'entity_id' => $project->id,
            'title' => 'Project updated',
            'message' => "Project \"{$project->name}\" was updated.",
            'description' => "Updated project {$project->name}.",
            'notify' => true,
        ]);

        return response()->json($project, 200);
    }

    public function destroy(string $id)
    {
        $project = Project::where('user_id', auth()->id())->find($id);

        if (!$project) {
            return response()->json([
                'message' => 'Project Not Found',
            ], 404);
        }

        $projectName = $project->name;
        $projectId = $project->id;
        $project->delete();

        $this->notifications->notify(auth()->user(), [
            'action' => 'project.deleted',
            'entity_type' => 'project',
            'entity_id' => $projectId,
            'title' => 'Project deleted',
            'message' => "Project \"{$projectName}\" was deleted.",
            'description' => "Deleted project {$projectName}.",
            'notify' => true,
        ]);

        return response()->json([
            'message' => 'Project Deleted Successfully',
        ], 200);
    }
}
