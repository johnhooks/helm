<?php

declare(strict_types=1);

namespace Tests\Support\MethodInvoker;

class TestClassWithDefaultParam
{
    public function __construct(
        private TestDependency $dep,
        private string $suffix = 'default',
    ) {
    }

    public function getResult(): string
    {
        return $this->dep->getValue() . '-' . $this->suffix;
    }
}
