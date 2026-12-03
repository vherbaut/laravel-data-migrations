<?php

declare(strict_types=1);

namespace Vherbaut\DataMigrations\Contracts;

/**
 * Contract for migrations able to stop themselves once their timeout has elapsed.
 */
interface EnforcesTimeout
{
    /**
     * Start the timeout: work done after this many seconds must throw a TimeoutException.
     *
     * @param string $name
     * @param int $seconds
     * @return void
     */
    public function enforceTimeout(string $name, int $seconds): void;
}
