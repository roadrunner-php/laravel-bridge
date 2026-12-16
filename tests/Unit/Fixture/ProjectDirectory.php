<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Unit\Fixture;

/**
 * A temporary Laravel base path with nothing but `config/roadrunner.php` in it.
 */
final class ProjectDirectory
{
    public readonly string $path;

    public function __construct()
    {
        $this->path = \sys_get_temp_dir() . '/roadrunner-laravel-bridge-project-' . \bin2hex(\random_bytes(8));
        \mkdir($this->path . '/config', recursive: true);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function configure(array $config): self
    {
        \file_put_contents(
            $this->path . '/config/roadrunner.php',
            '<?php return ' . \var_export($config, true) . ';',
        );

        return $this;
    }

    public function remove(): void
    {
        FrameworkState::removeDirectory($this->path);
    }
}
