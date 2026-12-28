<?php

namespace App\Models;

use App\Genealogy\MarriageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A marriage (or any lasting union) of two people of the family tree. Which
 * marriage in a row it is for a person follows from the wedding years; the
 * status says whether they are married, divorced or partners who never married.
 *
 * @property int $id
 * @property int $person_a_id
 * @property int $person_b_id
 * @property int|null $start_year
 * @property int|null $end_year
 * @property MarriageStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @author Mariusz Waloszczyk
 */
#[Fillable(['person_a_id', 'person_b_id', 'start_year', 'end_year', 'status'])]
class Marriage extends Model
{
    public const TABLE = 'genealogy_marriages';

    public const PERSON_A_COLUMN = 'person_a_id';

    public const PERSON_B_COLUMN = 'person_b_id';

    protected $table = self::TABLE;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => MarriageStatus::Married->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_year' => 'integer',
            'end_year' => 'integer',
            'status' => MarriageStatus::class,
        ];
    }
}
