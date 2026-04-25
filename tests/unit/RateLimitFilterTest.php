<?php

use App\Filters\RateLimitFilter;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class RateLimitFilterTest extends CIUnitTestCase
{
    public function testThrottleKeyUsesOnlyCacheSafeCharacters(): void
    {
        $filter = new TestableRateLimitFilter();

        $key = $filter->buildThrottleKey('api-write:bucket/test@name', '127.0.0.1');

        $this->assertSame('rate_api-write_bucket_test_name_' . sha1('127.0.0.1'), $key);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_.-]+$/', $key);
    }
}

final class TestableRateLimitFilter extends RateLimitFilter
{
    public function buildThrottleKey(string $bucket, string $ip): string
    {
        return $this->throttleKey($bucket, $ip);
    }
}
