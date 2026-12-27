<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A marriage (or any lasting union) of two people of the family tree. Which
 * marriage in a row it is for a person follows from the wedding years.
 *
 * @property int $id
 * @property int $person_a_id
 * @property int $person_b_id
 * @property int|null $start_year
 * @property int|null $end_year
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @author Mariusz Waloszczyk
 */
#[Fillable(['person_a_id', 'person_b_id', 'start_year', 'end_year'])]
class Marriage extends Model
{
    public const TABLE = 'genealogy_marriages';

    public const PERSON_A_COLUMN = 'person_a_id';

    public const PERSON_B_COLUMN = 'person_b_id';

    protected $table = self::TABLE;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_year' => 'integer',
            'end_year' => 'integer',
        ];
    }
}
