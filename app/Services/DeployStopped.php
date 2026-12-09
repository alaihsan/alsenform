<?php

namespace App\Services;

use RuntimeException;

/**
 * A deploy stopped at one of its steps, with why, in Indonesian (App\Services\LocalDeploy).
 */
class DeployStopped extends RuntimeException
{
    public function __construct(public readonly string $step, string $message)
    {
        parent::__construct($message);
    }
}
