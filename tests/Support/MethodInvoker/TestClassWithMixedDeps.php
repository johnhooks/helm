<?php

declare(strict_types=1);

namespace Tests\Support\MethodInvoker;

class TestClassWithMixedDeps
{
    public function __construct(
        private string $name,
        private AnotherDependency $dep,
    ) {
    }

    public function getResult(): string
    {
        return $this->name . '-' . $this->dep->getNumber();
    }
}
