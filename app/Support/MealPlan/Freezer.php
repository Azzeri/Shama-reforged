<?php

namespace App\Support\MealPlan;

use App\Models\Meal;
use App\Models\Recipe;
use App\Models\RecipeMealAssignment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Freezer stock, derived from the plan: a recipe cooked whole with "freezing
 * the rest" adds its frozen servings; every later "have it ready" meal of
 * that recipe takes one meal's worth (servingsPerMeal) back out.
 */
class Freezer
{
    /**
     * Servings in the freezer per recipe, only recipes that have some.
     *
     * @return Collection<int, int> recipe id => servings
     */
    public static function stock(): Collection
    {
        $frozen = RecipeMealAssignment::query()
            ->join('meals', 'meals.id', '=', 'recipe_meal_assignments.meal_id')
            ->where('frozen_portions', '>', 0)
            ->get(['recipe_meal_assignments.recipe_id', 'recipe_meal_assignments.frozen_portions', 'meals.'.Meal::DATE_COLUMN.' as cooked_on'])
            ->groupBy('recipe_id');

        if ($frozen->isEmpty()) {
            return collect();
        }

        $usedFrom = $frozen->map(fn (Collection $rows) => Carbon::parse($rows->min('cooked_on'))->endOfDay());

        $used = RecipeMealAssignment::query()
            ->join('meals', 'meals.id', '=', 'recipe_meal_assignments.meal_id')
            ->whereIn('recipe_meal_assignments.recipe_id', $frozen->keys())
            ->where('skip_shopping', true)
            ->where('mode', '!=', RecipeMealAssignment::MODE_LEFTOVER)
            ->get(['recipe_meal_assignments.recipe_id', 'meals.'.Meal::DATE_COLUMN.' as eaten_on'])
            ->filter(fn ($row) => Carbon::parse($row->eaten_on)->gt($usedFrom[$row->recipe_id]))
            ->countBy('recipe_id');

        return $frozen
            ->map(fn (Collection $rows, int $recipeId) => max(0, (int) $rows->sum('frozen_portions') - ($used[$recipeId] ?? 0) * Recipe::servingsPerMeal()))
            ->filter();
    }

    /** Servings of a recipe in the freezer. */
    public static function stockOf(int $recipeId): int
    {
        return (int) self::stock()->get($recipeId, 0);
    }
}
