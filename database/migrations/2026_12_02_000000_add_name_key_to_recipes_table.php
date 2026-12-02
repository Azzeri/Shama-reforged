<?php

use App\Support\Ingredients\IngredientName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Recipe search ignores case and Polish diacritics ("rosol" finds
     * "Rosół"): name_key holds the folded name, kept in step by the model.
     */
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->string('name_key')->nullable()->after('name')->index();
        });

        foreach (DB::table('recipes')->orderBy('id')->get(['id', 'name']) as $row) {
            DB::table('recipes')->where('id', $row->id)->update(['name_key' => IngredientName::fold($row->name)]);
        }
    }

    public function down(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->dropIndex(['name_key']);
            $table->dropColumn('name_key');
        });
    }
};
