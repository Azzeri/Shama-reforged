<?php

use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\Tag;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Recipes from the "Święta Trójca Mięsożerców" cooking workshop (Polish Your
 * Cooking): tartare, burger and ribeye steak, two servings each.
 *
 * Only ingredients and amounts from the workshop sheet, no method. The same
 * ingredient listed twice (garlic for the steak and the chimichurri, salt,
 * pepper) is summed into one row. Ingredients are matched by name; missing
 * ones are created with the store section and purchase timing given below.
 *
 * A recipe whose name already exists is skipped, so it can safely run again.
 * Skipped on a database without recipes (fresh install, tests). Not
 * reversible (data).
 */
return new class extends Migration
{
    private const SOURCE = 'Warsztaty Polish Your Cooking – Święta Trójca Mięsożerców';

    /** Created when missing: name => [category, purchase timing]. */
    private const NEW_INGREDIENTS = [
        'Polędwica wołowa' => [Ingredient::CATEGORY_MEAT_FISH, Ingredient::PURCHASE_TIMING_FRESH],
        'Stek ribeye' => [Ingredient::CATEGORY_MEAT_FISH, Ingredient::PURCHASE_TIMING_FRESH],
        'Mięso mielone wołowe' => [Ingredient::CATEGORY_MEAT_FISH, Ingredient::PURCHASE_TIMING_FRESH],
        'Filety anchois' => [Ingredient::CATEGORY_PANTRY, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Szalotka' => [Ingredient::CATEGORY_PRODUCE, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Rozmaryn świeży' => [Ingredient::CATEGORY_PRODUCE, Ingredient::PURCHASE_TIMING_FRESH],
        'Sałata lodowa' => [Ingredient::CATEGORY_PRODUCE, Ingredient::PURCHASE_TIMING_FRESH],
        'Szczypiorek' => [Ingredient::CATEGORY_PRODUCE, Ingredient::PURCHASE_TIMING_FRESH],
        'Natka pietruszki' => [Ingredient::CATEGORY_PRODUCE, Ingredient::PURCHASE_TIMING_FRESH],
        'Cebula czerwona' => [Ingredient::CATEGORY_PRODUCE, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Czosnek świeży' => [Ingredient::CATEGORY_PRODUCE, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Ciabatta' => [Ingredient::CATEGORY_BREAD, Ingredient::PURCHASE_TIMING_FRESH],
        'Bułka do burgera' => [Ingredient::CATEGORY_BREAD, Ingredient::PURCHASE_TIMING_FRESH],
        'Masło extra' => [Ingredient::CATEGORY_DAIRY, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Musztarda francuska' => [Ingredient::CATEGORY_PANTRY, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Sezam prażony' => [Ingredient::CATEGORY_PANTRY, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Wakame suszone' => [Ingredient::CATEGORY_PANTRY, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Pasta miso' => [Ingredient::CATEGORY_PANTRY, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Olej sezamowy' => [Ingredient::CATEGORY_PANTRY, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Sos sojowy' => [Ingredient::CATEGORY_PANTRY, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Sos sriracha' => [Ingredient::CATEGORY_PANTRY, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Majonez' => [Ingredient::CATEGORY_PANTRY, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Ogórek konserwowy' => [Ingredient::CATEGORY_PANTRY, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Crispy chili' => [Ingredient::CATEGORY_PANTRY, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Ocet winny biały' => [Ingredient::CATEGORY_PANTRY, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Oliwa z oliwek' => [Ingredient::CATEGORY_PANTRY, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Olej rzepakowy' => [Ingredient::CATEGORY_PANTRY, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Pieprz czarny' => [Ingredient::CATEGORY_SPICES, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Chilli suszone płatki' => [Ingredient::CATEGORY_SPICES, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Oregano suszone' => [Ingredient::CATEGORY_SPICES, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Sól' => [Ingredient::CATEGORY_SPICES, Ingredient::PURCHASE_TIMING_ADVANCE],
        'Woda' => [Ingredient::CATEGORY_PANTRY, Ingredient::PURCHASE_TIMING_ADVANCE],
    ];

    /** Never put on the shopping list when created. */
    private const SKIP_SHOPPING = ['Sól', 'Woda'];

    /**
     * Ingredient rows: [name, amount, unit] or [name, null, null, free-text quantity].
     * A null amount with the to_taste unit means "do smaku".
     */
    private const RECIPES = [
        [
            'name' => 'Tatar wołowy z miso i wakame',
            'rating' => Recipe::RATING_MEDIUM,
            'meal' => 'Dinner',
            'ingredients' => [
                ['Polędwica wołowa', 200, 'g'],
                ['Filety anchois', 4, 'pcs'],
                ['Szalotka', 1, 'pcs'],
                ['Musztarda francuska', 2, 'tsp'],
                ['Sezam prażony', 2, 'tsp'],
                ['Szczypiorek', null, null, '3 szt.'],
                ['Oliwa z oliwek', null, 'to_taste'],
                ['Sól', null, 'to_taste'],
                ['Pieprz czarny', null, 'to_taste'],
                ['Wakame suszone', 5, 'g'],
                ['Woda', null, 'to_taste'],
                ['Sos sojowy', 2, 'tsp'],
                ['Olej sezamowy', 10, 'ml'],
                ['Pasta miso', 2, 'tsp'],
                ['Masło extra', 50, 'g'],
                ['Ciabatta', 2, 'pcs'],
            ],
        ],
        [
            'name' => 'Burger klasyczny',
            'rating' => Recipe::RATING_UNHEALTHY,
            'meal' => 'Dinner',
            'ingredients' => [
                ['Bułka do burgera', 2, 'pcs'],
                ['Mięso mielone wołowe', 300, 'g'],
                ['Cebula czerwona', 0.5, 'pcs'],
                ['Sos sriracha', null, 'to_taste'],
                ['Majonez', null, 'to_taste'],
                ['Sałata lodowa', null, null, '2 liście'],
                ['Ogórek konserwowy', 1, 'pcs'],
                ['Crispy chili', 1, 'tsp'],
            ],
        ],
        [
            'name' => 'Stek ribeye z chimichurri',
            'rating' => Recipe::RATING_MEDIUM,
            'meal' => 'Dinner',
            'ingredients' => [
                ['Stek ribeye', 400, 'g'],
                ['Oliwa z oliwek', 15, 'g'],
                ['Sól', 1, 'g'],
                ['Pieprz czarny', 1, 'g'],
                ['Masło extra', 50, 'g'],
                ['Rozmaryn świeży', null, 'to_taste'],
                ['Czosnek świeży', 6, 'pcs'],
                ['Natka pietruszki', 1, 'bunch'],
                ['Olej rzepakowy', 100, 'ml'],
                ['Ocet winny biały', 20, 'ml'],
                ['Woda', 10, 'ml'],
                ['Chilli suszone płatki', null, 'to_taste'],
                ['Oregano suszone', 1, 'tsp'],
            ],
        ],
    ];

    public function up(): void
    {
        if (! DB::table('recipes')->exists()) {
            return;
        }

        DB::transaction(function () {
            $beef = Tag::query()->where('category', Tag::DIET_TYPE)->where('name', 'Beef')->first();

            foreach (self::RECIPES as $data) {
                if (Recipe::query()->where('name', $data['name'])->exists()) {
                    continue;
                }

                $recipe = Recipe::query()->create([
                    'name' => $data['name'],
                    'content' => self::SOURCE,
                    'servings' => 2,
                    'rating' => $data['rating'],
                    'packable' => false,
                ]);

                $meal = Tag::query()->where('category', Tag::MEAL_TYPE)->where('name', $data['meal'])->first();
                $recipe->tags()->sync(array_filter([$meal?->id, $beef?->id]));

                $sync = [];
                foreach ($data['ingredients'] as $row) {
                    [$name, $amount, $unit] = $row;
                    $sync[$this->ingredient($name)->id] = [
                        'amount' => $amount,
                        'unit' => $unit,
                        'quantity' => $row[3] ?? null,
                        'is_optional' => false,
                    ];
                }
                $recipe->ingredients()->sync($sync);
            }
        });
    }

    public function down(): void {}

    private function ingredient(string $name): Ingredient
    {
        $existing = Ingredient::findByName($name);
        if ($existing !== null) {
            return $existing;
        }

        [$category, $timing] = self::NEW_INGREDIENTS[$name] ?? [
            Ingredient::CATEGORY_UNCATEGORIZED,
            Ingredient::PURCHASE_TIMING_ADVANCE,
        ];

        return Ingredient::query()->create([
            'name' => $name,
            'category' => $category,
            'purchase_timing' => $timing,
            'skip_shopping' => in_array($name, self::SKIP_SHOPPING, true),
        ]);
    }
};
