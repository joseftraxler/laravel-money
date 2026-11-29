<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Enums;

enum RoundMode: int
{
    case Up = 5;
    case Down = 6;
    case HalfUp = 1;
    case HalfDown = 2;
    case HalfEven = 3;
}
