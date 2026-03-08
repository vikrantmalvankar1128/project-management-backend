<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TaskController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
        $tasks = Task::with('project')->where('user_id', auth()->id())->get();
        return response()->json($tasks, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
        $validator = Validator::make($request->all(),[
            'project_id' => 'required|exists:projects,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'due_date' => 'nullable|date'
        ]);

        
        if($validator->fails()){
           return response()->json([
                'message'=> $validator->errors()
           ], 400); 
        }

        $data['project_id'] = $request->project_id;
        $data['title'] = $request->title;
        $data['description'] = $request->description;
        $data['due_date'] = $request->due_date;
        $data['user_id'] = auth()->id();//assign logged in user ID

        $task = Task::create($data);

        return response()->json($task, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
        $task = Task::with('project')->find($id);

        if(!$task){
            return response()->json([
                'message' => 'Task not Found'
            ],404);
        }

        return response()->json($task, 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
        $task = Task::with('project')->find($id);

        if(!$task){
            return response()->json([
                'message' => 'Task not Found'
            ],404);
        }

        $validator = Validator::make($request->all(),[
            'project_id' => 'required|exists:projects,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'in:pending,in_progress,completed',
            'due_date' => 'nullable|date'
        ]);

        
        if($validator->fails()){
           return response()->json([
                'message'=> $validator->errors()
           ], 400); 
        }

        $task->project_id = $request->project_id;
        $task->title = $request->title;
        $task->description = $request->description;
        $task->status = $request->status;
        $task->due_date = $request->due_date;
        $task->user_id = auth()->id();
        $task->save();

        return response()->json([
            'message'=>'Task Updated', 
            $task
        ], 201);


    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
        $task = Task::with('project')->find($id);

        if(!$task){
            return response()->json([
                'message' => 'Task not Found'
            ],404);
        }

        $task->delete();

        return response()->json([
            'message' => 'Task Deleted'
        ],200);

    }
}
