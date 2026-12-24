<?php

namespace Tests\Feature;

use App\Mail\ProjectNotificationMail;
use App\Models\Assessment;
use App\Models\AssessmentCandidate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AssessmentEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_sends_a_welcome_email(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated();

        Mail::assertSent(ProjectNotificationMail::class, function (ProjectNotificationMail $mail) {
            return $mail->hasTo('ada@example.com') && $mail->subjectLine === 'Welcome aboard';
        });
    }

    public function test_candidate_invite_and_failed_assessment_send_feedback_emails(): void
    {
        Mail::fake();

        $owner = User::factory()->create();
        $token = $owner->createToken('auth_token')->plainTextToken;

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

        $invite = $this->withToken($token)->postJson("/api/assessments/{$assessment->id}/candidates", [
            'name' => 'Kabir Das',
            'email' => 'kabir@example.com',
        ]);

        $invite->assertCreated();

        Mail::assertSent(ProjectNotificationMail::class, function (ProjectNotificationMail $mail) {
            return $mail->hasTo('kabir@example.com')
                && $mail->subjectLine === 'Screening assessment invitation'
                && str_contains((string) $mail->actionUrl, '/screen/');
        });

        $candidate = AssessmentCandidate::where('email', 'kabir@example.com')->first();

        $this->postJson("/api/screen/{$candidate->invite_token}/submit", [
            'answers' => [
                ['question_id' => $question->id, 'answer' => 'A'],
            ],
        ])->assertOk();

        Mail::assertSent(ProjectNotificationMail::class, function (ProjectNotificationMail $mail) {
            return $mail->hasTo('kabir@example.com')
                && $mail->subjectLine === 'Screening assessment update'
                && str_contains($mail->body, 'have not been selected');
        });
    }

    public function test_passing_assessment_does_not_send_not_cleared_feedback(): void
    {
        Mail::fake();

        $owner = User::factory()->create();
        $assessment = Assessment::create([
            'user_id' => $owner->id,
            'title' => 'Frontend Screen',
            'role' => 'Frontend Engineer',
            'duration_minutes' => 15,
            'pass_score' => 70,
            'status' => 'published',
        ]);

        $question = $assessment->questions()->create([
            'prompt' => 'Which hook stores React component state?',
            'type' => 'multiple_choice',
            'options' => [
                ['key' => 'A', 'text' => 'useEffect'],
                ['key' => 'B', 'text' => 'useState'],
            ],
            'correct_option' => 'B',
            'points' => 2,
            'sort_order' => 1,
        ]);

        $candidate = AssessmentCandidate::create([
            'assessment_id' => $assessment->id,
            'name' => 'Meera Nair',
            'email' => 'meera@example.com',
            'status' => 'invited',
        ]);

        $this->postJson("/api/screen/{$candidate->invite_token}/submit", [
            'answers' => [
                ['question_id' => $question->id, 'answer' => 'B'],
            ],
        ])->assertOk();

        Mail::assertNotSent(ProjectNotificationMail::class, function (ProjectNotificationMail $mail) {
            return $mail->hasTo('meera@example.com') && $mail->subjectLine === 'Screening assessment update';
        });
    }
}
