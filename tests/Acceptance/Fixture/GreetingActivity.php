<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture;

use Illuminate\Contracts\Config\Repository;
use Spiral\RoadRunnerLaravel\Temporal\Attribute\AssignWorker;
use Temporal\Activity;
use Temporal\Activity\ActivityInterface;
use Temporal\Activity\ActivityMethod;

#[ActivityInterface(prefix: 'Greeting.')]
#[AssignWorker(GreetingWorkflow::TASK_QUEUE)]
final class GreetingActivity
{
    public function __construct(private readonly Repository $config) {}

    /**
     * @return array<string, mixed>
     */
    #[ActivityMethod]
    public function compose(string $name): array
    {
        $before = \config('app.fixture_state');
        \config(['app.fixture_state' => 'changed']);

        return [
            'message' => "Hello, $name",
            'app' => $this->config->get('app.name'),
            'namespace' => Activity::getInfo()->workflowNamespace,
            'taskQueue' => Activity::getInfo()->taskQueue,
            'pid' => \getmypid(),
            'state' => ['before' => $before, 'after' => \config('app.fixture_state')],
        ];
    }
}
