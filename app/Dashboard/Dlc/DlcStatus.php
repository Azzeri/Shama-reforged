<?php

declare(strict_types=1);

namespace App\Dashboard\Dlc;

enum DlcStatus: string
{
    case Announced = 'zapowiedziane';
    case ToBuy = 'do_kupienia';
    case ToPlay = 'do_ogrania';
    case Finished = 'ukonczone';
    case Skipped = 'pomijam';
}
