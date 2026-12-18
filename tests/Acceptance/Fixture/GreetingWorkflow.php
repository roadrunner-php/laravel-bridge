<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture;

use Spiral\RoadRunnerLaravel\Temporal\Attribute\AssignWorker;
use Temporal\Activity\ActivityOptions;
use Temporal\Common\RetryOptions;
use Temporal\Workflow;
use Temporal\Workflow\ReturnType;
use Temporal\Workflow\WorkflowInterface;
use Temporal\Workflow\WorkflowMethod;

#[WorkflowInterface]
#[AssignWorker(self::TASK_QUEUE)]
final class GreetingWorkflow
{
    public const TASK_QUEUE = 'greetings';

    #[WorkflowMethod]
    #[ReturnType('array')]
    public function greet(string $name): \Generator
    {
        $activity = Workflow::newActivityStub(
            GreetingActivity::class,
            ActivityOptions::new()
                ->withStartToCloseTimeout(5)
                // Without retries an error of the activity reaches the test.
                ->withRetryOptions(RetryOptions::new()->withMaximumAttempts(1)),
        );

        return yield $activity->compose($name);
    }
}
