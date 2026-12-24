<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentCandidate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssessmentScreeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_recruiter_can_screen_a_candidate_for_the_technical_round(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('auth_token')->plainTextToken;

        $assessment = $this->withToken($token)->postJson('/api/assessments', [
            'title' => 'Frontend Technical Screen',
            'role' => 'Frontend Engineer',
            'duration_minutes' => 20,
            'pass_score' => 70,
        ]);

        $assessment->assertCreated()->assertJsonPath('status', 'draft');
        $assessmentId = $assessment->json('id');

        $this->withToken($token)->postJson("/api/assessments/{$assessmentId}/questions", [
            'prompt' => 'Which hook stores React component state?',
            'type' => 'multiple_choice',
            'options' => [
                ['key' => 'A', 'text' => 'useEffect'],
                ['key' => 'B', 'text' => 'useState'],
                ['key' => 'C', 'text' => 'useMemo'],
            ],
            'correct_option' => 'B',
            'points' => 2,
        ])->assertCreated();

        $this->withToken($token)->postJson("/api/assessments/{$assessmentId}/questions", [
            'prompt' => 'Name the React library used for client-side routing in this app.',
            'type' => 'short_answer',
            'correct_option' => 'react-router-dom',
            'points' => 2,
        ])->assertCreated();

        $this->withToken($token)->putJson("/api/assessments/{$assessmentId}", [
            'status' => 'published',
        ])->assertOk()->assertJsonPath('status', 'published');

        $candidate = $this->withToken($token)->postJson("/api/assessments/{$assessmentId}/candidates", [
            'name' => 'Meera Nair',
            'email' => 'meera@example.com',
        ]);

        $candidate->assertCreated()->assertJsonPath('status', 'invited');
        $inviteToken = $candidate->json('invite_token');
        $candidateId = $candidate->json('id');

        $public = $this->getJson("/api/screen/{$inviteToken}");
        $public->assertOk()
            ->assertJsonPath('assessment.title', 'Frontend Technical Screen')
            ->assertJsonMissingPath('assessment.questions.0.correct_option');

        $this->postJson("/api/screen/{$inviteToken}/start")
            ->assertOk()
            ->assertJsonPath('candidate.status', 'in_progress');

        $questions = Assessment::find($assessmentId)->questions;
        $this->postJson("/api/screen/{$inviteToken}/submit", [
            'answers' => [
                ['question_id' => $questions[0]->id, 'answer' => 'B'],
                ['question_id' => $questions[1]->id, 'answer' => 'react-router-dom'],
            ],
        ])->assertOk()->assertJsonPath('status', 'submitted');

        $result = $this->withToken($token)->getJson("/api/assessment-candidates/{$candidateId}");
        $result->assertOk()
            ->assertJsonPath('percentage', 100)
            ->assertJsonPath('recommendation', 'technical_round');

        $this->withToken($token)->postJson("/api/assessment-candidates/{$candidateId}/decision", [
            'recommendation' => 'technical_round',
            'recruiter_notes' => 'Strong fundamentals. Schedule the technical round.',
        ])->assertOk()->assertJsonPath('recommendation', 'technical_round');
    }

    public function test_low_score_is_not_selected_and_other_users_cannot_view_results(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $ownerToken = $owner->createToken('auth_token')->plainTextToken;
        $otherToken = $other->createToken('auth_token')->plainTextToken;

        $assessment = Assessment::create([
            'user_id' => $owner->id,
            'title' => 'SQL Screen',
            'role' => 'Backend Engineer',
            'duration_minutes' => 15,
            'pass_score' => 70,
            'status' => 'published',
        ]);

        $question = $assessment->questions()->create([
            'prompt' => 'Which SQL clause filters grouped rows?',
            'type' => 'multiple_choice',
            'options' => [
                ['key' => 'A', 'text' => 'WHERE'],
                ['key' => 'B', 'text' => 'HAVING'],
            ],
            'correct_option' => 'B',
            'points' => 2,
            'sort_order' => 1,
        ]);

        $candidate = AssessmentCandidate::create([
            'assessment_id' => $assessment->id,
            'name' => 'Kabir Das',
            'email' => 'kabir@example.com',
            'status' => 'invited',
        ]);

        $this->postJson("/api/screen/{$candidate->invite_token}/submit", [
            'answers' => [
                ['question_id' => $question->id, 'answer' => 'A'],
            ],
        ])->assertOk();

        $this->withToken($ownerToken)
            ->getJson("/api/assessment-candidates/{$candidate->id}")
            ->assertOk()
            ->assertJsonPath('percentage', 0)
            ->assertJsonPath('recommendation', 'not_selected');

        $this->app['auth']->forgetGuards();

        $this->withToken($otherToken)
            ->getJson("/api/assessments/{$assessment->id}")
            ->assertForbidden();
    }

    public function test_recruiter_can_manage_roles_and_questionnaires_for_an_assessment(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('auth_token')->plainTextToken;

        $role = $this->withToken($token)->postJson('/api/assessment-roles', [
            'name' => 'QA Engineer',
            'department' => 'Quality',
            'description' => 'Screens candidates for testing fundamentals.',
        ]);
        $role->assertCreated()->assertJsonPath('name', 'QA Engineer');

        $questionnaire = $this->withToken($token)->postJson('/api/questionnaires', [
            'title' => 'QA Fundamentals',
            'assessment_role_id' => $role->json('id'),
            'description' => 'Reusable QA screening questions.',
        ]);
        $questionnaire->assertCreated()->assertJsonPath('status', 'draft');
        $questionnaireId = $questionnaire->json('id');

        $this->withToken($token)->postJson("/api/questionnaires/{$questionnaireId}/questions", [
            'prompt' => 'Which test checks a small unit of code?',
            'type' => 'multiple_choice',
            'options' => [
                ['key' => 'A', 'text' => 'Unit test'],
                ['key' => 'B', 'text' => 'Load test'],
            ],
            'correct_option' => 'A',
            'points' => 2,
        ])->assertCreated();

        $this->withToken($token)->putJson("/api/questionnaires/{$questionnaireId}", [
            'status' => 'active',
        ])->assertOk()->assertJsonPath('status', 'active');

        $assessment = $this->withToken($token)->postJson('/api/assessments', [
            'title' => 'QA Technical Screen',
            'assessment_role_id' => $role->json('id'),
            'questionnaire_id' => $questionnaireId,
            'pass_score' => 70,
        ]);

        $assessment->assertCreated()
            ->assertJsonPath('role', 'QA Engineer')
            ->assertJsonPath('questions_count', 1)
            ->assertJsonPath('questionnaire.title', 'QA Fundamentals');

        $this->withToken($token)
            ->getJson('/api/assessment-roles')
            ->assertOk()
            ->assertJsonFragment(['name' => 'QA Engineer']);

        $this->withToken($token)
            ->getJson('/api/questionnaires')
            ->assertOk()
            ->assertJsonFragment(['title' => 'QA Fundamentals']);
    }
}
