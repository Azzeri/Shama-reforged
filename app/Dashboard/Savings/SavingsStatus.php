<?php

declare(strict_types=1);

namespace App\Dashboard\Savings;

/** Wynik porównania obecnego tempa oszczędzania z celem */
enum SavingsStatus: string
{
    case NoData = 'no_data';
    case OnTrack = 'on_track';
    case Behind = 'behind';
    case Reached = 'reached';
    case Overdue = 'overdue';
}
