<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Queue;

use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Queue\Job as JobContract;
use Illuminate\Queue\Jobs\Job;
use Spiral\RoadRunner\Jobs\Task\ReceivedTaskInterface;

class RoadRunnerJob extends Job implements JobContract
{
    /** @var array<mixed> */
    private readonly array $payload;

    /**
     * @param Application&Container $container The base job reads the container as an array, which the contract alone
     *        does not offer.
     */
    public function __construct(
        Application $container,
        private readonly ReceivedTaskInterface $task,
    ) {
        $this->container = $container;
        $payload = \json_decode($this->task->getPayload(), true);
        $this->payload = \is_array($payload) ? $payload : [];
    }

    #[\Override]
    public function getJobId(): string
    {
        return $this->task->getId();
    }

    #[\Override]
    public function getRawBody(): string
    {
        return $this->task->getPayload();
    }

    /**
     * @return array<mixed>
     */
    #[\Override]
    public function payload(): array
    {
        return $this->payload;
    }

    /**
     * The number of the current attempt, starting from one.
     */
    #[\Override]
    public function attempts(): int
    {
        // The header counts the finished attempts and is absent on the first delivery.
        return (int) $this->task->getHeaderLine('attempts') + 1;
    }

    #[\Override]
    public function fire(): void
    {
        parent::fire();

        $this->task->complete();
    }

    #[\Override]
    public function release($delay = 0): void
    {
        $this->task
            ->withDelay(\max(0, $this->secondsUntil($delay)))
            ->withHeader('attempts', (string) $this->attempts())
            ->requeue('release');

        parent::release($delay);
    }

    #[\Override]
    protected function failed($e): void
    {
        $this->task
            ->withHeader('attempts', (string) $this->attempts())
            ->fail($e?->getMessage() ?? 'Job was marked as failed manually.');

        parent::failed($e);
    }
}
