<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

/** Gdzie mam grę */
enum OwnedOn: string
{
    case Steam = 'steam';
    case Gog = 'gog';
    case Epic = 'epic';
    case GamePass = 'gamepass';
    case Other = 'inne';
}
