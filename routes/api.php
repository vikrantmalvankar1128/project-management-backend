<?php

use App\Http\Controllers\API\AssessmentCandidateController;
use App\Http\Controllers\API\AssessmentController;
use App\Http\Controllers\API\AssessmentQuestionController;
use App\Http\Controllers\API\AssessmentRoleController;
use App\Http\Controllers\API\QuestionnaireController;
use App\Http\Controllers\API\QuestionnaireQuestionController;
use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\DashboardController;
use App\Http\Controllers\API\EmailNotificationController;
use App\Http\Controllers\API\JiraController;
use App\Http\Controllers\API\MilestoneController;
use App\Http\Controllers\API\ProfileController;
use App\Http\Controllers\API\ProjectController;
use App\Http\Controllers\API\ScreeningController;
use App\Http\Controllers\API\TaskCommentController;
use App\Http\Controllers\API\TaskController;
use App\Http\Controllers\API\TaskImportController;
use App\Http\Controllers\API\TestController;
use App\Http\Controllers\API\TrackerController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('/test', [TestController::class, 'index']);

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/guest-login', [AuthController::class, 'guestLogin'])->middleware('throttle:guest-login');

Route::get('/screen/{token}', [ScreeningController::class, 'show'])->middleware('throttle:screening');
Route::post('/screen/{token}/start', [ScreeningController::class, 'start'])->middleware('throttle:screening');
Route::post('/screen/{token}/submit', [ScreeningController::class, 'submit'])->middleware('throttle:screening');

Route::post('/internal/due-reminders', [EmailNotificationController::class, 'dueReminders'])
    ->middleware('internal.secret');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:password');

    Route::apiResource('projects', ProjectController::class);
    Route::get('/projects/{project}/milestones', [MilestoneController::class, 'index']);
    Route::post('/projects/{project}/milestones', [MilestoneController::class, 'store']);
    Route::put('/milestones/{milestone}', [MilestoneController::class, 'update']);
    Route::delete('/milestones/{milestone}', [MilestoneController::class, 'destroy']);
    Route::get('/tasks/import/template', [TaskImportController::class, 'template']);
    Route::post('/tasks/import', [TaskImportController::class, 'store'])->middleware('throttle:sensitive');
    Route::apiResource('tasks', TaskController::class);

    Route::get('/tasks/{task}/comments', [TaskCommentController::class, 'index']);
    Route::post('/tasks/{task}/comments', [TaskCommentController::class, 'store']);
    Route::put('/comments/{comment}', [TaskCommentController::class, 'update']);
    Route::delete('/comments/{comment}', [TaskCommentController::class, 'destroy']);

    Route::get('/dashboard-stats', [DashboardController::class, 'stats']);

    Route::get('/tracker', [TrackerController::class, 'index']);
    Route::get('/tracker/summary', [TrackerController::class, 'summary']);
    Route::post('/tracker/entries', [TrackerController::class, 'store']);
    Route::delete('/tracker/entries/{entry}', [TrackerController::class, 'destroy']);
    Route::post('/tasks/{task}/timer/start', [TrackerController::class, 'start']);
    Route::post('/tasks/{task}/timer/stop', [TrackerController::class, 'stop']);
    Route::get('/projects/{project}/progress', [TrackerController::class, 'projectProgress']);

    Route::get('/email-logs', [EmailNotificationController::class, 'index']);
    Route::post('/email-logs/test', [EmailNotificationController::class, 'sendTest'])->middleware('throttle:sensitive');

    Route::get('/jira/status', [JiraController::class, 'status']);
    Route::post('/jira/connect', [JiraController::class, 'connect'])->middleware('throttle:sensitive');
    Route::put('/jira/settings', [JiraController::class, 'update']);
    Route::delete('/jira/disconnect', [JiraController::class, 'disconnect']);
    Route::get('/jira/projects', [JiraController::class, 'projects']);
    Route::get('/jira/projects/{projectKey}/issues', [JiraController::class, 'issues']);
    Route::post('/jira/import', [JiraController::class, 'import']);
    Route::post('/jira/sync', [JiraController::class, 'sync']);
    Route::get('/jira/export', [JiraController::class, 'export']);
    Route::post('/tasks/{task}/jira/push', [JiraController::class, 'pushTask']);

    Route::apiResource('assessment-roles', AssessmentRoleController::class);
    Route::apiResource('questionnaires', QuestionnaireController::class);
    Route::post('/questionnaires/{questionnaire}/questions', [QuestionnaireQuestionController::class, 'store']);
    Route::put('/questionnaire-questions/{question}', [QuestionnaireQuestionController::class, 'update']);
    Route::delete('/questionnaire-questions/{question}', [QuestionnaireQuestionController::class, 'destroy']);
    Route::apiResource('assessments', AssessmentController::class);
    Route::post('/assessments/{assessment}/questions', [AssessmentQuestionController::class, 'store']);
    Route::put('/assessment-questions/{question}', [AssessmentQuestionController::class, 'update']);
    Route::delete('/assessment-questions/{question}', [AssessmentQuestionController::class, 'destroy']);
    Route::post('/assessments/{assessment}/candidates', [AssessmentCandidateController::class, 'store']);
    Route::get('/assessment-candidates/{candidate}', [AssessmentCandidateController::class, 'show']);
    Route::put('/assessment-candidates/{candidate}', [AssessmentCandidateController::class, 'update']);
    Route::delete('/assessment-candidates/{candidate}', [AssessmentCandidateController::class, 'destroy']);
    Route::post('/assessment-candidates/{candidate}/decision', [AssessmentCandidateController::class, 'decision']);
});
