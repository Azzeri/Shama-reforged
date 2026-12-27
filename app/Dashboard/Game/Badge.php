<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

/** Odznaka gry (gwiazdka) – tylko dla gier z grupy „Mam” */
enum Badge: string
{
    case Silver = 'srebrna';
    case Gold = 'zlota';
}
