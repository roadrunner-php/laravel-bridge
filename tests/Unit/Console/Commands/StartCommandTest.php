<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Console\Commands;

use Spiral\RoadRunnerLaravel\Console\Commands\StartCommand;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\ProjectDirectory;
use Spiral\RoadRunnerLaravel\Tests\Unit\Fixture\RecordingWorker;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Testo\Assert;
use Testo\Data\DataSet;
use Testo\Expect;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
final class StartCommandTest
{
    private ProjectDirectory $project;

    public function test_worker_is_started_with_the_given_options(): void
    {
        $tester = new CommandTester(new StartCommand('/ignored'));

        $status = $tester->execute([
            '--laravel-path' => $this->project->path,
            '--relay-dsn' => 'tcp://localhost:6001',
            '--worker-mode' => 'recording',
        ]);

        Assert::same($status, Command::SUCCESS);
        Assert::count(RecordingWorker::$started, 1);
        Assert::same(RecordingWorker::$started[0]->getAppBasePath(), $this->project->path);
        Assert::same(RecordingWorker::$started[0]->getRelayDsn(), 'tcp://localhost:6001');
        Assert::same($tester->getDisplay(), '');
    }

    public function test_defaults_are_the_constructor_path_and_pipes(): void
    {
        (new CommandTester(new StartCommand($this->project->path)))->execute(['--worker-mode' => 'recording']);

        Assert::count(RecordingWorker::$started, 1);
        Assert::same(RecordingWorker::$started[0]->getAppBasePath(), $this->project->path);
        Assert::same(RecordingWorker::$started[0]->getRelayDsn(), 'pipes');
    }

    public function test_default_mode_is_detected_automatically(): void
    {
        $command = new StartCommand();

        Assert::same($command->getName(), 'start');
        Assert::same($command->getDefinition()->getOption('worker-mode')->getDefault(), 'auto');
    }

    public function test_debug_verbosity_prints_the_worker_parameters(): void
    {
        $tester = new CommandTester(new StartCommand($this->project->path));

        $tester->execute(['--worker-mode' => 'recording'], ['verbosity' => OutputInterface::VERBOSITY_DEBUG]);

        Assert::string($tester->getDisplay())->ignoringLineEndings()->same(
            "Laravel base path: {$this->project->path}\n"
            . "Relay DSN: pipes\n"
            . "Mode: recording\n"
            . 'Worker class: ' . RecordingWorker::class . "\n",
        );
    }

    /**
     * @param array<string, string|null> $input
     */
    #[DataSet([null, [], 'Laravel base path was not set'], 'no base path')]
    #[DataSet(['', ['--laravel-path' => ''], 'Laravel base path was not set'], 'empty base path')]
    #[DataSet(['/app', ['--relay-dsn' => ''], 'Invalid option value for relay DSN'], 'empty relay')]
    #[DataSet(['/app', ['--worker-mode' => ''], 'Invalid option value for the worker mode'], 'empty mode')]
    public function test_missing_parameters_are_rejected(?string $basePath, array $input, string $message): never
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage($message);

        (new CommandTester(new StartCommand($basePath)))->execute($input);
    }

    #[BeforeTest]
    public function setUp(): void
    {
        RecordingWorker::$started = [];
        $this->project = (new ProjectDirectory())->configure(['workers' => ['recording' => RecordingWorker::class]]);
    }

    #[AfterTest]
    public function tearDown(): void
    {
        $this->project->remove();
    }
}
