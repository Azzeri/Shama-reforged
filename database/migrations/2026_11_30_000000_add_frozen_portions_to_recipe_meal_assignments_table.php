<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A recipe cooked whole whose rest goes to the freezer: how many servings
     * were frozen. They count as freezer stock for later "have it ready" meals.
     */
    public function up(): void
    {
        Schema::table('recipe_meal_assignments', function (Blueprint $table) {
            $table->unsignedSmallInteger('frozen_portions')->nullable()->after('skip_shopping');
        });
    }

    public function down(): void
    {
        Schema::table('recipe_meal_assignments', function (Blueprint $table) {
            $table->dropColumn('frozen_portions');
        });
    }
};
