<?php

declare(strict_types=1);

namespace Tests\Support\MethodInvoker;

class TestHandler
{
    public function handle(TestDependency $dep): string
    {
        return $dep->getValue();
    }
}
