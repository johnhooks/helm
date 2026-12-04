<?php

declare(strict_types=1);

namespace Tests\Support\MethodInvoker;

class TestHandlerWithNullable
{
    public function handle(?TestDependency $dep = null): string
    {
        return $dep?->getValue() ?? 'no-dep';
    }
}
