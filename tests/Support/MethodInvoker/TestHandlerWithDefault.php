<?php

declare(strict_types=1);

namespace Tests\Support\MethodInvoker;

class TestHandlerWithDefault
{
    public function handle(string $name = 'default'): string
    {
        return "Hello, {$name}!";
    }
}
