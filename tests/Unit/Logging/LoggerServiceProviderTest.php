<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Logging;

use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Psr\Log\LoggerInterface;
use Spiral\RoadRunnerLaravel\Logging\LoggerServiceProvider;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\FrameworkState;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\RecordedRelay;
use Testo\Assert;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
final class LoggerServiceProviderTest
{
    private FrameworkState $state;
    private RecordedRelay $relay;

    public function test_messages_are_sent_to_roadrunner_over_rpc(): void
    {
        $this->relay->reply('');

        self::application()->make(LoggerInterface::class)->warning('Disk is almost full');

        Assert::same($this->relay->calls(), [['app.Warning', 'Disk is almost full']]);
    }

    public function test_logger_is_shared_under_both_names(): void
    {
        $app = self::application();

        Assert::same($app->make('roadrunner.logger'), $app->make(LoggerInterface::class));
    }

    #[BeforeTest]
    public function setUp(): void
    {
        $this->state = FrameworkState::capture();
        $this->relay = new RecordedRelay();
    }

    #[AfterTest]
    public function tearDown(): void
    {
        $this->state->restore();
        $this->relay->close();
    }

    private static function application(): Container
    {
        $app = new Application(\sys_get_temp_dir());
        $app->register(LoggerServiceProvider::class);

        return $app;
    }
}
