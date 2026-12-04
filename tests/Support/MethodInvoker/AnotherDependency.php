<?php

declare(strict_types=1);

namespace Tests\Support\MethodInvoker;

class AnotherDependency
{
    public function __construct(
        private int $number,
    ) {
    }

    public function getNumber(): int
    {
        return $this->number;
    }
}
