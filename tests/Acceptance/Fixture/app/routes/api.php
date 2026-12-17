<?php

declare(strict_types=1);

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture\FailingJob;
use Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture\GreetingWorkflow;
use Spiral\RoadRunnerLaravel\Tests\Acceptance\Fixture\RecordingJob;
use Temporal\Client\WorkflowClientInterface;
use Temporal\Client\WorkflowOptions;

Route::post('/echo/{name}', static fn(Request $request, string $name): JsonResponse => \response()->json([
    'name' => $name,
    'greeting' => $request->query('greeting'),
    'items' => $request->json('items'),
], 201, ['X-Fixture' => 'yes']));

Route::get('/pid', static fn(): array => ['pid' => \getmypid()]);

Route::get('/boom', static fn() => throw new \RuntimeException('The route always fails.'));

Route::post('/state', static function (): array {
    $state = static fn(): array => [
        'config' => \config('app.fixture_state'),
        'instance' => \app()->bound('fixture.state'),
    ];

    $before = $state();
    \config(['app.fixture_state' => 'changed']);
    \app()->instance('fixture.state', new \stdClass());

    return ['pid' => \getmypid(), 'before' => $before, 'after' => $state()];
});

Route::post('/jobs/{type}/{id}', static function (string $type, string $id): array {
    \dispatch(match ($type) {
        'recording' => new RecordingJob($id),
        'failing' => new FailingJob($id),
    });

    return ['dispatched' => $id];
});

Route::post('/greetings/{name}', static fn(WorkflowClientInterface $client, string $name): array => $client
    ->newWorkflowStub(
        GreetingWorkflow::class,
        // Shorter than the HTTP timeout of the tests, so a stuck workflow is reported as such.
        WorkflowOptions::new()->withTaskQueue(GreetingWorkflow::TASK_QUEUE)->withWorkflowExecutionTimeout(8),
    )
    ->greet($name));

Route::get('/cache/{key}', static fn(string $key): array => ['value' => Cache::store('roadrunner')->get($key)]);

Route::put('/cache/{key}', static fn(Request $request, string $key): array => [
    'stored' => Cache::store('roadrunner')->put($key, $request->json('value'), 60),
]);

Route::post('/cache/{key}/increment', static fn(Request $request, string $key): array => [
    'value' => Cache::store('roadrunner')->increment($key, $request->json('by')),
]);

Route::delete('/cache/{key}', static fn(string $key): array => ['deleted' => Cache::store('roadrunner')->forget($key)]);

Route::post('/locks/{name}', static fn(string $name): array => ['acquired' => Cache::lock($name)->get()]);

Route::delete('/locks/{name}', static function (string $name): array {
    Cache::lock($name)->forceRelease();

    return ['released' => $name];
});
