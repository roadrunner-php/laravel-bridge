<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel;

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Laravel\Octane\ApplicationFactory;
use Laravel\Octane\Contracts\Client;
use Laravel\Octane\CurrentApplication;
use Laravel\Octane\Events\OperationReleased;
use Laravel\Octane\Events\WorkerStarting;
use Laravel\Octane\RequestContext;
use Laravel\Octane\Worker;

final class OctaneWorker extends Worker
{
    // Declared here because octane <= 2.23 lacks the parent property; without it the
    // assignment in boot() would create a dynamic property (deprecated on PHP 8.2+).
    protected ?Request $bootRequest = null;

    public function __construct(
        protected ApplicationFactory $appFactory,
        ?Client $client = null,
    ) {
        parent::__construct($appFactory, $client ?? new DummyClient());
    }

    /**
     * @param array<string, mixed> $initialInstances
     */
    #[\Override]
    public function boot(array $initialInstances = [], ?Application $application = null): void
    {
        // First we will create an instance of the Laravel application that can serve as
        // the base container instance we will clone from on every request. This will
        // also perform the initial bootstrapping that's required by the framework.
        $this->app = $app = $application ?? $this->appFactory->createApplication(
            \array_merge(
                $initialInstances,
                [Client::class => $this->client],
            ),
        );

        // Octane's StopWorkerIfNecessary listener resolves the client on every worker error;
        // without it a failing task reports a binding error instead of its own exception.
        $app->bound(Client::class) or $app->instance(Client::class, $this->client);

        // A pre-built application (see the Temporal interceptor) may have no request bound; only HTTP handling needs it.
        $this->bootRequest = $app->bound('request') ? $app->make(Request::class) : null;

        $this->dispatchEvent($app, new WorkerStarting($app));
    }

    #[\Override]
    public function handle(Request $request, RequestContext $context): void
    {
        try {
            parent::handle($request, $context);
        } catch (\Throwable $e) {
            // Octane switches back to the base application only at the very end of its finally block;
            // a failure before that leaves the flushed sandbox as the global container.
            CurrentApplication::set($this->app);

            throw $e;
        }
    }

    /**
     * Dispatches `OperationReleased` on octane 2.24+, where listeners such as `ReleaseFreedMemory` rely on it.
     *
     * Call it once the loop no longer holds the request, task or tick.
     */
    public function operationReleased(): void
    {
        \class_exists(OperationReleased::class) and parent::operationReleased();
    }
}
