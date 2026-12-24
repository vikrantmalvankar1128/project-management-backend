<?php

namespace Database\Seeders;

use App\Models\Assessment;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentCandidate;
use App\Models\AssessmentQuestion;
use App\Models\AssessmentRole;
use App\Models\Questionnaire;
use App\Models\QuestionnaireQuestion;
use App\Models\EmailLog;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\AssessmentScoringService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $demo = User::updateOrCreate(
            ['email' => 'demo@example.com'],
            [
                'name' => 'Demo User',
                'password' => 'password',
                'email_notifications' => true,
                'email_verified_at' => now(),
            ]
        );

        $alex = User::updateOrCreate(
            ['email' => 'alex@example.com'],
            [
                'name' => 'Alex Morgan',
                'password' => 'password',
                'email_notifications' => true,
                'email_verified_at' => now(),
            ]
        );

        $this->seedWorkspace($demo, $this->demoProjects());
        $this->seedWorkspace($alex, $this->alexProjects());
        $this->seedAssessment($demo);
    }

    private function seedWorkspace(User $user, array $projects): void
    {
        foreach ($projects as $projectData) {
            $tasks = $projectData['tasks'];
            unset($projectData['tasks']);

            $milestones = $projectData['milestones'] ?? [];
            unset($projectData['milestones']);

            $project = Project::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'name' => $projectData['name'],
                ],
                $projectData + ['user_id' => $user->id]
            );

            $milestoneIds = [];
            foreach ($milestones as $milestoneData) {
                $milestone = \App\Models\Milestone::updateOrCreate(
                    [
                        'project_id' => $project->id,
                        'name' => $milestoneData['name'],
                    ],
                    $milestoneData + [
                        'project_id' => $project->id,
                        'user_id' => $user->id,
                    ]
                );
                $milestoneIds[$milestone->name] = $milestone->id;
            }

            $createdTasks = [];

            foreach ($tasks as $taskData) {
                $comments = $taskData['comments'] ?? [];
                $timeEntries = $taskData['time_entries'] ?? [];
                $epicTitle = $taskData['epic'] ?? null;
                $parentTitle = $taskData['parent'] ?? null;
                $milestoneName = $taskData['milestone'] ?? null;
                unset($taskData['comments'], $taskData['time_entries'], $taskData['epic'], $taskData['parent'], $taskData['milestone']);

                $task = Task::updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'project_id' => $project->id,
                        'title' => $taskData['title'],
                    ],
                    $taskData + [
                        'user_id' => $user->id,
                        'project_id' => $project->id,
                        'issue_type' => $taskData['issue_type'] ?? 'task',
                        'epic_id' => $epicTitle ? ($createdTasks[$epicTitle]->id ?? null) : null,
                        'parent_id' => $parentTitle ? ($createdTasks[$parentTitle]->id ?? null) : null,
                        'milestone_id' => $milestoneName ? ($milestoneIds[$milestoneName] ?? null) : null,
                    ]
                );

                $task->issue_key = ($task->jira_issue_key ?: (($project->project_key ?: 'TASK') . '-' . $task->id));
                $task->save();

                $createdTasks[$task->title] = $task;

                foreach ($comments as $commentBody) {
                    TaskComment::updateOrCreate(
                        [
                            'task_id' => $task->id,
                            'user_id' => $user->id,
                            'body' => $commentBody,
                        ]
                    );
                }

                foreach ($timeEntries as $entry) {
                    TimeEntry::updateOrCreate(
                        [
                            'task_id' => $task->id,
                            'user_id' => $user->id,
                            'started_at' => $entry['started_at'],
                        ],
                        $entry + [
                            'task_id' => $task->id,
                            'user_id' => $user->id,
                        ]
                    );
                }
            }

            $this->seedActivity($user, $project);
        }

        EmailLog::updateOrCreate(
            [
                'user_id' => $user->id,
                'type' => 'email.seed',
                'subject' => 'Welcome to Project Management',
            ],
            [
                'recipient' => $user->email,
                'body' => 'Seeded demo account is ready. You can log in and explore projects, tasks, and the tracker.',
                'status' => 'sent',
            ]
        );
    }

    private function seedActivity(User $user, Project $project): void
    {
        DB::table('activity_logs')->updateOrInsert(
            [
                'user_id' => $user->id,
                'action' => 'project.created',
                'entity_type' => 'project',
                'entity_id' => $project->id,
            ],
            [
                'description' => "Created project {$project->name}.",
                'meta' => null,
                'created_at' => now()->subDays(3),
                'updated_at' => now()->subDays(3),
            ]
        );

        DB::table('notifications')->updateOrInsert(
            [
                'user_id' => $user->id,
                'type' => 'project.created',
                'title' => 'Project created',
                'message' => "Project \"{$project->name}\" was created.",
            ],
            [
                'data' => null,
                'read_at' => null,
                'created_at' => now()->subDays(3),
                'updated_at' => now()->subDays(3),
            ]
        );
    }

    private function demoProjects(): array
    {
        return [
            [
                'name' => 'Website Redesign',
                'project_key' => 'WEB',
                'description' => 'Refresh the marketing site with a new visual system and faster pages.',
                'due_date' => now()->addDays(12)->toDateString(),
                'status' => 'active',
                'priority' => 'high',
                'milestones' => [
                    [
                        'name' => 'Design freeze',
                        'description' => 'Lock homepage and inner-page designs.',
                        'due_date' => now()->addDays(4)->toDateString(),
                        'status' => 'unreleased',
                    ],
                    [
                        'name' => 'Site launch',
                        'description' => 'Publish the redesigned marketing site.',
                        'due_date' => now()->addDays(12)->toDateString(),
                        'status' => 'unreleased',
                    ],
                ],
                'tasks' => [
                    [
                        'title' => 'Homepage refresh',
                        'issue_type' => 'epic',
                        'description' => 'Epic covering homepage discovery, design, and launch work.',
                        'status' => 'in_progress',
                        'priority' => 'high',
                        'due_date' => now()->addDays(8)->toDateString(),
                        'milestone' => 'Site launch',
                    ],
                    [
                        'title' => 'Audit current pages',
                        'issue_type' => 'task',
                        'epic' => 'Homepage refresh',
                        'milestone' => 'Design freeze',
                        'description' => 'Review content, layout issues, and conversion blockers.',
                        'status' => 'completed',
                        'priority' => 'medium',
                        'due_date' => now()->subDays(2)->toDateString(),
                        'comments' => [
                            'Homepage and pricing pages need the most work.',
                            'Audit notes are ready for design.',
                        ],
                        'time_entries' => [
                            $this->timeEntry(now()->subDays(4)->setTime(10, 0), 90, 'Content audit'),
                            $this->timeEntry(now()->subDays(3)->setTime(14, 30), 45, 'Analytics review'),
                        ],
                    ],
                    [
                        'title' => 'Design homepage mockups',
                        'issue_type' => 'story',
                        'epic' => 'Homepage refresh',
                        'milestone' => 'Design freeze',
                        'story_points' => 5,
                        'description' => 'Create desktop and mobile homepage concepts.',
                        'status' => 'in_progress',
                        'priority' => 'high',
                        'due_date' => now()->addDay()->toDateString(),
                        'comments' => [
                            'Please keep the hero section focused on the product demo.',
                        ],
                        'time_entries' => [
                            $this->timeEntry(now()->subDay()->setTime(9, 15), 120, 'Homepage concepts'),
                            $this->timeEntry(now()->setTime(11, 0), 35, 'Mobile layout tweaks'),
                        ],
                    ],
                    [
                        'title' => 'Implement contact form',
                        'issue_type' => 'story',
                        'epic' => 'Homepage refresh',
                        'milestone' => 'Site launch',
                        'story_points' => 3,
                        'description' => 'Build the contact form and connect it to the support inbox.',
                        'status' => 'pending',
                        'priority' => 'medium',
                        'due_date' => now()->addDays(6)->toDateString(),
                        'comments' => [],
                        'time_entries' => [],
                    ],
                ],
            ],
            [
                'name' => 'Mobile App Launch',
                'project_key' => 'MOB',
                'description' => 'Prepare the first public release of the companion mobile app.',
                'due_date' => now()->addDays(20)->toDateString(),
                'status' => 'planning',
                'priority' => 'high',
                'milestones' => [
                    [
                        'name' => 'Public beta',
                        'description' => 'Ship a beta build to early users.',
                        'due_date' => now()->addDays(10)->toDateString(),
                        'status' => 'unreleased',
                    ],
                ],
                'tasks' => [
                    [
                        'title' => 'First public release',
                        'issue_type' => 'epic',
                        'description' => 'Epic for onboarding, store listing, and launch blockers.',
                        'status' => 'in_progress',
                        'priority' => 'high',
                        'due_date' => now()->addDays(18)->toDateString(),
                        'milestone' => 'Public beta',
                    ],
                    [
                        'title' => 'Design onboarding screens',
                        'issue_type' => 'story',
                        'epic' => 'First public release',
                        'milestone' => 'Public beta',
                        'story_points' => 5,
                        'description' => 'Create first-run screens for signup, permissions, and the product tour.',
                        'status' => 'in_progress',
                        'priority' => 'high',
                        'due_date' => now()->toDateString(),
                        'comments' => [
                            'Include a welcome carousel on the first screen.',
                        ],
                        'time_entries' => [
                            $this->timeEntry(now()->subDays(1)->setTime(16, 0), 70, 'Onboarding wireframes'),
                        ],
                    ],
                    [
                        'title' => 'Prepare App Store listing',
                        'issue_type' => 'task',
                        'epic' => 'First public release',
                        'milestone' => 'Public beta',
                        'description' => 'Write the store description, screenshots list, and keywords.',
                        'status' => 'pending',
                        'priority' => 'medium',
                        'due_date' => now()->addDays(10)->toDateString(),
                        'comments' => [],
                        'time_entries' => [],
                    ],
                    [
                        'title' => 'Fix crash on login',
                        'issue_type' => 'bug',
                        'epic' => 'First public release',
                        'milestone' => 'Public beta',
                        'story_points' => 2,
                        'description' => 'Resolve the crash reported on older Android devices.',
                        'status' => 'pending',
                        'priority' => 'high',
                        'due_date' => now()->subDays(1)->toDateString(),
                        'comments' => [
                            'Crash happens after biometric prompt on Android 11.',
                        ],
                        'time_entries' => [
                            $this->timeEntry(now()->subDays(2)->setTime(13, 0), 50, 'Crash investigation'),
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Internal CRM Cleanup',
                'project_key' => 'CRM',
                'description' => 'Clean duplicate customer records and standardize account fields.',
                'due_date' => now()->addDays(5)->toDateString(),
                'status' => 'on_hold',
                'priority' => 'low',
                'tasks' => [
                    [
                        'title' => 'Export duplicate accounts',
                        'description' => 'Generate a list of duplicate customer records.',
                        'status' => 'completed',
                        'priority' => 'low',
                        'due_date' => now()->subDays(6)->toDateString(),
                        'comments' => [
                            'Found 42 duplicate accounts in the export.',
                        ],
                        'time_entries' => [
                            $this->timeEntry(now()->subDays(7)->setTime(10, 45), 40, 'Duplicate export'),
                        ],
                    ],
                    [
                        'title' => 'Merge duplicate records',
                        'description' => 'Merge duplicates after the sales team confirms the master records.',
                        'status' => 'pending',
                        'priority' => 'medium',
                        'due_date' => now()->addDays(4)->toDateString(),
                        'comments' => [],
                        'time_entries' => [],
                    ],
                ],
            ],
            [
                'name' => 'Q4 Marketing Campaign',
                'project_key' => 'MKT',
                'description' => 'Launch the year-end campaign across email, ads, and social channels.',
                'due_date' => now()->subDays(3)->toDateString(),
                'status' => 'completed',
                'priority' => 'medium',
                'tasks' => [
                    [
                        'title' => 'Write campaign emails',
                        'description' => 'Draft the announcement and reminder emails.',
                        'status' => 'completed',
                        'priority' => 'medium',
                        'due_date' => now()->subDays(8)->toDateString(),
                        'comments' => [
                            'Final copy approved by marketing.',
                        ],
                        'time_entries' => [
                            $this->timeEntry(now()->subDays(9)->setTime(15, 10), 80, 'Email copy'),
                        ],
                    ],
                    [
                        'title' => 'Schedule social posts',
                        'description' => 'Queue campaign posts for launch week.',
                        'status' => 'completed',
                        'priority' => 'low',
                        'due_date' => now()->subDays(4)->toDateString(),
                        'comments' => [],
                        'time_entries' => [
                            $this->timeEntry(now()->subDays(5)->setTime(12, 0), 25, 'Social scheduling'),
                        ],
                    ],
                ],
            ],
        ];
    }

    private function alexProjects(): array
    {
        return [
            [
                'name' => 'Support Portal Upgrade',
                'project_key' => 'SUP',
                'description' => 'Improve ticket search and add saved replies for the support team.',
                'due_date' => now()->addDays(15)->toDateString(),
                'status' => 'active',
                'priority' => 'medium',
                'tasks' => [
                    [
                        'title' => 'Add ticket filters',
                        'description' => 'Filter tickets by status, priority, and assignee.',
                        'status' => 'in_progress',
                        'priority' => 'medium',
                        'due_date' => now()->addDays(3)->toDateString(),
                        'comments' => [
                            'Priority filter should default to high and urgent.',
                        ],
                        'time_entries' => [
                            $this->timeEntry(now()->setTime(9, 30), 55, 'Filter UI'),
                        ],
                    ],
                    [
                        'title' => 'Document saved replies',
                        'description' => 'Write help docs for the new saved reply workflow.',
                        'status' => 'pending',
                        'priority' => 'low',
                        'due_date' => now()->addDays(9)->toDateString(),
                        'comments' => [],
                        'time_entries' => [],
                    ],
                ],
            ],
        ];
    }

    private function seedAssessment(User $user): void
    {
        $backendRole = AssessmentRole::updateOrCreate(
            [
                'user_id' => $user->id,
                'name' => 'Backend Engineer',
            ],
            [
                'department' => 'Engineering',
                'description' => 'Screens candidates for PHP, Laravel, REST APIs, and SQL.',
                'status' => 'active',
            ]
        );

        AssessmentRole::updateOrCreate(
            [
                'user_id' => $user->id,
                'name' => 'Frontend Engineer',
            ],
            [
                'department' => 'Engineering',
                'description' => 'Screens candidates for React, JavaScript, and UI fundamentals.',
                'status' => 'active',
            ]
        );

        $questionnaire = Questionnaire::updateOrCreate(
            [
                'user_id' => $user->id,
                'title' => 'Backend Fundamentals Questionnaire',
            ],
            [
                'assessment_role_id' => $backendRole->id,
                'description' => 'Reusable technical questionnaire for backend screening.',
                'status' => 'active',
            ]
        );

        Questionnaire::where('user_id', $user->id)
            ->where('title', 'Backend Engineer Technical Screen Questionnaire')
            ->whereDoesntHave('assessments')
            ->delete();

        $assessment = Assessment::updateOrCreate(
            [
                'user_id' => $user->id,
                'title' => 'Backend Engineer Technical Screen',
            ],
            [
                'assessment_role_id' => $backendRole->id,
                'questionnaire_id' => $questionnaire->id,
                'role' => 'Backend Engineer',
                'description' => 'Screen candidates on PHP, Laravel, REST APIs, and SQL before the technical round.',
                'duration_minutes' => 20,
                'pass_score' => 70,
                'status' => 'published',
            ]
        );

        $questions = [
            [
                'prompt' => 'Which HTTP method is typically used to create a new REST resource?',
                'type' => 'multiple_choice',
                'options' => [
                    ['key' => 'A', 'text' => 'GET'],
                    ['key' => 'B', 'text' => 'POST'],
                    ['key' => 'C', 'text' => 'DELETE'],
                    ['key' => 'D', 'text' => 'HEAD'],
                ],
                'correct_option' => 'B',
                'points' => 2,
                'sort_order' => 1,
            ],
            [
                'prompt' => 'In Laravel, which feature issues API tokens for SPA or mobile clients?',
                'type' => 'multiple_choice',
                'options' => [
                    ['key' => 'A', 'text' => 'Blade'],
                    ['key' => 'B', 'text' => 'Sanctum'],
                    ['key' => 'C', 'text' => 'Mix'],
                    ['key' => 'D', 'text' => 'Telescope'],
                ],
                'correct_option' => 'B',
                'points' => 2,
                'sort_order' => 2,
            ],
            [
                'prompt' => 'Which SQL clause filters grouped rows after aggregation?',
                'type' => 'multiple_choice',
                'options' => [
                    ['key' => 'A', 'text' => 'WHERE'],
                    ['key' => 'B', 'text' => 'ORDER BY'],
                    ['key' => 'C', 'text' => 'HAVING'],
                    ['key' => 'D', 'text' => 'LIMIT'],
                ],
                'correct_option' => 'C',
                'points' => 2,
                'sort_order' => 3,
            ],
            [
                'prompt' => 'What does a 401 API response usually mean?',
                'type' => 'multiple_choice',
                'options' => [
                    ['key' => 'A', 'text' => 'The resource was created'],
                    ['key' => 'B', 'text' => 'The request is unauthenticated'],
                    ['key' => 'C', 'text' => 'The server crashed'],
                    ['key' => 'D', 'text' => 'The payload is too large'],
                ],
                'correct_option' => 'B',
                'points' => 2,
                'sort_order' => 4,
            ],
            [
                'prompt' => 'Name the Laravel ORM used to query database tables as models.',
                'type' => 'short_answer',
                'options' => null,
                'correct_option' => 'Eloquent',
                'points' => 2,
                'sort_order' => 5,
            ],
        ];

        $createdQuestions = [];
        foreach ($questions as $questionData) {
            $question = AssessmentQuestion::updateOrCreate(
                [
                    'assessment_id' => $assessment->id,
                    'prompt' => $questionData['prompt'],
                ],
                $questionData + ['assessment_id' => $assessment->id]
            );
            QuestionnaireQuestion::updateOrCreate(
                [
                    'questionnaire_id' => $questionnaire->id,
                    'prompt' => $questionData['prompt'],
                ],
                $questionData + ['questionnaire_id' => $questionnaire->id]
            );
            $createdQuestions[] = $question;
        }

        $passed = AssessmentCandidate::updateOrCreate(
            [
                'assessment_id' => $assessment->id,
                'email' => 'priya.shah@example.com',
            ],
            [
                'name' => 'Priya Shah',
                'phone' => '9876500001',
                'status' => 'in_progress',
                'recommendation' => 'pending',
                'started_at' => now()->subMinutes(12),
            ]
        );

        foreach ($createdQuestions as $question) {
            AssessmentAnswer::updateOrCreate(
                [
                    'assessment_candidate_id' => $passed->id,
                    'assessment_question_id' => $question->id,
                ],
                [
                    'answer' => $question->correct_option,
                ]
            );
        }

        app(AssessmentScoringService::class)->score($passed->fresh(['assessment.questions', 'answers']));

        $rohan = AssessmentCandidate::firstOrCreate(
            [
                'assessment_id' => $assessment->id,
                'email' => 'rohan.iyer@example.com',
            ],
            [
                'name' => 'Rohan Iyer',
                'phone' => '9876500002',
                'status' => 'invited',
                'recommendation' => 'pending',
            ]
        );

        if ($rohan->status !== 'submitted') {
            $rohan->update([
                'name' => 'Rohan Iyer',
                'phone' => '9876500002',
            ]);
        }
    }

    private function timeEntry($startedAt, int $minutes, string $note): array
    {
        $endedAt = $startedAt->copy()->addMinutes($minutes);

        return [
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'duration_seconds' => $minutes * 60,
            'note' => $note,
            'is_running' => false,
        ];
    }
}
