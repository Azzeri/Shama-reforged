<?php

namespace App\Models;

use App\Genealogy\LifeDate;
use App\Genealogy\Sex;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A person of the family tree. A person nothing is known about yet is an
 * "unknown" placeholder; exactly one person is "me", the centre of the tree.
 *
 * @property int $id
 * @property string|null $given_name
 * @property string|null $surname
 * @property string|null $maiden_name
 * @property Sex|null $sex
 * @property string|null $birth
 * @property string|null $death
 * @property string|null $place
 * @property string|null $notes
 * @property bool $is_unknown
 * @property bool $is_me
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @author Mariusz Waloszczyk
 */
#[Fillable([
    'given_name', 'surname', 'maiden_name', 'sex', 'birth', 'death', 'place', 'notes', 'is_unknown', 'is_me',
])]
class Person extends Model
{
    public const TABLE = 'genealogy_people';

    public const PARENT_LINKS_TABLE = 'genealogy_parent_links';

    public const CHILD_COLUMN = 'child_id';

    public const PARENT_COLUMN = 'parent_id';

    protected $table = self::TABLE;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sex' => Sex::class,
            'is_unknown' => 'boolean',
            'is_me' => 'boolean',
        ];
    }

    public function fullName(): string
    {
        $name = trim($this->given_name.' '.$this->surname);

        return $name === '' ? __('Unknown person') : $name;
    }

    /**
     * Full name with the maiden name: "Helena Nowak z d. Wójcik".
     */
    public function nameWithMaiden(): string
    {
        return $this->maiden_name
            ? $this->fullName().' '.__('née :name', ['name' => $this->maiden_name])
            : $this->fullName();
    }

    /**
     * Years of life in the short form: "1912–1988", "ur. 1948", "zm. 1988" or nothing.
     */
    public function years(): string
    {
        $birth = LifeDate::year($this->birth);
        $death = LifeDate::year($this->death);

        return match (true) {
            $birth !== null && $death !== null => $birth.'–'.$death,
            $birth !== null => __('b. :year', ['year' => $birth]),
            $death !== null => __('d. :year', ['year' => $death]),
            default => '',
        };
    }

    /**
     * The second line of a person's box in the tree: "ja · ur. 1980", "z d. Lis · 1925–2001".
     */
    public function summary(): string
    {
        return implode(' · ', array_filter([
            $this->is_me ? (string) __('me') : null,
            $this->maiden_name ? (string) __('née :name', ['name' => $this->maiden_name]) : null,
            $this->years(),
        ]));
    }

    /**
     * The line under the name on the person's card: dates as exact as they are known, and the place.
     */
    public function facts(): string
    {
        $birth = $this->birth ? LifeDate::display($this->birth) : null;
        $death = $this->death ? LifeDate::display($this->death) : null;

        return implode(' · ', array_filter([
            match (true) {
                $birth !== null && $death !== null => $birth.' – '.$death,
                $birth !== null => (string) __('b. :year', ['year' => $birth]),
                $death !== null => (string) __('d. :year', ['year' => $death]),
                default => null,
            },
            $this->place,
        ]));
    }
}
