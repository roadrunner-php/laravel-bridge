<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Fixture;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Symfony\Component\HttpFoundation\Response;

final class RecordingExceptionHandler implements ExceptionHandler
{
    /** @var list<\Throwable> */
    public array $reported = [];

    #[\Override]
    public function report(\Throwable $e): void
    {
        $this->reported[] = $e;
    }

    #[\Override]
    public function shouldReport(\Throwable $e): bool
    {
        return true;
    }

    #[\Override]
    public function render($request, \Throwable $e): Response
    {
        return new Response($e->getMessage(), 500);
    }

    #[\Override]
    public function renderForConsole($output, \Throwable $e): void {}
}
