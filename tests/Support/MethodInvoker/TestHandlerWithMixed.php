<?php

declare(strict_types=1);

namespace Tests\Support\MethodInvoker;

class TestHandlerWithMixed
{
    public function handle(TestDependency $dep, int $multiplier): string
    {
        return implode('-', array_fill(0, $multiplier, $dep->getValue()));
    }
}
