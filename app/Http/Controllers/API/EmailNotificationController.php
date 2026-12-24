<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\DueReminderLog;
use App\Models\EmailLog;
use App\Models\Task;
use App\Services\EmailNotificationService;
use App\Services\NotificationService;
use Illuminate\Http\Request;

class EmailNotificationController extends Controller
{
    public function __construct(
        private EmailNotificationService $emails,
        private NotificationService $notifications,
    ) {
    }

    public function index(Request $request)
    {
        $logs = EmailLog::where('user_id', $request->user()->id)
            ->latest()
            ->limit(50)
            ->get();

        return response()->json($logs, 200);
    }

    public function sendTest(Request $request)
    {
        $sent = $this->emails->send(
            $request->user(),
            'email.test',
            'Test notification',
            'This is a test email from Project Management. Email notifications are working.',
        );

        if (!$sent) {
            return response()->json([
                'message' => 'Email notifications are disabled or the email could not be sent.',
            ], 400);
        }

        return response()->json([
            'message' => 'Test email sent successfully.',
        ], 200);
    }

    public function dueReminders(Request $request)
    {
        $today = now()->toDateString();
        $tomorrow = now()->addDay()->toDateString();

        $tasks = Task::with('user')
            ->where('status', '!=', 'completed')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $tomorrow)
            ->get();

        $sent = 0;

        foreach ($tasks as $task) {
            $dueDate = \Carbon\Carbon::parse($task->due_date)->toDateString();
            $reminderType = $dueDate < $today ? 'overdue' : 'due_soon';

            $alreadySent = DueReminderLog::where('task_id', $task->id)
                ->where('reminder_type', $reminderType)
                ->whereDate('reminded_on', $today)
                ->exists();

            if ($alreadySent || !$task->user) {
                continue;
            }

            $title = $reminderType === 'overdue' ? 'Task overdue' : 'Task due soon';
            $message = $reminderType === 'overdue'
                ? "Task \"{$task->title}\" is overdue. Due date was {$dueDate}."
                : "Task \"{$task->title}\" is due on {$dueDate}.";

            $this->notifications->notify($task->user, [
                'action' => "task.{$reminderType}",
                'entity_type' => 'task',
                'entity_id' => $task->id,
                'title' => $title,
                'message' => $message,
                'description' => $message,
                'notify' => true,
            ]);

            DueReminderLog::create([
                'task_id' => $task->id,
                'user_id' => $task->user_id,
                'reminder_type' => $reminderType,
                'reminded_on' => $today,
            ]);

            $sent++;
        }

        return response()->json([
            'message' => 'Due date reminders processed',
            'sent' => $sent,
        ], 200);
    }
}
