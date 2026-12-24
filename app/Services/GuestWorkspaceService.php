<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\AssessmentCandidate;
use App\Models\AssessmentQuestion;
use App\Models\AssessmentRole;
use App\Models\Questionnaire;
use App\Models\QuestionnaireQuestion;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class GuestWorkspaceService
{
    public function seed(User $user): void
    {
        $project = Project::create([
            'name' => 'Guest Workspace',
            'project_key' => 'GUEST',
            'description' => 'A starter project for exploring the app as a guest.',
            'due_date' => now()->addDays(14)->toDateString(),
            'status' => 'active',
            'priority' => 'medium',
            'user_id' => $user->id,
        ]);

        $milestone = Milestone::create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'name' => 'First review',
            'description' => 'Review the guest workspace.',
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'unreleased',
        ]);

        $epic = Task::create([
            'project_id' => $project->id,
            'title' => 'Explore the workspace',
            'issue_type' => 'epic',
            'description' => 'Try projects, tasks, calendar, and the tracker.',
            'status' => 'in_progress',
            'priority' => 'medium',
            'due_date' => now()->addDays(10)->toDateString(),
            'milestone_id' => $milestone->id,
            'user_id' => $user->id,
        ]);
        $epic->assignIssueKey();

        $story = Task::create([
            'project_id' => $project->id,
            'epic_id' => $epic->id,
            'milestone_id' => $milestone->id,
            'title' => 'Create your first task',
            'issue_type' => 'story',
            'description' => 'Add a task from the Tasks page or the calendar.',
            'status' => 'pending',
            'priority' => 'medium',
            'story_points' => 2,
            'due_date' => now()->addDays(3)->toDateString(),
            'user_id' => $user->id,
        ]);
        $story->assignIssueKey();

        $bug = Task::create([
            'project_id' => $project->id,
            'epic_id' => $epic->id,
            'milestone_id' => $milestone->id,
            'title' => 'Sample guest bug',
            'issue_type' => 'bug',
            'description' => 'A sample bug so you can filter issues by type.',
            'status' => 'pending',
            'priority' => 'high',
            'due_date' => now()->addDays(2)->toDateString(),
            'user_id' => $user->id,
        ]);
        $bug->assignIssueKey();

        $role = AssessmentRole::create([
            'user_id' => $user->id,
            'name' => 'Software Engineer',
            'department' => 'Engineering',
            'description' => 'Sample role for guest screening.',
            'status' => 'active',
        ]);

        $questionnaire = Questionnaire::create([
            'user_id' => $user->id,
            'assessment_role_id' => $role->id,
            'title' => 'Guest Screening Questionnaire',
            'description' => 'Sample questionnaire for exploring the assessment module.',
            'status' => 'active',
        ]);

        $guestQuestions = [
            [
                'prompt' => 'Which status code means a REST request was successful?',
                'type' => 'multiple_choice',
                'options' => [
                    ['key' => 'A', 'text' => '200'],
                    ['key' => 'B', 'text' => '404'],
                    ['key' => 'C', 'text' => '500'],
                ],
                'correct_option' => 'A',
                'points' => 1,
                'sort_order' => 1,
            ],
            [
                'prompt' => 'Which Laravel command starts the local development server?',
                'type' => 'short_answer',
                'options' => null,
                'correct_option' => 'php artisan serve',
                'points' => 1,
                'sort_order' => 2,
            ],
        ];

        $assessment = Assessment::create([
            'user_id' => $user->id,
            'assessment_role_id' => $role->id,
            'questionnaire_id' => $questionnaire->id,
            'title' => 'Guest Technical Screen',
            'role' => 'Software Engineer',
            'description' => 'A sample screening module for exploring candidate assessments.',
            'duration_minutes' => 15,
            'pass_score' => 70,
            'status' => 'published',
        ]);

        foreach ($guestQuestions as $questionData) {
            AssessmentQuestion::create($questionData + ['assessment_id' => $assessment->id]);
            QuestionnaireQuestion::create($questionData + ['questionnaire_id' => $questionnaire->id]);
        }

        AssessmentCandidate::create([
            'assessment_id' => $assessment->id,
            'name' => 'Sample Candidate',
            'email' => 'candidate@example.com',
            'status' => 'invited',
            'recommendation' => 'pending',
        ]);
    }
}
