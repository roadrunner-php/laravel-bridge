<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit;

use Laravel\Octane\OctaneResponse;
use Laravel\Octane\RequestContext;
use Spiral\RoadRunnerLaravel\DummyClient;
use Symfony\Component\HttpFoundation\Response;
use Testo\Expect;
use Testo\Test;

#[Test]
final class DummyClientTest
{
    public function test_requests_are_not_supported(): never
    {
        Expect::exception(\BadMethodCallException::class)->withMessage('Cannot marshal request for queue client');

        (new DummyClient())->marshalRequest(new RequestContext());
    }

    public function test_responses_are_not_supported(): never
    {
        Expect::exception(\BadMethodCallException::class)->withMessage('Cannot respond for queue client');

        (new DummyClient())->respond(new RequestContext(), new OctaneResponse(new Response()));
    }
}
