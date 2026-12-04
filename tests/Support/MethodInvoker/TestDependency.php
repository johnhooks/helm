<?php

declare(strict_types=1);

namespace Tests\Support\MethodInvoker;

class TestDependency
{
    public function __construct(
        private string $value,
    ) {
    }

    public function getValue(): string
    {
        return $this->value;
    }
}
