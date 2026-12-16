<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance;

use Testo\Assert;
use Testo\Test;

#[Test]
final class CacheTest
{
    use UsesServer;

    public function test_value_is_stored_until_it_is_forgotten(): void
    {
        $value = ['name' => 'bridge', 'tags' => ['a', 'b']];

        self::server()->json('PUT', '/cache/value', ['value' => $value]);
        Assert::same(self::get('value'), $value);

        self::server()->json('DELETE', '/cache/value');
        Assert::null(self::get('value'));
    }

    public function test_increment_changes_the_stored_value(): void
    {
        self::server()->json('PUT', '/cache/counter', ['value' => 5]);

        $result = self::server()->json('POST', '/cache/counter/increment', ['by' => 3]);

        Assert::same($result, ['value' => 8]);
        Assert::same(self::get('counter'), 8);
    }

    public function test_missing_key_reads_as_null(): void
    {
        Assert::null(self::get('missing'));
    }

    public function test_lock_without_a_timeout_is_held_until_it_is_released(): void
    {
        Assert::same(self::server()->json('POST', '/locks/forever'), ['acquired' => true]);
        Assert::same(self::server()->json('POST', '/locks/forever'), ['acquired' => false]);

        self::server()->json('DELETE', '/locks/forever');
        Assert::same(self::server()->json('POST', '/locks/forever'), ['acquired' => true]);
    }

    private static function get(string $key): mixed
    {
        return self::server()->json('GET', "/cache/$key")['value'];
    }
}
