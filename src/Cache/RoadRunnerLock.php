<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Cache;

use Illuminate\Cache\Lock;
use Spiral\RoadRunner\KeyValue\StorageInterface;

final class RoadRunnerLock extends Lock
{
    public function __construct(
        private readonly StorageInterface $storage,
        string $name,
        int $seconds,
        string|null $owner = null,
    ) {
        parent::__construct($name, $seconds, $owner);
    }

    /**
     * Attempt to acquire the lock.
     *
     * @return bool
     */
    #[\Override]
    public function acquire()
    {
        if ($this->storage->has($this->name)) {
            return false;
        }

        return $this->storage->set(
            $this->name,
            $this->owner,
            // Laravel takes zero seconds as "no expiry", the storage as "expires now".
            $this->seconds > 0 ? $this->seconds : null,
        );
    }

    /**
     * Release the lock.
     *
     * @return bool
     */
    #[\Override]
    public function release()
    {
        if ($this->isOwnedByCurrentProcess()) {
            return $this->storage->delete($this->name);
        }

        return false;
    }

    /**
     * Releases this lock in disregard of ownership.
     *
     */
    #[\Override]
    public function forceRelease(): void
    {
        $this->storage->delete($this->name);
    }

    /**
     * Returns the owner value written into the driver for this lock.
     *
     * @return mixed
     */
    #[\Override]
    protected function getCurrentOwner()
    {
        return $this->storage->get($this->name);
    }
}
