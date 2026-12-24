<?php

namespace App\Services;

use App\Mail\ProjectNotificationMail;
use App\Models\Assessment;
use App\Models\AssessmentCandidate;
use App\Models\EmailLog;
use App\Models\User;
use App\Support\ExponentialBackoff;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class EmailNotificationService
{
    public function send(User $user, string $type, string $subject, string $body, ?string $actionUrl = null): bool
    {
        if (!$user->email_notifications) {
            return false;
        }

        return $this->sendTo(
            userId: $user->id,
            recipient: $user->email,
            type: $type,
            subject: $subject,
            body: $body,
            actionUrl: $actionUrl ?? $this->frontendUrl(),
        );
    }

    public function sendTo(
        ?int $userId,
        string $recipient,
        string $type,
        string $subject,
        string $body,
        ?string $actionUrl = null,
        string $actionLabel = 'Open Project Management',
        string $footer = 'You received this email because notifications are enabled on your account.',
    ): bool {
        if ($this->isUndeliverable($recipient)) {
            return false;
        }

        try {
            ExponentialBackoff::run(function () use ($recipient, $subject, $body, $actionUrl, $actionLabel, $footer) {
                Mail::to($recipient)->send(new ProjectNotificationMail(
                    subjectLine: $subject,
                    heading: $subject,
                    body: $body,
                    actionUrl: $actionUrl,
                    actionLabel: $actionLabel,
                    footer: $footer,
                ));
            });

            if ($userId) {
                EmailLog::create([
                    'user_id' => $userId,
                    'recipient' => $recipient,
                    'subject' => $subject,
                    'type' => $type,
                    'body' => $body,
                    'status' => 'sent',
                ]);
            }

            return true;
        } catch (\Throwable $exception) {
            if ($userId) {
                EmailLog::create([
                    'user_id' => $userId,
                    'recipient' => $recipient,
                    'subject' => $subject,
                    'type' => $type,
                    'body' => $body,
                    'status' => 'failed',
                ]);
            }

            Log::warning('Unable to send notification email', [
                'user_id' => $userId,
                'type' => $type,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    public function sendAssessmentInvite(AssessmentCandidate $candidate): bool
    {
        $assessment = $candidate->assessment;
        $ownerId = $assessment?->user_id;
        $link = $this->screeningUrl($candidate);
        $duration = $assessment?->duration_minutes ? " The assessment takes {$assessment->duration_minutes} minutes." : '';

        return $this->sendTo(
            userId: $ownerId,
            recipient: $candidate->email,
            type: 'assessment.invite',
            subject: 'Screening assessment invitation',
            body: "Hello {$candidate->name}, you are invited to complete {$assessment->title} for the {$assessment->role} role.{$duration} Use the button below to open your screening link.",
            actionUrl: $link,
            actionLabel: 'Start screening assessment',
            footer: 'You received this email because you were invited to a screening assessment.',
        );
    }

    public function sendAssessmentNotCleared(AssessmentCandidate $candidate): bool
    {
        $assessment = $candidate->assessment;
        $ownerId = $assessment?->user_id;

        if ($this->alreadySent($ownerId, $candidate->email, 'assessment.not_cleared', $assessment?->title)) {
            return false;
        }

        $score = $candidate->percentage !== null ? rtrim(rtrim(number_format((float) $candidate->percentage, 2, '.', ''), '0'), '.') : '0';
        $passScore = (int) ($assessment?->pass_score ?? 0);

        return $this->sendTo(
            userId: $ownerId,
            recipient: $candidate->email,
            type: 'assessment.not_cleared',
            subject: 'Screening assessment update',
            body: "Hello {$candidate->name}, thank you for completing {$assessment->title}. Your score was {$score}%. The passing score is {$passScore}%. You have not been selected to move forward to the technical round. We appreciate the time you spent on this assessment.",
            actionUrl: null,
            footer: 'You received this email because you completed a screening assessment.',
        );
    }

    public function frontendUrl(string $path = ''): string
    {
        return rtrim((string) config('app.frontend_url'), '/') . '/' . ltrim($path, '/');
    }

    private function screeningUrl(AssessmentCandidate $candidate): string
    {
        return $this->frontendUrl('screen/' . $candidate->invite_token);
    }

    private function alreadySent(?int $userId, string $recipient, string $type, ?string $assessmentTitle): bool
    {
        if (!$userId) {
            return false;
        }

        return EmailLog::where('user_id', $userId)
            ->where('recipient', $recipient)
            ->where('type', $type)
            ->where('status', 'sent')
            ->when($assessmentTitle, fn ($query) => $query->where('body', 'like', '%' . $assessmentTitle . '%'))
            ->exists();
    }

    private function isUndeliverable(string $email): bool
    {
        return $email === '' || str_ends_with(strtolower($email), '@guest.local');
    }
}
