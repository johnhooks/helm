<?php

declare(strict_types=1);

namespace Tests\Support\MethodInvoker;

class TestClassNoConstructor
{
    public function getValue(): string
    {
        return 'no-constructor';
    }
}
