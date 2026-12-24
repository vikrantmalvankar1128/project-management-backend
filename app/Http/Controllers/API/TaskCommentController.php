<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TaskComment;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TaskCommentController extends Controller
{
    public function __construct(private NotificationService $notifications)
    {
    }

    public function index(string $taskId)
    {
        $task = Task::where('user_id', auth()->id())->find($taskId);

        if (!$task) {
            return response()->json([
                'message' => 'Task not Found',
            ], 404);
        }

        $comments = $task->comments()->with('user:id,name,email')->latest()->get();

        return response()->json($comments, 200);
    }

    public function store(Request $request, string $taskId)
    {
        $task = Task::where('user_id', auth()->id())->find($taskId);

        if (!$task) {
            return response()->json([
                'message' => 'Task not Found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'body' => 'required|string|min:2|max:2000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors(),
            ], 400);
        }

        $comment = TaskComment::create([
            'task_id' => $task->id,
            'user_id' => auth()->id(),
            'body' => $request->body,
        ]);

        $this->notifications->notify(auth()->user(), [
            'action' => 'comment.created',
            'entity_type' => 'comment',
            'entity_id' => $comment->id,
            'title' => 'New comment',
            'message' => "A comment was added to task \"{$task->title}\".",
            'description' => "Commented on task {$task->title}.",
            'notify' => true,
        ]);

        return response()->json($comment->load('user:id,name,email'), 201);
    }

    public function update(Request $request, string $id)
    {
        $comment = TaskComment::where('user_id', auth()->id())->find($id);

        if (!$comment) {
            return response()->json([
                'message' => 'Comment not Found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'body' => 'required|string|min:2|max:2000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors(),
            ], 400);
        }

        $comment->body = $request->body;
        $comment->save();

        return response()->json($comment->load('user:id,name,email'), 200);
    }

    public function destroy(string $id)
    {
        $comment = TaskComment::where('user_id', auth()->id())->find($id);

        if (!$comment) {
            return response()->json([
                'message' => 'Comment not Found',
            ], 404);
        }

        $comment->delete();

        return response()->json([
            'message' => 'Comment deleted',
        ], 200);
    }
}
