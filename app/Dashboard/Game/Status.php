<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

enum Status: string
{
    case ToPlay = 'do_ogrania';
    case Finished = 'ukonczone';
    case Endless = 'bez_konca';
    case Dropped = 'odpuszczone';
    case ToCheck = 'do_sprawdzenia';
    case ToBuy = 'do_kupienia';
    case NotWorth = 'nie_warto';

    /** Grupa „Mam” (posiadane) */
    public function isOwned(): bool
    {
        return in_array($this, [self::ToPlay, self::Finished, self::Endless, self::Dropped], true);
    }

    /**
     * Gra wciąż w kolejce (jeszcze nie przeszedłem i nie zrezygnowałem) – jej kontynuacje czekają
     */
    public function isQueued(): bool
    {
        return in_array($this, [self::ToPlay, self::ToCheck, self::ToBuy], true);
    }

    /** Priorytet ma sens tylko dla tych statusów */
    public function hasPriority(): bool
    {
        return in_array($this, [self::ToPlay, self::ToCheck, self::ToBuy], true);
    }
}
