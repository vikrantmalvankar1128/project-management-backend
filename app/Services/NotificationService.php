<?php

namespace App\Services;

use App\Models\User;

class NotificationService
{
    public function __construct(
        private NodeEventPublisher $events,
        private EmailNotificationService $emails,
    ) {
    }

    public function notify(User|int $user, array $payload, bool $sendEmail = true): void
    {
        $userModel = $user instanceof User ? $user : User::find($user);

        if (!$userModel) {
            return;
        }

        $payload['user_id'] = $userModel->id;
        $this->events->publish($payload);

        $shouldEmail = $sendEmail && ($payload['notify'] ?? true) && !empty($payload['title']) && !empty($payload['message']);

        if ($shouldEmail) {
            $this->emails->send(
                $userModel,
                $payload['action'] ?? 'notification',
                $payload['title'],
                $payload['message'],
                $this->emails->frontendUrl(),
            );
        }
    }
}
