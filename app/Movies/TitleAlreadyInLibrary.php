<?php

namespace App\Movies;

use App\Models\MovieTitle;
use RuntimeException;

/**
 * A title can be in the library only once.
 *
 * @author Mariusz Waloszczyk
 */
final class TitleAlreadyInLibrary extends RuntimeException
{
    public static function for(MovieTitle $title): self
    {
        return new self(__('“:title” is already in the library.', ['title' => $title->title]));
    }
}
