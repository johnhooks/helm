<?php

declare(strict_types=1);

namespace Helm\Navigation;

enum NodeVisibility: int
{
    case Hidden = 0;
    case Public = 1;
}
