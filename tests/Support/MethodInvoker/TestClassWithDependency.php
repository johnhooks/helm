<?php

declare(strict_types=1);

namespace Tests\Support\MethodInvoker;

class TestClassWithDependency
{
    public function __construct(
        private TestDependency $dep,
    ) {
    }

    public function getValue(): string
    {
        return $this->dep->getValue();
    }
}
