<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

/** Mój komplet (puchar) – tylko przy statusie Ukończone */
enum Completion: string
{
    case Bronze = 'brazowy';
    case Silver = 'srebrny';
    case Gold = 'zloty';
}
