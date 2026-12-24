<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Services\NotificationService;
use App\Services\TaskCsvImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaskImportController extends Controller
{
    public function __construct(
        private TaskCsvImportService $importer,
        private NotificationService $notifications,
    ) {
    }

    public function template(): StreamedResponse
    {
        $csv = $this->importer->template();

        return response()->streamDownload(function () use ($csv) {
            echo $csv;
        }, 'task-import-template.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'file' => 'required|file|mimes:csv,txt|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Upload a CSV file up to 2 MB.',
                'errors' => $validator->errors(),
            ], 400);
        }

        $result = $this->importer->import($request->user(), $request->file('file'));

        $this->notifications->notify($request->user(), [
            'action' => 'task.imported',
            'entity_type' => 'task',
            'title' => 'Tasks imported',
            'message' => "Imported {$result['imported']} tasks and updated {$result['updated']} from CSV.",
            'description' => 'Imported tasks from CSV.',
            'notify' => true,
        ]);

        return response()->json([
            'message' => 'CSV import completed',
            ...$result,
        ]);
    }
}
