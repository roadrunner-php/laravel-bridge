<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Octane\Fixture;

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Laravel\Octane\Contracts\Client;
use Laravel\Octane\OctaneResponse;
use Laravel\Octane\RequestContext;

final class RecordingClient implements Client
{
    /** @var list<string> */
    public array $responses = [];

    /** @var list<\Throwable> */
    public array $errors = [];

    #[\Override]
    public function marshalRequest(RequestContext $context): array
    {
        throw new \BadMethodCallException('Requests are created by the test.');
    }

    #[\Override]
    public function respond(RequestContext $context, OctaneResponse $response): void
    {
        $this->responses[] = (string) $response->response->getContent();
    }

    #[\Override]
    public function error(\Throwable $e, Application $app, Request $request, RequestContext $context): void
    {
        $this->errors[] = $e;
    }
}
