<?php

namespace Tests\Unit;

use App\Support\ExponentialBackoff;
use Tests\TestCase;

class ExponentialBackoffTest extends TestCase
{
    public function test_delay_uses_full_jitter_within_the_exponential_ceiling(): void
    {
        config([
            'services.http_retry.base_delay_ms' => 200,
            'services.http_retry.max_delay_ms' => 4000,
        ]);

        $delays = [];

        for ($i = 0; $i < 40; $i++) {
            $delay = ExponentialBackoff::delayMs(2);
            $this->assertGreaterThanOrEqual(0, $delay);
            $this->assertLessThanOrEqual(800, $delay);
            $delays[] = $delay;
        }

        $this->assertGreaterThan(1, count(array_unique($delays)));
    }

    public function test_retry_after_is_capped_and_jittered(): void
    {
        config([
            'services.http_retry.max_delay_ms' => 4000,
        ]);

        $delay = ExponentialBackoff::delayMs(0, 10000);

        $this->assertGreaterThanOrEqual(4000, $delay);
        $this->assertLessThanOrEqual(4000, $delay);
    }

    public function test_retryable_statuses_skip_client_errors(): void
    {
        $this->assertTrue(ExponentialBackoff::isRetryableStatus(503, false));
        $this->assertTrue(ExponentialBackoff::isRetryableStatus(429, false));
        $this->assertTrue(ExponentialBackoff::isRetryableStatus(500, true));
        $this->assertFalse(ExponentialBackoff::isRetryableStatus(500, false));
        $this->assertFalse(ExponentialBackoff::isRetryableStatus(401, true));
        $this->assertFalse(ExponentialBackoff::isRetryableStatus(404, true));
    }
}
