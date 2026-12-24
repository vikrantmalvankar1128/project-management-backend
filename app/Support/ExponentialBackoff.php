<?php

namespace App\Support;

use Illuminate\Http\Client\Response;

class ExponentialBackoff
{
    public static function attempts(): int
    {
        return max(1, (int) config('services.http_retry.attempts', 3));
    }

    public static function shouldSleep(): bool
    {
        return filter_var(config('services.http_retry.sleep', true), FILTER_VALIDATE_BOOLEAN);
    }

    public static function delayMs(int $retryIndex, ?int $retryAfterMs = null): int
    {
        $base = max(0, (int) config('services.http_retry.base_delay_ms', 200));
        $max = max($base, (int) config('services.http_retry.max_delay_ms', 4000));

        if ($retryAfterMs !== null && $retryAfterMs > 0) {
            $wait = min($max, $retryAfterMs);
            $jitter = random_int(0, max(1, (int) floor($wait * 0.25)));

            return min($max, $wait + $jitter);
        }

        $ceiling = min($max, $base * (2 ** max(0, $retryIndex)));

        return $ceiling > 0 ? random_int(0, $ceiling) : 0;
    }

    public static function sleep(int $retryIndex, ?int $retryAfterMs = null): void
    {
        if (!self::shouldSleep()) {
            return;
        }

        $delay = self::delayMs($retryIndex, $retryAfterMs);

        if ($delay > 0) {
            usleep($delay * 1000);
        }
    }

    public static function retryAfterMs(?Response $response): ?int
    {
        if (!$response) {
            return null;
        }

        $header = $response->header('Retry-After');

        if ($header === null || $header === '') {
            return null;
        }

        if (is_numeric($header)) {
            return max(0, (int) $header) * 1000;
        }

        $timestamp = strtotime((string) $header);

        if ($timestamp === false) {
            return null;
        }

        return max(0, $timestamp - time()) * 1000;
    }

    public static function isRetryableStatus(int $status, bool $idempotent = true): bool
    {
        if (in_array($status, [408, 425, 429, 502, 503, 504], true)) {
            return true;
        }

        return $idempotent && $status === 500;
    }

    public static function run(callable $callback): mixed
    {
        $attempts = self::attempts();

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                return $callback($attempt);
            } catch (\Throwable $exception) {
                if ($attempt === $attempts) {
                    throw $exception;
                }

                self::sleep($attempt - 1);
            }
        }

        return null;
    }
}
