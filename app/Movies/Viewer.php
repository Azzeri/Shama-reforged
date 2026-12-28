<?php

namespace App\Movies;

/**
 * One of the two people who watch and rate. Their names come from the configuration.
 *
 * @author Mariusz Waloszczyk
 */
enum Viewer: string
{
    case Me = 'me';
    case Partner = 'partner';

    public function label(): string
    {
        return (string) config('movies.viewers.'.$this->value);
    }

    /**
     * The shortest beginning of the name that tells the two viewers apart: usually the initial.
     */
    public function initial(): string
    {
        $other = $this === self::Me ? self::Partner : self::Me;
        $name = $this->label();
        $length = 1;
        while ($length < mb_strlen($name) && mb_strtoupper(mb_substr($name, 0, $length))
            === mb_strtoupper(mb_substr($other->label(), 0, $length))) {
            $length++;
        }

        return mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1, $length - 1);
    }

    /**
     * Column of the library table that holds this viewer's rating.
     */
    public function ratingColumn(): string
    {
        return 'rating_'.$this->value;
    }

    /**
     * Column of the library table that holds this viewer's state.
     */
    public function stateColumn(): string
    {
        return 'state_'.$this->value;
    }
}
