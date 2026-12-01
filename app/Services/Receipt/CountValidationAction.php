<?php

declare(strict_types=1);

namespace App\Services\Receipt;

enum CountValidationAction: string
{
    case Confirmed = 'Confirmed';
    case ReviewRequired = 'ReviewRequired';
}
