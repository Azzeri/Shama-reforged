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
