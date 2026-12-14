<?php

declare(strict_types=1);

namespace App\Services\Configuration;

enum EdiShipmentStatus: string
{
    case Pending = 'Pending';
    case Completed = 'Completed';
    case Error = 'Error';
}
