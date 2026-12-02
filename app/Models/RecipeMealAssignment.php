<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A recipe planned for a meal. Mode:
 *  - single: one meal — the shopping list gets servingsPerMeal / servings
 *    of every ingredient;
 *  - full: the whole recipe is cooked that day — full amounts on that day;
 *  - leftover: eaten from a "full" entry on an earlier day (cooked_from_id),
 *    nothing to buy. Deleted together with the cooking entry.
 *
 * skip_shopping ("have it ready", e.g. a portion from the freezer): the entry
 * stays in the plan but puts nothing on the shopping list, whatever its mode.
 *
 * frozen_portions: a "full" entry whose rest went to the freezer — servings
 * frozen, counted as freezer stock (see App\Support\MealPlan\Freezer).
 *
 * semi_choices: how the recipe's semi-products are obtained for this meal
 * (ingredient id => buy | make | have), see App\Support\MealPlan\SemiProducts.
 */
class RecipeMealAssignment extends Pivot
{
    public const MODE_SINGLE = 'single';

    public const MODE_FULL = 'full';

    public const MODE_LEFTOVER = 'leftover';

    public const MODES = [self::MODE_SINGLE, self::MODE_FULL, self::MODE_LEFTOVER];

    protected $table = 'recipe_meal_assignments';

    public $incrementing = true;

    protected $fillable = ['recipe_id', 'meal_id', 'mode', 'skip_shopping', 'frozen_portions', 'semi_choices', 'cooked_from_id'];

    protected $attributes = ['skip_shopping' => false];

    protected function casts(): array
    {
        return ['skip_shopping' => 'boolean', 'frozen_portions' => 'integer', 'semi_choices' => 'array'];
    }

    /**
     * A recipe taken out of the plan takes its not-yet-bought rows off the
     * shopping list. Otherwise, once its meal is deleted too, the rows lose
     * their meal and would stay on the list for good (doubled on the next
     * generation when the recipe is planned again).
     */
    protected static function booted(): void
    {
        static::deleted(function (self $assignment) {
            ShoppingListItem::query()
                ->where('meal_id', $assignment->meal_id)
                ->where('recipe_id', $assignment->recipe_id)
                ->where(ShoppingListItem::IS_CHECKED_COLUMN, false)
                ->delete();
        });
    }

    /** "mam gotowe · bez zakupów" */
    public static function readyCaption(): string
    {
        return __('have it ready').' · '.__('no shopping');
    }

    /** "gotowanie · 6 porcji · 2 porcje do zamrażarki" under a recipe cooked whole. */
    public static function cookingCaption(Recipe $recipe, ?int $frozenPortions): string
    {
        $caption = __('cooking').' · '.Recipe::servingsLabel((int) $recipe->servings);

        if ($frozenPortions) {
            $caption .= ' · '.trans_choice(':count serving to the freezer|:count servings to the freezer', $frozenPortions);
        }

        return $caption;
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }

    public function meal(): BelongsTo
    {
        return $this->belongsTo(Meal::class);
    }

    public function cookedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'cooked_from_id');
    }

    public function leftovers(): HasMany
    {
        return $this->hasMany(self::class, 'cooked_from_id');
    }

    /**
     * Share of the recipe's ingredient amounts this entry puts on the
     * shopping list: 1 for a recipe cooked whole, 0 for leftovers and for
     * "have it ready" entries, and one meal's worth (2 of 6 servings = 1/3)
     * otherwise.
     */
    public static function shoppingFactor(?string $mode, int $servings, bool $skipShopping = false): float
    {
        if ($skipShopping) {
            return 0.0;
        }

        return match ($mode) {
            self::MODE_FULL => 1.0,
            self::MODE_LEFTOVER => 0.0,
            default => min(1.0, Recipe::servingsPerMeal() / max(1, $servings)),
        };
    }
}
