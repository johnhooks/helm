<?php

declare(strict_types=1);

namespace Tests\Support\MethodInvoker;

class TestHandlerWithMultipleDeps
{
    public function handle(TestDependency $dep1, AnotherDependency $dep2): string
    {
        return $dep1->getValue() . '-' . $dep2->getNumber();
    }
}
