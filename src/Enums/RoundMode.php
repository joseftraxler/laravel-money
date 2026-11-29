<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Enums;

enum RoundMode
{
    /** Towards positive infinity */
    case Up;
    /** Towards negative infinity */
    case Down;
    /** To the nearest, halves away from zero */
    case HalfUp;
    /** To the nearest, halves towards zero */
    case HalfDown;
    /** To the nearest, halves to the even number */
    case HalfEven;
}
