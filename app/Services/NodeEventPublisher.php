<?php

namespace App\Services;

use App\Support\ExponentialBackoff;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NodeEventPublisher
{
    public function publish(array $payload): void
    {
        $url = config('services.node.url');
        $secret = config('services.node.secret');

        if (!$url || !$secret) {
            return;
        }

        $attempts = ExponentialBackoff::attempts();
        $endpoint = rtrim($url, '/') . '/internal/events';

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = Http::timeout(2)
                    ->withHeaders([
                        'X-Internal-Secret' => $secret,
                        'Accept' => 'application/json',
                    ])
                    ->post($endpoint, $payload);

                if ($response->successful()) {
                    return;
                }

                $retryable = ExponentialBackoff::isRetryableStatus($response->status(), false);

                if ($attempt === $attempts || !$retryable) {
                    Log::warning('Unable to publish event to Node service', [
                        'status' => $response->status(),
                        'action' => $payload['action'] ?? null,
                    ]);

                    return;
                }

                ExponentialBackoff::sleep($attempt - 1, ExponentialBackoff::retryAfterMs($response));
            } catch (\Throwable $exception) {
                if ($attempt === $attempts) {
                    Log::warning('Unable to publish event to Node service', [
                        'message' => $exception->getMessage(),
                        'action' => $payload['action'] ?? null,
                    ]);

                    return;
                }

                ExponentialBackoff::sleep($attempt - 1);
            }
        }
    }
}
