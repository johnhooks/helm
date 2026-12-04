<?php

declare(strict_types=1);

namespace Tests\Support\MethodInvoker;

class TestHandlerWithPrimitive
{
    public function handle(string $name): string
    {
        return "Hello, {$name}!";
    }
}
